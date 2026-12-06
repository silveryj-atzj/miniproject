<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician', 'Admin');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$woId          = strtoupper(post('work_order_id'));
$initialStatus = post('initial_status', 'Draft');
if (!in_array($initialStatus, ['Draft', 'Unpaid'], true)) {
    $initialStatus = 'Draft';
}

if ($woId === '') {
    ajax_response('error', 'Work Order ID is required.');
}

try {
    $inv = generate_invoice_for_work_order($_db, $woId, $initialStatus);
    if (!$inv) {
        ajax_response('error', "Work Order {$woId} not found.");
    }

    ajax_response('success', "Invoice {$inv->InvoiceID} ready ({$inv->PaymentStatus}).", [
        'invoice_id'     => $inv->InvoiceID,
        'payment_status' => $inv->PaymentStatus,
        'grand_total'    => (float) $inv->GrandTotal,
    ]);
} catch (Throwable $e) {
    ajax_response('error', 'Failed to generate invoice: ' . $e->getMessage());
}
