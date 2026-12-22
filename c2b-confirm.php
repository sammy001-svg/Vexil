<?php
/**
 * VEXIL - Paybill (C2B) confirmation endpoint
 * ---------------------------------------------------------------------------
 * Safaricom POSTs here for every payment made to our Paybill, once the URL
 * has been registered from Admin > Integrations > "Register Paybill
 * confirmations". The file name avoids the words Safaricom refuses in C2B
 * URLs ("mpesa", "safaricom" ...).
 *
 *   ?type=validation    asked before the payment completes - we always accept,
 *                       because a donor typing a slightly wrong account number
 *                       should still be able to pay; staff can match it later
 *   ?type=confirmation  the payment has completed - stored in mpesa_c2b and
 *                       matched to the donor's registration fee
 *
 * Every request must carry ?key=<c2b_key>. Safaricom cannot sign its calls,
 * so the unguessable key in the registered URL is what stops a stranger
 * posting a fake "payment". Requests without it are acknowledged (so nothing
 * learns anything) and ignored. Every body is logged to storage/logs/c2b.log.
 */

require_once __DIR__ . '/includes/bootstrap.php';

function c2b_ack($desc = 'Accepted')
{
    header('Content-Type: application/json');
    echo json_encode(array('ResultCode' => '0', 'ResultDesc' => $desc));
    exit;
}

$type = isset($_GET['type']) && $_GET['type'] === 'validation' ? 'validation' : 'confirmation';
$key  = isset($_GET['key']) ? (string) $_GET['key'] : '';
$raw  = (string) file_get_contents('php://input');

$logDir = STORAGE_PATH . '/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
$log = function ($line) use ($logDir) {
    @file_put_contents($logDir . '/c2b.log', '[' . gmdate('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND);
};

$log(strtoupper($type) . ' from=' . client_ip() . ' body=' . ($raw !== '' ? $raw : '(empty)'));

if (!manual_pay_installed()) {
    $log('ignored: migration 007 not applied');
    c2b_ack();
}
if ($key === '' || !hash_equals(c2b_key(), $key)) {
    $log('ignored: bad or missing key');
    c2b_ack();
}
if ($type === 'validation') {
    c2b_ack('Accepted');
}

$data = json_decode($raw, true);
if (!is_array($data) || empty($data['TransID'])) {
    $log('ignored: unrecognised payload');
    c2b_ack();
}

try {
    $outcome = c2b_record($data, $raw);
    $log('TransID ' . $data['TransID'] . ': ' . $outcome);
} catch (Exception $e) {
    $log('ERROR ' . $e->getMessage());
    error_log('Vexil C2B confirmation failed: ' . $e->getMessage());
}

c2b_ack('Accepted');

