<?php
/**
 * VEXIL - registration fee payments
 * ---------------------------------------------------------------------------
 * Each donor package carries its own registration fee, in whole Kenyan
 * shillings, held on categories.registration_fee_kes. A fee of 0 means that
 * package is free to apply for and no payment step is shown.
 *
 * Lifecycle
 *   application submitted -> status awaiting_payment, payment row created
 *   STK push sent         -> payment processing
 *   callback says paid    -> payment paid, application released to pending
 *   callback says failed  -> payment failed, donor may retry
 */

// ---------------------------------------------------------------------------
// Fees
// ---------------------------------------------------------------------------

/** Registration fee for a category row or id, in whole KES. */
function category_fee_kes($category)
{
    if (!is_array($category)) {
        $category = category_find($category);
    }
    if (!$category || !isset($category['registration_fee_kes'])) {
        return 0;
    }
    return (int) $category['registration_fee_kes'];
}

/** True when a fee must be collected before review. */
function fee_required_for($category)
{
    if (setting('fee_required', '1') !== '1') {
        return false;
    }
    return category_fee_kes($category) > 0;
}

/** Format shillings for display. */
function kes($amount)
{
    return 'KES ' . number_format((int) $amount);
}

// ---------------------------------------------------------------------------
// Records
// ---------------------------------------------------------------------------

function payment_find($id)
{
    return one('SELECT * FROM payments WHERE id = ? LIMIT 1', array((int) $id));
}

function payment_by_reference($ref)
{
    return one('SELECT * FROM payments WHERE reference = ? LIMIT 1', array($ref));
}

function payment_by_checkout($checkoutRequestId)
{
    return one('SELECT * FROM payments WHERE checkout_request_id = ? LIMIT 1', array($checkoutRequestId));
}

function payment_for_application($applicationId)
{
    return one('SELECT * FROM payments WHERE application_id = ? ORDER BY id DESC LIMIT 1',
        array((int) $applicationId));
}

function payments_for_user($userId, $limit = 20)
{
    return all('SELECT p.*, c.name AS category_name FROM payments p
                LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.user_id = ? ORDER BY p.id DESC LIMIT ' . (int) $limit,
        array((int) $userId));
}

/** True when this donor has a settled registration payment for an application. */
function payment_is_settled($payment)
{
    return $payment && $payment['status'] === 'paid';
}

/**
 * Create a payment row. Does not contact Safaricom; call payment_send_push()
 * for that, so a failed push can be retried against the same record.
 */
function payment_create($userId, $categoryId, $applicationId, $amountKes, $number, $purpose = 'registration')
{
    $reference = make_reference('VX-PAY');
    while (scalar('SELECT 1 FROM payments WHERE reference = ?', array($reference))) {
        $reference = make_reference('VX-PAY');
    }

    return insert('payments', array(
        'reference'      => $reference,
        'user_id'        => (int) $userId,
        'category_id'    => $categoryId ? (int) $categoryId : null,
        'application_id' => $applicationId ? (int) $applicationId : null,
        'purpose'        => $purpose,
        'amount_kes'     => (int) $amountKes,
        'msisdn'         => (string) msisdn($number),
        'status'         => 'pending',
    ));
}

/**
 * Tell the donor their application is held pending the fee.
 *
 * Called straight after the payment row is linked to the application, so a
 * donor who abandons the M-Pesa prompt is not left with an application that
 * silently never reaches the clinical team.
 *
 * $withSms is off by default. At the moment of applying the donor is taken
 * directly to the payment page and the STK prompt sends its own text seconds
 * later; two near-identical messages would be billed twice and read as a
 * glitch. The text is sent instead by the nudge below, a day later, to the
 * donors who actually walked away.
 *
 * @param  int  $paymentId
 * @param  bool $withSms
 * @return bool true when the donor was contacted
 */
function fee_due_announce($paymentId, $withSms = false)
{
    $payment = payment_find($paymentId);
    if (!$payment) {
        return false;
    }

    $user = one('SELECT * FROM users WHERE id = ?', array((int) $payment['user_id']));
    $cat  = $payment['category_id'] ? category_find($payment['category_id']) : null;
    if (!$user || !$cat) {
        return false;
    }

    notify($user['id'], 'Registration fee due',
        kes($payment['amount_kes']) . ' for the ' . $cat['name'] . ' programme. Your application '
        . 'is released for review as soon as it clears.',
        'payment.php?ref=' . urlencode($payment['reference']), 'money');

    $mailed = (bool) mail_fee_due($user, $payment, $cat);
    $texted = false;

    if ($withSms && sms_wants('payment')) {
        $texted = (bool) sms_user($user,
            sms_text_fee_due((int) $payment['amount_kes'], $cat['name']), 'fee_due');
    }

    return $mailed || $texted;
}

/**
 * Registration fees still outstanding after $afterHours, which have not been
 * nudged yet. Used by cron/send-reminders.php.
 *
 * @param  int $afterHours  grace period, so nobody is chased the same day
 * @param  int $limit
 * @return array payment rows joined to the donor and the package
 */
function payments_awaiting_nudge($afterHours = 24, $limit = 100)
{
    if (!column_exists('payments', 'fee_reminder_sent_at')) {
        return array();
    }

    return all(
        'SELECT p.*, u.email, u.full_name, u.phone, c.name AS category_name
           FROM payments p
           JOIN users u        ON u.id = p.user_id
           JOIN applications a ON a.id = p.application_id
           LEFT JOIN categories c ON c.id = p.category_id
          WHERE p.purpose = "registration"
            AND p.status IN ("pending", "failed", "expired")
            AND a.status  = "awaiting_payment"
            AND p.fee_reminder_sent_at IS NULL
            AND p.created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . (int) $afterHours . ' HOUR)
          ORDER BY p.created_at ASC
          LIMIT ' . (int) $limit,
        array()
    );
}

/** Stamp a payment so its outstanding-fee nudge is never sent twice. */
function payment_mark_nudged($paymentId)
{
    update_row('payments', array('fee_reminder_sent_at' => gmdate('Y-m-d H:i:s')),
        'id = ?', array((int) $paymentId));
}

// ---------------------------------------------------------------------------
// Pushing
// ---------------------------------------------------------------------------

/**
 * Send (or resend) the STK prompt for a payment.
 *
 * @param  int    $paymentId
 * @param  string $error  out: message fit to show the donor
 * @return bool
 */
function payment_send_push($paymentId, &$error = null)
{
    $payment = payment_find($paymentId);
    if (!$payment) {
        $error = 'That payment record no longer exists.';
        return false;
    }
    if ($payment['status'] === 'paid') {
        $error = 'This fee has already been paid.';
        return false;
    }
    if ((int) $payment['attempts'] >= 6) {
        $error = 'Too many attempts on this payment. Please contact donor services.';
        return false;
    }

    $category = $payment['category_id'] ? category_find($payment['category_id']) : null;
    $noun = $payment['purpose'] === 'upgrade' ? 'upgrade' : 'registration';
    $desc = $category ? ($category['name'] . ' ' . $noun) : ('Vexil ' . $noun . ' fee');

    $out = array();
    $ok = mpesa_stk_push($payment['msisdn'], $payment['amount_kes'], $payment['reference'],
        $desc, $out, $error);

    $fields = array(
        'status'              => $ok ? 'processing' : 'failed',
        'merchant_request_id' => isset($out['merchant_request_id']) ? $out['merchant_request_id'] : null,
        'checkout_request_id' => isset($out['checkout_request_id']) ? $out['checkout_request_id'] : null,
        'raw_request'         => isset($out['raw']) ? $out['raw'] : null,
        'result_desc'         => $ok ? null : substr((string) $error, 0, 255),
        'attempts'            => (int) $payment['attempts'] + 1,
        'updated_at'          => gmdate('Y-m-d H:i:s'),
    );
    if (column_exists('payments', 'method')) {
        $fields['method'] = 'stk';
    }
    update_row('payments', $fields, 'id = ?', array((int) $paymentId));

    if ($ok) {
        audit('payment.push', 'payment', $paymentId, array(
            'amount_kes' => $payment['amount_kes'],
            'msisdn'     => substr($payment['msisdn'], 0, 6) . '***',
        ));
        if (sms_wants('payment')) {
            $user = one('SELECT * FROM users WHERE id = ?', array((int) $payment['user_id']));
            if ($user) {
                sms_user($user, sms_text_payment_prompt($payment['amount_kes'],
                    $category ? $category['name'] : 'Vexil'), 'payment_prompt');
            }
        }
    } else {
        audit('payment.push_failed', 'payment', $paymentId, array('error' => excerpt($error, 160)));
    }

    return $ok;
}

// ---------------------------------------------------------------------------
// Settlement
// ---------------------------------------------------------------------------

/**
 * Mark a payment paid and release whatever it was gating.
 * Safe to call twice: the second call is ignored.
 */
function payment_mark_paid($paymentId, $receipt = null, $rawCallback = null, $manualBy = null)
{
    $payment = payment_find($paymentId);
    if (!$payment || $payment['status'] === 'paid') {
        return false;
    }

    $fields = array(
        'status'        => 'paid',
        'mpesa_receipt' => $receipt ? substr($receipt, 0, 32) : $payment['mpesa_receipt'],
        'result_code'   => 0,
        'result_desc'   => $manualBy ? 'Confirmed manually by staff' : 'Paid',
        'paid_at'       => gmdate('Y-m-d H:i:s'),
        'confirmed_by'  => $manualBy ? (int) $manualBy : null,
        'raw_callback'  => $rawCallback !== null ? substr($rawCallback, 0, 8000) : $payment['raw_callback'],
        'updated_at'    => gmdate('Y-m-d H:i:s'),
    );
    // If settled via STK/waive while an unverified manual code sat on the row, release that code.
    if (isset($payment['manual_status']) && $payment['manual_status'] === 'submitted'
        && (!isset($payment['manual_code']) || $receipt !== $payment['manual_code'])) {
        $fields['manual_code']   = null;
        $fields['manual_status'] = null;
        $fields['manual_note']   = null;
    }
    update_row('payments', $fields, 'id = ?', array((int) $paymentId));

    $user = one('SELECT * FROM users WHERE id = ?', array((int) $payment['user_id']));

    if ($payment['purpose'] === 'upgrade' && function_exists('upgrade_complete_payment')) {
        upgrade_complete_payment($paymentId);
    } else {
        if ($user) {
            notify($user['id'], 'Registration fee received',
                kes($payment['amount_kes']) . ' received'
                . ($receipt ? ', M-Pesa receipt ' . $receipt : '') . '.',
                'application.php', 'money');

            if (sms_wants('payment')) {
                sms_user($user, sms_text_payment_received($payment['amount_kes'],
                    $receipt ? $receipt : $payment['reference']), 'payment_received');
            }

            mail_payment_received($user, payment_find($paymentId));
        }

        // Release the application into the review queue.
        if ($payment['application_id']) {
            $app = one('SELECT * FROM applications WHERE id = ?', array((int) $payment['application_id']));
            if ($app && $app['status'] === 'awaiting_payment') {
                application_activate($payment['application_id']);
            }
        }

        // Credit referring marketer (30% of registration fee) when settled with real payment.
        if (function_exists('marketer_credit_registration')) {
            marketer_credit_registration($paymentId);
        }
    }

    audit('payment.paid', 'payment', $paymentId, array(
        'amount_kes' => $payment['amount_kes'],
        'receipt'    => $receipt,
        'manual'     => $manualBy ? true : false,
    ));

    return true;
}

/** Mark a payment as failed or cancelled, and tell the donor why. */
function payment_mark_failed($paymentId, $resultCode, $resultDesc, $rawCallback = null)
{
    $payment = payment_find($paymentId);
    if (!$payment || $payment['status'] === 'paid') {
        return false;
    }

    $code   = (int) $resultCode;
    $status = ($code === 1032) ? 'cancelled' : (($code === 1019 || $code === 1037) ? 'expired' : 'failed');
    $text   = mpesa_result_text($code, $resultDesc);

    update_row('payments', array(
        'status'       => $status,
        'result_code'  => $code,
        'result_desc'  => substr($text, 0, 255),
        'raw_callback' => $rawCallback !== null ? substr($rawCallback, 0, 8000) : $payment['raw_callback'],
        'updated_at'   => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $paymentId));

    $user = one('SELECT * FROM users WHERE id = ?', array((int) $payment['user_id']));
    if ($user) {
        $failTitle = $payment['purpose'] === 'upgrade'
            ? 'Category upgrade payment not completed'
            : 'Registration fee not completed';
        notify($user['id'], $failTitle, $text,
            'payment.php?ref=' . $payment['reference'], 'alert');

        if (sms_wants('payment')) {
            sms_user($user, sms_text_payment_failed($payment['amount_kes'], $text), 'payment_failed');
        }
    }

    audit('payment.' . $status, 'payment', $paymentId, array('code' => $code));
    return true;
}

/**
 * Ask Safaricom about a payment that never got a callback, and settle it.
 * Returns the refreshed payment row.
 */
function payment_reconcile($paymentId, &$note = null)
{
    $payment = payment_find($paymentId);
    if (!$payment) {
        $note = 'Payment not found.';
        return null;
    }
    if ($payment['status'] === 'paid') {
        $note = 'Already paid.';
        return $payment;
    }
    if (empty($payment['checkout_request_id'])) {
        $note = 'No Safaricom request id on this record, so there is nothing to query.';
        return $payment;
    }

    $res = mpesa_stk_query($payment['checkout_request_id'], $err);
    if ($res === null) {
        $note = $err ? $err : 'Could not reach Safaricom.';
        return $payment;
    }
    if (!empty($res['pending'])) {
        $note = 'Safaricom says the prompt is still open on the handset.';
        return $payment;
    }

    if ((int) $res['result_code'] === 0) {
        payment_mark_paid($paymentId, null, $res['raw']);
        $note = 'Safaricom confirms this was paid. The record has been settled.';
    } else {
        payment_mark_failed($paymentId, $res['result_code'], $res['result_desc'], $res['raw']);
        $note = 'Safaricom reports: ' . mpesa_result_text($res['result_code'], $res['result_desc']);
    }
    return payment_find($paymentId);
}

/** Expire pushes that were never answered. Called opportunistically. */
function payments_expire_stale()
{
    q('UPDATE payments
          SET status = "expired",
              result_desc = "No response from the handset",
              updated_at = UTC_TIMESTAMP()
        WHERE status = "processing"
          AND created_at < (UTC_TIMESTAMP() - INTERVAL 20 MINUTE)');
}

// ---------------------------------------------------------------------------
// Statistics
// ---------------------------------------------------------------------------

function payment_stats()
{
    return array(
        'collected_kes' => (int) scalar('SELECT COALESCE(SUM(amount_kes),0) FROM payments WHERE status = "paid"', array(), 0),
        'paid_count'    => (int) scalar('SELECT COUNT(*) FROM payments WHERE status = "paid"', array(), 0),
        'pending_count' => (int) scalar('SELECT COUNT(*) FROM payments WHERE status IN ("pending","processing")', array(), 0),
        'failed_count'  => (int) scalar('SELECT COUNT(*) FROM payments WHERE status IN ("failed","cancelled","expired")', array(), 0),
        'today_kes'     => (int) scalar('SELECT COALESCE(SUM(amount_kes),0) FROM payments WHERE status = "paid" AND DATE(paid_at) = UTC_DATE()', array(), 0),
    );
}
