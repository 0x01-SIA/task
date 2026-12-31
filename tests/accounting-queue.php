<?php

declare(strict_types=1);

require __DIR__ . '/accounting-bootstrap.php';

if (!in_array(getenv('DB_HOST'), ['127.0.0.1', 'localhost'], true) || getenv('DB_NAME') !== 'task_accounting_test'
    || !getenv('DB_USERNAME') || !getenv('UPLOAD_BASE_DIR')) {
    throw new RuntimeException('Use an explicitly configured, seeded local task_accounting_test database and private test upload directory.');
}

// The suite uses a fake transport and configured synthetic addresses.
foreach ([
    'MAIL_ENABLED=true', 'MAIL_HOST=smtp.example.test', 'MAIL_PORT=587', 'MAIL_ENCRYPTION=tls',
    'MAIL_SMTP_AUTH=false', 'MAIL_FORCE_IPV4=true', 'MAIL_FROM_ADDRESS=reports@example.test',
    'MAIL_FROM_NAME=Task App', 'ACCOUNTING_EMAIL=accountant@example.test', 'ACCOUNTING_COMPANY_ID=1',
    'MAIL_EHLO_HOST=app.example.test',
] as $entry) {
    [$key, $value] = explode('=', $entry, 2);
    $_ENV[$key] = $value;
}

$db = database_connection();
if (($argv[1] ?? null) === '--claim-fixture') {
    $claim = accounting_claim($db);
    fwrite(STDOUT, ($claim['id'] ?? 'none') . "\n");
    exit(0);
}
check($db !== null && (int) $db->query('SELECT COUNT(*) FROM accounting_email_queue')->fetchColumn() === 0,
    'Run this suite against a freshly seeded disposable database.');
start_session();
$_SESSION['user_id'] = 4;
set_current_company_context(1);
$viewer = current_user();
check($viewer['role'] === 'worker' && current_company_id() === 1, 'Expected the seeded company worker');
$settings = accounting_mail_settings();

$insert = $db->prepare(
    "INSERT INTO jobs (company_id, job_number, customer_id, location_id, title, description, job_type, report_type,
        receipt_method, shipment_number, status, assigned_user_id, created_by_user_id)
     VALUES (1, ?, 1, 1, 'Pārbaude', 'Iepriekšējais apraksts', 'repair', ?, ?, ?, 'in_progress', 4, 2)"
);
$fixtureJob = static function (string $number, string $type, ?string $receipt = null) use ($db, $insert): int {
    $insert->execute([$number, $type, $receipt, $receipt === 'courier' ? 'TRACK-001' : null]);
    return (int) $db->lastInsertId();
};
$queue = static function (int $id) use ($db): array {
    $read = $db->prepare('SELECT * FROM accounting_email_queue WHERE job_id = ? ORDER BY id');
    $read->execute([$id]);
    return $read->fetchAll();
};
// Generate an actual signature image so GD validates the saved bytes.
$image = imagecreatetruecolor(24, 16);
ob_start();
imagepng($image);
$png = ob_get_clean();

$old = $fixtureJob('JOB-T100', 'standard');
$db->exec("UPDATE jobs SET status = 'completed', actual_completed_at = '2025-01-01 09:00:00' WHERE id = $old");
create_job_customer_confirmation($old, 'Vecs klients', null, $png, 4);
check($queue($old) === [], 'Signing a pre-feature job automatically enqueued it');

$cases = [
    ['JOB-T101', 'standard', null],
    ['REM-T102', 'repair_maintenance', 'customer_collection'],
    ['PRC-T103', 'goods_handover', 'courier'],
    ['GAR-000104', 'warranty', 'on_site'],
];
$jobs = [];
foreach ($cases as [$number, $type, $receipt]) {
    $jobId = $fixtureJob($number, $type, $receipt);
    $jobs[$jobId] = [$number, $type];
    check(complete_worker_job($jobId, 4, 'worker'), "$type did not complete");
    check(!complete_worker_job($jobId, 4, 'worker'), "$type completed twice");
    $rows = $queue($jobId);
    check(count($rows) === 1 && $rows[0]['recipient'] === 'accountant@example.test', 'Automatic request or recipient is incorrect');
    if ($receipt !== 'courier') {
        check($rows[0]['status'] === 'awaiting_confirmation' && $rows[0]['report_payload'] === null, 'Unsigned report was queued for SMTP');
        create_job_customer_confirmation($jobId, 'Jānis Ābols', null, $png, 4);
    }
    $rows = $queue($jobId);
    check(count($rows) === 1 && $rows[0]['status'] === 'pending' && $rows[0]['pdf'] === null, 'Finalization did not queue the report');
}

$first = array_key_first($jobs);
$original = build_job_report_payload(find_job_by_id($first), 'lv');
$official = render_job_report_pdf($original);
check(accounting_valid_pdf($official), 'Current official renderer did not produce a PDF');
persist_job_report_snapshot($first, 1, $original['snapshot'], 4);
check(count($queue($first)) === 1, 'Report snapshot from normal download changed accounting history');
$db->exec("UPDATE jobs SET description = 'Vēlāka redakcija' WHERE id = $first");

$noSmtp = static function (): never {
    throw new LogicException('SMTP fixture should not be called for this delivery');
};
$claim = accounting_claim($db);
check((int) $claim['job_id'] === $first, 'Unexpected first claim');
accounting_process_delivery($db, $settings, $claim, $noSmtp, static function (): never {
    throw new RuntimeException('Renderer temporarily unavailable');
});
check($queue($first)[0]['last_error'] === 'pdf_unavailable' && $queue($first)[0]['status'] === 'retry',
    'Missing PDF did not schedule a retry');
$db->exec("UPDATE accounting_email_queue SET next_attempt_at = CURRENT_TIMESTAMP - INTERVAL 1 SECOND WHERE job_id = $first");

$accepted = [];
$send = static function (array $mailSettings, array $delivery, array $payload, string $pdf, Closure $submit)
    use (&$accepted, $jobs, $first, $official): void {
    $id = (int) $delivery['job_id'];
    [$number, $type] = $jobs[$id];
    check($mailSettings['recipient'] === 'accountant@example.test', 'Unexpected recipient');
    check($payload['title'] === ($type === 'standard' ? job_report_labels('lv')['report_title'] : job_report_type_options('lv')[$type]),
        'Subject title is not the existing Latvian title');
    check($payload['job']['job_number'] === $number && job_report_download_name($payload['job'], 'lv') === "$number-report-lv.pdf",
        'Filename or document number changed');
    check(accounting_valid_pdf($pdf), 'Missing PDF');
    check($id !== $first || $pdf === $official, 'Deferred rendering changed the frozen official report');
    $submit();
    $accepted[] = $id;
};
for ($i = 0; $i < 4; $i++) {
    accounting_process_delivery($db, $settings, accounting_claim($db), $send);
}
check(count(array_unique($accepted)) === 4 && accounting_claim($db) === null, 'Automatic deliveries were missed or duplicated');
check($queue($first)[0]['status'] === 'accepted' && $queue($first)[0]['accepted_at'] !== null, 'Acceptance time missing');

$job = find_job_by_id($first);
$admin = ['id' => 2, 'role' => 'admin', 'global_role' => 'worker', 'active_company_id' => 1];
$super = ['id' => 1, 'role' => 'super_admin', 'active_company_id' => 1];
check(accounting_can_manage($super, $job) && !accounting_can_manage(array_replace($super, ['active_company_id' => null]), $job),
    'Super admin scope incorrect');
check(!accounting_can_manage($admin, ['company_id' => 2]), 'Admin gained access to another tenant');
expect_rejection('document_changed', static fn () => accounting_manual_delivery($db, $viewer, $job, 0, true));
$latest = (int) $queue($first)[0]['id'];
expect_rejection('resend_confirmation_required', static fn () => accounting_manual_delivery($db, $admin, $job, $latest, false));
accounting_manual_delivery($db, $admin, $job, $latest, true);
expect_rejection('request_conflict', static fn () => accounting_manual_delivery($db, $admin, $job, $latest, true));
check($queue($first)[1]['origin'] === 'manual' && (int) $queue($first)[1]['requested_by_user_id'] === 2, 'Requester not audited');
check($queue($first)[1]['report_payload'] === $queue($first)[0]['report_payload'],
    'Resending the same revision captured ordinary edits made after finalization');

$php = [PHP_BINARY];
if (php_ini_loaded_file() !== false) {
    array_push($php, '-c', php_ini_loaded_file());
}
$claimers = [];
for ($i = 0; $i < 2; $i++) {
    $process = proc_open([...$php, __FILE__, '--claim-fixture'], [1 => ['pipe', 'w']], $pipes);
    check(is_resource($process), 'Could not start concurrent test worker');
    $claimers[] = [$process, $pipes[1]];
}
$claims = [];
foreach ($claimers as [$process, $pipe]) {
    $claims[] = trim(stream_get_contents($pipe));
    fclose($pipe);
    check(proc_close($process) === 0, 'Concurrent test worker failed');
}
$manualClaim = $queue($first)[1];
$expectedClaims = [(string) $manualClaim['id'], 'none'];
sort($claims);
sort($expectedClaims);
check($claims === $expectedClaims, 'Concurrent workers did not claim the delivery exactly once');
accounting_process_delivery($db, array_replace($settings, ['recipient' => 'other@example.test']), $manualClaim, $noSmtp);
check($queue($first)[1]['last_error'] === 'configuration_changed', 'Changed recipient did not stop SMTP');

$latest = (int) $queue($first)[1]['id'];
accounting_manual_delivery($db, $admin, $job, $latest, true);
$claim = accounting_claim($db);
accounting_process_delivery($db, array_replace($settings, ['company_id' => 2]), $claim, $noSmtp);
check($queue($first)[2]['last_error'] === 'configuration_changed', 'Changed company did not stop SMTP');

$latest = (int) $queue($first)[2]['id'];
accounting_manual_delivery($db, $admin, $job, $latest, true);
$claim = accounting_claim($db);
$invalidRef = json_decode($claim['report_payload'], true, 512, JSON_THROW_ON_ERROR);
$invalidRef['job']['company_id'] = 2;
$claim['report_payload'] = json_encode($invalidRef, JSON_THROW_ON_ERROR);
accounting_process_delivery($db, $settings, $claim, $noSmtp);
check($queue($first)[3]['last_error'] === 'document_invalid', 'Tampered report ownership was accepted');

$latest = (int) $queue($first)[3]['id'];
accounting_manual_delivery($db, $admin, $job, $latest, true);
$claim = accounting_claim($db);
accounting_process_delivery($db, $settings, $claim, static function (): never {
    throw new AccountingDeliveryException('smtp_temporary', 'retry');
});
$row = $queue($first)[4];
check($row['status'] === 'retry' && strtotime($row['next_attempt_at']) - strtotime($row['last_attempt_at']) === 60,
    'Transient SMTP error did not schedule bounded backoff');

$db->exec("UPDATE accounting_email_queue SET next_attempt_at = CURRENT_TIMESTAMP WHERE id = " . (int) $row['id']);
$claim = accounting_claim($db);
$db->exec("UPDATE accounting_email_queue SET claim_expires_at = CURRENT_TIMESTAMP - INTERVAL 1 SECOND WHERE id = " . (int) $claim['id']);
accounting_recover_claims($db);
check($queue($first)[4]['last_error'] === 'claim_expired', 'Abandoned pre-DATA claim was not recovered');
$claim = accounting_claim($db);
accounting_begin_submission($db, $claim, $settings);
$db->exec("UPDATE accounting_email_queue SET claim_expires_at = CURRENT_TIMESTAMP - INTERVAL 1 SECOND WHERE id = " . (int) $claim['id']);
accounting_recover_claims($db);
check($queue($first)[4]['status'] === 'ambiguous' && accounting_claim($db) === null, 'Abandoned DATA delivery retried automatically');
check($queue($first)[0]['status'] === 'accepted', 'Manual history changed the automatic result');

$latest = (int) $queue($first)[4]['id'];
accounting_manual_delivery($db, $admin, $job, $latest, true);
$row = $queue($first)[5];
$db->exec('UPDATE accounting_email_queue SET attempts = 5 WHERE id = ' . (int) $row['id']);
accounting_process_delivery($db, $settings, accounting_claim($db), static function (): never {
    throw new AccountingDeliveryException('smtp_temporary', 'retry');
});
check($queue($first)[5]['status'] === 'failed' && accounting_claim($db) === null, 'Exhausted retry budget was ignored');

fwrite(STDOUT, "Accounting queue integration checks passed.\n");
