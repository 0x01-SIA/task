<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/helpers.php';
require base_path('app/database/connection.php');
require base_path('app/repositories/companies.php');
require base_path('app/repositories/customers.php');
require base_path('app/repositories/dashboard.php');
require base_path('app/repositories/job_assets.php');
require base_path('app/repositories/job_customer_confirmations.php');
require base_path('app/repositories/jobs.php');
require base_path('app/repositories/job_reports.php');
require base_path('app/repositories/accounting_email.php');
require base_path('app/repositories/locations.php');
require base_path('app/repositories/materials.php');
require base_path('app/repositories/material_stock.php');
require base_path('app/repositories/tasks.php');
require base_path('app/repositories/users.php');

function not_found(string $resourceName): never
{
    abort(404, translate_literal('Page not found'), translate_literal($resourceName . ' could not be found.'));
}

function log_route_exception(string $context, Throwable $exception, array $details = []): void
{
    $pairs = [];

    foreach ($details as $key => $value) {
        $pairs[] = $key . '=' . ($value === null ? 'null' : (string) $value);
    }

    error_log(sprintf(
        '[%s] %s%s',
        $context,
        implode(', ', $pairs),
        $pairs === [] ? $exception->getMessage() : ': ' . $exception->getMessage()
    ));
}

function location_form_values(array $source, ?int $defaultCustomerId = null): array
{
    $customerId = positive_int_or_null($source['customer_id'] ?? null);
    $isActive = $source['is_active'] ?? '1';

    return [
        'customer_id' => $customerId ?? $defaultCustomerId,
        'name' => trim((string) ($source['name'] ?? '')),
        'address' => trim((string) ($source['address'] ?? '')),
        'contact_name' => trim((string) ($source['contact_name'] ?? '')),
        'contact_phone' => trim((string) ($source['contact_phone'] ?? '')),
        'access_notes' => trim((string) ($source['access_notes'] ?? '')),
        'is_active' => $isActive === '0' ? '0' : '1',
    ];
}

function validate_location_form(array $values, ?int $activeCompanyId): array
{
    $errors = [];

    if ($activeCompanyId === null) {
        $errors['form'] = 'Select an active company before creating or updating a location.';

        return $errors;
    }

    if (($values['customer_id'] ?? null) === null) {
        $errors['customer_id'] = 'Select a valid customer.';
    } elseif (find_customer_by_id_in_company((int) $values['customer_id'], $activeCompanyId) === null) {
        $errors['customer_id'] = 'The selected customer was not found.';
    }

    if (($values['name'] ?? '') === '') {
        $errors['name'] = 'Location name is required.';
    }

    if (($values['address'] ?? '') === '') {
        $errors['address'] = 'Address is required.';
    }

    return $errors;
}

function save_location_payload(array $values, int $companyId): array
{
    return [
        'company_id' => $companyId,
        'customer_id' => (int) $values['customer_id'],
        'name' => $values['name'],
        'address_line' => $values['address'],
        'contact_name' => $values['contact_name'] !== '' ? $values['contact_name'] : null,
        'contact_phone' => $values['contact_phone'] !== '' ? $values['contact_phone'] : null,
        'notes' => $values['access_notes'] !== '' ? $values['access_notes'] : null,
        'is_active' => $values['is_active'] === '1' ? 1 : 0,
    ];
}

function customer_form_values(array $source, array $defaults = []): array
{
    $isActive = array_key_exists('is_active', $source)
        ? (string) $source['is_active']
        : (string) ($defaults['is_active'] ?? '1');

    return [
        'name' => trim((string) ($source['name'] ?? ($defaults['name'] ?? ''))),
        'registration_number' => trim((string) ($source['registration_number'] ?? ($defaults['registration_number'] ?? ''))),
        'contact_name' => trim((string) ($source['contact_name'] ?? ($defaults['contact_name'] ?? ''))),
        'contact_email' => trim((string) ($source['contact_email'] ?? ($defaults['contact_email'] ?? ''))),
        'contact_phone' => trim((string) ($source['contact_phone'] ?? ($defaults['contact_phone'] ?? ''))),
        'notes' => trim((string) ($source['notes'] ?? ($defaults['notes'] ?? ''))),
        'is_active' => $isActive === '0' ? '0' : '1',
    ];
}

function validate_customer_form(array $values): array
{
    $errors = [];

    if (($values['name'] ?? '') === '') {
        $errors['name'] = 'Customer name is required.';
    } elseif (strlen((string) $values['name']) > 255) {
        $errors['name'] = 'Customer name must be 255 characters or fewer.';
    }

    if (($values['registration_number'] ?? '') !== '' && strlen((string) $values['registration_number']) > 100) {
        $errors['registration_number'] = 'Registration number must be 100 characters or fewer.';
    }

    if (($values['contact_name'] ?? '') !== '' && strlen((string) $values['contact_name']) > 255) {
        $errors['contact_name'] = 'Contact name must be 255 characters or fewer.';
    }

    if (($values['contact_email'] ?? '') !== '') {
        if (strlen((string) $values['contact_email']) > 255) {
            $errors['contact_email'] = 'Contact email must be 255 characters or fewer.';
        } elseif (filter_var((string) $values['contact_email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['contact_email'] = 'Enter a valid contact email address.';
        }
    }

    if (($values['contact_phone'] ?? '') !== '' && strlen((string) $values['contact_phone']) > 50) {
        $errors['contact_phone'] = 'Contact phone must be 50 characters or fewer.';
    }

    return $errors;
}

function save_customer_payload(array $values): array
{
    return [
        'name' => $values['name'],
        'registration_number' => $values['registration_number'] !== '' ? $values['registration_number'] : null,
        'contact_name' => $values['contact_name'] !== '' ? $values['contact_name'] : null,
        'contact_email' => $values['contact_email'] !== '' ? $values['contact_email'] : null,
        'contact_phone' => $values['contact_phone'] !== '' ? $values['contact_phone'] : null,
        'notes' => $values['notes'] !== '' ? $values['notes'] : null,
        'is_active' => $values['is_active'] === '1' ? 1 : 0,
    ];
}

function customer_return_route_map(): array
{
    return [
        'jobs_create' => '/jobs/create',
        'tasks_create' => '/tasks/create',
    ];
}

function permitted_customer_return_key(?string $value): ?string
{
    $returnKey = is_string($value) ? trim($value) : '';

    return array_key_exists($returnKey, customer_return_route_map()) ? $returnKey : null;
}

function encode_customer_return_state(array $state): string
{
    return rtrim(strtr(base64_encode(json_encode($state, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
}

function decode_customer_return_state(?string $value): array
{
    $encoded = is_string($value) ? trim($value) : '';

    if ($encoded === '') {
        return [];
    }

    $decoded = base64_decode(strtr($encoded, '-_', '+/') . str_repeat('=', (4 - strlen($encoded) % 4) % 4), true);

    if ($decoded === false) {
        return [];
    }

    try {
        $state = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return [];
    }

    return is_array($state) ? $state : [];
}

function job_inline_customer_return_state(array $values): array
{
    return [
        'task_id' => $values['task_id'] !== null ? (string) $values['task_id'] : '',
        'customer_id' => $values['customer_id'] !== null ? (string) $values['customer_id'] : '',
        'location_id' => $values['location_id'] !== null ? (string) $values['location_id'] : '',
        'title' => $values['title'],
        'description' => $values['description'],
        'job_type' => $values['job_type'],
        'report_type' => $values['report_type'],
        'receipt_method' => $values['receipt_method'],
        'shipment_number' => $values['shipment_number'],
        'priority' => $values['priority'],
        'assigned_user_id' => $values['assigned_user_id'] !== null ? (string) $values['assigned_user_id'] : '',
        'planned_date' => $values['planned_date'],
        'planned_start_time' => $values['planned_start_time'],
        'estimated_duration_minutes' => $values['estimated_duration_minutes'],
        'internal_notes' => $values['internal_notes'],
    ];
}

function task_inline_customer_return_state(array $values): array
{
    return [
        'customer_id' => $values['customer_id'] !== null ? (string) $values['customer_id'] : '',
        'location_id' => $values['location_id'] !== null ? (string) $values['location_id'] : '',
        'title' => $values['title'],
        'description' => $values['description'],
        'status' => $values['status'],
        'priority' => $values['priority'],
        'requested_date' => $values['requested_date'],
        'due_date' => $values['due_date'],
    ];
}

function customer_creation_return_query(?string $returnTo, ?string $returnState): string
{
    $query = [];

    if ($returnTo !== null) {
        $query['return_to'] = $returnTo;
    }

    if ($returnState !== null && $returnState !== '') {
        $query['return_state'] = $returnState;
    }

    return $query === [] ? '' : '?' . http_build_query($query);
}

function customer_creation_redirect_path(int $customerId, ?string $returnTo, ?string $returnState): string
{
    if ($returnTo === null) {
        return '/customers/' . $customerId;
    }

    $route = customer_return_route_map()[$returnTo] ?? null;

    if ($route === null) {
        return '/customers/' . $customerId;
    }

    $state = decode_customer_return_state($returnState);
    $state['customer_id'] = (string) $customerId;
    $state['location_id'] = '';

    return $route . '?' . http_build_query($state);
}

function material_filter_values(array $source): array
{
    $status = trim((string) ($source['status'] ?? ''));

    return [
        'search' => trim((string) ($source['search'] ?? '')),
        'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
    ];
}

function material_movement_filter_values(array $source): array
{
    $movementType = trim((string) ($source['movement_type'] ?? ''));
    $movementSource = trim((string) ($source['movement_source'] ?? ''));

    return [
        'movement_type' => in_array($movementType, ['in', 'out'], true) ? $movementType : '',
        'movement_source' => in_array($movementSource, ['job', 'manual'], true) ? $movementSource : '',
        'user_id' => positive_int_or_null($source['user_id'] ?? null),
        'date_from' => trim((string) ($source['date_from'] ?? '')),
        'date_to' => trim((string) ($source['date_to'] ?? '')),
    ];
}

function material_inventory_filter_values(array $source): array
{
    $status = trim((string) ($source['status'] ?? ''));

    return [
        'status' => in_array($status, ['draft', 'pending_approval', 'approved', 'cancelled'], true) ? $status : '',
    ];
}

function material_movement_form_values(array $source, array $viewer): array
{
    $occurredAt = trim((string) ($source['occurred_at'] ?? ''));

    return [
        'material_id' => positive_int_or_null($source['material_id'] ?? null),
        'movement_type' => in_array(($source['movement_type'] ?? ''), ['in', 'out'], true) ? (string) $source['movement_type'] : 'out',
        'quantity' => trim((string) ($source['quantity'] ?? '')),
        'note' => trim((string) ($source['note'] ?? '')),
        'occurred_at' => user_can_set_material_movement_datetime($viewer) ? $occurredAt : '',
    ];
}

function validate_material_movement_form(array $values, array $viewer, ?int $activeCompanyId): array
{
    $errors = [];

    if ($activeCompanyId === null) {
        $errors['form'] = 'Select an active company before creating a movement.';

        return $errors;
    }

    if (($values['material_id'] ?? null) === null) {
        $errors['material_id'] = 'Select a valid material.';
    } else {
        $material = find_material_by_id((int) $values['material_id']);

        if ($material === null) {
            $errors['material_id'] = 'The selected material was not found.';
        } elseif ((int) ($material['is_active'] ?? 0) !== 1 && !user_can_set_material_movement_datetime($viewer)) {
            $errors['material_id'] = 'Inactive materials can only be corrected by administrators or dispatchers.';
        }
    }

    if (!in_array((string) ($values['movement_type'] ?? ''), ['in', 'out'], true)) {
        $errors['movement_type'] = 'Select a valid movement type.';
    }

    if (normalize_positive_material_quantity((string) ($values['quantity'] ?? '')) === null) {
        $errors['quantity'] = 'Enter a quantity greater than zero using up to 3 decimal places.';
    }

    if (user_can_set_material_movement_datetime($viewer) && ($values['occurred_at'] ?? '') !== '') {
        $occurredAt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string) $values['occurred_at']);

        if (!$occurredAt instanceof DateTimeImmutable) {
            $errors['occurred_at'] = 'Enter a valid movement date and time.';
        } elseif (($values['material_id'] ?? null) !== null) {
            $latestApproved = latest_approved_inventory_line($activeCompanyId, (int) $values['material_id']);

            if ($latestApproved !== null && $occurredAt <= new DateTimeImmutable((string) $latestApproved['approved_at'])) {
                $errors['occurred_at'] = 'The movement cannot be backdated to before the latest approved inventory.';
            }
        }
    }

    return $errors;
}

function material_inventory_counts_from_request(array $source, array $lines): array
{
    $lineMap = [];

    foreach ($lines as $line) {
        $lineMap[(int) $line['id']] = $line;
    }

    $counts = [];

    foreach (($source['counted_quantity'] ?? []) as $lineId => $value) {
        $lineId = (int) $lineId;

        if (!isset($lineMap[$lineId])) {
            continue;
        }

        $counts[$lineId] = trim((string) $value);
    }

    return $counts;
}

function validate_material_inventory_counts(array $counts, array $lines): array
{
    $errors = [];

    foreach ($lines as $line) {
        $lineId = (int) $line['id'];
        $value = $counts[$lineId] ?? '';

        if (normalize_material_quantity($value) === null) {
            $errors[$lineId] = 'Enter a quantity of zero or more using up to 3 decimal places.';
        }
    }

    return $errors;
}

function material_form_values(array $source, array $defaults = []): array
{
    $isActive = array_key_exists('is_active', $source)
        ? (string) $source['is_active']
        : (string) ($defaults['is_active'] ?? '1');
    $isDevice = array_key_exists('is_device', $source)
        ? (string) $source['is_device']
        : (string) ($defaults['is_device'] ?? '0');
    $isDeviceAccessory = array_key_exists('is_device_accessory', $source)
        ? (string) $source['is_device_accessory']
        : (string) ($defaults['is_device_accessory'] ?? '0');

    return [
        'name' => trim((string) ($source['name'] ?? ($defaults['name'] ?? ''))),
        'sku' => trim((string) ($source['sku'] ?? ($defaults['sku'] ?? ''))),
        'unit' => trim((string) ($source['unit'] ?? ($defaults['unit'] ?? ''))),
        'description' => trim((string) ($source['description'] ?? ($defaults['description'] ?? ''))),
        'is_device' => $isDevice === '1' ? '1' : '0',
        'is_device_accessory' => $isDeviceAccessory === '1' ? '1' : '0',
        'is_active' => $isActive === '0' ? '0' : '1',
    ];
}

function validate_material_form(array $values, ?int $activeCompanyId): array
{
    $errors = [];

    if ($activeCompanyId === null) {
        $errors['form'] = 'Select an active company before creating or updating a material.';

        return $errors;
    }

    if (($values['name'] ?? '') === '') {
        $errors['name'] = 'Material name is required.';
    }

    if (($values['unit'] ?? '') === '') {
        $errors['unit'] = 'Unit is required.';
    }

    return $errors;
}

function save_material_payload(array $values, int $companyId): array
{
    return [
        'company_id' => $companyId,
        'name' => $values['name'],
        'sku' => $values['sku'] !== '' ? $values['sku'] : null,
        'unit' => $values['unit'],
        'description' => $values['description'] !== '' ? $values['description'] : null,
        'is_device' => $values['is_device'] === '1' ? 1 : 0,
        'is_device_accessory' => $values['is_device_accessory'] === '1' ? 1 : 0,
        'is_active' => $values['is_active'] === '1' ? 1 : 0,
    ];
}

function job_material_form_values(array $source): array
{
    return [
        'material_id' => positive_int_or_null($source['material_id'] ?? null),
        'entry_type' => in_array(($source['entry_type'] ?? ''), ['used', 'returned'], true) ? (string) $source['entry_type'] : 'used',
        'quantity' => trim((string) ($source['quantity'] ?? '')),
        'device_identifier' => trim((string) ($source['device_identifier'] ?? '')),
        'object_name' => trim((string) ($source['object_name'] ?? '')),
        'accessories' => job_material_accessory_values($source),
    ];
}

function job_material_accessory_values(array $source): array
{
    $materialIds = $source['accessory_material_id'] ?? [];
    $quantities = $source['accessory_quantity'] ?? [];

    if (!is_array($materialIds) || !is_array($quantities)) {
        return [];
    }

    $rows = [];
    $rowCount = max(count($materialIds), count($quantities));

    for ($index = 0; $index < $rowCount; $index++) {
        $rows[] = [
            'material_id' => positive_int_or_null($materialIds[$index] ?? null),
            'quantity' => trim((string) ($quantities[$index] ?? '')),
        ];
    }

    return $rows;
}

function normalize_quantity_value(string $value): ?string
{
    $normalized = trim($value);

    if ($normalized === '' || preg_match('/^\d+(?:\.\d{1,3})?$/', $normalized) !== 1) {
        return null;
    }

    if ((float) $normalized <= 0) {
        return null;
    }

    return number_format((float) $normalized, 3, '.', '');
}

function validate_job_material_create(array $values): array
{
    $errors = [];
    $material = null;

    if (($values['material_id'] ?? null) === null) {
        $errors['material_id'] = 'Select a valid material.';
    } else {
        $material = find_material_by_id((int) $values['material_id']);

        if ($material === null || (int) ($material['is_active'] ?? 0) !== 1) {
            $errors['material_id'] = 'The selected material is not available.';
        }
    }

    $quantityError = validate_job_material_quantity((string) ($values['quantity'] ?? ''), $material);

    if ($quantityError !== null) {
        $errors['quantity'] = $quantityError;
    }

    if (!in_array((string) ($values['entry_type'] ?? ''), ['used', 'returned'], true)) {
        $errors['entry_type'] = 'Select whether the material was used or returned.';
    }

    if ($material !== null && material_is_device($material)) {
        if (($values['device_identifier'] ?? '') === '') {
            $errors['device_identifier'] = (($values['entry_type'] ?? 'used') === 'returned')
                ? 'Returned device ID is required.'
                : 'Device ID is required.';
        } elseif (strlen((string) $values['device_identifier']) > 255) {
            $errors['device_identifier'] = 'Device ID must be 255 characters or fewer.';
        }

        if (($values['entry_type'] ?? 'used') === 'used') {
            if (($values['object_name'] ?? '') === '') {
                $errors['object_name'] = 'Object name is required for installed devices.';
            } elseif (strlen((string) $values['object_name']) > 255) {
                $errors['object_name'] = 'Object name must be 255 characters or fewer.';
            }

            $accessoryErrors = validate_device_accessory_rows((array) ($values['accessories'] ?? []));

            if ($accessoryErrors !== []) {
                $errors['accessories'] = $accessoryErrors;
            }
        }
    }

    return $errors;
}

function validate_job_material_quantity(string $quantity, ?array $material = null): ?string
{
    if ($material !== null && material_is_device($material)) {
        return normalize_quantity_value($quantity) === fixed_device_quantity()
            ? null
            : 'Device quantities are fixed to 1.';
    }

    return normalize_quantity_value($quantity) === null
        ? 'Enter a quantity greater than zero using up to 3 decimal places.'
        : null;
}

function validate_device_accessory_rows(array $rows): array
{
    $errors = [];
    $allowedAccessories = [];

    foreach (list_allowed_device_accessory_materials() as $material) {
        $allowedAccessories[(int) $material['id']] = $material;
    }

    $seenMaterialIds = [];

    foreach ($rows as $index => $row) {
        $materialId = $row['material_id'] ?? null;
        $quantity = (string) ($row['quantity'] ?? '');
        $rowNumber = $index + 1;

        if ($materialId === null && $quantity === '') {
            continue;
        }

        if ($materialId === null) {
            $errors[] = 'Select an accessory material for row ' . $rowNumber . '.';
            continue;
        }

        if (isset($seenMaterialIds[(int) $materialId])) {
            $errors[] = 'Each accessory may only be selected once.';
            continue;
        }

        $seenMaterialIds[(int) $materialId] = true;

        if (!isset($allowedAccessories[(int) $materialId])) {
            $errors[] = 'One of the selected accessories is not allowed.';
            continue;
        }

        if (normalize_positive_material_quantity($quantity) === null) {
            $errors[] = 'Accessory quantities must be greater than zero using up to 3 decimal places.';
        }
    }

    return $errors;
}

function normalized_device_accessory_rows(array $rows): array
{
    $normalized = [];

    foreach ($rows as $row) {
        $materialId = $row['material_id'] ?? null;
        $quantity = trim((string) ($row['quantity'] ?? ''));

        if ($materialId === null && $quantity === '') {
            continue;
        }

        if ($materialId === null) {
            continue;
        }

        $normalizedQuantity = normalize_positive_material_quantity($quantity);

        if ($normalizedQuantity === null) {
            continue;
        }

        $normalized[] = [
            'material_id' => (int) $materialId,
            'quantity' => $normalizedQuantity,
        ];
    }

    return $normalized;
}

function job_material_device_payload(array $values): array
{
    return [
        'device_identifier' => trim((string) ($values['device_identifier'] ?? '')),
        'object_name' => trim((string) ($values['object_name'] ?? '')),
        'accessories' => normalized_device_accessory_rows((array) ($values['accessories'] ?? [])),
    ];
}

function validate_job_material_entry_type(string $entryType): ?string
{
    return in_array($entryType, ['used', 'returned'], true)
        ? null
        : 'Select whether the material was used or returned.';
}

function job_material_entry_type_label(string $entryType): string
{
    return $entryType === 'returned' ? 'Returned' : 'Used';
}

function material_option_label(array $material): string
{
    $label = (string) ($material['name'] ?? $material['material_name'] ?? '');

    $sku = trim((string) ($material['sku'] ?? $material['material_sku'] ?? ''));

    if ($sku !== '') {
        $label .= ' (' . $sku . ')';
    }

    return $label . ' - ' . (string) ($material['unit'] ?? $material['material_unit'] ?? '');
}

function requested_material_movement_limit(mixed $value): int
{
    $limit = is_scalar($value) ? (int) $value : 0;

    return in_array($limit, [10, 50, 100], true) ? $limit : 10;
}

function requested_material_movement_page(mixed $value): int
{
    $page = is_scalar($value) ? (int) $value : 0;

    return $page > 0 ? $page : 1;
}

function job_form_values(array $source, array $defaults = []): array
{
    $typeOptions = job_type_options();
    $priorityOptions = job_priority_options();
    $assignedUserId = array_key_exists('assigned_user_id', $source)
        ? positive_int_or_null($source['assigned_user_id'])
        : ($defaults['assigned_user_id'] ?? null);
    $taskId = array_key_exists('task_id', $source)
        ? positive_int_or_null($source['task_id'])
        : ($defaults['task_id'] ?? null);
    $reportType = $source['report_type'] ?? $defaults['report_type'] ?? 'standard';
    $receiptMethod = $source['receipt_method'] ?? $defaults['receipt_method'] ?? '';
    $shipmentNumber = $source['shipment_number'] ?? $defaults['shipment_number'] ?? '';

    return [
        'task_id' => $taskId,
        'customer_id' => array_key_exists('customer_id', $source)
            ? positive_int_or_null($source['customer_id'])
            : ($defaults['customer_id'] ?? null),
        'location_id' => array_key_exists('location_id', $source)
            ? positive_int_or_null($source['location_id'])
            : ($defaults['location_id'] ?? null),
        'title' => trim((string) ($source['title'] ?? ($defaults['title'] ?? ''))),
        'description' => trim((string) ($source['description'] ?? ($defaults['description'] ?? ''))),
        'job_type' => in_array(($source['job_type'] ?? $defaults['job_type'] ?? 'installation'), array_keys($typeOptions), true)
            ? (string) ($source['job_type'] ?? $defaults['job_type'] ?? 'installation')
            : 'installation',
        'report_type' => is_string($reportType) ? $reportType : '',
        'receipt_method' => is_string($receiptMethod) ? $receiptMethod : '',
        'shipment_number' => is_string($shipmentNumber) ? trim($shipmentNumber, " \t\r\n") : false,
        'priority' => in_array(($source['priority'] ?? $defaults['priority'] ?? 'normal'), array_keys($priorityOptions), true)
            ? (string) ($source['priority'] ?? $defaults['priority'] ?? 'normal')
            : 'normal',
        'assigned_user_id' => $assignedUserId,
        'planned_date' => trim((string) ($source['planned_date'] ?? ($defaults['planned_date'] ?? ''))),
        'planned_start_time' => trim((string) ($source['planned_start_time'] ?? ($defaults['planned_start_time'] ?? ''))),
        'estimated_duration_minutes' => trim((string) ($source['estimated_duration_minutes'] ?? ($defaults['estimated_duration_minutes'] ?? ''))),
        'internal_notes' => trim((string) ($source['internal_notes'] ?? ($defaults['internal_notes'] ?? ''))),
    ];
}

function task_form_values(array $source, array $defaults = []): array
{
    $statusOptions = task_status_options();
    $priorityOptions = task_priority_options();

    return [
        'customer_id' => array_key_exists('customer_id', $source)
            ? positive_int_or_null($source['customer_id'])
            : ($defaults['customer_id'] ?? null),
        'location_id' => array_key_exists('location_id', $source)
            ? positive_int_or_null($source['location_id'])
            : ($defaults['location_id'] ?? null),
        'title' => trim((string) ($source['title'] ?? ($defaults['title'] ?? ''))),
        'description' => trim((string) ($source['description'] ?? ($defaults['description'] ?? ''))),
        'status' => in_array(($source['status'] ?? $defaults['status'] ?? 'new'), array_keys($statusOptions), true)
            ? (string) ($source['status'] ?? $defaults['status'] ?? 'new')
            : 'new',
        'priority' => in_array(($source['priority'] ?? $defaults['priority'] ?? 'normal'), array_keys($priorityOptions), true)
            ? (string) ($source['priority'] ?? $defaults['priority'] ?? 'normal')
            : 'normal',
        'requested_date' => trim((string) ($source['requested_date'] ?? ($defaults['requested_date'] ?? ''))),
        'due_date' => trim((string) ($source['due_date'] ?? ($defaults['due_date'] ?? ''))),
    ];
}

function task_form_locations(?int $customerId, ?int $selectedLocationId = null): array
{
    if ($customerId === null) {
        return [];
    }

    $locations = list_active_locations_for_customer($customerId);

    if ($selectedLocationId === null) {
        return $locations;
    }

    foreach ($locations as $location) {
        if ((int) $location['id'] === $selectedLocationId) {
            return $locations;
        }
    }

    $activeCompanyId = current_company_id();

    if ($activeCompanyId === null) {
        return $locations;
    }

    $selectedLocation = find_location_by_id_for_customer_in_company($selectedLocationId, $customerId, $activeCompanyId);

    if ($selectedLocation === null) {
        return $locations;
    }

    $locations[] = $selectedLocation;

    usort($locations, static function (array $left, array $right): int {
        $nameCompare = strcmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));

        if ($nameCompare !== 0) {
            return $nameCompare;
        }

        return (int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0);
    });

    return $locations;
}

function form_location_catalog(?int $selectedLocationId = null): array
{
    $locations = list_active_locations();

    if ($selectedLocationId !== null) {
        $activeCompanyId = current_company_id();

        if ($activeCompanyId !== null) {
            $selectedLocation = find_location_by_id_in_company($selectedLocationId, $activeCompanyId);

            if ($selectedLocation !== null) {
                $selectedLocationExists = false;

                foreach ($locations as $location) {
                    if ((int) $location['id'] === (int) $selectedLocation['id']) {
                        $selectedLocationExists = true;
                        break;
                    }
                }

                if (!$selectedLocationExists) {
                    $locations[] = $selectedLocation;
                }
            }
        }
    }

    return array_map(static function (array $location): array {
        return [
            'id' => (int) $location['id'],
            'customer_id' => (int) $location['customer_id'],
            'name' => (string) $location['name'],
            'address_line' => (string) ($location['address_line'] ?? ''),
            'is_active' => (int) ($location['is_active'] ?? 0) === 1,
        ];
    }, $locations);
}

function encoded_form_location_catalog(?int $selectedLocationId = null): string
{
    return base64_encode(json_encode(form_location_catalog($selectedLocationId), JSON_THROW_ON_ERROR));
}

function valid_date_value(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

function valid_month_value(string $value): bool
{
    if (preg_match('/^\d{4}-\d{2}$/', $value) !== 1) {
        return false;
    }

    $month = DateTimeImmutable::createFromFormat('!Y-m', $value);

    return $month !== false && $month->format('Y-m') === $value;
}

function requested_calendar_month(mixed $value): DateTimeImmutable
{
    $monthValue = is_string($value) ? trim($value) : '';

    if ($monthValue !== '' && valid_month_value($monthValue)) {
        return new DateTimeImmutable($monthValue . '-01');
    }

    return new DateTimeImmutable('first day of this month');
}

function requested_calendar_view(mixed $value): string
{
    $view = is_string($value) ? trim($value) : '';

    return in_array($view, ['week', 'month'], true) ? $view : 'week';
}

function requested_calendar_date(mixed $value): DateTimeImmutable
{
    $dateValue = is_string($value) ? trim($value) : '';

    if ($dateValue !== '' && valid_date_value($dateValue)) {
        return new DateTimeImmutable($dateValue);
    }

    return new DateTimeImmutable('today');
}

function valid_time_value(string $value): bool
{
    $time = DateTime::createFromFormat('H:i', $value);

    return $time !== false && $time->format('H:i') === $value;
}

function derive_job_status(array $values, ?string $currentStatus = null): string
{
    if (in_array($currentStatus, ['cancelled', 'in_progress', 'completed'], true)) {
        return (string) $currentStatus;
    }

    return $values['assigned_user_id'] !== null && $values['planned_date'] !== ''
        ? 'planned'
        : 'draft';
}

function worker_job_note_value(array $source): string
{
    return trim((string) ($source['note'] ?? ''));
}

function validate_worker_job_note(string $note): ?string
{
    if ($note === '') {
        return 'Enter a note before saving.';
    }

    if (strlen($note) > 2000) {
        return 'Notes must be 2000 characters or fewer.';
    }

    return null;
}

function job_photo_caption_value(array $source): string
{
    return trim((string) ($source['caption'] ?? ''));
}

function validate_job_photo_caption(string $caption): ?string
{
    if (strlen($caption) > 255) {
        return 'Photo captions must be 255 characters or fewer.';
    }

    return null;
}

function handle_job_photo_upload_submission(array $viewer, array $job, bool $workerView): void
{
    $photoCaption = job_photo_caption_value($_POST);
    $photoCaptionError = validate_job_photo_caption($photoCaption);

    if ($photoCaptionError !== null) {
        render_job_show_page($job, $viewer, [
            'photoError' => null,
            'photoCaption' => $photoCaption,
            'photoCaptionError' => $photoCaptionError,
        ], $workerView, 422);
        return;
    }

    $result = store_uploaded_job_photo_batch(
        (int) $job['id'],
        is_array($_FILES['photo'] ?? null) ? $_FILES['photo'] : [],
        (int) $viewer['id'],
        $photoCaption !== '' ? $photoCaption : null
    );
    $summary = summarize_job_photo_upload_result($result);

    if ((int) $result['uploaded'] === 0) {
        render_job_show_page($job, $viewer, [
            'photoError' => $summary,
            'photoCaption' => $photoCaption,
            'photoCaptionError' => null,
        ], $workerView, 422);
        return;
    }

    flash('success', $summary);
    redirect(job_detail_route_for_user($viewer, (int) $job['id']));
}

function customer_confirmation_form_values(array $source): array
{
    return [
        'customer_name' => trim((string) ($source['customer_name'] ?? '')),
        'customer_email' => trim((string) ($source['customer_email'] ?? '')),
        'signature_data' => trim((string) ($source['signature_data'] ?? '')),
    ];
}

function validate_customer_confirmation_form(array $values, array $job, ?array $viewer): array
{
    $errors = [];
    $rules = job_customer_confirmation_rules();

    if ($job === []) {
        $errors['job'] = 'The selected job was not found.';

        return $errors;
    }

    if ($viewer === null || !user_can_record_job_customer_confirmation($viewer, $job)) {
        $errors['authorization'] = 'You do not have permission to record customer confirmation for this job.';
    }

    if (!job_can_accept_customer_confirmation($job)) {
        $courierMessageKey = match (true) {
            job_is_repair_maintenance($job) => 'jobs.report.confirmation_skipped',
            job_is_warranty($job) => 'jobs.report.warranty_confirmation_skipped',
            default => 'jobs.report.goods_handover_confirmation_skipped',
        };
        $errors['status'] = job_is_courier_receipt($job)
            ? __($courierMessageKey)
            : 'Customer confirmation can only be recorded after the job is completed.';
    }

    if (find_job_customer_confirmation((int) $job['id']) !== null) {
        $errors['duplicate'] = 'Customer confirmation has already been recorded for this job.';
    }

    $customerName = (string) ($values['customer_name'] ?? '');

    if ($customerName === '') {
        $errors['customer_name'] = 'Customer name is required.';
    } elseif (strlen($customerName) > $rules['max_name_length']) {
        $errors['customer_name'] = 'Customer name must be 255 characters or fewer.';
    }

    $customerEmail = (string) ($values['customer_email'] ?? '');

    if ($customerEmail !== '') {
        if (strlen($customerEmail) > $rules['max_email_length']) {
            $errors['customer_email'] = 'Customer email must be 255 characters or fewer.';
        } elseif (filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors['customer_email'] = 'Enter a valid customer email address.';
        }
    }

    $signatureError = validate_customer_confirmation_signature_data((string) ($values['signature_data'] ?? ''));

    if ($signatureError !== null) {
        $errors['signature_data'] = $signatureError;
    }

    return $errors;
}

function validate_customer_confirmation_signature_data(string $signatureData): ?string
{
    if ($signatureData === '') {
        return 'Capture the customer signature before submitting.';
    }

    if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $signatureData, $matches) !== 1) {
        return 'The signature must be submitted as a valid PNG image.';
    }

    $decoded = base64_decode($matches[1], true);

    if ($decoded === false || $decoded === '') {
        return 'The signature image could not be decoded.';
    }

    if (strlen($decoded) > job_customer_confirmation_rules()['max_signature_bytes']) {
        return 'The signature image exceeds the allowed size limit.';
    }

    $imageInfo = @getimagesizefromstring($decoded);

    if ($imageInfo === false || ($imageInfo['mime'] ?? '') !== 'image/png') {
        return 'The signature image must be a valid PNG.';
    }

    return null;
}

function decoded_customer_confirmation_signature(string $signatureData): string
{
    if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $signatureData, $matches) !== 1) {
        throw new InvalidArgumentException('Invalid signature data.');
    }

    $decoded = base64_decode($matches[1], true);

    if ($decoded === false || $decoded === '') {
        throw new InvalidArgumentException('Invalid signature payload.');
    }

    return $decoded;
}

function job_detail_route_for_user(array $viewer, int $jobId): string
{
    return ((string) ($viewer['role'] ?? '')) === 'worker'
        ? '/work/jobs/' . $jobId
        : '/jobs/' . $jobId;
}

function render_job_show_page(
    array $job,
    array $viewer,
    array $overrides = [],
    bool $workerView = false,
    int $statusCode = 200
): void {
    $baseData = [
        'pageTitle' => $job['job_number'],
        'job' => $job,
        'attachments' => list_job_attachments((int) $job['id']),
        'photos' => list_job_photos((int) $job['id']),
        'notes' => list_job_notes((int) $job['id']),
        'jobMaterials' => list_job_materials((int) $job['id']),
        'activeMaterials' => list_active_materials(),
        'allowedDeviceAccessories' => list_allowed_device_accessory_materials(),
        'deviceInstallationsByUsage' => list_job_device_installations((int) $job['id']),
        'customerConfirmation' => find_job_customer_confirmation((int) $job['id']),
        'customerConfirmationValues' => customer_confirmation_form_values([]),
        'customerConfirmationErrors' => [],
        'materialUsageValues' => job_material_form_values([]),
        'materialUsageErrors' => [],
        'materialEditValues' => [],
        'materialEditErrors' => [],
        'usedDeviceEditorState' => null,
        'viewer' => $viewer,
        'successMessage' => flash('success'),
        'errorMessage' => flash('error'),
        'attachmentError' => null,
        'photoError' => null,
        'photoCaption' => '',
        'photoCaptionError' => null,
    ];

    if ($workerView) {
        $baseData['noteValue'] = '';
        $baseData['noteError'] = null;
    }

    render($workerView ? 'work/show' : 'jobs/show', array_merge($baseData, $overrides), $statusCode);
}

function send_stored_job_asset(array $asset, string $disposition = 'attachment'): never
{
    $storagePath = resolve_job_asset_path((string) ($asset['storage_path'] ?? ''));

    if ($storagePath === null || !is_file($storagePath) || !is_readable($storagePath)) {
        abort(404, 'File not found', 'The requested file is unavailable.');
    }

    $mimeType = (string) ($asset['mime_type'] ?? 'application/octet-stream');
    $fileSize = (int) ($asset['file_size'] ?? filesize($storagePath) ?: 0);
    $downloadName = basename((string) ($asset['original_filename'] ?? 'download'));

    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . $fileSize);
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . $disposition . '; filename="' . addcslashes($downloadName, "\"\\") . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    readfile($storagePath);
    exit;
}

function validate_job_form(array $values, ?string $currentStatus = null): array
{
    $errors = validate_job_report_fields($values, $currentStatus === 'completed');
    $activeCompanyId = current_company_id();
    $taskId = $values['task_id'] ?? null;
    $customerId = $values['customer_id'] ?? null;
    $locationId = $values['location_id'] ?? null;
    $assignedUserId = $values['assigned_user_id'] ?? null;
    $plannedDate = (string) ($values['planned_date'] ?? '');
    $plannedStartTime = (string) ($values['planned_start_time'] ?? '');
    $estimatedDuration = (string) ($values['estimated_duration_minutes'] ?? '');
    $task = null;

    if ($taskId !== null) {
        $task = find_task_brief_by_id((int) $taskId);

        if ($task === null) {
            $errors['task_id'] = 'The selected task was not found.';
        }
    }

    if ($activeCompanyId === null) {
        $errors['form'] = 'Select an active company before creating or updating a job.';

        return $errors;
    }

    if ($customerId === null) {
        $errors['customer_id'] = 'Select a valid customer.';
    } elseif (find_customer_by_id_in_company((int) $customerId, $activeCompanyId) === null) {
        $errors['customer_id'] = 'The selected customer was not found.';
    } elseif ($task !== null && (int) $task['customer_id'] !== (int) $customerId) {
        $errors['customer_id'] = 'The selected customer must match the linked task.';
    }

    if ($locationId === null) {
        $errors['location_id'] = 'Select a valid location.';
    } elseif ($customerId !== null) {
        $location = find_location_by_id_for_customer_in_company((int) $locationId, (int) $customerId, $activeCompanyId);

        if ($location === null) {
            $errors['location_id'] = 'The selected location does not belong to the selected customer.';
        }
    }

    if (($values['title'] ?? '') === '') {
        $errors['title'] = 'Job title is required.';
    }

    if (!array_key_exists((string) ($values['job_type'] ?? ''), job_type_options())) {
        $errors['job_type'] = 'Select a valid job type.';
    }

    if (!array_key_exists((string) ($values['priority'] ?? ''), job_priority_options())) {
        $errors['priority'] = 'Select a valid priority.';
    }

    if ($assignedUserId !== null && !active_worker_exists((int) $assignedUserId)) {
        $errors['assigned_user_id'] = 'Select a valid worker.';
    }

    if ($plannedDate !== '' && !valid_date_value($plannedDate)) {
        $errors['planned_date'] = 'Enter a valid planned date.';
    }

    if ($plannedStartTime !== '' && !valid_time_value($plannedStartTime)) {
        $errors['planned_start_time'] = 'Enter a valid start time.';
    } elseif ($plannedStartTime !== '' && $plannedDate === '') {
        $errors['planned_start_time'] = 'Add a planned date before setting a start time.';
    }

    if ($estimatedDuration !== '') {
        if (!preg_match('/^[1-9][0-9]*$/', $estimatedDuration)) {
            $errors['estimated_duration_minutes'] = 'Estimated duration must be a positive whole number.';
        } elseif ((int) $estimatedDuration > 1440) {
            $errors['estimated_duration_minutes'] = 'Estimated duration must be 1440 minutes or less.';
        }
    }

    return $errors;
}

function validate_task_form(array $values): array
{
    $errors = [];
    $activeCompanyId = current_company_id();
    $customerId = $values['customer_id'] ?? null;
    $locationId = $values['location_id'] ?? null;
    $requestedDate = (string) ($values['requested_date'] ?? '');
    $dueDate = (string) ($values['due_date'] ?? '');

    if ($activeCompanyId === null) {
        $errors['form'] = 'Select an active company before creating or updating a task.';

        return $errors;
    }

    if ($customerId === null) {
        $errors['customer_id'] = 'Select a valid customer.';
    } elseif (find_customer_by_id_in_company((int) $customerId, $activeCompanyId) === null) {
        $errors['customer_id'] = 'The selected customer was not found.';
    }

    if ($locationId !== null) {
        if ($customerId !== null && find_location_by_id_for_customer_in_company((int) $locationId, (int) $customerId, $activeCompanyId) === null) {
            $errors['location_id'] = 'The selected location does not belong to the selected customer.';
        }
    }

    if (($values['title'] ?? '') === '') {
        $errors['title'] = 'Task title is required.';
    }

    if (!array_key_exists((string) ($values['status'] ?? ''), task_status_options())) {
        $errors['status'] = 'Select a valid task status.';
    }

    if (!array_key_exists((string) ($values['priority'] ?? ''), task_priority_options())) {
        $errors['priority'] = 'Select a valid task priority.';
    }

    if ($requestedDate !== '' && !valid_date_value($requestedDate)) {
        $errors['requested_date'] = 'Enter a valid requested date.';
    }

    if ($dueDate !== '' && !valid_date_value($dueDate)) {
        $errors['due_date'] = 'Enter a valid due date.';
    }

    if ($requestedDate !== '' && $dueDate !== '' && $dueDate < $requestedDate) {
        $errors['due_date'] = 'Due date cannot be earlier than the requested date.';
    }

    return $errors;
}

function save_job_payload(array $values, int $companyId, int $createdByUserId, ?string $currentStatus = null): array
{
    return [
        'company_id' => $companyId,
        'task_id' => $values['task_id'] !== null ? (int) $values['task_id'] : null,
        'customer_id' => (int) $values['customer_id'],
        'location_id' => (int) $values['location_id'],
        'title' => $values['title'],
        'description' => $values['description'] !== '' ? $values['description'] : null,
        'job_type' => $values['job_type'],
        'report_type' => $values['report_type'],
        'receipt_method' => job_uses_receipt_workflow($values) ? $values['receipt_method'] : null,
        'shipment_number' => job_is_courier_receipt($values) && $values['shipment_number'] !== ''
            ? $values['shipment_number']
            : null,
        'status' => derive_job_status($values, $currentStatus),
        'priority' => $values['priority'],
        'assigned_user_id' => $values['assigned_user_id'] !== null ? (int) $values['assigned_user_id'] : null,
        'planned_date' => $values['planned_date'] !== '' ? $values['planned_date'] : null,
        'planned_start_time' => $values['planned_start_time'] !== '' ? $values['planned_start_time'] : null,
        'estimated_duration_minutes' => $values['estimated_duration_minutes'] !== '' ? (int) $values['estimated_duration_minutes'] : null,
        'internal_notes' => $values['internal_notes'] !== '' ? $values['internal_notes'] : null,
        'created_by_user_id' => $createdByUserId,
    ];
}

function save_task_payload(array $values, int $companyId, int $createdByUserId): array
{
    return [
        'company_id' => $companyId,
        'customer_id' => (int) $values['customer_id'],
        'location_id' => $values['location_id'] !== null ? (int) $values['location_id'] : null,
        'title' => $values['title'],
        'description' => $values['description'] !== '' ? $values['description'] : null,
        'status' => $values['status'],
        'priority' => $values['priority'],
        'requested_date' => $values['requested_date'] !== '' ? $values['requested_date'] : null,
        'due_date' => $values['due_date'] !== '' ? $values['due_date'] : null,
        'created_by_user_id' => $createdByUserId,
    ];
}

function job_filter_values(array $source, array $viewer): array
{
    $status = trim((string) ($source['status'] ?? ''));
    $plannedDate = trim((string) ($source['planned_date'] ?? ''));
    $schedule = trim((string) ($source['schedule'] ?? ''));

    return [
        'search' => trim((string) ($source['search'] ?? '')),
        'status' => array_key_exists($status, job_status_options()) ? $status : '',
        'worker_id' => ($viewer['role'] ?? '') === 'worker' ? (int) $viewer['id'] : positive_int_or_null($source['worker_id'] ?? null),
        'customer_id' => positive_int_or_null($source['customer_id'] ?? null),
        'planned_date' => $plannedDate !== '' && valid_date_value($plannedDate) ? $plannedDate : '',
        'schedule' => $schedule === 'unscheduled' ? 'unscheduled' : '',
    ];
}

function task_filter_values(array $source): array
{
    $status = trim((string) ($source['status'] ?? ''));
    $priority = trim((string) ($source['priority'] ?? ''));
    $dueState = trim((string) ($source['due_state'] ?? ''));

    return [
        'search' => trim((string) ($source['search'] ?? '')),
        'status' => array_key_exists($status, task_status_options()) ? $status : '',
        'priority' => array_key_exists($priority, task_priority_options()) ? $priority : '',
        'customer_id' => positive_int_or_null($source['customer_id'] ?? null),
        'due_state' => array_key_exists($dueState, task_due_state_options()) ? $dueState : '',
    ];
}

function user_filter_values(array $source): array
{
    $role = trim((string) ($source['role'] ?? ''));
    $isActive = (string) ($source['is_active'] ?? '');

    return [
        'search' => trim((string) ($source['search'] ?? '')),
        'role' => array_key_exists($role, user_role_options()) ? $role : '',
        'is_active' => in_array($isActive, ['0', '1'], true) ? $isActive : '',
    ];
}

function company_form_values(array $source, array $defaults = []): array
{
    $isActive = array_key_exists('is_active', $source)
        ? trim((string) $source['is_active'])
        : (string) ($defaults['is_active'] ?? '1');

    return [
        'name' => trim((string) ($source['name'] ?? ($defaults['name'] ?? ''))),
        'slug' => trim((string) ($source['slug'] ?? ($defaults['slug'] ?? ''))),
        'registration_number' => trim((string) ($source['registration_number'] ?? ($defaults['registration_number'] ?? ''))),
        'email' => trim((string) ($source['email'] ?? ($defaults['email'] ?? ''))),
        'phone' => trim((string) ($source['phone'] ?? ($defaults['phone'] ?? ''))),
        'address' => trim((string) ($source['address'] ?? ($defaults['address'] ?? ''))),
        'is_active' => $isActive === '0' ? '0' : '1',
    ];
}

function validate_company_form(array $values, ?array $existingCompany = null): array
{
    $errors = [];
    $name = trim((string) ($values['name'] ?? ''));
    $slug = trim((string) ($values['slug'] ?? ''));
    $email = trim((string) ($values['email'] ?? ''));

    if ($name === '') {
        $errors['name'] = 'Company name is required.';
    }

    if ($slug === '') {
        $errors['slug'] = 'Company slug is required.';
    } elseif (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
        $errors['slug'] = 'Use lowercase letters, numbers, and hyphens only.';
    } elseif (company_slug_exists($slug, $existingCompany !== null ? (int) $existingCompany['id'] : null)) {
        $errors['slug'] = 'This company slug is already in use.';
    }

    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address.';
    }

    if (!in_array((string) ($values['is_active'] ?? ''), ['0', '1'], true)) {
        $errors['is_active'] = 'Select a valid company status.';
    }

    return $errors;
}

function save_company_payload(array $values): array
{
    return [
        'name' => $values['name'],
        'slug' => $values['slug'],
        'registration_number' => $values['registration_number'] !== '' ? $values['registration_number'] : null,
        'email' => $values['email'] !== '' ? $values['email'] : null,
        'phone' => $values['phone'] !== '' ? $values['phone'] : null,
        'address' => $values['address'] !== '' ? $values['address'] : null,
        'is_active' => $values['is_active'] === '1' ? 1 : 0,
    ];
}

function user_form_values(array $source, array $defaults = [], bool $includePassword = true): array
{
    $role = array_key_exists('role', $source)
        ? trim((string) $source['role'])
        : (string) ($defaults['role'] ?? 'worker');
    $isActive = array_key_exists('is_active', $source)
        ? trim((string) $source['is_active'])
        : (string) ($defaults['is_active'] ?? '1');

    $values = [
        'name' => trim((string) ($source['name'] ?? ($defaults['name'] ?? ''))),
        'email' => trim((string) ($source['email'] ?? ($defaults['email'] ?? ''))),
        'role' => $role,
        'is_active' => $isActive,
    ];

    if ($includePassword) {
        $values['password'] = (string) ($source['password'] ?? '');
        $values['password_confirmation'] = (string) ($source['password_confirmation'] ?? '');
    }

    return $values;
}

function validate_user_form(array $values, ?array $existingUser = null, ?array $actor = null, ?array $existingMembership = null): array
{
    $errors = [];
    $name = trim((string) ($values['name'] ?? ''));
    $email = trim((string) ($values['email'] ?? ''));
    $role = (string) ($values['role'] ?? '');
    $isActive = (string) ($values['is_active'] ?? '1');

    if ($name === '') {
        $errors['name'] = 'Name is required.';
    }

    if ($email === '') {
        $errors['email'] = 'Email is required.';
    } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (user_email_exists($email, $existingUser !== null ? (int) $existingUser['id'] : null)) {
        $errors['email'] = 'This email address is already in use.';
    }

    if (!array_key_exists($role, user_role_options())) {
        $errors['role'] = 'Select a valid role.';
    }

    if (!in_array($isActive, ['0', '1'], true)) {
        $errors['is_active'] = 'Select a valid account status.';
    }

    if ($existingUser !== null && !is_super_admin($actor) && (string) ($existingUser['global_role'] ?? '') === 'super_admin') {
        $errors['authorization'] = 'A company administrator cannot modify a super admin account.';
    }

    if ($existingUser === null) {
        $password = (string) ($values['password'] ?? '');
        $passwordConfirmation = (string) ($values['password_confirmation'] ?? '');
        $passwordError = validate_password_strength($password);

        if ($password === '') {
            $errors['password'] = 'Password is required.';
        } elseif ($passwordError !== null) {
            $errors['password'] = $passwordError;
        }

        if ($passwordConfirmation === '') {
            $errors['password_confirmation'] = 'Password confirmation is required.';
        } elseif ($password !== $passwordConfirmation) {
            $errors['password_confirmation'] = 'Password confirmation must match.';
        }
    }

    if ($existingUser !== null) {
        $actorId = (int) ($actor['id'] ?? 0);
        $existingUserId = (int) $existingUser['id'];
        $existingRole = (string) ($existingMembership['role'] ?? $existingUser['global_role'] ?? '');
        $existingActive = (int) ($existingUser['is_active'] ?? 0) === 1;
        $targetActive = $isActive === '1';
        $isSelf = $actorId !== 0 && $actorId === $existingUserId;
        $existingMembershipActive = (int) ($existingMembership['is_active'] ?? 0) === 1;
        $removingActiveAdmin = $existingRole === 'admin'
            && ($existingMembership !== null ? $existingMembershipActive : $existingActive)
            && (!$targetActive || $role !== 'admin');

        if ($isSelf && !$targetActive && is_super_admin($actor)) {
            $errors['is_active'] = 'You cannot deactivate your own account.';
        }

        if ($isSelf && $role !== 'admin') {
            $errors['role'] = 'You cannot remove your own administrator role in the active company.';
        }

        $adminCount = $existingMembership !== null && current_company_id() !== null
            ? count_active_company_admin_memberships((int) current_company_id())
            : count_active_admin_users();

        if ($removingActiveAdmin && $adminCount <= 1) {
            if (!$targetActive) {
                $errors['is_active'] ??= 'The last active administrator cannot be deactivated.';
            }

            if ($role !== 'admin') {
                $errors['role'] ??= 'The last active administrator cannot be changed to another role.';
            }
        }
    }

    return $errors;
}

function validate_password_reset_form(array $source): array
{
    $values = [
        'password' => (string) ($source['password'] ?? ''),
        'password_confirmation' => (string) ($source['password_confirmation'] ?? ''),
    ];
    $errors = [];

    if ($values['password'] === '') {
        $errors['password'] = 'New password is required.';
    } else {
        $passwordError = validate_password_strength($values['password']);

        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        }
    }

    if ($values['password_confirmation'] === '') {
        $errors['password_confirmation'] = 'Password confirmation is required.';
    } elseif ($values['password'] !== $values['password_confirmation']) {
        $errors['password_confirmation'] = 'Password confirmation must match.';
    }

    return [$values, $errors];
}

function save_user_payload(array $values, bool $includePassword = false, string $globalRole = 'worker', ?int $globalIsActive = null): array
{
    $payload = [
        'name' => $values['name'],
        'email' => $values['email'],
        'role' => $globalRole,
        'is_active' => $globalIsActive ?? ($values['is_active'] === '1' ? 1 : 0),
    ];

    if ($includePassword) {
        $payload['password_hash'] = password_hash((string) $values['password'], PASSWORD_DEFAULT);
    }

    return $payload;
}

$path = request_path();
$method = request_method();

try {
    switch (true) {
        case $path === '/':
            if (is_authenticated()) {
                redirect_to_home();
            }

            redirect('/login');
            break;

        case $path === '/login':
            if ($method === 'GET') {
                require_guest();
                render('login', [
                    'pageTitle' => 'Login',
                    'email' => '',
                    'errorMessage' => null,
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            require_guest();

            $email = trim((string) ($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                render('login', [
                    'pageTitle' => 'Login',
                    'email' => $email,
                    'errorMessage' => 'Invalid email or password',
                ], 422);
                break;
            }

            $user = $email !== '' ? find_user_by_email($email) : null;
            $credentialsValid = is_array($user)
                && (int) ($user['is_active'] ?? 0) === 1
                && password_verify($password, (string) $user['password_hash']);

            if (!$credentialsValid) {
                render('login', [
                    'pageTitle' => 'Login',
                    'email' => $email,
                    'errorMessage' => 'Invalid email or password',
                ], 422);
                break;
            }

            login_user((int) $user['id']);
            redirect_to_home($user);
            break;

        case $path === '/logout':
            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            require_auth();

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            logout_user();
            redirect('/login');
            break;

        case $path === '/language':
            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $locale = is_string($_POST['locale'] ?? null) ? $_POST['locale'] : default_locale();
            set_current_locale($locale);

            $redirectTarget = is_string($_POST['redirect_to'] ?? null) ? trim($_POST['redirect_to']) : '';
            $basePath = parse_url(app_url('/'), PHP_URL_PATH) ?: '/';
            $targetPath = parse_url($redirectTarget, PHP_URL_PATH) ?: '/';
            $targetQuery = parse_url($redirectTarget, PHP_URL_QUERY);

            if (!str_starts_with($targetPath, $basePath)) {
                redirect('/');
            }

            $normalizedTarget = $targetPath . ($targetQuery !== null && $targetQuery !== '' ? '?' . $targetQuery : '');
            header('Location: ' . $normalizedTarget);
            exit;

        case $path === '/company-context':
            require_auth();

            if ($method === 'GET') {
                render('company-context', [
                    'pageTitle' => 'Select Company',
                    'options' => company_context_options(),
                    'selectedValue' => (string) (current_company_context_value() ?? ''),
                    'errorMessage' => flash('error'),
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $user = current_user();
            $companyValue = trim((string) ($_POST['company_id'] ?? ''));

            if ($user !== null && is_super_admin($user) && $companyValue === 'all') {
                set_current_company_context('all');
                redirect('/dashboard');
            }

            $companyId = positive_int_or_null($companyValue);

            if ($companyId === null) {
                flash('error', 'Select a valid company.');
                redirect('/company-context');
            }

            $allowedCompanyIds = array_map(
                static fn (array $company): int => (int) $company['id'],
                company_context_options($user)
            );

            if (!in_array($companyId, $allowedCompanyIds, true)) {
                flash('error', 'You do not have access to that company.');
                redirect('/company-context');
            }

            set_current_company_context($companyId);
            redirect('/dashboard');
            break;

        case $path === '/dashboard':
            require_role(['admin', 'dispatcher']);
            render('admin-dashboard', [
                'pageTitle' => 'Dashboard',
                'user' => current_user(),
                'summaryCounts' => dashboard_summary_counts(),
                'attentionTasks' => dashboard_attention_tasks(),
                'attentionJobs' => dashboard_attention_jobs(),
                'todaysSchedule' => dashboard_todays_schedule(),
                'activeWorkers' => dashboard_active_workers(),
                'recentlyCompletedJobs' => dashboard_recently_completed_jobs(),
            ]);
            break;

        case $path === '/companies':
            require_auth();

            if (!is_super_admin()) {
                render('errors/403', [
                    'pageTitle' => 'Access denied',
                    'allowedRoles' => ['super_admin'],
                ], 403);
                break;
            }

            if ($method === 'POST') {
                $csrfToken = $_POST['_token'] ?? null;

                if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                    abort(419, 'Session expired', 'The form token is invalid or has expired.');
                }

                $values = company_form_values($_POST);
                $errors = validate_company_form($values);

                if ($errors !== []) {
                    render('companies/form', [
                        'pageTitle' => 'Create Company',
                        'formTitle' => 'Create Company',
                        'formAction' => '/companies',
                        'submitLabel' => 'Create Company',
                        'values' => $values,
                        'errors' => $errors,
                        'companyRecord' => null,
                    ], 422);
                    break;
                }

                $companyId = create_company(save_company_payload($values));
                flash('success', 'Company created successfully.');
                redirect('/companies/' . $companyId);
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            render('companies/index', [
                'pageTitle' => 'Companies',
                'companies' => list_companies(),
                'successMessage' => flash('success'),
            ]);
            break;

        case $path === '/companies/create':
            require_auth();

            if (!is_super_admin()) {
                render('errors/403', [
                    'pageTitle' => 'Access denied',
                    'allowedRoles' => ['super_admin'],
                ], 403);
                break;
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            render('companies/form', [
                'pageTitle' => 'Create Company',
                'formTitle' => 'Create Company',
                'formAction' => '/companies',
                'submitLabel' => 'Create Company',
                'values' => company_form_values([]),
                'errors' => [],
                'companyRecord' => null,
            ]);
            break;

        case preg_match('#^/companies/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_auth();

            $viewer = current_user();
            $companyId = (int) $matches[1];
            $isCurrentCompanyAdmin = $viewer !== null
                && (string) ($viewer['role'] ?? '') === 'admin'
                && (int) ($viewer['active_company_id'] ?? 0) === $companyId;

            if (!is_super_admin() && !$isCurrentCompanyAdmin) {
                render('errors/403', [
                    'pageTitle' => 'Access denied',
                    'allowedRoles' => ['super_admin', 'admin'],
                ], 403);
                break;
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $company = find_company_by_id($companyId);

            if ($company === null) {
                not_found('Company');
            }

            render('companies/show', [
                'pageTitle' => $company['name'],
                'company' => $company,
                'memberships' => list_company_memberships((int) $company['id']),
                'assignableUsers' => is_super_admin($viewer) ? list_all_users_basic() : [],
                'canManageMemberships' => is_super_admin($viewer),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case preg_match('#^/companies/([1-9][0-9]*)/edit$#', $path, $matches) === 1:
            require_auth();

            if (!is_super_admin()) {
                render('errors/403', [
                    'pageTitle' => 'Access denied',
                    'allowedRoles' => ['super_admin'],
                ], 403);
                break;
            }

            $company = find_company_by_id((int) $matches[1]);

            if ($company === null) {
                not_found('Company');
            }

            if ($method === 'GET') {
                render('companies/form', [
                    'pageTitle' => 'Edit Company',
                    'formTitle' => 'Edit Company',
                    'formAction' => '/companies/' . $company['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'values' => company_form_values([], $company),
                    'errors' => [],
                    'companyRecord' => $company,
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $values = company_form_values($_POST);
            $errors = validate_company_form($values, $company);

            if ($errors !== []) {
                render('companies/form', [
                    'pageTitle' => 'Edit Company',
                    'formTitle' => 'Edit Company',
                    'formAction' => '/companies/' . $company['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'values' => $values,
                    'errors' => $errors,
                    'companyRecord' => $company,
                ], 422);
                break;
            }

            update_company((int) $company['id'], save_company_payload($values));
            flash('success', 'Company updated successfully.');
            redirect('/companies/' . $company['id']);
            break;

        case preg_match('#^/companies/([1-9][0-9]*)/status$#', $path, $matches) === 1:
            require_auth();

            if (!is_super_admin()) {
                render('errors/403', [
                    'pageTitle' => 'Access denied',
                    'allowedRoles' => ['super_admin'],
                ], 403);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $company = find_company_by_id((int) $matches[1]);

            if ($company === null) {
                not_found('Company');
            }

            set_company_active_status((int) $company['id'], ($_POST['is_active'] ?? '0') === '1');
            flash('success', 'Company status updated successfully.');
            redirect('/companies/' . $company['id']);
            break;

        case preg_match('#^/companies/([1-9][0-9]*)/memberships$#', $path, $matches) === 1:
            require_auth();

            if (!is_super_admin()) {
                render('errors/403', [
                    'pageTitle' => 'Access denied',
                    'allowedRoles' => ['super_admin'],
                ], 403);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $company = find_company_by_id((int) $matches[1]);

            if ($company === null) {
                not_found('Company');
            }

            $userId = positive_int_or_null($_POST['user_id'] ?? null);
            $role = trim((string) ($_POST['role'] ?? ''));
            $isActive = ($_POST['is_active'] ?? '1') === '1';

            if ($userId === null || !array_key_exists($role, user_role_options())) {
                flash('error', 'Select a valid user and role.');
                redirect('/companies/' . $company['id']);
            }

            $managedUser = find_managed_user_by_id($userId);

            if ($managedUser === null) {
                flash('error', 'The selected user was not found.');
                redirect('/companies/' . $company['id']);
            }

            upsert_company_membership((int) $company['id'], $userId, $role, $isActive);
            flash('success', 'Membership saved successfully.');
            redirect('/companies/' . $company['id']);
            break;

        case preg_match('#^/companies/([1-9][0-9]*)/memberships/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_auth();

            if (!is_super_admin()) {
                render('errors/403', [
                    'pageTitle' => 'Access denied',
                    'allowedRoles' => ['super_admin'],
                ], 403);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $company = find_company_by_id((int) $matches[1]);

            if ($company === null) {
                not_found('Company');
            }

            remove_company_membership((int) $company['id'], (int) $matches[2]);
            flash('success', 'Membership removed successfully.');
            redirect('/companies/' . $company['id']);
            break;

        case $path === '/work':
            require_role(['admin', 'dispatcher', 'worker']);
            $user = current_user();
            render('work/index', [
                'pageTitle' => 'My Work',
                'user' => $user,
                'jobSections' => list_worker_jobs_grouped((int) $user['id']),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case $path === '/customers':
            require_role(['admin', 'dispatcher']);

            if ($method === 'POST') {
                require_active_company_context();
                $csrfToken = $_POST['_token'] ?? null;

                if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                    abort(419, 'Session expired', 'The form token is invalid or has expired.');
                }

                $returnTo = permitted_customer_return_key($_POST['return_to'] ?? null);
                $returnState = is_string($_POST['return_state'] ?? null) ? (string) $_POST['return_state'] : null;
                $values = customer_form_values($_POST);
                $errors = validate_customer_form($values);

                if ($errors !== []) {
                    render('customers/form', [
                        'pageTitle' => 'New Customer',
                        'formTitle' => 'New Customer',
                        'formAction' => '/customers',
                        'submitLabel' => 'Create Customer',
                        'values' => $values,
                        'errors' => $errors,
                        'customer' => null,
                        'returnTo' => $returnTo,
                        'returnState' => $returnState,
                    ], 422);
                    break;
                }

                $customerId = create_customer(save_customer_payload($values));
                flash('success', $returnTo === null
                    ? 'Customer created successfully.'
                    : 'Customer created. Continue filling out the form below.');
                redirect(customer_creation_redirect_path($customerId, $returnTo, $returnState));
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            render('customers/index', [
                'pageTitle' => 'Customers',
                'customers' => all_customers(),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case $path === '/customers/create':
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $returnTo = permitted_customer_return_key($_GET['return_to'] ?? null);
            $returnState = is_string($_GET['return_state'] ?? null) ? (string) $_GET['return_state'] : null;

            render('customers/form', [
                'pageTitle' => 'New Customer',
                'formTitle' => 'New Customer',
                'formAction' => '/customers',
                'submitLabel' => 'Create Customer',
                'values' => customer_form_values([]),
                'errors' => [],
                'customer' => null,
                'returnTo' => $returnTo,
                'returnState' => $returnState,
            ]);
            break;

        case preg_match('#^/customers/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $customer = find_customer_by_id((int) $matches[1]);

            if ($customer === null) {
                not_found('Customer');
            }

            render('customers/show', [
                'pageTitle' => $customer['name'],
                'customer' => $customer,
                'locations' => list_locations_for_customer((int) $customer['id']),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case preg_match('#^/customers/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $deletion = can_delete_customer((int) $matches[1]);

            if (($deletion['customer'] ?? null) === null) {
                not_found('Customer');
            }

            if (!(bool) ($deletion['allowed'] ?? false)) {
                flash('error', (string) $deletion['message']);
                redirect('/customers/' . (int) $matches[1]);
            }

            try {
                if (!delete_customer_record((int) $matches[1])) {
                    flash('error', 'The customer could not be deleted.');
                    redirect('/customers/' . (int) $matches[1]);
                }
            } catch (Throwable $exception) {
                log_route_exception('customers.delete', $exception, [
                    'customer_id' => (int) $matches[1],
                    'company_id' => current_company_id(),
                    'user_id' => current_user()['id'] ?? null,
                    'route' => '/customers/{id}/delete',
                ]);
                flash('error', 'The customer could not be deleted. Please try again.');
                redirect('/customers/' . (int) $matches[1]);
            }

            flash('success', 'Customer deleted successfully.');
            redirect('/customers');
            break;

        case $path === '/locations':
            require_role(['admin', 'dispatcher']);

            if ($method === 'GET') {
                $filterCustomerId = null;
                $selectedCustomer = null;

                if (array_key_exists('customer_id', $_GET) && $_GET['customer_id'] !== '') {
                    $filterCustomerId = positive_int_or_null($_GET['customer_id']);

                    if ($filterCustomerId === null) {
                        not_found('Customer');
                    }

                    $selectedCustomer = find_customer_by_id($filterCustomerId);

                    if ($selectedCustomer === null) {
                        not_found('Customer');
                    }
                }

                render('locations/index', [
                    'pageTitle' => 'Locations',
                    'locations' => list_locations($filterCustomerId),
                    'customers' => all_customers(),
                    'selectedCustomer' => $selectedCustomer,
                    'selectedCustomerId' => $filterCustomerId,
                    'successMessage' => flash('success'),
                    'errorMessage' => flash('error'),
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $values = location_form_values($_POST);
            $activeCompanyId = current_company_id();
            $errors = validate_location_form($values, $activeCompanyId);
            $customers = all_customers();

            if ($errors !== []) {
                render('locations/form', [
                    'pageTitle' => 'Add Location',
                    'formTitle' => 'Add Location',
                    'formAction' => '/locations',
                    'submitLabel' => 'Create Location',
                    'customers' => $customers,
                    'values' => $values,
                    'errors' => $errors,
                    'location' => null,
                ], 422);
                break;
            }

            $locationId = create_location(save_location_payload($values, $activeCompanyId));
            redirect('/locations/' . $locationId);
            break;

        case $path === '/locations/create':
            require_role(['admin', 'dispatcher']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $preselectedCustomerId = null;
            $activeCompanyId = current_company_id();

            if ($activeCompanyId === null) {
                abort(409, 'Active company required', 'Select an active company before creating a location.');
            }

            if (array_key_exists('customer_id', $_GET) && $_GET['customer_id'] !== '') {
                $preselectedCustomerId = positive_int_or_null($_GET['customer_id']);

                if ($preselectedCustomerId === null || find_customer_by_id_in_company($preselectedCustomerId, $activeCompanyId) === null) {
                    not_found('Customer');
                }
            }

            render('locations/form', [
                'pageTitle' => 'Add Location',
                'formTitle' => 'Add Location',
                'formAction' => '/locations',
                'submitLabel' => 'Create Location',
                'customers' => all_customers(),
                'values' => location_form_values([], $preselectedCustomerId),
                'errors' => [],
                'location' => null,
            ]);
            break;

        case preg_match('#^/locations/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $location = find_location_by_id((int) $matches[1]);

            if ($location === null) {
                not_found('Location');
            }

            render('locations/show', [
                'pageTitle' => $location['name'],
                'location' => $location,
                'recentJobs' => recent_jobs_for_location((int) $location['id']),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case preg_match('#^/locations/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $deletion = can_delete_location((int) $matches[1]);

            if (($deletion['location'] ?? null) === null) {
                not_found('Location');
            }

            $location = $deletion['location'];

            if (!(bool) ($deletion['allowed'] ?? false)) {
                flash('error', (string) $deletion['message']);
                redirect('/locations/' . (int) $matches[1]);
            }

            try {
                if (!delete_location_record((int) $matches[1])) {
                    flash('error', 'The location could not be deleted.');
                    redirect('/locations/' . (int) $matches[1]);
                }
            } catch (Throwable $exception) {
                log_route_exception('locations.delete', $exception, [
                    'location_id' => (int) $matches[1],
                    'company_id' => current_company_id(),
                    'user_id' => current_user()['id'] ?? null,
                    'route' => '/locations/{id}/delete',
                ]);
                flash('error', 'The location could not be deleted. Please try again.');
                redirect('/locations/' . (int) $matches[1]);
            }

            flash('success', 'Location deleted successfully.');
            redirect('/customers/' . (int) $location['customer_id']);
            break;

        case preg_match('#^/locations/([1-9][0-9]*)/edit$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            $location = find_location_by_id((int) $matches[1]);

            if ($location === null) {
                not_found('Location');
            }

            $customers = all_customers();

            if ($method === 'GET') {
                render('locations/form', [
                    'pageTitle' => 'Edit Location',
                    'formTitle' => 'Edit Location',
                    'formAction' => '/locations/' . $location['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'customers' => $customers,
                    'values' => [
                        'customer_id' => (int) $location['customer_id'],
                        'name' => (string) $location['name'],
                        'address' => (string) ($location['address_line'] ?? ''),
                        'contact_name' => (string) ($location['contact_name'] ?? ''),
                        'contact_phone' => (string) ($location['contact_phone'] ?? ''),
                        'access_notes' => (string) ($location['notes'] ?? ''),
                        'is_active' => (int) ($location['is_active'] ?? 0) === 1 ? '1' : '0',
                    ],
                    'errors' => [],
                    'location' => $location,
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $values = location_form_values($_POST);
            $activeCompanyId = current_company_id();
            $errors = validate_location_form($values, $activeCompanyId);

            if ($errors !== []) {
                render('locations/form', [
                    'pageTitle' => 'Edit Location',
                    'formTitle' => 'Edit Location',
                    'formAction' => '/locations/' . $location['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'customers' => $customers,
                    'values' => $values,
                    'errors' => $errors,
                    'location' => $location,
                ], 422);
                break;
            }

            update_location((int) $location['id'], save_location_payload($values, $activeCompanyId));
            redirect('/locations/' . $location['id']);
            break;

        case $path === '/materials':
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $viewer = current_user();
            $filters = material_filter_values($_GET);

            render('materials/index', [
                'pageTitle' => 'Materials',
                'viewer' => $viewer,
                'materials' => list_materials($filters),
                'filters' => $filters,
                'stockNavigationItems' => material_stock_navigation_items(),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case $path === '/materials/movements':
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $companyId = current_company_id();

            if ($companyId === null) {
                abort(409, 'Active company required', 'Select an active company before viewing stock movements.');
            }

            $viewer = current_user();
            $filters = material_movement_filter_values($_GET);
            $movementLimit = requested_material_movement_limit($_GET['limit'] ?? null);
            $movementPage = requested_material_movement_page($_GET['page'] ?? null);
            $movementTotal = count_material_movement_history($companyId, null, $filters);
            $movementLastPage = max(1, (int) ceil($movementTotal / $movementLimit));
            $movementPage = min($movementPage, $movementLastPage);
            $movementOffset = ($movementPage - 1) * $movementLimit;

            render('materials/movements', [
                'pageTitle' => 'Material Movements',
                'viewer' => $viewer,
                'materials' => list_materials([]),
                'filters' => $filters,
                'movementLimit' => $movementLimit,
                'movementPage' => $movementPage,
                'movementTotal' => $movementTotal,
                'movementLastPage' => $movementLastPage,
                'movements' => material_movement_history($companyId, null, $filters, $movementLimit, $movementOffset),
                'stockNavigationItems' => material_stock_navigation_items(),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case $path === '/materials/movements/create':
            require_role(['admin', 'dispatcher', 'worker']);

            $viewer = current_user();

            if (!user_can_create_manual_material_movement($viewer)) {
                abort(403, 'Access denied', 'You do not have permission to create manual material movements.');
            }

            $activeCompanyId = current_company_id();

            if ($activeCompanyId === null) {
                abort(409, 'Active company required', 'Select an active company before creating a movement.');
            }

            if ($method === 'POST') {
                $csrfToken = $_POST['_token'] ?? null;

                if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                    abort(419, 'Session expired', 'The form token is invalid or has expired.');
                }

                $values = material_movement_form_values($_POST, $viewer);
                $errors = validate_material_movement_form($values, $viewer, $activeCompanyId);

                if ($errors !== []) {
                    render('materials/movement-form', [
                        'pageTitle' => 'Add Material Movement',
                        'viewer' => $viewer,
                        'materials' => list_materials([]),
                        'values' => $values,
                        'errors' => $errors,
                        'stockNavigationItems' => material_stock_navigation_items(),
                    ], 422);
                    break;
                }

                $occurredAt = user_can_set_material_movement_datetime($viewer) && $values['occurred_at'] !== ''
                    ? (DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $values['occurred_at']) ?: new DateTimeImmutable('now'))->format('Y-m-d H:i:s')
                    : (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');

                create_material_movement([
                    'company_id' => $activeCompanyId,
                    'material_id' => (int) $values['material_id'],
                    'movement_type' => $values['movement_type'],
                    'quantity' => (string) normalize_positive_material_quantity($values['quantity']),
                    'job_id' => null,
                    'job_material_id' => null,
                    'created_by_user_id' => isset($viewer['id']) ? (int) $viewer['id'] : null,
                    'note' => $values['note'],
                    'occurred_at' => $occurredAt,
                ]);
                flash('success', 'Material movement recorded successfully.');
                redirect('/materials/' . (int) $values['material_id']);
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $prefill = [];
            $prefillMaterialId = positive_int_or_null($_GET['material_id'] ?? null);

            if ($prefillMaterialId !== null) {
                $prefill['material_id'] = $prefillMaterialId;
            }

            render('materials/movement-form', [
                'pageTitle' => 'Add Material Movement',
                'viewer' => $viewer,
                'materials' => list_materials([]),
                'values' => material_movement_form_values($prefill, $viewer),
                'errors' => [],
                'stockNavigationItems' => material_stock_navigation_items(),
            ]);
            break;

        case $path === '/materials/inventories':
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $companyId = current_company_id();

            if ($companyId === null) {
                abort(409, 'Active company required', 'Select an active company before viewing inventories.');
            }

            $viewer = current_user();
            $filters = material_inventory_filter_values($_GET);

            render('materials/inventories', [
                'pageTitle' => 'Material Inventory',
                'viewer' => $viewer,
                'filters' => $filters,
                'inventories' => list_material_inventories($companyId, $filters),
                'stockNavigationItems' => material_stock_navigation_items(),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case $path === '/materials/inventories/create':
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();

            if (!user_can_manage_material_inventory($viewer)) {
                abort(403, 'Access denied', 'You do not have permission to start an inventory.');
            }

            $activeCompanyId = current_company_id();

            if ($activeCompanyId === null) {
                abort(409, 'Active company required', 'Select an active company before starting an inventory.');
            }

            try {
                $inventoryId = create_material_inventory($activeCompanyId, (int) $viewer['id']);
                flash('success', 'Inventory started successfully.');
                redirect('/materials/inventories/' . $inventoryId);
            } catch (Throwable $exception) {
                flash('error', safe_error_message($exception->getMessage()));
                redirect('/materials/inventories');
            }
            break;

        case preg_match('#^/materials/inventories/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $companyId = current_company_id();

            if ($companyId === null) {
                abort(409, 'Active company required', 'Select an active company before viewing inventories.');
            }

            $viewer = current_user();
            $inventory = find_material_inventory_by_id($companyId, (int) $matches[1]);

            if ($inventory === null) {
                not_found('Inventory');
            }

            render('materials/inventory-show', [
                'pageTitle' => 'Inventory #' . $inventory['id'],
                'viewer' => $viewer,
                'inventory' => $inventory,
                'lines' => list_material_inventory_lines($companyId, (int) $inventory['id']),
                'lineErrors' => [],
                'submittedValues' => [],
                'stockNavigationItems' => material_stock_navigation_items(),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case preg_match('#^/materials/inventories/([1-9][0-9]*)/save$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $companyId = current_company_id();
            $viewer = current_user();

            if ($companyId === null) {
                abort(409, 'Active company required', 'Select an active company before editing inventories.');
            }

            $inventory = find_material_inventory_by_id($companyId, (int) $matches[1]);

            if ($inventory === null) {
                not_found('Inventory');
            }

            $lines = list_material_inventory_lines($companyId, (int) $inventory['id']);
            $counts = material_inventory_counts_from_request($_POST, $lines);
            $lineErrors = validate_material_inventory_counts($counts, $lines);

            if ($lineErrors !== []) {
                render('materials/inventory-show', [
                    'pageTitle' => 'Inventory #' . $inventory['id'],
                    'viewer' => $viewer,
                    'inventory' => $inventory,
                    'lines' => $lines,
                    'lineErrors' => $lineErrors,
                    'submittedValues' => $counts,
                    'stockNavigationItems' => material_stock_navigation_items(),
                    'successMessage' => flash('success'),
                    'errorMessage' => flash('error'),
                ], 422);
                break;
            }

            $normalizedCounts = [];

            foreach ($counts as $lineId => $value) {
                $normalizedCounts[$lineId] = normalize_material_quantity($value);
            }

            save_material_inventory_counts($companyId, (int) $inventory['id'], $normalizedCounts);
            flash('success', 'Inventory counts saved.');
            redirect('/materials/inventories/' . $inventory['id']);
            break;

        case preg_match('#^/materials/inventories/([1-9][0-9]*)/submit$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $companyId = current_company_id();
            $viewer = current_user();

            if ($companyId === null) {
                abort(409, 'Active company required', 'Select an active company before submitting inventories.');
            }

            try {
                submit_material_inventory($companyId, (int) $matches[1], (int) $viewer['id']);
                flash('success', 'Inventory submitted for approval.');
            } catch (Throwable $exception) {
                flash('error', safe_error_message($exception->getMessage()));
            }

            redirect('/materials/inventories/' . (int) $matches[1]);
            break;

        case preg_match('#^/materials/inventories/([1-9][0-9]*)/approve$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $companyId = current_company_id();
            $viewer = current_user();

            if ($companyId === null) {
                abort(409, 'Active company required', 'Select an active company before approving inventories.');
            }

            try {
                approve_material_inventory($companyId, (int) $matches[1], (int) $viewer['id']);
                flash('success', 'Inventory approved successfully.');
            } catch (Throwable $exception) {
                flash('error', safe_error_message($exception->getMessage()));
            }

            redirect('/materials/inventories/' . (int) $matches[1]);
            break;

        case preg_match('#^/materials/inventories/([1-9][0-9]*)/cancel$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $companyId = current_company_id();

            if ($companyId === null) {
                abort(409, 'Active company required', 'Select an active company before cancelling inventories.');
            }

            cancel_material_inventory($companyId, (int) $matches[1]);
            flash('success', 'Inventory cancelled.');
            redirect('/materials/inventories/' . (int) $matches[1]);
            break;

        case $path === '/materials/create':
            require_role(['admin', 'dispatcher']);

            if ($method === 'POST') {
                $csrfToken = $_POST['_token'] ?? null;

                if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                    abort(419, 'Session expired', 'The form token is invalid or has expired.');
                }

                $values = material_form_values($_POST);
                $activeCompanyId = current_company_id();
                $errors = validate_material_form($values, $activeCompanyId);

                if ($errors !== []) {
                    render('materials/form', [
                        'pageTitle' => 'Create Material',
                        'formTitle' => 'Create Material',
                        'formAction' => '/materials/create',
                        'submitLabel' => 'Create Material',
                        'values' => $values,
                        'errors' => $errors,
                        'material' => null,
                    ], 422);
                    break;
                }

                $materialId = create_material(save_material_payload($values, $activeCompanyId));
                flash('success', 'Material created successfully.');
                redirect('/materials/' . $materialId);
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            if (current_company_id() === null) {
                abort(409, 'Active company required', 'Select an active company before creating a material.');
            }

            render('materials/form', [
                'pageTitle' => 'Create Material',
                'formTitle' => 'Create Material',
                'formAction' => '/materials/create',
                'submitLabel' => 'Create Material',
                'values' => material_form_values([]),
                'errors' => [],
                'material' => null,
            ]);
            break;

        case preg_match('#^/materials/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $companyId = current_company_id();

            if ($companyId === null) {
                abort(409, 'Active company required', 'Select an active company before viewing materials.');
            }

            $viewer = current_user();
            $material = find_material_by_id((int) $matches[1]);

            if ($material === null) {
                not_found('Material');
            }

            $movementLimit = requested_material_movement_limit($_GET['limit'] ?? null);
            $movementPage = requested_material_movement_page($_GET['page'] ?? null);
            $movementTotal = count_material_movements((int) $material['id']);
            $movementLastPage = max(1, (int) ceil($movementTotal / $movementLimit));
            $movementPage = min($movementPage, $movementLastPage);
            $movementOffset = ($movementPage - 1) * $movementLimit;

            render('materials/show', [
                'pageTitle' => $material['name'],
                'viewer' => $viewer,
                'material' => $material,
                'currentStock' => material_current_stock($companyId, (int) $material['id']),
                'latestApprovedInventory' => latest_approved_inventory_line($companyId, (int) $material['id']),
                'movementLimit' => $movementLimit,
                'movementPage' => $movementPage,
                'movementTotal' => $movementTotal,
                'movementLastPage' => $movementLastPage,
                'materialMovements' => list_material_movements((int) $material['id'], $movementLimit, $movementOffset),
                'stockNavigationItems' => material_stock_navigation_items(),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case preg_match('#^/materials/([1-9][0-9]*)/edit$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            $material = find_material_by_id((int) $matches[1]);

            if ($material === null) {
                not_found('Material');
            }

            if ($method === 'GET') {
                render('materials/form', [
                    'pageTitle' => 'Edit Material',
                    'formTitle' => 'Edit Material',
                    'formAction' => '/materials/' . $material['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'values' => material_form_values([], [
                        'name' => (string) $material['name'],
                        'sku' => (string) ($material['sku'] ?? ''),
                        'unit' => (string) $material['unit'],
                        'description' => (string) ($material['description'] ?? ''),
                        'is_device' => (int) ($material['is_device'] ?? 0) === 1 ? '1' : '0',
                        'is_device_accessory' => (int) ($material['is_device_accessory'] ?? 0) === 1 ? '1' : '0',
                        'is_active' => (int) ($material['is_active'] ?? 0) === 1 ? '1' : '0',
                    ]),
                    'errors' => [],
                    'material' => $material,
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $values = material_form_values($_POST);
            $activeCompanyId = current_company_id();
            $errors = validate_material_form($values, $activeCompanyId);

            if ($errors !== []) {
                render('materials/form', [
                    'pageTitle' => 'Edit Material',
                    'formTitle' => 'Edit Material',
                    'formAction' => '/materials/' . $material['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'values' => $values,
                    'errors' => $errors,
                    'material' => $material,
                ], 422);
                break;
            }

            update_material((int) $material['id'], save_material_payload($values, $activeCompanyId));
            flash('success', 'Material updated successfully.');
            redirect('/materials/' . $material['id']);
            break;

        case preg_match('#^/materials/([1-9][0-9]*)/status$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $material = find_material_by_id((int) $matches[1]);

            if ($material === null) {
                not_found('Material');
            }

            $statusValue = (string) ($_POST['is_active'] ?? '');

            if (!in_array($statusValue, ['0', '1'], true)) {
                flash('error', 'Select a valid material status.');
                redirect('/materials/' . $material['id']);
            }

            set_material_active_status((int) $material['id'], $statusValue === '1');
            flash('success', $statusValue === '1' ? 'Material activated successfully.' : 'Material deactivated successfully.');
            redirect('/materials/' . $material['id']);
            break;

        case preg_match('#^/materials/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $deletion = can_delete_material((int) $matches[1]);

            if (($deletion['material'] ?? null) === null) {
                not_found('Material');
            }

            if (!(bool) ($deletion['allowed'] ?? false)) {
                flash('error', (string) $deletion['message']);
                redirect('/materials/' . (int) $matches[1]);
            }

            try {
                if (!delete_material_record((int) $matches[1])) {
                    flash('error', 'The material could not be deleted.');
                    redirect('/materials/' . (int) $matches[1]);
                }
            } catch (Throwable $exception) {
                log_route_exception('materials.delete', $exception, [
                    'material_id' => (int) $matches[1],
                    'company_id' => current_company_id(),
                    'user_id' => current_user()['id'] ?? null,
                    'route' => '/materials/{id}/delete',
                ]);
                flash('error', 'The material could not be deleted. Please try again.');
                redirect('/materials/' . (int) $matches[1]);
            }

            flash('success', 'Material deleted successfully.');
            redirect('/materials');
            break;

        case $path === '/tasks':
            require_role(['admin', 'dispatcher']);

            if ($method === 'POST') {
                $csrfToken = $_POST['_token'] ?? null;

                if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                    abort(419, 'Session expired', 'The form token is invalid or has expired.');
                }

                $values = task_form_values($_POST);
                $errors = validate_task_form($values);

                if ($errors !== []) {
                    render('tasks/form', [
                        'pageTitle' => 'Create Task',
                        'formTitle' => 'Create Task',
                        'formAction' => '/tasks',
                        'submitLabel' => 'Create Task',
                        'customers' => active_customers(),
                        'locations' => task_form_locations($values['customer_id'], $values['location_id']),
                        'locationCatalog' => encoded_form_location_catalog($values['location_id']),
                        'values' => $values,
                        'errors' => $errors,
                        'task' => null,
                        'successMessage' => flash('success'),
                    ], 422);
                    break;
                }

                $createdByUser = current_user();
                $activeCompanyId = current_company_id();

                if ($activeCompanyId === null) {
                    abort(409, 'Active company required', 'Select an active company before creating a task.');
                }

                try {
                    $taskId = create_task(save_task_payload($values, $activeCompanyId, (int) $createdByUser['id']));
                } catch (Throwable $exception) {
                    error_log(sprintf(
                        '[tasks.create] Task creation failed (company_id=%d, user_id=%d): %s',
                        $activeCompanyId,
                        (int) $createdByUser['id'],
                        $exception->getMessage()
                    ));
                    render('tasks/form', [
                        'pageTitle' => 'Create Task',
                        'formTitle' => 'Create Task',
                        'formAction' => '/tasks',
                        'submitLabel' => 'Create Task',
                        'customers' => active_customers(),
                        'locations' => task_form_locations($values['customer_id'], $values['location_id']),
                        'locationCatalog' => encoded_form_location_catalog($values['location_id']),
                        'values' => $values,
                        'errors' => ['task_number' => 'Could not generate a task number. Please try again.'],
                        'task' => null,
                        'successMessage' => flash('success'),
                    ], 422);
                    break;
                }

                flash('success', 'Task created successfully.');
                redirect('/tasks/' . $taskId);
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $filters = task_filter_values($_GET);

            render('tasks/index', [
                'pageTitle' => 'Tasks',
                'tasks' => list_tasks($filters),
                'filters' => $filters,
                'customers' => all_customers(),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case $path === '/tasks/create':
            require_role(['admin', 'dispatcher']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            render('tasks/form', [
                'pageTitle' => 'Create Task',
                'formTitle' => 'Create Task',
                'formAction' => '/tasks',
                'submitLabel' => 'Create Task',
                'customers' => active_customers(),
                'locations' => task_form_locations(task_form_values($_GET)['customer_id'], task_form_values($_GET)['location_id']),
                'locationCatalog' => encoded_form_location_catalog(task_form_values($_GET)['location_id']),
                'values' => task_form_values($_GET),
                'errors' => [],
                'task' => null,
                'successMessage' => flash('success'),
            ]);
            break;

        case preg_match('#^/tasks/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $task = find_task_by_id((int) $matches[1]);

            if ($task === null) {
                not_found('Task');
            }

            render('tasks/show', [
                'pageTitle' => $task['task_number'],
                'task' => $task,
                'linkedJobs' => list_jobs_for_task((int) $task['id']),
                'successMessage' => flash('success'),
                'errorMessage' => flash('error'),
            ]);
            break;

        case preg_match('#^/tasks/([1-9][0-9]*)/edit$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            $task = find_task_by_id((int) $matches[1]);

            if ($task === null) {
                not_found('Task');
            }

            if ($method === 'GET') {
                render('tasks/form', [
                    'pageTitle' => 'Edit Task',
                    'formTitle' => 'Edit Task',
                    'formAction' => '/tasks/' . $task['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'customers' => active_customers(),
                    'locations' => task_form_locations((int) $task['customer_id'], $task['location_id'] !== null ? (int) $task['location_id'] : null),
                    'locationCatalog' => encoded_form_location_catalog($task['location_id'] !== null ? (int) $task['location_id'] : null),
                    'values' => task_form_values([], [
                        'customer_id' => (int) $task['customer_id'],
                        'location_id' => $task['location_id'] !== null ? (int) $task['location_id'] : null,
                        'title' => (string) $task['title'],
                        'description' => (string) ($task['description'] ?? ''),
                        'status' => (string) $task['status'],
                        'priority' => (string) $task['priority'],
                        'requested_date' => (string) ($task['requested_date'] ?? ''),
                        'due_date' => (string) ($task['due_date'] ?? ''),
                    ]),
                    'errors' => [],
                    'task' => $task,
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $values = task_form_values($_POST);
            $errors = validate_task_form($values);

            if ($errors !== []) {
                render('tasks/form', [
                    'pageTitle' => 'Edit Task',
                    'formTitle' => 'Edit Task',
                    'formAction' => '/tasks/' . $task['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'customers' => active_customers(),
                    'locations' => task_form_locations($values['customer_id'], $values['location_id']),
                    'locationCatalog' => encoded_form_location_catalog($values['location_id']),
                    'values' => $values,
                    'errors' => $errors,
                    'task' => $task,
                ], 422);
                break;
            }

            $activeCompanyId = current_company_id();

            if ($activeCompanyId === null) {
                abort(409, 'Active company required', 'Select an active company before updating a task.');
            }

            update_task((int) $task['id'], save_task_payload($values, $activeCompanyId, (int) ($task['created_by_user_id'] ?? current_user()['id'])));
            flash('success', 'Task updated successfully.');
            redirect('/tasks/' . $task['id']);
            break;

        case preg_match('#^/tasks/([1-9][0-9]*)/status$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $task = find_task_by_id((int) $matches[1]);

            if ($task === null) {
                not_found('Task');
            }

            $status = trim((string) ($_POST['status'] ?? ''));

            if (!array_key_exists($status, task_status_options())) {
                flash('success', 'Select a valid task status.');
                redirect('/tasks/' . $task['id']);
            }

            update_task_status((int) $task['id'], $status);
            flash('success', 'Task status updated successfully.');
            redirect('/tasks/' . $task['id']);
            break;

        case preg_match('#^/tasks/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $deletion = can_delete_task((int) $matches[1]);

            if (($deletion['task'] ?? null) === null) {
                not_found('Task');
            }

            if (!(bool) ($deletion['allowed'] ?? false)) {
                flash('error', (string) $deletion['message']);
                redirect('/tasks/' . (int) $matches[1]);
            }

            try {
                if (!delete_task_record((int) $matches[1])) {
                    flash('error', 'The task could not be deleted.');
                    redirect('/tasks/' . (int) $matches[1]);
                }
            } catch (Throwable $exception) {
                log_route_exception('tasks.delete', $exception, [
                    'task_id' => (int) $matches[1],
                    'company_id' => current_company_id(),
                    'user_id' => current_user()['id'] ?? null,
                    'route' => '/tasks/{id}/delete',
                ]);
                flash('error', 'The task could not be deleted. Please try again.');
                redirect('/tasks/' . (int) $matches[1]);
            }

            flash('success', 'Task deleted successfully.');
            redirect('/tasks');
            break;

        case preg_match('#^/tasks/([1-9][0-9]*)/jobs/create$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $task = find_task_by_id((int) $matches[1]);

            if ($task === null) {
                not_found('Task');
            }

            redirect('/jobs/create?task_id=' . $task['id']);
            break;

        case $path === '/jobs':
            require_role(['admin', 'dispatcher']);

            if ($method === 'POST') {
                require_role(['admin', 'dispatcher']);

                $csrfToken = $_POST['_token'] ?? null;

                if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                    abort(419, 'Session expired', 'The form token is invalid or has expired.');
                }

                $values = job_form_values($_POST);
                $errors = validate_job_form($values);

                if ($errors !== []) {
                    render('jobs/form', [
                        'pageTitle' => 'Create Job',
                        'formTitle' => 'Create Job',
                        'formAction' => '/jobs',
                        'taskOptions' => list_tasks(),
                        'submitLabel' => 'Create Job',
                        'customers' => active_customers(),
                        'locations' => task_form_locations($values['customer_id'], $values['location_id']),
                        'locationCatalog' => encoded_form_location_catalog($values['location_id']),
                        'workers' => list_active_workers(),
                        'values' => $values,
                        'errors' => $errors,
                        'job' => null,
                        'taskContext' => $values['task_id'] !== null ? find_task_by_id((int) $values['task_id']) : null,
                        'successMessage' => flash('success'),
                    ], 422);
                    break;
                }

                $createdByUser = current_user();
                $activeCompanyId = current_company_id();

                if ($activeCompanyId === null) {
                    abort(409, 'Active company required', 'Select an active company before creating a job.');
                }

                try {
                    $jobId = create_job(save_job_payload($values, $activeCompanyId, (int) $createdByUser['id']));
                } catch (Throwable $exception) {
                    error_log(sprintf(
                        '[jobs.create] Job creation failed (company_id=%d, user_id=%d): %s',
                        $activeCompanyId,
                        (int) $createdByUser['id'],
                        $exception->getMessage()
                    ));
                    render('jobs/form', [
                        'pageTitle' => 'Create Job',
                        'formTitle' => 'Create Job',
                        'formAction' => '/jobs',
                        'taskOptions' => list_tasks(),
                        'submitLabel' => 'Create Job',
                        'customers' => active_customers(),
                        'locations' => task_form_locations($values['customer_id'], $values['location_id']),
                        'locationCatalog' => encoded_form_location_catalog($values['location_id']),
                        'workers' => list_active_workers(),
                        'values' => $values,
                        'errors' => ['job_number' => 'Could not generate a job number. Please try again.'],
                        'job' => null,
                        'taskContext' => $values['task_id'] !== null ? find_task_by_id((int) $values['task_id']) : null,
                        'successMessage' => flash('success'),
                    ], 422);
                    break;
                }

                flash('success', 'Job created successfully.');
                redirect('/jobs/' . $jobId);
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $user = current_user();
            $filters = job_filter_values($_GET, $user);

            render('jobs/index', [
                'pageTitle' => 'Jobs',
                'jobs' => list_jobs($filters, $user),
                'filters' => $filters,
                'workers' => list_active_workers(),
                'customers' => all_customers(),
                'user' => $user,
                'successMessage' => flash('success'),
            ]);
            break;

        case $path === '/jobs/create':
            require_role(['admin', 'dispatcher']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $defaults = [];
            $preselectedTask = null;

            if (array_key_exists('task_id', $_GET) && $_GET['task_id'] !== '') {
                $taskId = positive_int_or_null($_GET['task_id']);

                if ($taskId === null) {
                    not_found('Task');
                }

                $preselectedTask = find_task_by_id($taskId);

                if ($preselectedTask === null) {
                    not_found('Task');
                }

                $defaults = [
                    'task_id' => (int) $preselectedTask['id'],
                    'customer_id' => (int) $preselectedTask['customer_id'],
                    'location_id' => $preselectedTask['location_id'] !== null ? (int) $preselectedTask['location_id'] : null,
                    'title' => (string) $preselectedTask['title'],
                    'description' => (string) ($preselectedTask['description'] ?? ''),
                    'priority' => (string) $preselectedTask['priority'],
                ];
            }

            render('jobs/form', [
                'pageTitle' => 'Create Job',
                'formTitle' => 'Create Job',
                'formAction' => '/jobs',
                'taskOptions' => list_tasks(),
                'submitLabel' => 'Create Job',
                'customers' => active_customers(),
                'locations' => task_form_locations(job_form_values($_GET, $defaults)['customer_id'], job_form_values($_GET, $defaults)['location_id']),
                'locationCatalog' => encoded_form_location_catalog(job_form_values($_GET, $defaults)['location_id']),
                'workers' => list_active_workers(),
                'values' => job_form_values($_GET, $defaults),
                'errors' => [],
                'job' => null,
                'taskContext' => $preselectedTask,
                'successMessage' => flash('success'),
            ]);
            break;

        case $path === '/jobs/calendar':
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $viewer = current_user();
            $calendarView = requested_calendar_view($_GET['view'] ?? null);
            $todayDate = new DateTimeImmutable('today');
            $selectedDate = requested_calendar_date($_GET['date'] ?? null);
            $selectedMonth = requested_calendar_month($_GET['month'] ?? null);
            $weekAnchorDate = $calendarView === 'month' ? $selectedMonth : $selectedDate;
            $weekStart = $weekAnchorDate->modify('-' . ((int) $weekAnchorDate->format('N') - 1) . ' days');
            $weekEnd = $weekStart->modify('+6 days');
            $monthStart = $selectedMonth->modify('first day of this month');
            $monthEnd = $selectedMonth->modify('last day of this month');
            $monthGridStart = $monthStart->modify('-' . ((int) $monthStart->format('N') - 1) . ' days');
            $monthGridEnd = $monthEnd->modify('+' . (7 - (int) $monthEnd->format('N')) . ' days');
            $queryStart = $calendarView === 'week' ? $weekStart : $monthGridStart;
            $queryEnd = $calendarView === 'week' ? $weekEnd : $monthGridEnd;
            $jobsByDate = [];

            foreach (find_jobs_for_calendar(
                jobs_connection(),
                $queryStart->format('Y-m-d'),
                $queryEnd->format('Y-m-d'),
                $viewer
            ) as $job) {
                $plannedDate = (string) ($job['planned_date'] ?? '');

                if ($plannedDate === '') {
                    continue;
                }

                $jobsByDate[$plannedDate] ??= [];
                $jobsByDate[$plannedDate][] = $job;
            }

            $weekDays = [];
            $weekPeriod = new DatePeriod(
                $weekStart,
                new DateInterval('P1D'),
                $weekEnd->modify('+1 day')
            );

            foreach ($weekPeriod as $day) {
                $dateKey = $day->format('Y-m-d');
                $weekDays[] = [
                    'date' => $day,
                    'date_key' => $dateKey,
                    'is_today' => $dateKey === $todayDate->format('Y-m-d'),
                    'jobs' => $jobsByDate[$dateKey] ?? [],
                ];
            }

            $weekDays = array_values(array_filter(
                $weekDays,
                static function (array $day): bool {
                    $weekdayNumber = (int) $day['date']->format('N');

                    return $weekdayNumber <= 5 || $day['jobs'] !== [];
                }
            ));

            $calendarWeeks = [];
            $week = [];
            $monthGridPeriod = new DatePeriod(
                $monthGridStart,
                new DateInterval('P1D'),
                $monthGridEnd->modify('+1 day')
            );

            foreach ($monthGridPeriod as $day) {
                $dateKey = $day->format('Y-m-d');
                $week[] = [
                    'date' => $day,
                    'date_key' => $dateKey,
                    'is_current_month' => $day->format('Y-m') === $selectedMonth->format('Y-m'),
                    'is_today' => $dateKey === $todayDate->format('Y-m-d'),
                    'jobs' => $jobsByDate[$dateKey] ?? [],
                ];

                if (count($week) === 7) {
                    $calendarWeeks[] = $week;
                    $week = [];
                }
            }

            render('jobs/calendar', [
                'pageTitle' => 'Job Calendar',
                'calendarView' => $calendarView,
                'selectedDate' => $selectedDate,
                'selectedMonth' => $selectedMonth,
                'todayDate' => $todayDate,
                'weekStart' => $weekStart,
                'weekEnd' => $weekEnd,
                'previousWeek' => $weekStart->modify('-7 days'),
                'nextWeek' => $weekStart->modify('+7 days'),
                'previousMonth' => $selectedMonth->modify('-1 month'),
                'nextMonth' => $selectedMonth->modify('+1 month'),
                'weekDays' => $weekDays,
                'weekDayColumnCount' => count($weekDays),
                'calendarWeeks' => $calendarWeeks,
                'unscheduledActiveJobsCount' => count_unscheduled_active_jobs(jobs_connection(), $viewer),
                'weekdayLabels' => array_map(static fn (string $weekday): string => localized_short_weekday_name($weekday), ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']),
                'viewer' => $viewer,
            ]);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/materials$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_record_job_material($viewer, $job)) {
                abort(403, 'Access denied', 'You do not have permission to add materials to this job.');
            }

            $values = job_material_form_values($_POST);
            $errors = validate_job_material_create($values);
            $selectedMaterial = ($values['material_id'] ?? null) !== null
                ? find_material_by_id((int) $values['material_id'])
                : null;

            if ($errors !== []) {
                render_job_show_page($job, $viewer, [
                    'materialUsageValues' => $values,
                    'materialUsageErrors' => $errors,
                    'usedDeviceEditorState' => $selectedMaterial !== null
                        && material_is_device($selectedMaterial)
                        && ($values['entry_type'] ?? 'used') === 'used'
                        ? [
                            'mode' => 'create',
                            'formAction' => '/jobs/' . $job['id'] . '/materials',
                            'material' => $selectedMaterial,
                            'values' => $values,
                            'errors' => $errors,
                            'jobMaterialId' => null,
                        ]
                        : null,
                ], false, 422);
                break;
            }

            try {
                add_job_material_entry(
                    (int) $job['id'],
                    (int) $values['material_id'],
                    (string) $values['entry_type'],
                    (string) normalize_quantity_value($values['quantity']),
                    isset($viewer['id']) ? (int) $viewer['id'] : null,
                    job_material_device_payload($values)
                );
            } catch (Throwable $exception) {
                flash('error', safe_error_message($exception->getMessage()));
                redirect('/jobs/' . $job['id']);
            }
            flash('success', $values['entry_type'] === 'returned'
                ? 'Material return recorded successfully.'
                : 'Material usage recorded successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/materials/([1-9][0-9]*)/edit$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $jobMaterial = find_job_material_by_id((int) $job['id'], (int) $matches[2]);

            if ($jobMaterial === null) {
                not_found('Job material');
            }

            if (!user_can_modify_job_material($viewer, $job)) {
                abort(403, 'Access denied', 'You do not have permission to update this material usage.');
            }

            $isDevice = job_material_is_device($jobMaterial);

            if ($isDevice) {
                $values = job_material_form_values($_POST);
                $values['material_id'] = (int) $jobMaterial['material_id'];
                $values['entry_type'] = (string) $jobMaterial['entry_type'];
                $values['quantity'] = fixed_device_quantity();
                $material = find_material_by_id((int) $jobMaterial['material_id']);
                $errors = validate_job_material_create($values);

                if ($material !== null && isset($errors['material_id'])) {
                    unset($errors['material_id']);
                }

                if ($errors !== []) {
                    render_job_show_page($job, $viewer, [
                        'usedDeviceEditorState' => (string) $jobMaterial['entry_type'] === 'used'
                            ? [
                                'mode' => 'edit',
                                'formAction' => '/jobs/' . $job['id'] . '/materials/' . $jobMaterial['id'] . '/edit',
                                'material' => $material,
                                'values' => $values,
                                'errors' => $errors,
                                'jobMaterialId' => (int) $jobMaterial['id'],
                            ]
                            : null,
                        'materialEditValues' => (string) $jobMaterial['entry_type'] === 'returned'
                            ? [(int) $jobMaterial['id'] => $values]
                            : [],
                        'materialEditErrors' => (string) $jobMaterial['entry_type'] === 'returned'
                            ? [(int) $jobMaterial['id'] => $errors]
                            : [],
                    ], false, 422);
                    break;
                }

                try {
                    $updated = update_job_material_entry(
                        (int) $job['id'],
                        (int) $jobMaterial['id'],
                        (string) $jobMaterial['entry_type'],
                        fixed_device_quantity(),
                        isset($viewer['id']) ? (int) $viewer['id'] : null,
                        job_material_device_payload($values)
                    );
                } catch (Throwable $exception) {
                    flash('error', safe_error_message($exception->getMessage()));
                    redirect('/jobs/' . $job['id']);
                }

                if (!$updated) {
                    flash('error', 'This job material entry could not be updated.');
                    redirect('/jobs/' . $job['id']);
                }
            } else {
                $quantity = trim((string) ($_POST['quantity'] ?? ''));
                $entryType = trim((string) ($_POST['entry_type'] ?? ''));
                $error = validate_job_material_quantity($quantity);
                $typeError = validate_job_material_entry_type($entryType);

                if ($error !== null || $typeError !== null) {
                    render_job_show_page($job, $viewer, [
                        'materialEditValues' => [(int) $jobMaterial['id'] => ['quantity' => $quantity, 'entry_type' => $entryType]],
                        'materialEditErrors' => [(int) $jobMaterial['id'] => ['quantity' => $error, 'entry_type' => $typeError]],
                    ], false, 422);
                    break;
                }

                try {
                    $updated = update_job_material_entry(
                        (int) $job['id'],
                        (int) $jobMaterial['id'],
                        $entryType,
                        (string) normalize_quantity_value($quantity),
                        isset($viewer['id']) ? (int) $viewer['id'] : null
                    );
                } catch (Throwable $exception) {
                    flash('error', safe_error_message($exception->getMessage()));
                    redirect('/jobs/' . $job['id']);
                }

                if (!$updated) {
                    flash('error', 'This job material entry could not be updated.');
                    redirect('/jobs/' . $job['id']);
                }
            }

            flash('success', 'Job material entry updated successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/materials/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $jobMaterial = find_job_material_by_id((int) $job['id'], (int) $matches[2]);

            if ($jobMaterial === null) {
                not_found('Job material');
            }

            if (!user_can_modify_job_material($viewer, $job)) {
                abort(403, 'Access denied', 'You do not have permission to remove this material usage.');
            }

            try {
                if (!delete_job_material((int) $job['id'], (int) $jobMaterial['id'], isset($viewer['id']) ? (int) $viewer['id'] : null)) {
                    flash('error', 'The material usage could not be removed.');
                    redirect('/jobs/' . $job['id']);
                }
            } catch (Throwable $exception) {
                log_route_exception('jobs.materials.delete', $exception, [
                    'job_id' => (int) $job['id'],
                    'job_material_id' => (int) $jobMaterial['id'],
                    'material_id' => (int) $jobMaterial['material_id'],
                    'movement_id' => $jobMaterial['movement_id'] ?? null,
                    'company_id' => current_company_id(),
                    'user_id' => $viewer['id'] ?? null,
                    'job_status' => (string) ($job['status'] ?? ''),
                    'exception_class' => $exception::class,
                    'route' => '/jobs/{jobId}/materials/{id}/delete',
                ]);
                flash('error', 'The material usage could not be removed safely.');
                redirect('/jobs/' . $job['id']);
            }

            flash('success', 'Material usage removed successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/attachments$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_upload_job_attachments($viewer)) {
                abort(403, 'Access denied', 'You do not have permission to upload attachments for this job.');
            }

            $attachmentError = validate_job_attachment_upload($_FILES['attachment'] ?? []);

            if ($attachmentError !== null) {
                render_job_show_page($job, $viewer, [
                    'attachmentError' => $attachmentError,
                ], false, 422);
                break;
            }

            store_uploaded_job_attachment((int) $job['id'], $_FILES['attachment'], (int) $viewer['id']);
            flash('success', 'Attachment uploaded successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/attachments/([1-9][0-9]*)/download$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $viewer = current_user();
            $jobId = (int) $matches[1];
            $job = (($viewer['role'] ?? '') === 'worker')
                ? find_worker_accessible_job_by_id($jobId, $viewer)
                : find_job_by_id($jobId, $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $attachment = find_job_attachment_by_id($jobId, (int) $matches[2]);

            if ($attachment === null) {
                not_found('Attachment');
            }

            send_stored_job_asset($attachment, 'attachment');
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/attachments/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_delete_job_attachments($viewer) || !delete_job_attachment((int) $job['id'], (int) $matches[2])) {
                flash('error', 'The attachment could not be removed.');
                redirect('/jobs/' . $job['id']);
            }

            flash('success', 'Attachment deleted successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/photos$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_upload_job_photos($viewer, $job)) {
                abort(403, 'Access denied', 'You do not have permission to upload photos for this job.');
            }

            handle_job_photo_upload_submission($viewer, $job, false);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/photos/([1-9][0-9]*)/view$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $viewer = current_user();
            $jobId = (int) $matches[1];
            $job = (($viewer['role'] ?? '') === 'worker')
                ? find_worker_accessible_job_by_id($jobId, $viewer)
                : find_job_by_id($jobId, $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $photo = find_job_photo_by_id($jobId, (int) $matches[2]);

            if ($photo === null) {
                not_found('Photo');
            }

            send_stored_job_asset($photo, 'inline');
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/photos/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_delete_job_photos($viewer, $job)) {
                abort(403, 'Access denied', 'This photo can no longer be deleted.');
            }

            if (!delete_job_photo((int) $job['id'], (int) $matches[2])) {
                flash('error', 'The photo could not be removed.');
                redirect('/jobs/' . $job['id']);
            }

            flash('success', 'Photo deleted successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/customer-confirmation$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $jobId = (int) $matches[1];
            $job = (($viewer['role'] ?? '') === 'worker')
                ? find_worker_accessible_job_by_id($jobId, $viewer)
                : find_job_by_id($jobId, $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $values = customer_confirmation_form_values($_POST);
            $errors = validate_customer_confirmation_form($values, $job, $viewer);

            if ($errors !== []) {
                render_job_show_page($job, $viewer, [
                    'customerConfirmationValues' => $values,
                    'customerConfirmationErrors' => $errors,
                ], ((string) ($viewer['role'] ?? '')) === 'worker', 422);
                break;
            }

            create_job_customer_confirmation(
                (int) $job['id'],
                $values['customer_name'],
                $values['customer_email'] !== '' ? $values['customer_email'] : null,
                decoded_customer_confirmation_signature($values['signature_data']),
                (int) $viewer['id']
            );
            flash('success', 'Customer confirmation recorded successfully.');
            redirect(job_detail_route_for_user($viewer, (int) $job['id']));
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/customer-confirmation/signature$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $viewer = current_user();
            $jobId = (int) $matches[1];
            $job = (($viewer['role'] ?? '') === 'worker')
                ? find_worker_accessible_job_by_id($jobId, $viewer)
                : find_job_by_id($jobId, $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $confirmation = find_job_customer_confirmation($jobId);

            if ($confirmation === null) {
                not_found('Customer confirmation');
            }

            send_stored_job_asset(job_customer_confirmation_signature_asset($confirmation), 'inline');
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/customer-confirmation/delete$#', $path, $matches) === 1:
            require_role(['admin']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_delete_job_customer_confirmation($viewer)) {
                abort(403, 'Access denied', 'You do not have permission to remove customer confirmation.');
            }

            if (!delete_job_customer_confirmation((int) $job['id'])) {
                flash('error', 'The customer confirmation could not be removed.');
                redirect('/jobs/' . $job['id']);
            }

            flash('success', 'Customer confirmation removed successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/accounting-email$#', $path, $matches) === 1:
            require_role(['admin']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }
            $csrfToken = $_POST['_token'] ?? null;
            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);
            if ($job === null) {
                not_found('Job');
            }
            if (!accounting_can_manage($viewer, $job)) {
                abort(403, 'Access denied', 'You do not have permission to send this report.');
            }

            try {
                $latest = filter_var($_POST['latest_delivery'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($latest === false) {
                    throw new AccountingDeliveryException('request_conflict');
                }
                accounting_manual_delivery(
                    job_reports_connection(), $viewer, $job, $latest, ($_POST['confirm_resend'] ?? null) === '1'
                );
                flash('success', __('accounting_email.queued'));
            } catch (AccountingDeliveryException $exception) {
                flash('error', __('accounting_email.error.' . $exception->reason));
            } catch (Throwable) {
                error_log('[accounting-email] Unable to enqueue a manual delivery.');
                flash('error', __('accounting_email.error.worker_error'));
            }
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/report$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_generate_job_report($viewer, $job)) {
                abort(403, 'Access denied', 'You do not have permission to generate reports for this job.');
            }

            if (!job_can_generate_report($job)) {
                flash('error', 'Only completed jobs can be reported.');
                redirect('/jobs/' . $job['id']);
            }

            $language = trim((string) ($_POST['language'] ?? ''));
            $languageError = validate_job_report_language($language);

            if ($languageError !== null) {
                flash('error', $languageError);
                redirect('/jobs/' . $job['id']);
            }

            try {
                stream_generated_job_report($job, $language, isset($viewer['id']) ? (int) $viewer['id'] : null);
            } catch (Throwable $exception) {
                log_route_exception('jobs.report.generate', $exception, [
                    'job_id' => (int) $job['id'],
                    'company_id' => (int) ($job['company_id'] ?? 0),
                    'user_id' => $viewer['id'] ?? null,
                    'language' => $language,
                    'route' => '/jobs/{id}/report',
                ]);
                flash('error', 'The report could not be generated. Please try again.');
                redirect('/jobs/' . $job['id']);
            }
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $job = find_job_by_id((int) $matches[1], current_user());

            if ($job === null) {
                not_found('Job');
            }

            render_job_show_page($job, current_user());
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);
            require_active_company_context();

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $deletion = can_delete_job((int) $matches[1], $viewer);

            if (($deletion['job'] ?? null) === null) {
                not_found('Job');
            }

            if (!(bool) ($deletion['allowed'] ?? false)) {
                flash('error', (string) $deletion['message']);
                redirect('/jobs/' . (int) $matches[1]);
            }

            try {
                if (!delete_job_record((int) $matches[1], $viewer)) {
                    flash('error', 'The job could not be deleted.');
                    redirect('/jobs/' . (int) $matches[1]);
                }
            } catch (Throwable $exception) {
                log_route_exception('jobs.delete', $exception, [
                    'job_id' => (int) $matches[1],
                    'company_id' => current_company_id(),
                    'user_id' => $viewer['id'] ?? null,
                    'route' => '/jobs/{id}/delete',
                ]);
                flash('error', 'The job could not be deleted. Please try again.');
                redirect('/jobs/' . (int) $matches[1]);
            }

            flash('success', 'Job deleted successfully.');
            redirect('/jobs');
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/edit$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            $job = find_job_by_id((int) $matches[1], current_user());

            if ($job === null) {
                not_found('Job');
            }

            if ($method === 'GET') {
                render('jobs/form', [
                    'pageTitle' => 'Edit Job',
                    'formTitle' => 'Edit Job',
                    'formAction' => '/jobs/' . $job['id'] . '/edit',
                    'taskOptions' => list_tasks(),
                    'submitLabel' => 'Save Changes',
                    'customers' => active_customers(),
                    'locations' => task_form_locations((int) $job['customer_id'], $job['location_id'] !== null ? (int) $job['location_id'] : null),
                    'locationCatalog' => encoded_form_location_catalog($job['location_id'] !== null ? (int) $job['location_id'] : null),
                    'workers' => list_active_workers(),
                    'values' => job_form_values([], [
                        'task_id' => $job['task_id'] !== null ? (int) $job['task_id'] : null,
                        'customer_id' => (int) $job['customer_id'],
                        'location_id' => $job['location_id'] !== null ? (int) $job['location_id'] : null,
                        'title' => (string) $job['title'],
                        'description' => (string) ($job['description'] ?? ''),
                        'job_type' => (string) $job['job_type'],
                        'report_type' => $job['report_type'],
                        'receipt_method' => $job['receipt_method'],
                        'shipment_number' => $job['shipment_number'],
                        'priority' => (string) $job['priority'],
                        'assigned_user_id' => $job['assigned_user_id'] !== null ? (int) $job['assigned_user_id'] : null,
                        'planned_date' => (string) ($job['planned_date'] ?? ''),
                        'planned_start_time' => $job['planned_start_time'] !== null ? substr((string) $job['planned_start_time'], 0, 5) : '',
                        'estimated_duration_minutes' => $job['estimated_duration_minutes'] !== null ? (string) $job['estimated_duration_minutes'] : '',
                        'internal_notes' => (string) ($job['internal_notes'] ?? ''),
                    ]),
                    'errors' => [],
                    'job' => $job,
                    'taskContext' => $job['task_id'] !== null ? find_task_by_id((int) $job['task_id']) : null,
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $values = job_form_values($_POST, ['report_type' => $job['report_type']]);
            $errors = validate_job_form($values, (string) $job['status']);

            if (job_has_warranty_number($job) !== job_is_warranty($values)) {
                $errors['report_type'] = __('jobs.report.number_type_locked');
                $values['report_type'] = $job['report_type'];
            }

            if ($errors !== []) {
                render('jobs/form', [
                    'pageTitle' => 'Edit Job',
                    'formTitle' => 'Edit Job',
                    'formAction' => '/jobs/' . $job['id'] . '/edit',
                    'taskOptions' => list_tasks(),
                    'submitLabel' => 'Save Changes',
                    'customers' => active_customers(),
                    'locations' => task_form_locations($values['customer_id'], $values['location_id']),
                    'locationCatalog' => encoded_form_location_catalog($values['location_id']),
                    'workers' => list_active_workers(),
                    'values' => $values,
                    'errors' => $errors,
                    'job' => $job,
                    'taskContext' => $values['task_id'] !== null ? find_task_by_id((int) $values['task_id']) : null,
                ], 422);
                break;
            }

            $activeCompanyId = current_company_id();

            if ($activeCompanyId === null) {
                abort(409, 'Active company required', 'Select an active company before updating a job.');
            }

            if (!update_job((int) $job['id'], save_job_payload($values, $activeCompanyId, (int) ($job['created_by_user_id'] ?? current_user()['id']), (string) $job['status']))) {
                flash('error', __('jobs.report.edit_conflict'));
                redirect('/jobs/' . $job['id']);
            }

            flash('success', 'Job updated successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/cancel$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $job = find_job_by_id((int) $matches[1], current_user());

            if ($job === null) {
                not_found('Job');
            }

            cancel_job((int) $job['id']);
            flash('success', 'Job cancelled successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case preg_match('#^/jobs/([1-9][0-9]*)/reactivate$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $job = find_job_by_id((int) $matches[1], current_user());

            if ($job === null) {
                not_found('Job');
            }

            reactivate_job((int) $job['id']);
            flash('success', 'Job reactivated successfully.');
            redirect('/jobs/' . $job['id']);
            break;

        case $path === '/users':
            require_role(['admin']);

            if ($method === 'POST') {
                require_active_company_context();
                $csrfToken = $_POST['_token'] ?? null;

                if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                    abort(419, 'Session expired', 'The form token is invalid or has expired.');
                }

                $actor = current_user();
                $values = user_form_values($_POST);
                $errors = validate_user_form($values, null, $actor);

                if ($errors !== []) {
                    render('users/form', [
                        'pageTitle' => 'Create User',
                        'formTitle' => 'Create User',
                        'formAction' => '/users',
                        'submitLabel' => 'Create User',
                        'values' => $values,
                        'errors' => $errors,
                        'userRecord' => null,
                        'roleFieldLabel' => 'Company Role',
                    ], 422);
                    break;
                }

                $userId = create_user(
                    save_user_payload(
                        $values,
                        true,
                        'worker',
                        is_super_admin($actor) ? ($values['is_active'] === '1' ? 1 : 0) : 1
                    )
                );
                upsert_company_membership((int) current_company_id(), $userId, $values['role'], $values['is_active'] === '1');
                flash('success', 'User created successfully.');
                redirect('/users/' . $userId);
            }

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $filters = user_filter_values($_GET);

            render('users/index', [
                'pageTitle' => 'Users',
                'users' => list_users($filters),
                'filters' => $filters,
                'successMessage' => flash('success'),
            ]);
            break;

        case $path === '/users/create':
            require_role(['admin']);
            require_active_company_context();

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            render('users/form', [
                'pageTitle' => 'Create User',
                'formTitle' => 'Create User',
                'formAction' => '/users',
                'submitLabel' => 'Create User',
                'values' => user_form_values([]),
                'errors' => [],
                'userRecord' => null,
                'roleFieldLabel' => 'Company Role',
            ]);
            break;

        case preg_match('#^/users/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_role(['admin']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $managedUser = find_managed_user_by_id((int) $matches[1]);

            if ($managedUser === null) {
                not_found('User');
            }

            if (!is_super_admin() && (string) ($managedUser['global_role'] ?? '') === 'super_admin') {
                abort(403, 'Access denied', 'You do not have permission to view this user.');
            }

            $memberships = is_super_admin()
                ? list_user_memberships((int) $managedUser['id'])
                : (current_company_id() !== null && ($membership = find_company_membership((int) current_company_id(), (int) $managedUser['id'])) !== null
                    ? [[
                        'company_id' => current_company_id(),
                        'company_name' => current_company_context_label(),
                        'company_is_active' => 1,
                        'role' => $membership['role'],
                        'is_active' => $membership['is_active'],
                        'created_at' => $membership['created_at'],
                        'updated_at' => $membership['updated_at'],
                    ]]
                    : []);

            render('users/show', [
                'pageTitle' => $managedUser['name'],
                'managedUser' => $managedUser,
                'recentJobs' => recent_assigned_jobs_for_user((int) $managedUser['id']),
                'memberships' => $memberships,
                'passwordValues' => ['password' => '', 'password_confirmation' => ''],
                'passwordErrors' => [],
                'successMessage' => flash('success'),
            ]);
            break;

        case preg_match('#^/users/([1-9][0-9]*)/signature$#', $path, $matches) === 1:
            require_role(['admin']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $managedUser = find_managed_user_by_id((int) $matches[1]);

            if ($managedUser === null) {
                not_found('User');
            }

            if (!is_super_admin() && (string) ($managedUser['global_role'] ?? '') === 'super_admin') {
                abort(403, 'Access denied', 'You do not have permission to view this user signature.');
            }

            if (trim((string) ($managedUser['signature_path'] ?? '')) === '') {
                abort(404, 'File not found', 'The requested file is unavailable.');
            }

            send_stored_job_asset(user_signature_asset($managedUser), 'inline');
            break;

        case preg_match('#^/users/([1-9][0-9]*)/edit$#', $path, $matches) === 1:
            require_role(['admin']);
            require_active_company_context();

            $managedUser = find_managed_user_by_id((int) $matches[1]);

            if ($managedUser === null) {
                not_found('User');
            }

            if (!is_super_admin() && (string) ($managedUser['global_role'] ?? '') === 'super_admin') {
                abort(403, 'Access denied', 'You do not have permission to modify this user.');
            }

            $existingMembership = find_company_membership((int) current_company_id(), (int) $managedUser['id']);

            if ($method === 'GET') {
                render('users/form', [
                    'pageTitle' => 'Edit User',
                    'formTitle' => 'Edit User',
                    'formAction' => '/users/' . $managedUser['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'values' => user_form_values([], [
                        'name' => (string) $managedUser['name'],
                        'email' => (string) $managedUser['email'],
                        'role' => (string) ($existingMembership['role'] ?? 'worker'),
                        'is_active' => is_super_admin()
                            ? ((int) ($managedUser['is_active'] ?? 0) === 1 ? '1' : '0')
                            : ((int) ($existingMembership['is_active'] ?? 1) === 1 ? '1' : '0'),
                    ], false),
                    'errors' => [],
                    'userRecord' => $managedUser,
                    'roleFieldLabel' => 'Company Role',
                ]);
                break;
            }

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $values = user_form_values($_POST, [], false);
            $errors = validate_user_form($values, $managedUser, current_user(), $existingMembership);
            $signatureError = validate_user_signature_upload(is_array($_FILES['signature'] ?? null) ? $_FILES['signature'] : []);

            if ($signatureError !== null) {
                $errors['signature'] = $signatureError;
            }

            if ($errors !== []) {
                render('users/form', [
                    'pageTitle' => 'Edit User',
                    'formTitle' => 'Edit User',
                    'formAction' => '/users/' . $managedUser['id'] . '/edit',
                    'submitLabel' => 'Save Changes',
                    'values' => $values,
                    'errors' => $errors,
                    'userRecord' => $managedUser,
                    'roleFieldLabel' => 'Company Role',
                ], 422);
                break;
            }

            update_user(
                (int) $managedUser['id'],
                save_user_payload(
                    $values,
                    false,
                    (string) ($managedUser['global_role'] ?? 'worker'),
                    is_super_admin() ? ($values['is_active'] === '1' ? 1 : 0) : (int) ($managedUser['is_active'] ?? 1)
                )
            );

            $signatureUpload = is_array($_FILES['signature'] ?? null) ? $_FILES['signature'] : [];
            $signatureUploaded = (int) ($signatureUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if ($signatureUploaded) {
                $storedSignature = store_uploaded_user_signature((int) $managedUser['id'], $signatureUpload);
                remove_user_signature_file($managedUser);
                update_user_signature(
                    (int) $managedUser['id'],
                    $storedSignature['storage_path'],
                    $storedSignature['mime_type'],
                    (int) $storedSignature['file_size']
                );
            }

            upsert_company_membership((int) current_company_id(), (int) $managedUser['id'], $values['role'], $values['is_active'] === '1');
            flash('success', 'User updated successfully.');
            redirect('/users/' . $managedUser['id']);
            break;

        case preg_match('#^/users/([1-9][0-9]*)/password$#', $path, $matches) === 1:
            require_role(['admin']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $managedUser = find_managed_user_by_id((int) $matches[1]);

            if ($managedUser === null) {
                not_found('User');
            }

            if (!is_super_admin() && (string) ($managedUser['global_role'] ?? '') === 'super_admin') {
                abort(403, 'Access denied', 'You do not have permission to modify this user.');
            }

            [$passwordValues, $passwordErrors] = validate_password_reset_form($_POST);

            if ($passwordErrors !== []) {
                render('users/show', [
                    'pageTitle' => $managedUser['name'],
                    'managedUser' => $managedUser,
                    'recentJobs' => recent_assigned_jobs_for_user((int) $managedUser['id']),
                    'memberships' => is_super_admin() ? list_user_memberships((int) $managedUser['id']) : [],
                    'passwordValues' => $passwordValues,
                    'passwordErrors' => $passwordErrors,
                    'successMessage' => null,
                ], 422);
                break;
            }

            update_user_password(
                (int) $managedUser['id'],
                password_hash((string) $passwordValues['password'], PASSWORD_DEFAULT)
            );
            flash('success', 'Password reset successfully.');
            redirect('/users/' . $managedUser['id']);
            break;

        case $path === '/work/jobs':
            require_role(['admin', 'dispatcher', 'worker']);
            redirect('/work');
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'GET') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            render_job_show_page($job, $viewer, [], true);
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)/materials$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_record_job_material($viewer, $job)) {
                abort(403, 'Access denied', 'You do not have permission to add materials to this job.');
            }

            $values = job_material_form_values($_POST);
            $errors = validate_job_material_create($values);
            $selectedMaterial = ($values['material_id'] ?? null) !== null
                ? find_material_by_id((int) $values['material_id'])
                : null;

            if ($errors !== []) {
                render_job_show_page($job, $viewer, [
                    'materialUsageValues' => $values,
                    'materialUsageErrors' => $errors,
                    'usedDeviceEditorState' => $selectedMaterial !== null
                        && material_is_device($selectedMaterial)
                        && ($values['entry_type'] ?? 'used') === 'used'
                        ? [
                            'mode' => 'create',
                            'formAction' => '/work/jobs/' . $job['id'] . '/materials',
                            'material' => $selectedMaterial,
                            'values' => $values,
                            'errors' => $errors,
                            'jobMaterialId' => null,
                        ]
                        : null,
                ], true, 422);
                break;
            }

            try {
                add_job_material_entry(
                    (int) $job['id'],
                    (int) $values['material_id'],
                    (string) $values['entry_type'],
                    (string) normalize_quantity_value($values['quantity']),
                    isset($viewer['id']) ? (int) $viewer['id'] : null,
                    job_material_device_payload($values)
                );
            } catch (Throwable $exception) {
                flash('error', safe_error_message($exception->getMessage()));
                redirect('/work/jobs/' . $job['id']);
            }
            flash('success', $values['entry_type'] === 'returned'
                ? 'Material return recorded successfully.'
                : 'Material usage recorded successfully.');
            redirect('/work/jobs/' . $job['id']);
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)/materials/([1-9][0-9]*)/edit$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $jobMaterial = find_job_material_by_id((int) $job['id'], (int) $matches[2]);

            if ($jobMaterial === null) {
                not_found('Job material');
            }

            if (!user_can_modify_job_material($viewer, $job)) {
                abort(403, 'Access denied', 'This material usage can no longer be updated.');
            }

            $isDevice = job_material_is_device($jobMaterial);

            if ($isDevice) {
                $values = job_material_form_values($_POST);
                $values['material_id'] = (int) $jobMaterial['material_id'];
                $values['entry_type'] = (string) $jobMaterial['entry_type'];
                $values['quantity'] = fixed_device_quantity();
                $material = find_material_by_id((int) $jobMaterial['material_id']);
                $errors = validate_job_material_create($values);

                if ($material !== null && isset($errors['material_id'])) {
                    unset($errors['material_id']);
                }

                if ($errors !== []) {
                    render_job_show_page($job, $viewer, [
                        'usedDeviceEditorState' => (string) $jobMaterial['entry_type'] === 'used'
                            ? [
                                'mode' => 'edit',
                                'formAction' => '/work/jobs/' . $job['id'] . '/materials/' . $jobMaterial['id'] . '/edit',
                                'material' => $material,
                                'values' => $values,
                                'errors' => $errors,
                                'jobMaterialId' => (int) $jobMaterial['id'],
                            ]
                            : null,
                        'materialEditValues' => (string) $jobMaterial['entry_type'] === 'returned'
                            ? [(int) $jobMaterial['id'] => $values]
                            : [],
                        'materialEditErrors' => (string) $jobMaterial['entry_type'] === 'returned'
                            ? [(int) $jobMaterial['id'] => $errors]
                            : [],
                    ], true, 422);
                    break;
                }

                try {
                    $updated = update_job_material_entry(
                        (int) $job['id'],
                        (int) $jobMaterial['id'],
                        (string) $jobMaterial['entry_type'],
                        fixed_device_quantity(),
                        isset($viewer['id']) ? (int) $viewer['id'] : null,
                        job_material_device_payload($values)
                    );
                } catch (Throwable $exception) {
                    flash('error', safe_error_message($exception->getMessage()));
                    redirect('/work/jobs/' . $job['id']);
                }

                if (!$updated) {
                    flash('error', 'This job material entry could not be updated.');
                    redirect('/work/jobs/' . $job['id']);
                }
            } else {
                $quantity = trim((string) ($_POST['quantity'] ?? ''));
                $entryType = trim((string) ($_POST['entry_type'] ?? ''));
                $error = validate_job_material_quantity($quantity);
                $typeError = validate_job_material_entry_type($entryType);

                if ($error !== null || $typeError !== null) {
                    render_job_show_page($job, $viewer, [
                        'materialEditValues' => [(int) $jobMaterial['id'] => ['quantity' => $quantity, 'entry_type' => $entryType]],
                        'materialEditErrors' => [(int) $jobMaterial['id'] => ['quantity' => $error, 'entry_type' => $typeError]],
                    ], true, 422);
                    break;
                }

                try {
                    $updated = update_job_material_entry(
                        (int) $job['id'],
                        (int) $jobMaterial['id'],
                        $entryType,
                        (string) normalize_quantity_value($quantity),
                        isset($viewer['id']) ? (int) $viewer['id'] : null
                    );
                } catch (Throwable $exception) {
                    flash('error', safe_error_message($exception->getMessage()));
                    redirect('/work/jobs/' . $job['id']);
                }

                if (!$updated) {
                    flash('error', 'This job material entry could not be updated.');
                    redirect('/work/jobs/' . $job['id']);
                }
            }
            flash('success', 'Job material entry updated successfully.');
            redirect('/work/jobs/' . $job['id']);
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)/materials/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $jobMaterial = find_job_material_by_id((int) $job['id'], (int) $matches[2]);

            if ($jobMaterial === null) {
                not_found('Job material');
            }

            if (!user_can_modify_job_material($viewer, $job)) {
                abort(403, 'Access denied', 'This material usage can no longer be removed.');
            }

            try {
                if (!delete_job_material((int) $job['id'], (int) $jobMaterial['id'], isset($viewer['id']) ? (int) $viewer['id'] : null)) {
                    flash('error', 'The material usage could not be removed.');
                    redirect('/work/jobs/' . $job['id']);
                }
            } catch (Throwable $exception) {
                log_route_exception('work.jobs.materials.delete', $exception, [
                    'job_id' => (int) $job['id'],
                    'job_material_id' => (int) $jobMaterial['id'],
                    'material_id' => (int) $jobMaterial['material_id'],
                    'movement_id' => $jobMaterial['movement_id'] ?? null,
                    'company_id' => current_company_id(),
                    'user_id' => $viewer['id'] ?? null,
                    'job_status' => (string) ($job['status'] ?? ''),
                    'exception_class' => $exception::class,
                    'route' => '/work/jobs/{jobId}/materials/{id}/delete',
                ]);
                flash('error', 'The material usage could not be removed safely.');
                redirect('/work/jobs/' . $job['id']);
            }

            flash('success', 'Material usage removed successfully.');
            redirect('/work/jobs/' . $job['id']);
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)/photos$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_upload_job_photos($viewer, $job)) {
                abort(403, 'Access denied', 'You do not have permission to upload photos for this job.');
            }

            handle_job_photo_upload_submission($viewer, $job, true);
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)/photos/([1-9][0-9]*)/delete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!user_can_delete_job_photos($viewer, $job)) {
                abort(403, 'Access denied', 'This photo can no longer be deleted.');
            }

            if (!delete_job_photo((int) $job['id'], (int) $matches[2])) {
                flash('error', 'The photo could not be removed.');
                redirect('/work/jobs/' . $job['id']);
            }

            flash('success', 'Photo deleted successfully.');
            redirect('/work/jobs/' . $job['id']);
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)/start$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!worker_can_start_job($job)) {
                flash('error', 'This job cannot be started in its current state.');
                redirect('/work/jobs/' . $matches[1]);
            }

            if (!start_worker_job((int) $job['id'], (int) $viewer['id'], (string) $viewer['role'])) {
                flash('error', 'The job could not be started.');
                redirect('/work/jobs/' . $matches[1]);
            }

            flash('success', 'Job started successfully.');
            redirect('/work/jobs/' . $matches[1]);
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)/complete$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            if (!worker_can_complete_job($job)) {
                flash('error', 'Only in-progress jobs can be completed.');
                redirect('/work/jobs/' . $matches[1]);
            }

            $reportErrors = validate_job_report_fields($job, true);
            if ($reportErrors !== []) {
                flash('error', reset($reportErrors));
                redirect('/work/jobs/' . $matches[1]);
            }

            if (!complete_worker_job((int) $job['id'], (int) $viewer['id'], (string) $viewer['role'])) {
                flash('error', 'The job could not be completed.');
                redirect('/work/jobs/' . $matches[1]);
            }

            flash('success', 'Job completed successfully.');
            redirect('/work/jobs/' . $matches[1]);
            break;

        case preg_match('#^/work/jobs/([1-9][0-9]*)/notes$#', $path, $matches) === 1:
            require_role(['admin', 'dispatcher', 'worker']);

            if ($method !== 'POST') {
                abort(405, 'Method not allowed', 'The requested method is not supported for this route.');
            }

            $csrfToken = $_POST['_token'] ?? null;

            if (!verify_csrf_token(is_string($csrfToken) ? $csrfToken : null)) {
                abort(419, 'Session expired', 'The form token is invalid or has expired.');
            }

            $viewer = current_user();
            $job = find_worker_accessible_job_by_id((int) $matches[1], $viewer);

            if ($job === null) {
                not_found('Job');
            }

            $noteValue = worker_job_note_value($_POST);
            $noteError = validate_worker_job_note($noteValue);

            if ($noteError !== null) {
                render_job_show_page($job, $viewer, [
                    'noteValue' => $noteValue,
                    'noteError' => $noteError,
                ], true, 422);
                break;
            }

            create_job_note((int) $job['id'], isset($viewer['id']) ? (int) $viewer['id'] : null, $noteValue);
            flash('success', 'Job note added successfully.');
            redirect('/work/jobs/' . $matches[1]);
            break;

        case $path === '/error':
            render('error', [
                'pageTitle' => 'Error',
                'heading' => 'Example error page',
                'message' => safe_error_message('This is a sample error page for layout and messaging checks.'),
                'statusCode' => 500,
                'details' => 'Triggered from /error for demonstration purposes.',
            ], 500);
            break;

        default:
            render('error', [
                'pageTitle' => 'Page not found',
                'heading' => 'Page not found',
                'message' => is_debug()
                    ? 'The requested route does not exist.'
                    : 'The page you requested could not be found.',
                'statusCode' => 404,
                'details' => 'No route matched path: ' . $path,
            ], 404);
            break;
    }
} catch (Throwable $exception) {
    $isDatabaseException = $exception instanceof PDOException;

    render('error', [
        'pageTitle' => 'Application error',
        'heading' => 'Application error',
        'message' => $isDatabaseException
            ? 'A service dependency is temporarily unavailable. Please try again later.'
            : safe_error_message($exception->getMessage()),
        'statusCode' => 500,
        'details' => $isDatabaseException ? null : $exception,
    ], 500);
}
