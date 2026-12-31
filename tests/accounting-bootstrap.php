<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/helpers.php';
require base_path('app/database/connection.php');
foreach (['companies', 'customers', 'job_assets', 'job_customer_confirmations', 'jobs', 'job_reports', 'locations',
          'materials', 'material_stock', 'tasks', 'users', 'accounting_email'] as $repository) {
    require base_path("app/repositories/$repository.php");
}
require base_path('app/mail/accounting_worker.php');

function check(bool $result, string $message): void
{
    if (!$result) {
        throw new RuntimeException($message);
    }
}

function expect_rejection(string $reason, callable $action): void
{
    try {
        $action();
    } catch (AccountingDeliveryException $exception) {
        check($exception->reason === $reason, "Expected $reason, got " . $exception->reason);
        return;
    }
    throw new RuntimeException("Expected $reason");
}
