<?php

declare(strict_types=1);

$accountingStatus = ['latest' => null, 'active_delivery' => false, 'requires_confirmation' => false];
$accountingProblem = null;
try {
    $accountingStatus = accounting_delivery_status(job_reports_connection(), (int) $job['company_id'], (int) $job['id']);
    if (accounting_mail_settings() === null) {
        $accountingProblem = 'disabled';
    }
} catch (AccountingDeliveryException $exception) {
    $accountingProblem = $exception->reason;
} catch (Throwable) {
    $accountingProblem = 'worker_error';
}

$latestDelivery = $accountingStatus['latest'];
$needsConfirmation = (bool) $accountingStatus['requires_confirmation'];
$canQueueAccounting = $accountingProblem === null && !$accountingStatus['active_delivery']
    && accounting_supported_report($job) && (job_is_courier_receipt($job) || $customerConfirmation !== null);
?>
<section class="card shadow-sm border-0">
    <div class="card-body p-4">
        <h2 class="h5"><?= h(__('accounting_email.title')) ?></h2>
        <p class="mb-2"><?= h(__('accounting_email.status.' . ($latestDelivery['status'] ?? 'none'))) ?></p>
        <?php if ($accountingStatus['last_attempt_at'] ?? null): ?>
            <p class="text-body-secondary mb-2">
                <?= h(__('accounting_email.last_attempt', ['time' => format_datetime($accountingStatus['last_attempt_at'])])) ?>
            </p>
        <?php endif; ?>
        <?php if ($accountingStatus['accepted_at'] ?? null): ?>
            <p class="text-body-secondary mb-2">
                <?= h(__('accounting_email.accepted_at', ['time' => format_datetime($accountingStatus['accepted_at'])])) ?>
            </p>
        <?php endif; ?>
        <?php if ($latestDelivery['last_error'] ?? null): ?>
            <p class="text-body-secondary mb-2"><?= h(__('accounting_email.error.' . $latestDelivery['last_error'])) ?></p>
        <?php endif; ?>
        <?php if ($accountingProblem !== null): ?>
            <p class="text-body-secondary mb-0"><?= h(__('accounting_email.error.' . $accountingProblem)) ?></p>
        <?php endif; ?>
        <?php if ($canQueueAccounting): ?>
            <form method="post" action="<?= h(app_url('/jobs/' . $job['id'] . '/accounting-email')) ?>" class="mt-3">
                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="latest_delivery" value="<?= h((string) ($latestDelivery['id'] ?? 0)) ?>">
                <?php if ($needsConfirmation): ?>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="confirm_resend" value="1" id="confirm-accounting-resend" required>
                        <label class="form-check-label" for="confirm-accounting-resend">
                            <?= h(__('accounting_email.confirm_resend')) ?>
                        </label>
                    </div>
                <?php endif; ?>
                <button class="btn btn-outline-primary" type="submit">
                    <?= h(__('accounting_email.' . ($latestDelivery === null ? 'send' : 'resend'))) ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</section>
