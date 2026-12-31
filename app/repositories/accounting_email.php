<?php

declare(strict_types=1);

const ACCOUNTING_REPORT_TYPES = ['standard', 'repair_maintenance', 'goods_handover', 'warranty'];
const ACCOUNTING_PDF_MAX_BYTES = 16 * 1024 * 1024;

final class AccountingDeliveryException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $outcome = 'failed')
    {
        parent::__construct($reason);
    }
}

function accounting_mail_hostname(mixed $value): bool
{
    return is_string($value) && str_contains($value, '.')
        && !filter_var($value, FILTER_VALIDATE_IP)
        && filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
}

function accounting_mail_settings(): ?array
{
    $settings = config('accounting_mail');
    if ($settings['enabled'] === false) {
        return null;
    }

    $companyId = filter_var($settings['company_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $port = filter_var($settings['port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($settings['enabled'] !== true || $companyId === false || $settings['company_id'] === true
        || $port === false || $settings['port'] === true || !accounting_mail_hostname($settings['host'])
        || !accounting_mail_hostname($settings['ehlo']) || $settings['encryption'] !== 'tls'
        || !is_bool($settings['auth']) || !is_bool($settings['ipv4'])
        || !filter_var($settings['from'], FILTER_VALIDATE_EMAIL)
        || !filter_var($settings['recipient'], FILTER_VALIDATE_EMAIL)
        || strlen((string) $settings['recipient']) > 254
        || !is_string($settings['from_name']) || trim($settings['from_name']) === ''
        || preg_match('/[\x00-\x1f\x7f]/', $settings['from_name'])
        || ($settings['auth'] && (!is_string($settings['username']) || $settings['username'] === ''
            || !is_string($settings['password']) || $settings['password'] === ''))
    ) {
        throw new AccountingDeliveryException('configuration_invalid');
    }

    $settings['company_id'] = $companyId;
    $settings['port'] = $port;
    return $settings;
}

function accounting_automatic_settings(): ?array
{
    try {
        $settings = accounting_mail_settings();
        if ($settings === null || $settings['company_id'] !== current_company_id()) {
            return null;
        }
        $company = find_company_by_id($settings['company_id']);
        return (bool) ($company['is_active'] ?? false) ? $settings : null;
    } catch (AccountingDeliveryException $exception) {
        error_log('[accounting-email] ' . $exception->reason);
        return null;
    }
}

function accounting_can_manage(array $viewer, array $job): bool
{
    $companyId = filter_var(config('accounting_mail.company_id'), FILTER_VALIDATE_INT);
    return $companyId > 0 && config('accounting_mail.company_id') !== true
        && user_can_view_current_company_page($viewer)
        && $viewer['active_company_id'] === $companyId
        && (int) $job['company_id'] === $companyId;
}

function accounting_supported_report(array $job): bool
{
    return job_can_generate_report($job) && !empty($job['actual_completed_at'])
        && in_array($job['report_type'], ACCOUNTING_REPORT_TYPES, true)
        && validate_job_report_fields($job, true) === [];
}

function accounting_lock_job(PDO $db, int $jobId, int $companyId): bool
{
    $lock = $db->prepare('SELECT id FROM jobs WHERE id = ? AND company_id = ? FOR UPDATE');
    $lock->execute([$jobId, $companyId]);
    return $lock->fetchColumn() !== false;
}

function accounting_capture_signature(string $path): string
{
    $bytes = $path === '' ? false : @file_get_contents($path, false, null, 0, 1024 * 1024 + 1);
    $info = is_string($bytes) && $bytes !== '' ? @getimagesizefromstring($bytes) : false;
    if ($info === false || $info[2] !== IMAGETYPE_PNG || strlen($bytes) > 1024 * 1024) {
        throw new AccountingDeliveryException('signature_unavailable');
    }

    return base64_encode($bytes);
}

function accounting_capture_report(array $job): array
{
    $payload = build_job_report_payload($job, 'lv');
    unset($payload['snapshot'], $payload['task']);
    $payload['job'] = array_intersect_key($job, array_flip([
        'id', 'company_id', 'job_number', 'customer_name', 'report_type', 'receipt_method', 'actual_completed_at',
    ]));

    if (job_is_courier_receipt($job)) {
        $payload['confirmation'] = null;
    } else {
        $confirmation = $payload['confirmation'];
        if ($confirmation === null || (int) $confirmation['company_id'] !== (int) $job['company_id']
            || (int) $confirmation['job_id'] !== (int) $job['id']
        ) {
            throw new AccountingDeliveryException('confirmation_required');
        }
        $payload['confirmation'] = array_intersect_key($confirmation, array_flip([
            'id', 'company_id', 'job_id', 'customer_name', 'confirmed_at',
        ]));
        $payload['confirmation']['signature_png'] = accounting_capture_signature((string) $confirmation['signature_path']);

        $worker = $payload['worker'];
        if ($worker['signature_path'] !== '') {
            $payload['worker']['signature_png'] = accounting_capture_signature(job_report_worker_signature_path($worker));
        }
    }

    unset($payload['worker']['signature_path'], $payload['worker']['email']);
    return $payload;
}

function accounting_insert_delivery(PDO $db, array $job, array $settings, ?int $requester, ?array $payload, ?string $error = null): void
{
    $statement = $db->prepare(
        'INSERT INTO accounting_email_queue
            (company_id, job_id, document_type, completed_at, confirmation_id, recipient, report_payload,
             origin, requested_by_user_id, message_key, message_host, status, last_error)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        . ($requester === null ? ' ON DUPLICATE KEY UPDATE id = id' : '')
    );
    $statement->execute([
        $job['company_id'], $job['id'], $job['report_type'], $job['actual_completed_at'],
        $payload['confirmation']['id'] ?? null, $settings['recipient'],
        $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        $requester === null ? 'automatic' : 'manual', $requester, bin2hex(random_bytes(16)), $settings['ehlo'],
        $error !== null ? 'failed' : ($payload === null ? 'awaiting_confirmation' : 'pending'), $error,
    ]);
}

// Called in the same transaction that changes the job to completed.
function accounting_record_completion(PDO $db, int $jobId, array $settings): void
{
    $job = find_job_by_id($jobId);
    if ($job === null || (int) $job['company_id'] !== $settings['company_id'] || !accounting_supported_report($job)) {
        return;
    }

    $payload = null;
    $error = null;
    if (job_is_courier_receipt($job)) {
        try {
            $payload = accounting_capture_report($job);
        } catch (AccountingDeliveryException $exception) {
            $error = $exception->reason;
        }
    }

    accounting_insert_delivery($db, $job, $settings, null, $payload, $error);
}

// Called in the signature transaction, after locking the job and saving the signature.
function accounting_record_confirmation(PDO $db, int $jobId, array $settings): void
{
    $find = $db->prepare(
        "SELECT id, recipient, document_type, completed_at FROM accounting_email_queue
         WHERE company_id = ? AND automatic_job_id = ? AND status = 'awaiting_confirmation' FOR UPDATE"
    );
    $find->execute([$settings['company_id'], $jobId]);
    $delivery = $find->fetch();
    if ($delivery === false) {
        return;
    }

    $job = find_job_by_id($jobId);
    $payload = null;
    $error = null;
    if ($delivery['recipient'] !== $settings['recipient']) {
        $error = 'configuration_changed';
    } elseif ($job === null || (int) $job['company_id'] !== $settings['company_id'] || !accounting_supported_report($job)
        || job_is_courier_receipt($job) || $job['report_type'] !== $delivery['document_type']
        || $job['actual_completed_at'] !== $delivery['completed_at']
    ) {
        $error = 'document_changed';
    } else {
        try {
            $payload = accounting_capture_report($job);
        } catch (AccountingDeliveryException $exception) {
            $error = $exception->reason;
        }
    }
    $update = $db->prepare(
        'UPDATE accounting_email_queue SET status = ?, last_error = ?, confirmation_id = ?, report_payload = ?, next_attempt_at = CURRENT_TIMESTAMP
         WHERE id = ?'
    );
    $update->execute([
        $error === null ? 'pending' : 'failed', $error, $payload['confirmation']['id'] ?? null,
        $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        $delivery['id'],
    ]);
}

function accounting_delivery_status(PDO $db, int $companyId, int $jobId): array
{
    $latest = $db->prepare(
        'SELECT id, status, origin, attempts, last_attempt_at, accepted_at, last_error
         FROM accounting_email_queue WHERE job_id = ? AND company_id = ? ORDER BY id DESC LIMIT 1'
    );
    $latest->execute([$jobId, $companyId]);
    $flags = $db->prepare(
        "SELECT COALESCE(MAX(status IN ('pending', 'retry', 'processing')), 0) AS active_delivery,
                COALESCE(MAX(status IN ('accepted', 'ambiguous')), 0) AS requires_confirmation,
                MAX(last_attempt_at) AS last_attempt_at, MAX(accepted_at) AS accepted_at
         FROM accounting_email_queue WHERE job_id = ? AND company_id = ?"
    );
    $flags->execute([$jobId, $companyId]);
    return ['latest' => $latest->fetch() ?: null] + $flags->fetch();
}

function accounting_manual_delivery(PDO $db, array $viewer, array $job, int $expectedLatest, bool $confirmed): void
{
    if (!accounting_can_manage($viewer, $job)) {
        throw new AccountingDeliveryException('document_changed');
    }
    $settings = accounting_mail_settings();
    if ($settings === null) {
        throw new AccountingDeliveryException('disabled');
    }

    $db->beginTransaction();
    try {
        $jobId = (int) $job['id'];
        $companyId = $settings['company_id'];
        if (!accounting_lock_job($db, $jobId, $companyId)) {
            throw new AccountingDeliveryException('document_changed');
        }
        $currentJob = find_job_by_id($jobId, $viewer);
        $company = find_company_by_id($companyId);
        if ($currentJob === null || !accounting_supported_report($currentJob) || !(bool) ($company['is_active'] ?? false)) {
            throw new AccountingDeliveryException('document_changed');
        }
        $status = accounting_delivery_status($db, $companyId, $jobId);
        if ((int) ($status['latest']['id'] ?? 0) !== $expectedLatest || (bool) $status['active_delivery']) {
            throw new AccountingDeliveryException('request_conflict');
        }
        if ((bool) $status['requires_confirmation'] && !$confirmed) {
            throw new AccountingDeliveryException('resend_confirmation_required');
        }

        $confirmation = job_is_courier_receipt($currentJob) ? null : find_job_customer_confirmation($jobId);
        if ($confirmation === null && !job_is_courier_receipt($currentJob)) {
            throw new AccountingDeliveryException('confirmation_required');
        }
        $prior = $db->prepare(
            'SELECT report_payload FROM accounting_email_queue WHERE job_id = ? AND company_id = ?
             AND document_type = ? AND completed_at = ? AND confirmation_id <=> ?
             AND report_payload IS NOT NULL AND COALESCE(last_error, \'\') <> \'document_invalid\'
             ORDER BY id DESC LIMIT 1'
        );
        $prior->execute([
            $jobId, $companyId, $currentJob['report_type'], $currentJob['actual_completed_at'], $confirmation['id'] ?? null,
        ]);
        $payload = json_decode((string) $prior->fetchColumn(), true) ?? accounting_capture_report($currentJob);
        accounting_insert_delivery($db, $currentJob, $settings, (int) $viewer['id'], $payload);
        $db->commit();
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
}
