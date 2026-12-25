<?php
/**
 * VEXIL - donor category upgrades
 * ---------------------------------------------------------------------------
 * Allows staff to approve an already-registered, paid donor for a higher
 * donor category directly (without requiring the donor to submit a second
 * application) and charge only the difference in registration fee (in KES).
 *
 * Lifecycle
 *   1. Staff choose a higher category for an eligible donor -> upgrade_approve()
 *      records an 'approved' category_upgrades row, creates a pending 'upgrade'
 *      payment for (target_fee_kes - paid_so_far_kes), and notifies the donor
 *      by SMS, email and in-app congratulating them and stating the top-up.
 *   2. Donor pays the top-up via M-Pesa Express (STK) or Paybill (or staff
 *      confirm/waive on Admin > Registration Fees).
 *   3. payment_mark_paid() invokes upgrade_complete_payment(), moving the
 *      donor's category_id (and active application category) to the higher tier
 *      and sending an activation confirmation via SMS, email and in-app.
 */

/** True once migration 010 is in place. */
function upgrades_installed()
{
    return table_exists('category_upgrades');
}

/**
 * Resolve the donor's current category row, reading users.category_id first and
 * falling back to their active/approved application if needed.
 */
function upgrade_current_category(array $user)
{
    if (!empty($user['category_id'])) {
        $c = category_find((int) $user['category_id']);
        if ($c) {
            return $c;
        }
    }
    $app = application_latest((int) $user['id']);
    if ($app && in_array($app['status'], array('pending', 'under_review', 'approved'), true)) {
        return category_find((int) $app['category_id']);
    }
    return null;
}

/**
 * True when the user has registered, chosen/holds a category, and completed
 * initial registration payment (or already passed the payment gate).
 */
function upgrade_user_is_eligible(array $user)
{
    if (!$user || $user['role'] !== 'user' || $user['status'] !== 'active') {
        return false;
    }

    $paidReg = (bool) scalar(
        'SELECT 1 FROM payments WHERE user_id = ? AND status = "paid" AND purpose = "registration" LIMIT 1',
        array((int) $user['id'])
    );
    $app = application_latest((int) $user['id']);
    $appCleared = $app && in_array($app['status'], array('pending', 'under_review', 'approved'), true);

    if (!$paidReg && !$appCleared) {
        return false;
    }

    return upgrade_current_category($user) !== null;
}

/**
 * Total fee credit (KES) already counted toward this donor's category tier.
 * Uses actual settled non-waived registration + upgrade payments; falls back
 * to the current category's fee when the donor cleared via a waived/legacy
 * enrolment with no cash row on file.
 */
function upgrade_paid_kes(array $user)
{
    $cash = (int) scalar(
        'SELECT COALESCE(SUM(amount_kes), 0)
           FROM payments
          WHERE user_id = ? AND status = "paid"
            AND purpose IN ("registration", "upgrade")
            AND (mpesa_receipt IS NULL OR mpesa_receipt <> "WAIVED")',
        array((int) $user['id']), 0
    );

    $credit = $cash;

    if (upgrades_installed()) {
        $lastCompletedTarget = (int) scalar(
            'SELECT COALESCE(MAX(target_fee_kes), 0)
               FROM category_upgrades
              WHERE user_id = ? AND status = "completed"',
            array((int) $user['id']), 0
        );
        $credit = max($credit, $lastCompletedTarget);
    }

    if ($credit === 0) {
        $cur = upgrade_current_category($user);
        if ($cur) {
            $credit = category_fee_kes($cur);
        }
    }

    return $credit;
}

/**
 * Higher categories this donor can upgrade to right now, each enriched with
 * 'difference_kes' (top-up due) and 'paid_so_far_kes'.
 */
function upgrade_eligible_categories(array $user)
{
    if (!upgrade_user_is_eligible($user)) {
        return array();
    }

    $current = upgrade_current_category($user);
    $paidKes = upgrade_paid_kes($user);
    $out     = array();

    foreach (categories_active() as $cat) {
        if ((int) $cat['id'] === (int) $current['id']) {
            continue;
        }
        $targetFee = category_fee_kes($cat);
        $diffKes   = $targetFee - $paidKes;
        if ($diffKes > 0 && (int) $cat['price_cents'] >= (int) $current['price_cents']) {
            $cat['paid_so_far_kes'] = $paidKes;
            $cat['target_fee_kes']  = $targetFee;
            $cat['difference_kes']  = $diffKes;
            $out[] = $cat;
        }
    }

    return $out;
}

/** Active unpaid upgrade awaiting top-up for a donor, or null. */
function upgrade_open_for_user($userId)
{
    if (!upgrades_installed()) {
        return null;
    }
    return one(
        'SELECT u.*,
                fc.name AS from_name, fc.price_cents AS from_price_cents,
                tc.name AS to_name,   tc.price_cents AS to_price_cents,
                p.reference AS payment_reference, p.status AS payment_status,
                p.amount_kes AS payment_amount_kes, p.msisdn AS payment_msisdn
           FROM category_upgrades u
           JOIN categories fc ON fc.id = u.from_category_id
           JOIN categories tc ON tc.id = u.to_category_id
           LEFT JOIN payments p ON p.id = u.payment_id
          WHERE u.user_id = ? AND u.status = "approved"
          ORDER BY u.id DESC LIMIT 1',
        array((int) $userId)
    );
}

/** Upgrade record linked to a payment id, or null. */
function upgrade_find_by_payment($paymentId)
{
    if (!upgrades_installed()) {
        return null;
    }
    return one(
        'SELECT u.*,
                fc.name AS from_name, fc.price_cents AS from_price_cents,
                tc.name AS to_name,   tc.price_cents AS to_price_cents
           FROM category_upgrades u
           JOIN categories fc ON fc.id = u.from_category_id
           JOIN categories tc ON tc.id = u.to_category_id
          WHERE u.payment_id = ? LIMIT 1',
        array((int) $paymentId)
    );
}

/** Full upgrade history for one donor. */
function upgrades_for_user($userId)
{
    if (!upgrades_installed()) {
        return array();
    }
    return all(
        'SELECT u.*,
                fc.name AS from_name, fc.price_cents AS from_price_cents,
                tc.name AS to_name,   tc.price_cents AS to_price_cents,
                p.reference AS payment_reference, p.status AS payment_status,
                au.full_name AS approved_by_name
           FROM category_upgrades u
           JOIN categories fc ON fc.id = u.from_category_id
           JOIN categories tc ON tc.id = u.to_category_id
           LEFT JOIN payments p ON p.id = u.payment_id
           LEFT JOIN users au   ON au.id = u.approved_by
          WHERE u.user_id = ?
          ORDER BY u.id DESC',
        array((int) $userId)
    );
}

/**
 * Approve a registered, paid donor to upgrade to a higher category and pay
 * the difference. Creates the upgrade record + top-up payment and sends SMS,
 * email, and in-app congratulation + top-up notifications.
 *
 * @param  int    $userId
 * @param  int    $toCategoryId
 * @param  int    $adminId
 * @param  string $note
 * @return array  created category_upgrades row (with payment details)
 * @throws RuntimeException on invalid eligibility or state
 */
function upgrade_approve($userId, $toCategoryId, $adminId, $note = '')
{
    if (!upgrades_installed()) {
        throw new RuntimeException('Category upgrade migration (010_category_upgrades.sql) has not been applied.');
    }

    $user = one('SELECT * FROM users WHERE id = ? LIMIT 1', array((int) $userId));
    if (!upgrade_user_is_eligible($user)) {
        throw new RuntimeException('This donor must have registered and paid their initial registration fee before an upgrade can be approved.');
    }
    if (upgrade_open_for_user($userId)) {
        throw new RuntimeException('This donor already has an approved upgrade waiting for top-up payment. Cancel or complete it first.');
    }

    $fromCat = upgrade_current_category($user);
    $toCat   = category_find((int) $toCategoryId);
    if (!$toCat || !(int) $toCat['is_active']) {
        throw new RuntimeException('Choose an active target category.');
    }
    if ((int) $toCat['id'] === (int) $fromCat['id']) {
        throw new RuntimeException('The donor is already in the ' . $toCat['name'] . ' category.');
    }

    $paidKes   = upgrade_paid_kes($user);
    $targetFee = category_fee_kes($toCat);
    $diffKes   = $targetFee - $paidKes;

    if ($diffKes <= 0 || (int) $toCat['price_cents'] < (int) $fromCat['price_cents']) {
        throw new RuntimeException('Selected category must have a higher fee and tier than what the donor has already paid (KES '
            . number_format($paidKes) . ').');
    }

    $upgRef = make_reference('VX-UPG');
    while (scalar('SELECT 1 FROM category_upgrades WHERE reference = ?', array($upgRef))) {
        $upgRef = make_reference('VX-UPG');
    }

    $note = trim((string) $note);

    db()->beginTransaction();
    try {
        $payId = payment_create($user['id'], $toCat['id'], null, $diffKes, (string) $user['phone'], 'upgrade');
        $upgId = insert('category_upgrades', array(
            'reference'        => $upgRef,
            'user_id'          => (int) $user['id'],
            'from_category_id' => (int) $fromCat['id'],
            'to_category_id'   => (int) $toCat['id'],
            'paid_so_far_kes'  => $paidKes,
            'target_fee_kes'   => $targetFee,
            'difference_kes'   => $diffKes,
            'payment_id'       => (int) $payId,
            'status'           => 'approved',
            'note'             => $note !== '' ? $note : null,
            'approved_by'      => $adminId ? (int) $adminId : null,
        ));
        db()->commit();
    } catch (Exception $e) {
        db()->rollBack();
        throw $e;
    }

    $upgrade = upgrade_find_by_payment($payId);
    $payment = payment_find($payId);

    upgrade_send_approval_notices($user, $upgrade, $fromCat, $toCat, $payment);

    audit('upgrade.approved', 'category_upgrade', $upgId, array(
        'user_id' => (int) $user['id'],
        'from'    => $fromCat['slug'],
        'to'      => $toCat['slug'],
        'diff_kes'=> $diffKes,
        'pay_ref' => $payment['reference'],
    ));

    return upgrade_open_for_user($user['id']);
}

/**
 * Send congratulatory email, SMS and in-app notification telling the donor
 * they are approved to upgrade and the top-up amount due.
 */
function upgrade_send_approval_notices(array $user, array $upgrade, array $fromCat, array $toCat, array $payment)
{
    notify(
        $user['id'],
        'Congratulations! Category upgrade approved',
        'You have been approved to upgrade from ' . $fromCat['name'] . ' to ' . $toCat['name']
        . '. Top up ' . kes($upgrade['difference_kes']) . ' to activate your higher rate of '
        . money($toCat['price_cents']) . ' per collection.',
        'payment.php?ref=' . urlencode($payment['reference']),
        'money'
    );

    mail_upgrade_approved($user, $upgrade, $fromCat, $toCat, $payment);

    sms_user(
        $user,
        sms_text_upgrade_approved(
            $user['full_name'],
            $toCat['name'],
            money_short($toCat['price_cents']),
            (int) $upgrade['difference_kes'],
            $payment['reference']
        ),
        'upgrade_approved'
    );
}

/** Resend the congratulations + top-up notification for an open upgrade. */
function upgrade_resend_notice($upgradeId)
{
    $u = one('SELECT * FROM category_upgrades WHERE id = ? AND status = "approved" LIMIT 1', array((int) $upgradeId));
    if (!$u) {
        throw new RuntimeException('No open upgrade found to resend.');
    }
    $user    = one('SELECT * FROM users WHERE id = ?', array((int) $u['user_id']));
    $fromCat = category_find((int) $u['from_category_id']);
    $toCat   = category_find((int) $u['to_category_id']);
    $payment = payment_find((int) $u['payment_id']);
    if (!$user || !$fromCat || !$toCat || !$payment) {
        throw new RuntimeException('Upgrade details are incomplete.');
    }

    mail_upgrade_approved($user, $u, $fromCat, $toCat, $payment);
    sms_user(
        $user,
        sms_text_upgrade_approved(
            $user['full_name'],
            $toCat['name'],
            money_short($toCat['price_cents']),
            (int) $u['difference_kes'],
            $payment['reference']
        ),
        'upgrade_approved'
    );
    audit('upgrade.notice_resent', 'category_upgrade', $u['id']);
}

/** Cancel a pending upgrade before the donor pays the top-up. */
function upgrade_cancel($upgradeId, $adminId)
{
    $u = one('SELECT * FROM category_upgrades WHERE id = ? AND status = "approved" LIMIT 1', array((int) $upgradeId));
    if (!$u) {
        throw new RuntimeException('No open upgrade found to cancel.');
    }

    update_row('category_upgrades', array(
        'status'       => 'cancelled',
        'cancelled_by' => $adminId ? (int) $adminId : null,
        'cancelled_at' => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $u['id']));

    if (!empty($u['payment_id'])) {
        $p = payment_find((int) $u['payment_id']);
        if ($p && $p['status'] !== 'paid') {
            update_row('payments', array(
                'status'      => 'cancelled',
                'result_desc' => 'Category upgrade cancelled by staff',
                'updated_at'  => gmdate('Y-m-d H:i:s'),
            ), 'id = ?', array((int) $p['id']));
        }
    }

    audit('upgrade.cancelled', 'category_upgrade', $u['id'], array('user_id' => (int) $u['user_id']));
}

/**
 * Finalize a category upgrade once its top-up payment is settled.
 * Called from payment_mark_paid() when purpose === 'upgrade'.
 */
function upgrade_complete_payment($paymentId)
{
    $upgrade = upgrade_find_by_payment($paymentId);
    if (!$upgrade || $upgrade['status'] === 'completed') {
        return false;
    }

    $payment = payment_find($paymentId);
    $user    = one('SELECT * FROM users WHERE id = ?', array((int) $upgrade['user_id']));
    $fromCat = category_find((int) $upgrade['from_category_id']);
    $toCat   = category_find((int) $upgrade['to_category_id']);

    update_row('category_upgrades', array(
        'status'       => 'completed',
        'completed_at' => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $upgrade['id']));

    update_row('users', array(
        'category_id' => (int) $upgrade['to_category_id'],
        'updated_at'  => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $upgrade['user_id']));

    // Keep the donor's active/approved application reflecting their upgraded category.
    $app = application_latest((int) $upgrade['user_id']);
    if ($app && in_array($app['status'], array('pending', 'under_review', 'approved'), true)) {
        update_row('applications', array(
            'category_id' => (int) $upgrade['to_category_id'],
            'updated_at'  => gmdate('Y-m-d H:i:s'),
        ), 'id = ?', array((int) $app['id']));
    }

    if ($user && $fromCat && $toCat && $payment) {
        notify(
            $user['id'],
            'Category upgrade complete',
            'Your top-up of ' . kes($payment['amount_kes']) . ' is confirmed. You are now in the '
            . $toCat['name'] . ' category (' . money($toCat['price_cents']) . ' per collection).',
            'application.php',
            'money'
        );

        mail_upgrade_completed($user, $upgrade, $fromCat, $toCat, $payment);

        if (sms_wants('payment')) {
            sms_user(
                $user,
                sms_text_upgrade_completed(
                    $user['full_name'],
                    $toCat['name'],
                    kes($payment['amount_kes']),
                    money_short($toCat['price_cents'])
                ),
                'upgrade_completed'
            );
        }
    }

    audit('upgrade.completed', 'category_upgrade', (int) $upgrade['id'], array(
        'user_id'    => (int) $upgrade['user_id'],
        'to'         => $toCat ? $toCat['slug'] : (int) $upgrade['to_category_id'],
        'payment_id' => (int) $paymentId,
    ));

    return true;
}

/** Count of approved upgrades still awaiting top-up payment (for admin badge). */
function upgrades_open_count()
{
    if (!upgrades_installed()) {
        return 0;
    }
    return (int) scalar_safe('SELECT COUNT(*) FROM category_upgrades WHERE status = "approved"', array(), 0);
}

