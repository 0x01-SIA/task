<?php

declare(strict_types=1);

return [
    'common' => [
        'not_available' => 'Not available',
        'not_scheduled' => 'Not scheduled',
    ],
    'errors' => [
        'generic' => 'Something went wrong. Please try again later.',
    ],
    'jobs' => [
        'report' => [
            'type' => 'Report type',
            'standard' => 'Standard installation',
            'repair_maintenance' => 'Equipment repair/maintenance report',
            'goods_handover' => 'Goods handover and acceptance report',
            'warranty' => 'Warranty report',
            'receipt_method' => 'Receipt method',
            'select_receipt_method' => 'Select a receipt method',
            'customer_delivery' => 'Customer delivery',
            'courier' => 'Courier',
            'customer_collection' => 'Collection at customer address',
            'on_site' => 'On-site work',
            'shipment_number' => 'Shipment number',
            'invalid_type' => 'Select a valid report type.',
            'number_type_locked' => 'The warranty report type is locked once a job number has been assigned.',
            'invalid_receipt_method' => 'Select a valid receipt method.',
            'invalid_shipment_number' => 'Enter a shipment number of up to 255 characters on one line.',
            'required_shipment_number' => 'Enter a shipment number before completing this job.',
            'confirmation_skipped' => 'Courier repair jobs do not require customer confirmation.',
            'goods_handover_confirmation_skipped' => 'Courier goods handover jobs do not require customer confirmation.',
            'warranty_confirmation_skipped' => 'Courier warranty jobs do not require customer confirmation.',
            'edit_conflict' => 'The job was completed while you were editing. Enter a shipment number and save again.',
        ],
        'status' => [
            'draft' => 'Draft',
            'planned' => 'Planned',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ],
    ],
    'tasks' => [
        'due_state' => [
            'overdue' => 'Overdue',
            'due_today' => 'Due Today',
            'upcoming' => 'Upcoming',
            'no_due_date' => 'No Due Date',
        ],
    ],
    'phrases' => [],
];
