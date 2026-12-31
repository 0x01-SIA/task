<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailerException;

final class AccountingSmtp extends SMTP
{
    private string $deliveryState = 'retry';
    private string $deliveryReason = 'smtp_unavailable';

    public function __construct(private readonly Closure $beforeSubmission)
    {
        $this->Timelimit = 6;
    }

    protected function sendCommand($command, $commandstring, $expect)
    {
        // PHPMailer has streamed the dot-stuffed body when it reaches DATA END.
        // Persist the uncertainty boundary before PHPMailer writes the final dot.
        if ($command === 'DATA END') {
            ($this->beforeSubmission)();
            $this->deliveryState = 'ambiguous';
            $this->deliveryReason = 'smtp_no_final_reply';
        }

        $success = parent::sendCommand($command, $commandstring, $expect);
        if (in_array($command, ['QUIT', 'RSET'], true)) {
            return $success;
        }

        $reply = $this->getLastReply();
        $completeReply = preg_match('/(?:^|\n)([245][0-9]{2})(?: [^\r\n]*)?\r?\n\z/', $reply, $matches);
        $code = $completeReply ? (int) $matches[1] : 0;
        if ($command === 'DATA END' && $success && $code === 250) {
            $this->deliveryState = 'accepted';
        } elseif (!$success && $code >= 500) {
            $this->deliveryState = 'failed';
            $this->deliveryReason = 'smtp_rejected';
        } elseif (!$success && $code >= 400) {
            $this->deliveryState = 'retry';
            $this->deliveryReason = 'smtp_temporary';
        }

        return $command === 'DATA END' ? $this->deliveryState === 'accepted' : $success;
    }

    public function startTLS()
    {
        $secured = parent::startTLS();
        if (!$secured && ($this->deliveryReason === 'smtp_unavailable' || $this->deliveryReason === 'smtp_rejected')) {
            $this->deliveryState = 'failed';
            $this->deliveryReason = 'smtp_tls_failed';
        }
        return $secured;
    }

    public function finishDelivery(): void
    {
        if ($this->deliveryState !== 'accepted') {
            throw new AccountingDeliveryException($this->deliveryReason, $this->deliveryState);
        }
    }
}

function accounting_smtp_endpoint(array $settings, ?callable $resolve = null): array
{
    $host = $settings['host'];
    $endpoint = $host;
    if ($settings['ipv4']) {
        $resolve ??= static fn (string $name): array => @gethostbynamel($name) ?: [];
        $ipv4 = array_values(array_filter($resolve($host), static fn ($ip): bool =>
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
        ));
        if ($ipv4 === []) {
            throw new AccountingDeliveryException('smtp_ipv4_unavailable', 'retry');
        }
        $endpoint = $ipv4[0];
    }

    // PHP's SSL stream context uses peer_name for verification and SNI,
    // including when PHPMailer upgrades an existing TCP socket with STARTTLS.
    return [$endpoint, ['ssl' => [
        'peer_name' => $host,
        'SNI_enabled' => true,
        'verify_peer' => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
    ]]];
}

function accounting_send_smtp(
    array $settings,
    array $delivery,
    array $payload,
    string $pdf,
    Closure $beforeSubmission,
    ?callable $resolve = null
): void
{
    [$endpoint, $options] = accounting_smtp_endpoint($settings, $resolve);
    $smtp = new AccountingSmtp($beforeSubmission);
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->setSMTPInstance($smtp);
    $mail->Host = $endpoint;
    $mail->Port = $settings['port'];
    $mail->Helo = $settings['ehlo'];
    $mail->Hostname = $settings['ehlo'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPAutoTLS = false;
    $mail->SMTPOptions = $options;
    $mail->SMTPAuth = $settings['auth'];
    $mail->Username = (string) $settings['username'];
    $mail->Password = (string) $settings['password'];
    $mail->Timeout = 6;
    $mail->SMTPDebug = SMTP::DEBUG_OFF;

    $job = $payload['job'];
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
    $mail->MessageID = sprintf('<accounting-%s@%s>', $delivery['message_key'], $delivery['message_host']);
    $mail->setFrom($settings['from'], $settings['from_name']);
    $mail->addAddress($settings['recipient']);
    $mail->Subject = $payload['title'] . ' ' . $job['job_number'];
    $date = (new DateTimeImmutable($job['actual_completed_at'], new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Europe/Riga'))->format('d.m.Y.');
    $mail->Body = "Pielikumā automātiski sagatavots dokuments.\n\n"
        . "Klients: " . $job['customer_name'] . "\nDokumenta Nr.: " . $job['job_number'] . "\nDatums: " . $date
        . "\n\nŠis ir automātiski ģenerēts e-pasts no Task App.";
    $mail->addStringAttachment($pdf, job_report_download_name($job, 'lv'), PHPMailer::ENCODING_BASE64, 'application/pdf');

    try {
        $mail->send();
    } catch (MailerException) {
        // The SMTP adapter keeps only classified outcomes, excluding relay text.
    } finally {
        $smtp->close();
    }

    $smtp->finishDelivery();
}
