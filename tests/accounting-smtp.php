<?php

declare(strict_types=1);

require __DIR__ . '/accounting-bootstrap.php';
require base_path('vendor/autoload.php');
require base_path('app/mail/accounting_smtp.php');

const FIXTURE_RELAY = 'smtp.example.test';

function smtp_fixture_certificate(string $dir): void
{
    $config = $dir . '/openssl.cnf';
    file_put_contents($config, <<<'CONF'
[req]
distinguished_name = dn
[dn]
[ca_ext]
basicConstraints = critical,CA:TRUE
keyUsage = critical,keyCertSign,cRLSign
[server_ext]
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = DNS:smtp.example.test
CONF);
    $options = ['config' => $config, 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
    $caKey = openssl_pkey_new($options);
    $caCsr = openssl_csr_new(['commonName' => 'Task App SMTP test CA'], $caKey, $options);
    $ca = openssl_csr_sign($caCsr, null, $caKey, 1, $options + ['x509_extensions' => 'ca_ext'], 1);
    $key = openssl_pkey_new($options);
    $request = openssl_csr_new(['commonName' => FIXTURE_RELAY], $key, $options);
    $cert = openssl_csr_sign($request, $ca, $caKey, 1, $options + ['x509_extensions' => 'server_ext'], 2);
    check(openssl_x509_export_to_file($ca, $dir . '/ca.pem'), 'Could not save fixture CA');
    check(openssl_x509_export($cert, $public) && openssl_pkey_export($key, $private, null, $options),
        'Could not export fixture server certificate');
    file_put_contents($dir . '/server.pem', $public . $private);
    $defaultRequest = openssl_csr_new(['commonName' => 'default.example.test'], $key, $options);
    $defaultCert = openssl_csr_sign($defaultRequest, $ca, $caKey, 1, $options, 3);
    check(openssl_x509_export($defaultCert, $defaultPublic), 'Could not export default fixture certificate');
    file_put_contents($dir . '/default.pem', $defaultPublic . $private);
}

function smtp_fixture_relay(string $dir, string $case): void
{
    $context = stream_context_create(['ssl' => [
        'local_cert' => $dir . '/default.pem',
        'SNI_server_certs' => [FIXTURE_RELAY => $dir . '/server.pem'],
    ]]);
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
    check($server !== false, 'Could not start loopback SMTP fixture');
    fwrite(STDOUT, stream_socket_get_name($server, false) . "\n");
    fflush(STDOUT);
    $client = stream_socket_accept($server, 12);
    check($client !== false, 'No fixture client connected');
    stream_set_timeout($client, 8);
    $wire = '';
    $data = false;
    fwrite($client, "220 smtp.example.test Ready\r\n");
    while (($line = fgets($client)) !== false) {
        $wire .= $line;
        if ($data && $line === ".\r\n") {
            if ($case === 'disconnect') {
                break;
            }
            if ($case === 'partial') {
                fwrite($client, '250');
                break;
            }
            fwrite($client, $case === 'temporary' ? "451 Try again\r\n" : "250 Queued\r\n");
            $data = false;
        } elseif ($data) {
            continue;
        } elseif (str_starts_with($line, 'EHLO ')) {
            fwrite($client, "250-smtp.example.test\r\n250 STARTTLS\r\n");
        } elseif ($line === "STARTTLS\r\n") {
            fwrite($client, "220 Go ahead\r\n");
            if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
                break;
            }
        } elseif (str_starts_with($line, 'MAIL FROM:')) {
            fwrite($client, "250 OK\r\n");
        } elseif (str_starts_with($line, 'RCPT TO:')) {
            fwrite($client, $case === 'rejected' ? "550 Rejected\r\n" : "250 OK\r\n");
        } elseif ($line === "DATA\r\n") {
            $data = true;
            fwrite($client, "354 Send data\r\n");
        } elseif ($line === "QUIT\r\n") {
            fwrite($client, "221 Bye\r\n");
            break;
        }
    }
    fclose($client);
    fclose($server);
    file_put_contents($dir . '/wire', $wire);
}

function smtp_fixture_client(string $case, int $port): void
{
    $settings = [
        'host' => $case === 'wrong-host' ? 'wrong.example.test' : FIXTURE_RELAY,
        'port' => $port, 'ehlo' => 'app.example.test', 'ipv4' => true, 'auth' => false,
        'username' => '', 'password' => '', 'from' => 'reports@example.test',
        'from_name' => 'Pārskati', 'recipient' => 'accountant@example.test',
    ];
    $delivery = ['message_key' => str_repeat('a', 32), 'message_host' => 'app.example.test'];
    $payload = ['title' => 'Preču pieņemšanas-nodošanas akts', 'job' => [
        'job_number' => 'PRC-000001', 'customer_name' => 'Jānis Ābols', 'actual_completed_at' => '2025-01-01 11:15:00',
    ]];
    $submissions = 0;
    $outcome = 'accepted';
    $reason = null;
    try {
        accounting_send_smtp($settings, $delivery, $payload, "%PDF-1.4\n%%EOF",
            static function () use (&$submissions): void { $submissions++; },
            static fn (string $host): array => ['::1', '127.0.0.1']
        );
    } catch (AccountingDeliveryException $exception) {
        $outcome = $exception->outcome;
        $reason = $exception->reason;
    }

    $expected = match ($case) {
        'accepted' => ['accepted', null, 1],
        'temporary' => ['retry', 'smtp_temporary', 1],
        'rejected' => ['failed', 'smtp_rejected', 0],
        'wrong-host', 'untrusted' => ['failed', 'smtp_tls_failed', 0],
        'disconnect', 'partial' => ['ambiguous', 'smtp_no_final_reply', 1],
    };
    check([$outcome, $reason, $submissions] === $expected, "$case produced $outcome / $reason / $submissions");
}

if (($argv[1] ?? null) === 'relay') {
    smtp_fixture_relay($argv[2], $argv[3]);
    exit(0);
}
if (($argv[1] ?? null) === 'client') {
    smtp_fixture_client($argv[2], (int) $argv[3]);
    exit(0);
}

expect_rejection('smtp_ipv4_unavailable', static fn () =>
    accounting_smtp_endpoint(['host' => FIXTURE_RELAY, 'ipv4' => true], static fn (): array => ['::1'])
);
$dir = sys_get_temp_dir() . '/accounting-smtp-' . bin2hex(random_bytes(6));
check(mkdir($dir, 0700), 'Could not create fixture directory');
try {
    smtp_fixture_certificate($dir);
    $php = [PHP_BINARY];
    if (php_ini_loaded_file() !== false) {
        array_push($php, '-c', php_ini_loaded_file());
    }
    foreach (['accepted', 'temporary', 'rejected', 'disconnect', 'partial', 'wrong-host', 'untrusted'] as $case) {
        $relay = proc_open([...$php, __FILE__, 'relay', $dir, $case], [1 => ['pipe', 'w']], $pipes);
        check(is_resource($relay), 'Could not start SMTP fixture process');
        $endpoint = fgets($pipes[1]);
        check(is_string($endpoint) && preg_match('/^127\.0\.0\.1:(\d+)/', $endpoint, $matches) === 1,
            'SMTP fixture did not bind to IPv4 loopback');
        $trust = $case === 'untrusted' ? [] : ['-d', 'openssl.cafile=' . $dir . '/ca.pem'];
        $client = proc_open([...$php, ...$trust, __FILE__, 'client', $case, $matches[1]], [], $unused);
        check(is_resource($client), 'Could not start PHP SMTP client');
        $clientResult = proc_close($client);
        fclose($pipes[1]);
        $relayResult = proc_close($relay);
        check($clientResult === 0 && $relayResult === 0, "SMTP fixture failed for $case");
        $wire = file_get_contents($dir . '/wire');
        if ($case === 'accepted') {
            check(substr_count($wire, 'EHLO app.example.test') === 2, 'Expected EHLO before and after STARTTLS');
            check(substr_count($wire, 'RCPT TO:') === 1 && str_contains($wire, 'RCPT TO:<accountant@example.test>'),
                'Unexpected SMTP recipients');
            check(!str_contains($wire, 'AUTH ') && str_contains($wire, 'Message-ID: <accounting-' . str_repeat('a', 32) . '@app.example.test>'),
                'No-auth deployment or stable Message-ID failed');
            check(substr_count($wire, 'Content-Type: application/pdf') === 1 && str_contains($wire, 'PRC-000001-report-lv.pdf'),
                'Official attachment metadata is incorrect');
            $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', $wire);
            check(preg_match('/^Subject: ([^\r\n]+)/m', $unfolded, $subject) === 1
                && mb_decode_mimeheader($subject[1]) === 'Preču pieņemšanas-nodošanas akts PRC-000001',
                'Encoded Latvian subject or official document number changed');
            check(str_contains(quoted_printable_decode($wire), 'Jānis Ābols'), 'UTF-8 body copy did not survive SMTP');
        }
        if (in_array($case, ['wrong-host', 'untrusted'], true)) {
            check(!str_contains($wire, 'MAIL FROM:'), 'SMTP submitted a message despite failed certificate verification');
        }
    }
    fwrite(STDOUT, "IPv4 STARTTLS and SMTP outcome checks passed.\n");
} finally {
    foreach (['openssl.cnf', 'ca.pem', 'server.pem', 'default.pem', 'wire'] as $file) {
        if (is_file($dir . '/' . $file)) {
            unlink($dir . '/' . $file);
        }
    }
    rmdir($dir);
}
