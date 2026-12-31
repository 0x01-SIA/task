<?php if (job_uses_receipt_workflow($job)): ?>
    <div>
        <p class="info-label"><?= h(__('jobs.report.type')) ?></p>
        <p class="mb-0"><?= h(job_report_type_options()[$job['report_type']]) ?></p>
    </div>
    <div>
        <p class="info-label"><?= h(__('jobs.report.receipt_method')) ?></p>
        <p class="mb-0"><?= h(job_receipt_method_options(null, job_is_warranty($job))[$job['receipt_method'] ?? ''] ?? __('common.not_available')) ?></p>
    </div>
    <?php if (job_is_courier_receipt($job)): ?>
        <div>
            <p class="info-label"><?= h(__('jobs.report.shipment_number')) ?></p>
            <p class="mb-0"><?= h($job['shipment_number'] ?? __('common.not_available')) ?></p>
        </div>
    <?php endif; ?>
<?php endif; ?>
