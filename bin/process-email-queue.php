<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/app/helpers.php';
require base_path('app/database/connection.php');
require base_path('app/repositories/accounting_email.php');
require base_path('app/repositories/job_reports.php');
require base_path('app/mail/accounting_worker.php');

if ($argc === 2 && $argv[1] === '--help') {
    fwrite(STDOUT, "Usage: php bin/process-email-queue.php [--check]\n");
    exit(0);
}
$checkOnly = $argc === 2 && $argv[1] === '--check';
if ($argc !== 1 && !$checkOnly) {
    fwrite(STDERR, "Usage: php bin/process-email-queue.php [--check]\n");
    exit(1);
}

$lockName = "CONCAT('task-accounting:', MD5(DATABASE()))";
try {
    $settings = accounting_mail_settings();
    if ($settings === null) {
        if ($checkOnly) {
            fwrite(STDOUT, "Accounting email is disabled.\n");
        }
        exit(0);
    }
    if (!is_file(base_path('vendor/autoload.php'))) {
        throw new AccountingDeliveryException('composer_dependencies_missing');
    }
    foreach (['pdo_mysql', 'openssl', 'gd', 'fileinfo', 'mbstring'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new AccountingDeliveryException('php_extensions_missing');
        }
    }
    require base_path('vendor/autoload.php');
    require base_path('app/mail/accounting_smtp.php');
    $db = database_connection();
    if ($db === null) {
        throw new AccountingDeliveryException('database_unavailable');
    }

    if ($checkOnly) {
        $company = $db->prepare('SELECT id FROM companies WHERE id = ? AND is_active = 1');
        $company->execute([$settings['company_id']]);
        if ($company->fetchColumn() === false) {
            throw new AccountingDeliveryException('configuration_company_unavailable');
        }
        $db->query('SELECT id FROM accounting_email_queue LIMIT 1')->closeCursor();
        job_report_font_path();
        fwrite(STDOUT, "Accounting email configuration and local requirements are valid.\n");
        exit(0);
    }

    if ((int) $db->query("SELECT GET_LOCK($lockName, 0)")->fetchColumn() !== 1) {
        exit(0);
    }
    try {
        accounting_recover_claims($db);
        accounting_reconcile_waiting($db, $settings);
        $deadline = hrtime(true) + 45_000_000_000;
        for ($count = 0; $count < 5 && hrtime(true) < $deadline; $count++) {
            $delivery = accounting_claim($db);
            if ($delivery === null) {
                break;
            }
            accounting_process_delivery($db, $settings, $delivery, 'accounting_send_smtp');
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK($lockName)")->closeCursor();
    }
} catch (AccountingDeliveryException $exception) {
    fwrite(STDERR, "[accounting-email] " . $exception->reason . "\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "[accounting-email] Worker unavailable. Check the database, schema and report renderer.\n");
    exit(1);
}
