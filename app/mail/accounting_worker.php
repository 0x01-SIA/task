<?php

declare(strict_types=1);

const ACCOUNTING_RETRY_MINUTES = [1, 5, 15, 60, 240];
const ACCOUNTING_MAX_ATTEMPTS = 6;

function accounting_reconcile_waiting(PDO $db, array $settings): void
{
    $changed = $db->prepare(
        "UPDATE accounting_email_queue SET status = 'failed', last_error = 'configuration_changed'
         WHERE status = 'awaiting_confirmation' AND (company_id <> ? OR recipient <> ?)"
    );
    $changed->execute([$settings['company_id'], $settings['recipient']]);
    $finalized = $db->query(
        "SELECT q.id FROM accounting_email_queue q
         INNER JOIN job_customer_confirmations c ON c.job_id = q.job_id AND c.company_id = q.company_id
         WHERE q.status = 'awaiting_confirmation' ORDER BY q.id LIMIT 50"
    )->fetchAll(PDO::FETCH_COLUMN);
    $mark = $db->prepare(
        "UPDATE accounting_email_queue SET status = 'failed', last_error = 'finalization_not_recorded'
         WHERE id = ? AND status = 'awaiting_confirmation'"
    );
    foreach ($finalized as $id) {
        $mark->execute([$id]);
    }
}

function accounting_recover_claims(PDO $db): void
{
    $db->exec(
        "UPDATE accounting_email_queue
         SET attempt_history = JSON_ARRAY_APPEND(COALESCE(attempt_history, '[]'), '$',
                 JSON_OBJECT('attempt', attempts, 'at', CURRENT_TIMESTAMP, 'error',
                     IF(submitting = 1, 'submission_interrupted', 'claim_expired'))),
             status = CASE WHEN submitting = 1 THEN 'ambiguous'
                           WHEN attempts >= " . ACCOUNTING_MAX_ATTEMPTS . " THEN 'failed' ELSE 'retry' END,
             last_error = IF(submitting = 1, 'submission_interrupted', 'claim_expired'),
             next_attempt_at = CURRENT_TIMESTAMP, claim_token = NULL, claim_expires_at = NULL, submitting = 0
         WHERE status = 'processing' AND claim_expires_at <= CURRENT_TIMESTAMP"
    );
}

function accounting_claim(PDO $db): ?array
{
    $token = bin2hex(random_bytes(16));
    $claim = $db->prepare(
        "UPDATE accounting_email_queue
         SET status = 'processing', attempts = attempts + 1, submitting = 0, last_attempt_at = CURRENT_TIMESTAMP,
             claim_token = ?, claim_expires_at = CURRENT_TIMESTAMP + INTERVAL 5 MINUTE
         WHERE status IN ('pending', 'retry') AND next_attempt_at <= CURRENT_TIMESTAMP
         ORDER BY next_attempt_at, id LIMIT 1"
    );
    $claim->execute([$token]);
    if ($claim->rowCount() === 0) {
        return null;
    }

    $find = $db->prepare("SELECT * FROM accounting_email_queue WHERE status = 'processing' AND claim_token = ?");
    $find->execute([$token]);
    return $find->fetch() ?: null;
}

function accounting_validate_live_document(PDO $db, array $delivery, array $settings): array
{
    if ((int) $delivery['company_id'] !== $settings['company_id'] || $delivery['recipient'] !== $settings['recipient']) {
        throw new AccountingDeliveryException('configuration_changed');
    }

    $find = $db->prepare(
        'SELECT j.id, j.company_id, j.job_number, j.status, j.report_type, j.receipt_method, j.shipment_number,
                j.actual_completed_at, c.id AS confirmation_id
         FROM jobs j
         INNER JOIN companies co ON co.id = j.company_id AND co.is_active = 1
         LEFT JOIN job_customer_confirmations c ON c.job_id = j.id AND c.company_id = j.company_id
         WHERE j.id = ? AND j.company_id = ?'
    );
    $find->execute([$delivery['job_id'], $delivery['company_id']]);
    $job = $find->fetch();
    if ($job === false || !accounting_supported_report($job) || $job['report_type'] !== $delivery['document_type']
        || $job['actual_completed_at'] !== $delivery['completed_at']
        || (!job_is_courier_receipt($job) && ($job['confirmation_id'] === null
            || (int) $job['confirmation_id'] !== (int) $delivery['confirmation_id']))
        || (job_is_courier_receipt($job) && $delivery['confirmation_id'] !== null)
    ) {
        throw new AccountingDeliveryException('document_changed');
    }
    return $job;
}

function accounting_delivery_payload(array $delivery, array $liveJob): array
{
    $payload = json_decode((string) $delivery['report_payload'], true);
    $job = $payload['job'] ?? [];
    if (($payload['language'] ?? '') !== 'lv' || empty($payload['title'])
        || (int) ($job['id'] ?? 0) !== (int) $delivery['job_id']
        || (int) ($job['company_id'] ?? 0) !== (int) $delivery['company_id']
        || ($job['report_type'] ?? null) !== $delivery['document_type']
        || ($job['job_number'] ?? null) !== $liveJob['job_number']
        || ($job['actual_completed_at'] ?? null) !== $delivery['completed_at']
        || job_is_courier_receipt($job) !== job_is_courier_receipt($liveJob)
        || (int) ($payload['company']['id'] ?? 0) !== (int) $delivery['company_id']
        || (int) ($payload['confirmation']['id'] ?? 0) !== (int) $delivery['confirmation_id']
        || (!job_is_courier_receipt($job) && (
            (int) ($payload['confirmation']['job_id'] ?? 0) !== (int) $delivery['job_id']
            || (int) ($payload['confirmation']['company_id'] ?? 0) !== (int) $delivery['company_id']
            || empty($payload['confirmation']['signature_png'])
        ))
    ) {
        throw new AccountingDeliveryException('document_invalid');
    }
    return $payload;
}

function accounting_valid_pdf(string $pdf): bool
{
    return strlen($pdf) >= 100 && strlen($pdf) <= ACCOUNTING_PDF_MAX_BYTES
        && str_starts_with($pdf, '%PDF-')
        && str_ends_with(rtrim(substr($pdf, -64)), '%%EOF')
        && (new finfo(FILEINFO_MIME_TYPE))->buffer($pdf) === 'application/pdf';
}

function accounting_get_pdf(PDO $db, array $delivery, array $payload, callable $render): string
{
    if ($delivery['pdf'] !== null) {
        $pdf = $delivery['pdf'];
        if (!accounting_valid_pdf($pdf) || !hash_equals((string) $delivery['pdf_sha256'], hash('sha256', $pdf))) {
            throw new AccountingDeliveryException('pdf_invalid');
        }
        return $pdf;
    }

    try {
        $pdf = $render($payload);
    } catch (Throwable) {
        throw new AccountingDeliveryException('pdf_unavailable', 'retry');
    }
    if (!accounting_valid_pdf($pdf)) {
        throw new AccountingDeliveryException('pdf_invalid');
    }

    $store = $db->prepare(
        "UPDATE accounting_email_queue SET pdf = ?, pdf_sha256 = ?
         WHERE id = ? AND status = 'processing' AND claim_token = ? AND claim_expires_at > CURRENT_TIMESTAMP AND pdf IS NULL"
    );
    $store->execute([$pdf, hash('sha256', $pdf), $delivery['id'], $delivery['claim_token']]);
    if ($store->rowCount() !== 1) {
        throw new AccountingDeliveryException('claim_expired', 'retry');
    }
    return $pdf;
}

function accounting_begin_submission(PDO $db, array $delivery, array $settings): void
{
    $db->beginTransaction();
    try {
        if (!accounting_lock_job($db, (int) $delivery['job_id'], $settings['company_id'])) {
            throw new AccountingDeliveryException('document_changed');
        }
        $liveJob = accounting_validate_live_document($db, $delivery, $settings);
        accounting_delivery_payload($delivery, $liveJob);
        $mark = $db->prepare(
            "UPDATE accounting_email_queue SET submitting = 1
             WHERE id = ? AND status = 'processing' AND claim_token = ? AND claim_expires_at > CURRENT_TIMESTAMP"
        );
        $mark->execute([$delivery['id'], $delivery['claim_token']]);
        if ($mark->rowCount() !== 1) {
            throw new AccountingDeliveryException('claim_expired', 'retry');
        }
        $db->commit();
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
}

function accounting_finish_attempt(PDO $db, array $delivery, string $status, ?string $reason): void
{
    $attempt = (int) $delivery['attempts'];
    if ($status === 'retry' && $attempt >= ACCOUNTING_MAX_ATTEMPTS) {
        $status = 'failed';
    }

    $delay = $status === 'retry' ? ACCOUNTING_RETRY_MINUTES[$attempt - 1] : 0;
    $finish = $db->prepare(
        "UPDATE accounting_email_queue
         SET status = ?, last_error = ?, accepted_at = IF(? = 'accepted', CURRENT_TIMESTAMP, NULL),
             next_attempt_at = CURRENT_TIMESTAMP + INTERVAL $delay MINUTE,
             attempt_history = JSON_ARRAY_APPEND(COALESCE(attempt_history, '[]'), '$',
                 JSON_OBJECT('attempt', attempts, 'at', CURRENT_TIMESTAMP, 'status', ?, 'error', ?)),
             claim_token = NULL, claim_expires_at = NULL, submitting = 0
         WHERE id = ? AND status = 'processing' AND claim_token = ?"
    );
    $finish->execute([$status, $reason, $status, $status, $reason, $delivery['id'], $delivery['claim_token']]);
    if ($finish->rowCount() !== 1) {
        throw new RuntimeException('Unable to persist the accounting delivery outcome.');
    }
}

function accounting_process_delivery(
    PDO $db,
    array $settings,
    array $delivery,
    callable $send,
    ?callable $render = null
): void
{
    $status = 'accepted';
    $reason = null;
    $submitting = false;
    try {
        $liveJob = accounting_validate_live_document($db, $delivery, $settings);
        $payload = accounting_delivery_payload($delivery, $liveJob);
        $pdf = accounting_get_pdf($db, $delivery, $payload, $render ?? 'render_job_report_pdf');
        $send($settings, $delivery, $payload, $pdf, static function () use ($db, $delivery, $settings, &$submitting): void {
            accounting_begin_submission($db, $delivery, $settings);
            $submitting = true;
        });
        if (!$submitting) {
            throw new LogicException('SMTP transport did not record submission.');
        }
    } catch (AccountingDeliveryException $exception) {
        $status = $exception->outcome;
        $reason = $exception->reason;
    } catch (Throwable) {
        $status = $submitting ? 'ambiguous' : 'retry';
        $reason = $submitting ? 'submission_interrupted' : 'worker_error';
    }
    accounting_finish_attempt($db, $delivery, $status, $reason);
}
