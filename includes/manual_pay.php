<?php
/**
 * VEXIL - manual Paybill payments
 * ---------------------------------------------------------------------------
 * Alongside the STK prompt, a donor may pay the registration fee themselves
 * from the M-Pesa menu:
 *
 *     Lipa na M-Pesa > Pay Bill > Business no. <our paybill>
 *                              > Account no.  <their reference, VX-APP-...>
 *                              > Amount       <the fee>
 *
 * and then type the transaction code from Safaricom's SMS into their payment
 * page. That code is verified in one of two ways:
 *
 *   1. AUTOMATIC - Safaricom POSTs every Paybill payment to c2b-confirm.php
 *      (registered with Daraja's C2B "register URL" API). Each one is stored
 *      in mpesa_c2b. A code that matches a stored payment of at least the
 *      fee settles the registration on the spot. A payment that arrives with
 *      a recognisable account number settles even if the donor never types
 *      the code in.
 *
 *   2. STAFF - a code Safaricom has not reported (C2B not registered yet, or
 *      the confirmation is still in flight) waits in Admin > Registration
 *      Fees > To verify, where staff confirm it against the M-Pesa statement
 *      or reject it with a reason the donor sees.
 *
 * Guarantees
 *   - a transaction code can settle exactly one payment (unique key, plus
 *     the claim on mpesa_c2b.payment_id is a conditional UPDATE)
 *   - an underpayment never settles automatically
 *   - nothing here trusts the donor: the code only counts once Safaricom or
 *     a member of staff has vouched for it
 */

/** Most code submissions allowed on one payment before staff must step in. */
if (!defined('MANUAL_PAY_MAX_ATTEMPTS')) {
    define('MANUAL_PAY_MAX_ATTEMPTS', 6);
}

// ---------------------------------------------------------------------------
// Configuration
// ---------------------------------------------------------------------------

/** True once migration 007 is in place. */
function manual_pay_installed()
{
    return column_exists('payments', 'manual_code') && table_exists('mpesa_c2b');
}

/**
 * The Paybill number donors pay into. An explicit setting wins; otherwise the
 * Daraja shortcode, when the account is a Paybill.
 */
function manual_paybill_number()
{
    $explicit = preg_replace('/\D/', '', (string) setting('manual_paybill', ''));
    if ($explicit !== '') {
        return $explicit;
    }
    if (cred('MPESA_TYPE', 'paybill') === 'paybill') {
        return preg_replace('/\D/', '', (string) cred('MPESA_SHORTCODE', ''));
    }
    return '';
}

/** Name shown beside the Paybill so the donor can recognise it on the confirmation screen. */
function manual_paybill_name()
{
    $name = trim((string) setting('manual_paybill_name', ''));
    return $name !== '' ? $name : (string) setting('site_name', APP_NAME);
}

/** True when the manual option should be offered to donors. */
function manual_pay_enabled()
{
    return manual_pay_installed()
        && setting('manual_pay_enabled', '1') === '1'
        && manual_paybill_number() !== '';
}

/** Why the manual option is not offered, for the admin panel. */
function manual_pay_unavailable_reason()
{
    if (!manual_pay_installed()) {
        return 'Import sql/migrations/007_manual_payments.sql (or re-open install.php).';
    }
    if (setting('manual_pay_enabled', '1') !== '1') {
        return 'Paybill payments are switched off in Admin > Settings.';
    }
    if (manual_paybill_number() === '') {
        return 'No Paybill number is set. Enter it in Admin > Settings > Registration fees.';
    }
    return null;
}

/**
 * The account number a donor types for this payment: their application
 * reference (VX-APP-...) when there is one, otherwise the payment reference.
 */
function payment_account_ref(array $payment)
{
    if (!empty($payment['application_id'])) {
        $ref = scalar('SELECT reference FROM applications WHERE id = ?', array((int) $payment['application_id']));
        if ($ref) {
            return (string) $ref;
        }
    }
    return (string) $payment['reference'];
}

/** Compare account references the way a donor might type them: no case, no dashes or spaces. */
function ref_key($ref)
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $ref));
}

// ---------------------------------------------------------------------------
// Transaction codes
// ---------------------------------------------------------------------------

/**
 * Pull an M-Pesa transaction code out of whatever the donor pasted - the bare
 * code, the code with spaces, or the whole confirmation SMS.
 *
 * Codes are 10 characters, upper-case letters and digits, and always contain
 * at least one of each (e.g. SLK4H7XQ2P).
 *
 * @return string|null
 */
function mpesa_code_extract($raw)
{
    $raw = strtoupper(trim((string) $raw));
    if ($raw === '') {
        return null;
    }

    $compact = preg_replace('/[\s\-]/', '', $raw);
    if (mpesa_code_valid($compact)) {
        return $compact;
    }

    // A pasted SMS: "SLK4H7XQ2P Confirmed. Ksh1,500.00 sent to ..."
    if (preg_match_all('/\b[A-Z0-9]{10}\b/', $raw, $m)) {
        foreach ($m[0] as $candidate) {
            if (mpesa_code_valid($candidate)) {
                return $candidate;
            }
        }
    }
    return null;
}

function mpesa_code_valid($code)
{
    return is_string($code)
        && preg_match('/^[A-Z0-9]{10}$/', $code)
        && preg_match('/[A-Z]/', $code)
        && preg_match('/\d/', $code);
}

/** True when this code is already attached to a different payment. */
function mpesa_code_in_use($code, $exceptPaymentId = 0)
{
    return (bool) scalar(
        'SELECT 1 FROM payments
          WHERE (manual_code = ? OR mpesa_receipt = ?) AND id <> ? LIMIT 1',
        array($code, $code, (int) $exceptPaymentId)
    );
}

// ---------------------------------------------------------------------------
// C2B records (what Safaricom has confirmed)
// ---------------------------------------------------------------------------

function c2b_find($transId)
{
    return one('SELECT * FROM mpesa_c2b WHERE trans_id = ? LIMIT 1', array((string) $transId));
}

/** Unmatched Paybill payments, newest first, for the admin panel. */
function c2b_unmatched($limit = 20)
{
    if (!manual_pay_installed()) {
        return array();
    }
    return all('SELECT * FROM mpesa_c2b WHERE payment_id IS NULL ORDER BY id DESC LIMIT ' . (int) $limit);
}

/**
 * Claim a C2B record for a payment. Conditional, so two requests racing for
 * the same code cannot both win.
 */
function c2b_claim($c2bId, $paymentId)
{
    $st = q('UPDATE mpesa_c2b SET payment_id = ?, matched_at = UTC_TIMESTAMP()
              WHERE id = ? AND payment_id IS NULL',
        array((int) $paymentId, (int) $c2bId));
    return $st->rowCount() === 1;
}

/** Unpaid registration payment whose account reference matches a typed bill reference. */
function payment_by_account_ref($billRef)
{
    $key = ref_key($billRef);
    if ($key === '') {
        return null;
    }
    return one(
        'SELECT p.* FROM payments p
           LEFT JOIN applications a ON a.id = p.application_id
          WHERE p.status <> "paid"
            AND (REPLACE(UPPER(p.reference), "-", "") = ? OR REPLACE(UPPER(a.reference), "-", "") = ?)
          ORDER BY p.id DESC LIMIT 1',
        array($key, $key)
    );
}

/**
 * Settle a payment from a confirmed C2B record. Returns true when settled.
 * Records why not in $why otherwise.
 */
function c2b_settle(array $c2b, array $payment, &$why = null)
{
    $why = '';
    if ($payment['status'] === 'paid') {
        $why = 'Payment already settled.';
        return false;
    }
    if (!empty($c2b['payment_id']) && (int) $c2b['payment_id'] !== (int) $payment['id']) {
        $why = 'That M-Pesa transaction has already been used for another payment.';
        return false;
    }
    if ((int) $c2b['amount_kes'] < (int) $payment['amount_kes']) {
        $why = 'Safaricom reports KES ' . number_format((int) $c2b['amount_kes']) . ' for this code, less than the '
             . 'KES ' . number_format((int) $payment['amount_kes']) . ' fee.';
        update_row('mpesa_c2b', array('note' => substr($why, 0, 255)), 'id = ?', array((int) $c2b['id']));
        return false;
    }
    if (empty($c2b['payment_id']) && !c2b_claim($c2b['id'], $payment['id'])) {
        $why = 'That M-Pesa transaction has just been used for another payment.';
        return false;
    }

    update_row('payments', array(
        'method'        => 'manual',
        'manual_code'   => $c2b['trans_id'],
        'manual_status' => 'verified',
        'manual_note'   => 'Verified against Safaricom confirmation',
        'manual_submitted_at' => $payment['manual_submitted_at'] ? $payment['manual_submitted_at'] : gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $payment['id']));

    payment_mark_paid($payment['id'], $c2b['trans_id'], $c2b['raw']);

    update_row('payments', array('result_desc' => 'Paybill payment verified with Safaricom'),
        'id = ?', array((int) $payment['id']));

    if ((int) $c2b['amount_kes'] > (int) $payment['amount_kes']) {
        audit('payment.overpaid', 'payment', $payment['id'], array(
            'expected_kes' => (int) $payment['amount_kes'],
            'received_kes' => (int) $c2b['amount_kes'],
            'code'         => $c2b['trans_id'],
        ));
    }
    audit('payment.manual_verified', 'payment', $payment['id'], array(
        'code' => $c2b['trans_id'], 'amount_kes' => (int) $c2b['amount_kes'], 'by' => 'safaricom',
    ));
    return true;
}

/**
 * Store a confirmation Safaricom sent us and settle whatever it pays for.
 *
 * @param  array  $d    the decoded C2B body
 * @param  string $raw
 * @return string       short outcome, for the log
 */
function c2b_record(array $d, $raw)
{
    $transId = strtoupper(trim(isset($d['TransID']) ? (string) $d['TransID'] : ''));
    if ($transId === '') {
        return 'no TransID';
    }

    $time = isset($d['TransTime']) ? DateTime::createFromFormat('YmdHis', (string) $d['TransTime'],
        new DateTimeZone('Africa/Nairobi')) : false;
    if ($time) {
        $time->setTimezone(new DateTimeZone('UTC'));
    }

    $name = trim(implode(' ', array_filter(array(
        isset($d['FirstName'])  ? $d['FirstName']  : '',
        isset($d['MiddleName']) ? $d['MiddleName'] : '',
        isset($d['LastName'])   ? $d['LastName']   : '',
    ))));

    $existing = c2b_find($transId);
    if (!$existing) {
        try {
            insert('mpesa_c2b', array(
                'trans_id'   => $transId,
                'trans_type' => isset($d['TransactionType']) ? substr((string) $d['TransactionType'], 0, 40) : null,
                'trans_time' => $time ? $time->format('Y-m-d H:i:s') : gmdate('Y-m-d H:i:s'),
                'amount_kes' => (int) floor((float) (isset($d['TransAmount']) ? $d['TransAmount'] : 0)),
                'shortcode'  => isset($d['BusinessShortCode']) ? substr((string) $d['BusinessShortCode'], 0, 20) : null,
                'bill_ref'   => isset($d['BillRefNumber']) ? substr(trim((string) $d['BillRefNumber']), 0, 40) : null,
                'msisdn'     => isset($d['MSISDN']) ? substr((string) $d['MSISDN'], 0, 80) : null,
                'payer_name' => $name !== '' ? substr($name, 0, 120) : null,
                'raw'        => substr((string) $raw, 0, 8000),
            ));
        } catch (PDOException $e) {
            // A duplicate delivery racing this one; fall through to matching.
        }
        $existing = c2b_find($transId);
    }
    if (!$existing) {
        return 'not stored';
    }
    if (!empty($existing['payment_id'])) {
        return 'already matched to payment ' . $existing['payment_id'];
    }

    // 1. A donor already typed this code in and is waiting.
    $waiting = one('SELECT * FROM payments WHERE manual_code = ? AND status <> "paid" LIMIT 1', array($transId));
    if ($waiting) {
        return c2b_settle($existing, $waiting, $why) ? 'settled payment ' . $waiting['id'] . ' by code' : 'held: ' . $why;
    }

    // 2. The account number they typed identifies the payment.
    $byRef = payment_by_account_ref($existing['bill_ref']);
    if ($byRef) {
        return c2b_settle($existing, $byRef, $why) ? 'settled payment ' . $byRef['id'] . ' by account' : 'held: ' . $why;
    }

    return 'stored, unmatched';
}

// ---------------------------------------------------------------------------
// Donor submission
// ---------------------------------------------------------------------------

/**
 * A donor says they paid through the Paybill.
 *
 * @param  int    $paymentId
 * @param  string $rawCode   code or pasted SMS
 * @param  string $phone     number they paid from (optional, helps staff)
 * @param  string $error     out: message fit for the donor
 * @return string|false      'verified' (settled now) | 'submitted' (awaiting check) | false
 */
function manual_payment_submit($paymentId, $rawCode, $phone, &$error = null)
{
    $error   = null;
    $payment = payment_find($paymentId);

    if (!manual_pay_installed()) {
        $error = 'Paybill payments are not available yet. Please use the M-Pesa prompt.';
        return false;
    }
    if (!$payment) {
        $error = 'That payment record no longer exists.';
        return false;
    }
    if ($payment['status'] === 'paid') {
        $error = 'This fee has already been paid.';
        return false;
    }
    if ((int) $payment['manual_attempts'] >= MANUAL_PAY_MAX_ATTEMPTS) {
        $error = 'Too many codes have been entered for this payment. Please contact donor services '
               . 'with your M-Pesa message and we will confirm it for you.';
        return false;
    }

    $code = mpesa_code_extract($rawCode);
    $msisdn = null;
    if (trim((string) $phone) !== '') {
        $msisdn = msisdn($phone);
        if ($msisdn === null) {
            $error = 'That phone number does not look like a valid M-Pesa number (e.g. 0712 345 678).';
            return false;
        }
    }

    q('UPDATE payments SET manual_attempts = manual_attempts + 1 WHERE id = ?', array((int) $paymentId));

    if ($code === null) {
        $error = 'That does not look like an M-Pesa transaction code. It is the 10 letters and numbers '
               . 'at the start of your M-Pesa confirmation SMS, for example SLK4H7XQ2P.';
        return false;
    }

    $c2b = c2b_find($code);
    if (mpesa_code_in_use($code, $paymentId)
        || ($c2b && !empty($c2b['payment_id']) && (int) $c2b['payment_id'] !== (int) $paymentId)) {
        audit('payment.manual_code_reused', 'payment', $paymentId, array('code' => $code));
        $error = 'That transaction code has already been used. If you believe this is a mistake, '
               . 'contact donor services with your M-Pesa message.';
        return false;
    }

    update_row('payments', array(
        'method'              => 'manual',
        'manual_code'         => $code,
        'manual_phone'        => $msisdn,
        'manual_status'       => 'submitted',
        'manual_submitted_at' => gmdate('Y-m-d H:i:s'),
        'manual_note'         => null,
        'updated_at'          => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $paymentId));

    audit('payment.manual_submitted', 'payment', $paymentId, array('code' => $code));

    // Has Safaricom already told us about it?
    $payment = payment_find($paymentId);
    if ($c2b) {
        // Refuse to auto-settle a payment whose account number clearly belongs to someone else.
        $billOwner = $c2b['bill_ref'] ? payment_by_account_ref($c2b['bill_ref']) : null;
        $ownRef    = ref_key(payment_account_ref($payment)) === ref_key($c2b['bill_ref'])
                  || ref_key($payment['reference']) === ref_key($c2b['bill_ref']);

        if ($ownRef || !$billOwner || (int) $billOwner['id'] === (int) $payment['id']) {
            if (c2b_settle($c2b, $payment, $why)) {
                return 'verified';
            }
            update_row('payments', array('manual_note' => substr($why, 0, 255)), 'id = ?', array((int) $paymentId));
        } else {
            update_row('payments', array('manual_note' => 'Account number on this M-Pesa payment belongs to another reference.'),
                'id = ?', array((int) $paymentId));
        }
    }

    manual_payment_alert_staff(payment_find($paymentId));

    notify($payment['user_id'], 'Payment code received',
        'We are confirming M-Pesa code ' . $code . ' for ' . kes($payment['amount_kes'])
        . '. Your application is released for review as soon as it is verified.',
        'payment.php?ref=' . urlencode($payment['reference']), 'money');

    return 'submitted';
}

/** Re-check a waiting submission against what Safaricom has sent since. */
function manual_payment_recheck($paymentId)
{
    $payment = payment_find($paymentId);
    if (!$payment || $payment['status'] === 'paid' || $payment['manual_status'] !== 'submitted') {
        return false;
    }
    $c2b = c2b_find($payment['manual_code']);
    return $c2b ? c2b_settle($c2b, $payment, $why) : false;
}

/** Email whoever handles payments that a code is waiting for them. */
function manual_payment_alert_staff($payment)
{
    if (!$payment) {
        return;
    }
    $to = trim((string) setting('payments_alert_email', ''));
    if ($to === '') {
        $to = trim((string) setting('contact_email', ''));
    }
    if ($to === '' || !valid_email($to)) {
        return;
    }

    $user = one('SELECT full_name, username, phone FROM users WHERE id = ?', array((int) $payment['user_id']));
    $body = '<p>A donor has paid their registration fee through the Paybill and is waiting for it to be confirmed.</p>'
          . mail_detail_rows(array(
                'Donor'            => $user ? $user['full_name'] . ' (' . $user['username'] . ')' : '#' . $payment['user_id'],
                'M-Pesa code'      => $payment['manual_code'],
                'Paid from'        => $payment['manual_phone'] ? msisdn_display($payment['manual_phone']) : 'not given',
                'Fee due'          => kes($payment['amount_kes']),
                'Account number'   => payment_account_ref($payment),
                'Submitted'        => fmt_date($payment['manual_submitted_at'], 'j M Y, g:i A') . ' UTC',
                'Safaricom status' => $payment['manual_note'] ? $payment['manual_note'] : 'Not yet reported by Safaricom',
            ))
          . '<p>Check the code against your M-Pesa statement, then verify or reject it.</p>';

    send_mail($to, 'Paybill payment to verify: ' . $payment['manual_code'],
        mail_layout('Payment to verify', $body,
            array('text' => 'Open Registration Fees', 'url' => url('admin/payments.php?status=verify'))),
        array('template' => 'manual_payment_staff'));
}

// ---------------------------------------------------------------------------
// Staff decisions
// ---------------------------------------------------------------------------

/** Staff confirm a submitted code against the M-Pesa statement. */
function manual_payment_verify($paymentId, $staffId)
{
    $payment = payment_find($paymentId);
    if (!$payment) {
        throw new RuntimeException('Payment not found.');
    }
    if ($payment['status'] === 'paid') {
        throw new RuntimeException('That payment is already settled.');
    }
    if ($payment['manual_status'] !== 'submitted' || !$payment['manual_code']) {
        throw new RuntimeException('There is no submitted M-Pesa code on this payment.');
    }

    $c2b = c2b_find($payment['manual_code']);
    if ($c2b && !empty($c2b['payment_id']) && (int) $c2b['payment_id'] !== (int) $payment['id']) {
        throw new RuntimeException('Safaricom shows that code was already used for another payment.');
    }
    if ($c2b && empty($c2b['payment_id'])) {
        c2b_claim($c2b['id'], $payment['id']);
    }

    update_row('payments', array(
        'manual_status' => 'verified',
        'manual_note'   => 'Verified by staff against the M-Pesa statement',
    ), 'id = ?', array((int) $paymentId));

    payment_mark_paid($paymentId, $payment['manual_code'], null, $staffId);
    audit('payment.manual_verified', 'payment', $paymentId, array('code' => $payment['manual_code'], 'by' => 'staff'));
}

/** Staff reject a submitted code; the donor is told why and may submit again. */
function manual_payment_reject($paymentId, $reason)
{
    $payment = payment_find($paymentId);
    if (!$payment) {
        throw new RuntimeException('Payment not found.');
    }
    if ($payment['status'] === 'paid') {
        throw new RuntimeException('That payment is already settled.');
    }
    if ($payment['manual_status'] !== 'submitted') {
        throw new RuntimeException('There is no submitted M-Pesa code to reject.');
    }
    $reason = trim((string) $reason);
    if ($reason === '') {
        $reason = 'We could not find that transaction on our Paybill.';
    }

    update_row('payments', array(
        'manual_status' => 'rejected',
        'manual_note'   => substr('Code ' . $payment['manual_code'] . ': ' . $reason, 0, 255),
        'manual_code'   => null,       // free the code so a corrected one can be entered
        'updated_at'    => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $paymentId));

    audit('payment.manual_rejected', 'payment', $paymentId, array('code' => $payment['manual_code'], 'reason' => $reason));

    $user = one('SELECT * FROM users WHERE id = ?', array((int) $payment['user_id']));
    if (!$user) {
        return;
    }
    $link = 'payment.php?ref=' . urlencode($payment['reference']);

    notify($user['id'], 'Payment code not confirmed', $reason, $link, 'alert');

    if (sms_wants('payment')) {
        sms_user($user, sprintf('%s: We could not confirm M-Pesa code %s (%s). Check it and try again: %s',
            sms_brand(), $payment['manual_code'], excerpt($reason, 60), url('account/' . $link)), 'manual_rejected');
    }

    send_mail($user['email'], 'We could not confirm your M-Pesa payment',
        mail_layout('Payment not confirmed',
            '<p>Hello ' . e($user['full_name']) . ',</p>'
          . '<p>We could not confirm the M-Pesa code <strong>' . e($payment['manual_code']) . '</strong> '
          . 'you entered for your registration fee.</p>'
          . '<p><strong>Reason:</strong> ' . e($reason) . '</p>'
          . '<p>Please check the code in your M-Pesa confirmation SMS and enter it again, or pay with the '
          . 'M-Pesa prompt instead. If money has left your account, reply to this email with the full '
          . 'M-Pesa message and we will sort it out.</p>',
            array('text' => 'Open my payment', 'url' => url('account/' . $link))),
        array('to_name' => $user['full_name'], 'template' => 'manual_rejected'));
}

/** Staff attach an unmatched Paybill payment to a payment by its reference. */
function c2b_attach($c2bId, $reference, $staffId)
{
    $c2b = one('SELECT * FROM mpesa_c2b WHERE id = ?', array((int) $c2bId));
    if (!$c2b) {
        throw new RuntimeException('That Paybill record was not found.');
    }
    if (!empty($c2b['payment_id'])) {
        throw new RuntimeException('That Paybill payment is already matched.');
    }
    $payment = payment_by_account_ref($reference);
    if (!$payment) {
        throw new RuntimeException('No unpaid registration fee has the reference "' . $reference . '".');
    }
    if (mpesa_code_in_use($c2b['trans_id'], $payment['id'])) {
        throw new RuntimeException('That transaction code is already on another payment.');
    }
    if (!c2b_settle($c2b, $payment, $why)) {
        throw new RuntimeException($why);
    }
    update_row('payments', array('confirmed_by' => (int) $staffId), 'id = ?', array((int) $payment['id']));
    return $payment;
}

/** Counts for the admin panel. */
function manual_pay_stats()
{
    if (!manual_pay_installed()) {
        return array('to_verify' => 0, 'unmatched' => 0);
    }
    return array(
        'to_verify' => (int) scalar('SELECT COUNT(*) FROM payments WHERE manual_status = "submitted" AND status <> "paid"', array(), 0),
        'unmatched' => (int) scalar('SELECT COUNT(*) FROM mpesa_c2b WHERE payment_id IS NULL', array(), 0),
    );
}

// ---------------------------------------------------------------------------
// Daraja C2B URL registration
// ---------------------------------------------------------------------------

/** Shared secret appended to the confirmation URL, so strangers cannot post fake payments. */
function c2b_key()
{
    $key = setting('c2b_key', '');
    if (strlen($key) < 24) {
        $key = random_hex(16);
        setting_set('c2b_key', $key);
    }
    return $key;
}

/**
 * The confirmation/validation URLs. Safaricom rejects C2B URLs containing
 * words such as "mpesa" or "safaricom", hence the neutral file name.
 */
function c2b_url($type)
{
    return url('c2b-confirm.php?type=' . ($type === 'validation' ? 'validation' : 'confirmation') . '&key=' . c2b_key());
}

/**
 * Register the confirmation URL with Safaricom for the Paybill.
 *
 * @return array ok, message
 */
function c2b_register_urls()
{
    $reason = mpesa_unavailable_reason();
    if ($reason !== null) {
        return array('ok' => false, 'message' => $reason);
    }
    $shortcode = manual_paybill_number();
    if ($shortcode === '') {
        return array('ok' => false, 'message' => 'Set the Paybill number first.');
    }
    if (strpos(c2b_url('confirmation'), 'https://') !== 0) {
        return array('ok' => false, 'message' => 'Safaricom only delivers to public HTTPS addresses. '
            . 'Set APP_URL to your live https:// domain first.');
    }

    $token = mpesa_oauth_token($err);
    if (!$token) {
        return array('ok' => false, 'message' => $err ? $err : 'Could not authenticate with Safaricom.');
    }

    $version = cred('MPESA_ENV', 'sandbox') === 'production' ? 'v2' : 'v1';
    $body = http_post_json(
        mpesa_base_url() . '/mpesa/c2b/' . $version . '/registerurl',
        array(
            'ShortCode'       => $shortcode,
            'ResponseType'    => 'Completed',
            'ConfirmationURL' => c2b_url('confirmation'),
            'ValidationURL'   => c2b_url('validation'),
        ),
        array('Authorization: Bearer ' . $token),
        30, $code, $cerr
    );

    if ($body === false) {
        return array('ok' => false, 'message' => 'Could not reach Safaricom: ' . $cerr);
    }
    $json = json_decode($body, true);
    $desc = is_array($json)
        ? (isset($json['ResponseDescription']) ? $json['ResponseDescription']
            : (isset($json['errorMessage']) ? $json['errorMessage'] : $body))
        : $body;

    $ok = is_array($json) && isset($json['ResponseCode']) && (string) $json['ResponseCode'] === '0';
    if ($ok || stripos((string) $desc, 'already registered') !== false) {
        setting_set('c2b_registered_at', gmdate('Y-m-d H:i:s'));
        audit('integrations.c2b_registered', null, null, array('shortcode' => $shortcode));
        return array('ok' => true, 'message' => 'Safaricom accepted the confirmation URL for Paybill '
            . $shortcode . '. Paybill payments will now be verified automatically. (' . $desc . ')');
    }
    return array('ok' => false, 'message' => 'Safaricom refused the registration: ' . excerpt((string) $desc, 200));
}

