<?php
/**
 * VEXIL - marketer accounts, promo referrals, commissions and payouts
 * ---------------------------------------------------------------------------
 * Administrators register marketer accounts from Admin > Marketers. Each
 * marketer receives a unique referral link (?ref=CODE) and promo code.
 *
 * Lifecycle
 *   1. Donor registers via link or enters promo code -> referred_by saved,
 *      marketer notified immediately via in-app, email and SMS.
 *   2. Donor pays registration fee -> payment_mark_paid() invokes
 *      marketer_credit_registration(), crediting 30% (setting
 *      marketer_commission_percent) converted cleanly to ledger currency, and
 *      notifying the marketer of their income via in-app, email and SMS.
 *   3. Marketer views referred donors, live KES/USD earnings, and requests
 *      withdrawals (M-Pesa, Bank transfer, or PayPal) fulfilled in
 *      Admin > Payouts.
 */

// ---------------------------------------------------------------------------
// Configuration helpers
// ---------------------------------------------------------------------------

/** Share of each referred donor's paid registration fee credited to a marketer. */
function marketer_commission_percent()
{
    $p = (int) setting('marketer_commission_percent', 30);
    return max(0, min(100, $p));
}

/** True once migration 009 is installed (or checks role column safely). */
function marketers_installed()
{
    return column_exists('transactions', 'source_payment_id');
}

/** Minimum marketer withdrawal in base-currency cents. */
function marketer_min_payout_cents()
{
    return max(100, (int) setting('marketer_min_payout_cents', 500));
}

/**
 * Exchange rate (KES per 1 unit of CURRENCY) used when converting a KES
 * registration commission into ledger cents on settlement. Never fails on a
 * live callback: falls back to the last cached rate or a plausible default.
 */
function marketer_settlement_rate()
{
    $base = function_exists('fx_base') ? fx_base() : (defined('CURRENCY') ? strtoupper(CURRENCY) : 'USD');
    if ($base === 'KES') {
        return 1.0;
    }

    if (function_exists('fx_rate')) {
        $live = fx_rate('KES');
        if ($live !== null && $live > 0) {
            return (float) $live;
        }
    }

    $cached = (float) setting('fx_' . strtolower($base) . '_kes', '0');
    if ($cached > 0 && (!function_exists('fx_rate_plausible') || fx_rate_plausible($base, 'KES', $cached))) {
        return $cached;
    }

    $fallback = (float) setting('fx_manual_rate', '0');
    if ($fallback > 0 && (!function_exists('fx_rate_plausible') || fx_rate_plausible($base, 'KES', $fallback))) {
        return $fallback;
    }

    return $base === 'USD' ? 130.0 : 140.0;
}

/** Exact whole/2dp KES equivalent of cents at current live/settlement rate. */
function marketer_cents_to_kes($cents)
{
    return (int) round(((int) $cents / 100) * marketer_settlement_rate());
}

// ---------------------------------------------------------------------------
// Account provisioning (Admin)
// ---------------------------------------------------------------------------

/** Validate / normalize a marketer promo code. */
function marketer_normalize_promo($raw)
{
    $code = strtoupper(preg_replace('/\s+/', '', (string) $raw));
    if ($code === '') {
        return '';
    }
    return $code;
}

/** Generate a unique promo code derived from the marketer's name. */
function marketer_generate_promo($fullName)
{
    $clean = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $fullName));
    $stem  = substr($clean, 0, 4);
    if (strlen($stem) < 2) {
        $stem = 'MK';
    }
    for ($i = 0; $i < 25; $i++) {
        $candidate = $stem . random_digits(4);
        if (!scalar('SELECT 1 FROM users WHERE UPPER(referral_code) = ?', array($candidate))) {
            return $candidate;
        }
    }
    $fallback = 'MK' . strtoupper(substr(random_hex(4), 0, 6));
    while (scalar('SELECT 1 FROM users WHERE UPPER(referral_code) = ?', array($fallback))) {
        $fallback = 'MK' . strtoupper(substr(random_hex(4), 0, 6));
    }
    return $fallback;
}

/**
 * Register a new marketer account from the admin portal.
 *
 * @param  array $in full_name, email, phone, promo_code, password, must_change, send_welcome
 * @return array created user row
 * @throws RuntimeException on validation error
 */
function marketer_create(array $in)
{
    $name        = trim((string) (isset($in['full_name']) ? $in['full_name'] : ''));
    $email       = trim((string) (isset($in['email']) ? $in['email'] : ''));
    $phoneRaw    = trim((string) (isset($in['phone']) ? $in['phone'] : ''));
    $promoRaw    = isset($in['promo_code']) ? $in['promo_code'] : '';
    $password    = (string) (isset($in['password']) ? $in['password'] : '');
    $mustChange  = !empty($in['must_change']);
    $sendWelcome = !isset($in['send_welcome']) || !empty($in['send_welcome']);

    if (strlen($name) < 3) {
        throw new RuntimeException('Enter the marketer full name.');
    }
    if (!valid_email($email)) {
        throw new RuntimeException('Enter a valid email address.');
    }
    if (scalar('SELECT 1 FROM users WHERE email = ? LIMIT 1', array($email))) {
        throw new RuntimeException('An account already uses that email address.');
    }

    $phoneNorm = msisdn($phoneRaw);
    if ($phoneRaw === '' || $phoneNorm === null) {
        throw new RuntimeException('Enter a valid mobile number for SMS notifications (e.g. 0712 345 678).');
    }

    $promo = marketer_normalize_promo($promoRaw);
    if ($promo !== '') {
        if (!preg_match('/^[A-Z0-9_-]{3,16}$/', $promo)) {
            throw new RuntimeException('Promo code must be 3-16 letters, numbers, dashes or underscores.');
        }
        if (scalar('SELECT 1 FROM users WHERE UPPER(referral_code) = ? LIMIT 1', array($promo))) {
            throw new RuntimeException('That promo code is already assigned to another account.');
        }
    } else {
        $promo = marketer_generate_promo($name);
    }

    $pwProblem = password_problem($password);
    if ($pwProblem) {
        throw new RuntimeException($pwProblem);
    }

    $username = generate_username($name);

    try {
        $id = insert('users', array(
            'username'             => $username,
            'email'                => $email,
            'password_hash'        => password_hash($password, PASSWORD_DEFAULT),
            'full_name'            => $name,
            'phone'                => '+' . $phoneNorm,
            'role'                 => 'marketer',
            'status'               => 'active',
            'donor_status'         => 'none',
            'referral_code'        => $promo,
            'must_apply'           => 0,
            'has_logged_in'        => 0,
            'must_change_password' => $mustChange ? 1 : 0,
        ));
    } catch (PDOException $e) {
        throw new RuntimeException('Could not register marketer account. Check migration 009 is applied and inputs are unique.');
    }

    $marketer = one('SELECT * FROM users WHERE id = ?', array((int) $id));
    $pct      = marketer_commission_percent();
    $link     = referral_link($marketer);

    notify($id, 'Welcome to the Marketer Programme',
        'Your promo code is ' . $promo . '. Earn ' . $pct . '% commission on every referred registration fee paid.',
        'index.php', 'users');

    if ($sendWelcome) {
        mail_marketer_welcome($marketer, $username, $promo, $link, $pct);
        if (sms_wants('register')) {
            sms_user($marketer, sms_text_marketer_welcome($name, $username, $promo, $pct), 'marketer_welcome');
        }
    }

    audit('marketer.create', 'user', $id, array('username' => $username, 'promo' => $promo));
    return $marketer;
}

// ---------------------------------------------------------------------------
// Signup & payment hooks
// ---------------------------------------------------------------------------

/**
 * Notify a marketer right when a donor registers using their link or promo code.
 */
function marketer_notify_signup(array $marketer, array $donor)
{
    if ($marketer['role'] !== 'marketer') {
        return;
    }

    $pct = marketer_commission_percent();
    $firstDonor = explode(' ', trim((string) $donor['full_name']))[0];

    notify($marketer['id'], 'New donor registered via your link',
        $donor['full_name'] . ' registered with your promo code ' . referral_code($marketer)
        . '. You earn ' . $pct . '% once they complete payment.',
        'donors.php', 'users');

    mail_marketer_signup($marketer, $donor, $pct);

    sms_user($marketer, sms_text_marketer_signup($donor['full_name'], referral_code($marketer), $pct),
        'marketer_signup');

    audit('marketer.donor_registered', 'user', (int) $donor['id'], array(
        'marketer' => (int) $marketer['id'],
    ));
}

/**
 * Credit 30% of a settled donor registration fee to the referring marketer.
 * Safe to call repeatedly: unique index on (user_id, kind, source_payment_id)
 * prevents duplicate credits for the same registration payment.
 *
 * @param  int $paymentId
 * @return int|null created transaction id, or null
 */
function marketer_credit_registration($paymentId)
{
    $payment = payment_find($paymentId);
    if (!$payment || $payment['status'] !== 'paid' || $payment['purpose'] !== 'registration') {
        return null;
    }
    if ($payment['mpesa_receipt'] === 'WAIVED' || (int) $payment['amount_kes'] <= 0) {
        return null;
    }

    $donor = one('SELECT * FROM users WHERE id = ?', array((int) $payment['user_id']));
    if (!$donor || empty($donor['referred_by'])) {
        return null;
    }

    $marketer = one('SELECT * FROM users WHERE id = ? AND role = "marketer" AND status = "active"',
        array((int) $donor['referred_by']));
    if (!$marketer) {
        return null;
    }

    $pct = marketer_commission_percent();
    if ($pct <= 0) {
        return null;
    }

    $commKes = round(((int) $payment['amount_kes'] * $pct) / 100, 2);
    if ($commKes <= 0) {
        return null;
    }

    $rate        = marketer_settlement_rate();
    $amountCents = max(1, (int) round(($commKes / $rate) * 100));

    $cat = !empty($payment['category_id']) ? category_find($payment['category_id']) : null;
    $desc = sprintf(
        '%d%% registration commission - %s (KES %s of KES %s%s)',
        $pct,
        $donor['full_name'],
        number_format($commKes, $commKes == floor($commKes) ? 0 : 2),
        number_format((int) $payment['amount_kes']),
        $cat ? ' ' . $cat['name'] : ''
    );

    if (empty($donor['referral_qualified_at'])) {
        update_row('users', array('referral_qualified_at' => gmdate('Y-m-d H:i:s')),
            'id = ?', array((int) $donor['id']));
    }

    $hasSourcePay = column_exists('transactions', 'source_payment_id');
    $txData = array(
        'user_id'      => (int) $marketer['id'],
        'direction'    => 'credit',
        'kind'         => 'referral',
        'amount_cents' => $amountCents,
        'status'       => 'available',
        'description'  => substr($desc, 0, 190),
        'reference'    => 'MKP-' . (int) $payment['id'],
    );
    if ($hasSourcePay) {
        $txData['source_payment_id'] = (int) $payment['id'];
        $txData['commission_kes']    = $commKes;
    } else {
        // Fallback idempotency check when migration 009 is pending.
        if (scalar('SELECT 1 FROM transactions WHERE user_id = ? AND kind = "referral" AND reference = ?',
            array((int) $marketer['id'], 'MKP-' . (int) $payment['id']))) {
            return null;
        }
    }

    try {
        $txId = insert('transactions', $txData);
    } catch (PDOException $e) {
        // Already credited for this payment.
        return null;
    }

    $bal = balances($marketer['id']);

    notify($marketer['id'], 'Commission earned',
        'KES ' . number_format($commKes, $commKes == floor($commKes) ? 0 : 2)
        . ' (' . money($amountCents) . ') credited from ' . $donor['full_name'] . '\'s registration payment.',
        'wallet.php', 'money');

    mail_marketer_commission($marketer, $donor, $payment, $commKes, $amountCents, $pct, $bal);

    sms_user($marketer, sms_text_marketer_commission($commKes, $donor['full_name'], $bal['available']),
        'marketer_commission');

    audit('marketer.commission', 'transaction', $txId, array(
        'marketer'   => (int) $marketer['id'],
        'donor'      => (int) $donor['id'],
        'payment_id' => (int) $payment['id'],
        'comm_kes'   => $commKes,
        'cents'      => $amountCents,
    ));

    return $txId;
}

// ---------------------------------------------------------------------------
// Queries for marketer portal & admin portal
// ---------------------------------------------------------------------------

/** All donors who registered under a marketer, with latest application, fee & commission status. */
function marketer_donors($marketerId, $filter = '', $search = '')
{
    $hasSourcePay = column_exists('transactions', 'source_payment_id');
    $where  = array('u.referred_by = ?', 'u.role = "user"');
    $params = array((int) $marketerId);

    if ($filter === 'paid') {
        $where[] = 'p.status = "paid"';
    } elseif ($filter === 'unpaid') {
        $where[] = '(p.id IS NULL OR p.status <> "paid")';
    }
    if ($search !== '') {
        $where[] = '(u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
        $like    = '%' . $search . '%';
        $params  = array_merge($params, array($like, $like, $like));
    }

    $commCols = $hasSourcePay
        ? 't.amount_cents AS commission_cents, t.commission_kes AS commission_kes,'
        : '0 AS commission_cents, NULL AS commission_kes,';

    $joinTx = $hasSourcePay
        ? 'LEFT JOIN transactions t ON t.user_id = u.referred_by AND t.kind = "referral" AND t.source_payment_id = p.id'
        : '';

    return all(
        'SELECT u.id, u.username, u.full_name, u.email, u.phone, u.donor_status,
                u.created_at, u.referral_qualified_at,
                a.id AS app_id, a.reference AS app_reference, a.status AS app_status,
                c.name AS category_name, c.registration_fee_kes,
                p.id AS payment_id, p.status AS payment_status, p.amount_kes AS payment_kes,
                p.paid_at, ' . $commCols . ' 1 AS _ok
           FROM users u
           LEFT JOIN applications a ON a.id = (SELECT MAX(a2.id) FROM applications a2 WHERE a2.user_id = u.id)
           LEFT JOIN categories c   ON c.id = COALESCE(a.category_id, u.category_id)
           LEFT JOIN payments p     ON p.id = (SELECT MAX(p2.id) FROM payments p2 WHERE p2.user_id = u.id AND p2.purpose = "registration")
           ' . $joinTx . '
          WHERE ' . implode(' AND ', $where) . '
          ORDER BY u.created_at DESC, u.id DESC',
        $params
    );
}

/** Headline counts and KES / base-currency earnings for one marketer. */
function marketer_stats($marketerId)
{
    $donors = marketer_donors($marketerId);
    $paid   = 0;
    $commKesTotal = 0.0;
    foreach ($donors as $d) {
        if ($d['payment_status'] === 'paid') {
            $paid++;
            if ($d['commission_kes'] !== null) {
                $commKesTotal += (float) $d['commission_kes'];
            }
        }
    }

    $bal = balances($marketerId);
    $earnedCents = (int) scalar(
        'SELECT COALESCE(SUM(amount_cents),0) FROM transactions
          WHERE user_id = ? AND kind = "referral" AND direction = "credit"',
        array((int) $marketerId), 0);

    return array(
        'donors_total' => count($donors),
        'donors_paid'  => $paid,
        'donors_unpaid'=> count($donors) - $paid,
        'earned_cents' => $earnedCents,
        'earned_kes'   => $commKesTotal > 0 ? $commKesTotal : marketer_cents_to_kes($earnedCents),
        'available_cents' => $bal['available'],
        'available_kes'   => marketer_cents_to_kes($bal['available']),
        'paid_out_cents'  => $bal['paid'],
        'donors'       => $donors,
    );
}

/** Payout methods available to a marketer (adds M-Pesa alongside Bank & PayPal). */
function marketer_payout_methods()
{
    return array(
        'mpesa'  => 'M-Pesa mobile money',
        'bank'   => 'Bank transfer',
        'paypal' => 'PayPal',
    );
}

/** Available / saved payout options for a marketer account. */
function marketer_payout_options(array $user)
{
    $opts = payout_options($user);
    $norm = msisdn((string) $user['phone']);

    return array(
        'mpesa' => array(
            'ready'   => $norm !== null,
            'summary' => $norm ? msisdn_display($norm) : null,
        ),
        'bank'   => $opts['bank'],
        'paypal' => $opts['paypal'],
    );
}

/** Resolve payee details & display string for a marketer payout method. */
function marketer_payout_payee(array $user, $method, $mpesaOverride = '')
{
    if ($method === 'mpesa') {
        $raw  = trim((string) $mpesaOverride) !== '' ? $mpesaOverride : (string) $user['phone'];
        $norm = msisdn($raw);
        if ($norm === null) {
            return null;
        }
        return array(
            msisdn_display($norm) . ' (' . $user['full_name'] . ')',
            array(
                'method' => 'mpesa',
                'name'   => $user['full_name'],
                'phone'  => $norm,
            ),
        );
    }
    return payout_payee($user, $method);
}

