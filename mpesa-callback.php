<?php
/**
 * VEXIL - M-Pesa STK Push callback
 * ---------------------------------------------------------------------------
 * Safaricom POSTs the outcome of every STK Push here. This endpoint is public
 * by necessity: Safaricom cannot authenticate, and it does not retry on error.
 *
 * Because it is public, it is written defensively:
 *   - it never trusts the amount or the phone number in the callback; the
 *     authoritative figures are the ones we stored when we sent the push
 *   - it matches on CheckoutRequestID, which only Safaricom and we know
 *   - it is idempotent: a repeated callback for a settled payment is ignored
 *   - it always answers 200 with the acknowledgement Safaricom expects, so
 *     Safaricom does not queue retries against us
 *   - every raw body is written to storage/logs/mpesa-callback.log
 *
 * Whitelist this exact URL in the Daraja portal. It must be public HTTPS.
 */

require_once __DIR__ . '/includes/bootstrap.php';

// Always answer Safaricom the same way, whatever happens on our side.
function mpesa_ack($note = 'Accepted')
{
    header('Content-Type: application/json');
    echo json_encode(array('ResultCode' => 0, 'ResultDesc' => $note));
    exit;
}

$raw = file_get_contents('php://input');

// --- Log every delivery, successful or not -------------------------------
$logDir = STORAGE_PATH . '/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
@file_put_contents(
    $logDir . '/mpesa-callback.log',
    sprintf("[%s] from=%s body=%s\n", gmdate('Y-m-d H:i:s'), client_ip(),
        $raw !== '' ? $raw : '(empty)'),
    FILE_APPEND
);

if ($raw === '' || $raw === false) {
    mpesa_ack('Empty body ignored');
}

$data = json_decode($raw, true);
if (!is_array($data) || !isset($data['Body']['stkCallback'])) {
    mpesa_ack('Unrecognised payload ignored');
}

$cb        = $data['Body']['stkCallback'];
$checkout  = isset($cb['CheckoutRequestID']) ? (string) $cb['CheckoutRequestID'] : '';
$resultRaw = isset($cb['ResultCode']) ? $cb['ResultCode'] : null;
$resultTxt = isset($cb['ResultDesc']) ? (string) $cb['ResultDesc'] : '';

if ($checkout === '') {
    mpesa_ack('No CheckoutRequestID');
}

$payment = payment_by_checkout($checkout);
if (!$payment) {
    // Not one of ours, or the push record was deleted. Acknowledge anyway.
    @file_put_contents($logDir . '/mpesa-callback.log',
        sprintf("[%s] NO MATCH for CheckoutRequestID %s\n", gmdate('Y-m-d H:i:s'), $checkout),
        FILE_APPEND);
    mpesa_ack('Unknown transaction');
}

// Idempotency: Safaricom can deliver the same callback more than once.
if ($payment['status'] === 'paid') {
    mpesa_ack('Already settled');
}

$resultCode = ($resultRaw === null || $resultRaw === '') ? 9999 : (int) $resultRaw;

if ($resultCode === 0) {
    $items   = mpesa_callback_items($cb);
    $receipt = isset($items['MpesaReceiptNumber']) ? (string) $items['MpesaReceiptNumber'] : null;

    // Sanity-check the amount Safaricom reports against what we asked for.
    // A mismatch is recorded for staff but never blocks the donor, because
    // the money has genuinely moved.
    if (isset($items['Amount'])) {
        $paidKes = (int) round((float) $items['Amount']);
        if ($paidKes !== (int) $payment['amount_kes']) {
            audit('payment.amount_mismatch', 'payment', $payment['id'], array(
                'expected_kes' => (int) $payment['amount_kes'],
                'received_kes' => $paidKes,
                'receipt'      => $receipt,
            ));
        }
    }

    payment_mark_paid($payment['id'], $receipt, $raw);
    mpesa_ack('Payment recorded');
}

payment_mark_failed($payment['id'], $resultCode, $resultTxt, $raw);
mpesa_ack('Result recorded');
