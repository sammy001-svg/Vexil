<?php
/**
 * VEXIL - registration completion reminders
 * ---------------------------------------------------------------------------
 * Donors who created an account but have not paid their registration fee:
 *
 *   * applicants whose latest application is held at awaiting_payment, and
 *   * people who registered but never submitted an application at all.
 *
 * Anyone with a settled registration payment, or whose application has
 * already moved past the payment step (approved, in review, waived...), is
 * left alone.
 *
 * Staff send the reminder from Admin > Unpaid Registrations (or from an
 * individual donor's page), to one donor or to everyone at once, by SMS,
 * email, or both. Each message states the fee, the compensation it unlocks
 * converted to KES at the verified exchange rate, and a direct link to the
 * client sign-in page.
 */

/** True once migration 006 has added the reminder bookkeeping columns. */
function fee_reminders_tracked()
{
    return column_exists('users', 'fee_reminder_at');
}

/**
 * Donors who have not completed their registration payment.
 *
 * @param  array|null $ids     restrict to these user ids
 * @param  string     $search  name, email, phone or username fragment
 * @param  string     $stage   '', 'awaiting_payment', 'not_applied', 'never_reminded'
 * @return array rows: user fields + app_* fields of their latest application
 */
function fee_reminder_targets(array $ids = null, $search = '', $stage = '')
{
    $tracked = fee_reminders_tracked();
    $where   = array(
        'u.role = "user"',
        'u.status = "active"',
        'NOT EXISTS (SELECT 1 FROM payments p WHERE p.user_id = u.id
                        AND p.status = "paid" AND p.purpose = "registration")',
        '(a.id IS NULL OR a.status = "awaiting_payment")',
    );
    $params = array();

    if ($ids !== null) {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return array();
        }
        $where[] = 'u.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $params  = array_merge($params, $ids);
    }
    if ($search !== '') {
        $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.username LIKE ?)';
        $like    = '%' . $search . '%';
        $params  = array_merge($params, array($like, $like, $like, $like));
    }
    if ($stage === 'awaiting_payment') {
        $where[] = 'a.id IS NOT NULL';
    } elseif ($stage === 'not_applied') {
        $where[] = 'a.id IS NULL';
    } elseif ($stage === 'never_reminded' && $tracked) {
        $where[] = 'u.fee_reminder_at IS NULL';
    }

    return all(
        'SELECT u.id, u.username, u.full_name, u.email, u.phone, u.category_id, u.created_at,
                ' . ($tracked ? 'u.fee_reminder_at, u.fee_reminder_count' : 'NULL AS fee_reminder_at, 0 AS fee_reminder_count') . ',
                a.id AS app_id, a.reference AS app_reference, a.status AS app_status,
                a.category_id AS app_category_id, a.fee_kes AS app_fee_kes
           FROM users u
           LEFT JOIN applications a
                  ON a.id = (SELECT MAX(a2.id) FROM applications a2 WHERE a2.user_id = u.id)
          WHERE ' . implode(' AND ', $where) . '
          ORDER BY u.created_at DESC',
        $params
    );
}

/** How many donors are waiting on their registration payment (for the admin menu badge). */
function fee_reminder_count()
{
    return (int) scalar_safe(
        'SELECT COUNT(*) FROM users u
           LEFT JOIN applications a
                  ON a.id = (SELECT MAX(a2.id) FROM applications a2 WHERE a2.user_id = u.id)
          WHERE u.role = "user" AND u.status = "active"
            AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.user_id = u.id
                               AND p.status = "paid" AND p.purpose = "registration")
            AND (a.id IS NULL OR a.status = "awaiting_payment")', array(), 0);
}

/**
 * Work out what a reminder to this donor should say.
 *
 * @param  array $row   a fee_reminder_targets() row
 * @param  float $rate  base currency -> KES
 * @return array category (row|null), fee_kes, benefit_kes, approx (bool: "from"/"up to"),
 *               payment_ref (string|null), login_url, stage
 */
function fee_reminder_context(array $row, $rate)
{
    static $cats = null;
    if ($cats === null) {
        $cats = array();
        foreach (categories_active() as $c) {
            $cats[(int) $c['id']] = $c;
        }
    }

    $catId   = (int) ($row['app_category_id'] ? $row['app_category_id'] : $row['category_id']);
    $cat     = $catId && isset($cats[$catId]) ? $cats[$catId] : ($catId ? category_find($catId) : null);
    $openRef = null;

    if ($cat) {
        $fee = (int) $row['app_fee_kes'] > 0 ? (int) $row['app_fee_kes'] : category_fee_kes($cat);
        if ($row['app_id']) {
            // The open payment row holds the exact amount and reference the STK push asks for.
            $open = one('SELECT reference, amount_kes FROM payments WHERE application_id = ? AND status <> "paid"
                          ORDER BY id DESC LIMIT 1', array((int) $row['app_id']));
            if ($open) {
                $openRef = $open['reference'];
                if ((int) $open['amount_kes'] > 0) {
                    $fee = (int) $open['amount_kes'];
                }
            }
        }
        $benefitCents = (int) $cat['price_cents'];
        $approx       = false;
    } else {
        // No category chosen yet: quote the lowest registration fee and highest benefit on offer.
        $fees = array();
        $benefitCents = 0;
        foreach ($cats as $c) {
            if ((int) $c['registration_fee_kes'] > 0) {
                $fees[] = (int) $c['registration_fee_kes'];
            }
            $benefitCents = max($benefitCents, (int) $c['price_cents']);
        }
        $fee    = $fees ? min($fees) : 0;
        $approx = true;
    }

    return array(
        'category'    => $cat,
        'fee_kes'     => $fee,
        'benefit_kes' => cents_to_kes($benefitCents, $rate),
        'approx'      => $approx,
        'stage'       => $row['app_id'] ? 'awaiting_payment' : 'not_applied',
        'payment_ref' => $openRef,
        'login_url'   => url('login.php?u=' . rawurlencode($row['username'])),
    );
}

/** SMS body for one donor, always including the benefit in KES and the client login link. */
function sms_text_registration_incomplete(array $row, array $ctx)
{
    $name = sms_firstname($row['full_name']);
    $link = $ctx['login_url'];

    if ($ctx['approx']) {
        return sprintf('%s: Hi %s, complete your registration%s to unlock donor compensation of up to '
            . 'KES %s per collection. Log in: %s',
            sms_brand(), $name,
            $ctx['fee_kes'] > 0 ? ' (fee from KES ' . sms_kes($ctx['fee_kes']) . ')' : '',
            sms_kes($ctx['benefit_kes']), $link);
    }

    if ($ctx['fee_kes'] > 0) {
        return sprintf('%s: Hi %s, pay your KES %s registration fee to unlock your %s benefit of '
            . 'KES %s per collection. Log in: %s',
            sms_brand(), $name, sms_kes($ctx['fee_kes']), $ctx['category']['name'],
            sms_kes($ctx['benefit_kes']), $link);
    }

    return sprintf('%s: Hi %s, complete your %s registration to unlock your benefit of '
        . 'KES %s per collection. Log in: %s',
        sms_brand(), $name, $ctx['category']['name'],
        sms_kes($ctx['benefit_kes']), $link);
}

/** Email for one donor, stating the fee, KES benefit at the verified FX rate, and client login link. */
function mail_registration_incomplete(array $user, array $ctx, array $fx)
{
    $cat  = $ctx['category'];
    $rows = array();

    if ($cat) {
        $rows['Programme'] = $cat['name'];
        if ($ctx['fee_kes'] > 0) {
            $rows['Registration fee'] = 'KES ' . number_format($ctx['fee_kes']);
        }
        $rows['Your benefit'] = 'KES ' . number_format($ctx['benefit_kes']) . ' per approved collection';
        if ($fx['mode'] !== 'same') {
            $rows['Equivalent'] = money_short($cat['price_cents']) . ' ' . fx_base();
        }
    } else {
        if ($ctx['fee_kes'] > 0) {
            $rows['Registration fee'] = 'From KES ' . number_format($ctx['fee_kes']);
        }
        $rows['Compensation'] = 'Up to KES ' . number_format($ctx['benefit_kes']) . ' per approved collection';
    }
    if ($fx['mode'] !== 'same') {
        $rows['Exchange rate'] = '1 ' . $fx['from'] . ' = KES ' . number_format($fx['rate'], 2)
            . ' (' . fmt_date($fx['fetched_at'] ? $fx['fetched_at'] : gmdate('Y-m-d'), 'j M Y') . ')';
    }

    $intro = $ctx['stage'] === 'awaiting_payment'
        ? '<p>Your application' . ($cat ? ' to the <strong>' . e($cat['name']) . '</strong> programme' : '')
          . ' is saved, but it cannot reach our clinical team until the one-off registration fee is paid.</p>'
        : '<p>You created your Vexil donor account but have not finished registering yet. Sign in, '
          . 'choose your donor category and pay the one-off registration fee to complete it.</p>';

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . $intro
      . '<p>Once your registration payment is complete you unlock your donor benefit of '
      . '<strong>' . ($ctx['approx'] ? 'up to ' : '') . 'KES ' . number_format($ctx['benefit_kes'])
      . '</strong> for every approved collection.</p>'
      . mail_detail_rows($rows)
      . '<p>Sign in with your username <strong>' . e($user['username']) . '</strong> (or your email '
      . 'address), open your dashboard and press <em>Pay by M-Pesa</em>. A prompt appears on your '
      . 'own handset and nothing is taken until you enter your PIN.</p>'
      . '<p style="font-size:13px;color:#6E8290">Shilling amounts are converted from '
      . e(fx_base()) . ' at the rate shown and may move slightly with the exchange rate on the day '
      . 'you are paid. We will never phone or text you asking for your M-Pesa PIN.</p>'
      . '<p style="font-size:13px;color:#6E8290">Client login link: <a href="' . e($ctx['login_url'])
      . '" style="color:#0B5D8A">' . e($ctx['login_url']) . '</a></p>';

    return send_mail($user['email'], 'Complete your Vexil registration to unlock your benefit',
        mail_layout('Complete your registration', $body,
            array('text' => 'Log in to complete registration', 'url' => $ctx['login_url'])),
        array('to_name' => $user['full_name'], 'template' => 'registration_incomplete'));
}

/**
 * Send the reminder to a list of donors (or everyone currently eligible).
 *
 * @param  array|null $userIds   null = everyone currently eligible
 * @param  bool       $bySms
 * @param  bool       $byEmail
 * @param  int        $skipHours skip donors reminded within this many hours (0 = never skip)
 * @return array      counts: targets, sms_sent, sms_failed, sms_skipped, mail_sent, mail_failed, skipped_recent, rate
 * @throws RuntimeException when no trustworthy exchange rate is available or no channel chosen
 */
function fee_reminders_send($userIds, $bySms, $byEmail, $skipHours = 0)
{
    $fx = fx_rate_info('KES');
    if ($fx['rate'] === null) {
        throw new RuntimeException('No reliable exchange rate is available, so nothing was sent. '
            . ($fx['error'] !== '' ? $fx['error'] . ' ' : '')
            . 'Verify or pin a manual rate on Unpaid Registrations and try again.');
    }
    if (!$bySms && !$byEmail) {
        throw new RuntimeException('Choose SMS, email, or both.');
    }

    @set_time_limit(0);

    $rows  = fee_reminder_targets($userIds === null ? null : (array) $userIds);
    $stats = array('targets' => count($rows), 'sms_sent' => 0, 'sms_failed' => 0, 'sms_skipped' => 0,
                   'mail_sent' => 0, 'mail_failed' => 0, 'skipped_recent' => 0, 'rate' => $fx['rate']);
    $tracked = fee_reminders_tracked();

    foreach ($rows as $row) {
        if ($skipHours > 0 && !empty($row['fee_reminder_at'])
            && strtotime($row['fee_reminder_at'] . ' UTC') > time() - $skipHours * 3600) {
            $stats['skipped_recent']++;
            continue;
        }

        $ctx     = fee_reminder_context($row, $fx['rate']);
        $reached = false;

        if ($bySms) {
            if (trim((string) $row['phone']) === '' || msisdn($row['phone']) === null) {
                $stats['sms_skipped']++;
            } elseif (sms_user($row, sms_text_registration_incomplete($row, $ctx), 'registration_incomplete')) {
                $stats['sms_sent']++;
                $reached = true;
            } else {
                $stats['sms_failed']++;
            }
        }

        if ($byEmail && trim((string) $row['email']) !== '') {
            if (mail_registration_incomplete($row, $ctx, $fx)) {
                $stats['mail_sent']++;
                $reached = true;
            } else {
                $stats['mail_failed']++;
            }
        }

        if ($reached) {
            $inAppLink = $ctx['payment_ref']
                ? 'payment.php?ref=' . urlencode($ctx['payment_ref'])
                : ($row['app_id'] ? 'application.php' : 'apply.php');

            notify($row['id'], 'Complete your registration',
                'Pay your registration fee to unlock your benefit of '
                . ($ctx['approx'] ? 'up to ' : '') . 'KES ' . number_format($ctx['benefit_kes']) . ' per collection.',
                $inAppLink, 'money');

            if ($tracked) {
                q('UPDATE users SET fee_reminder_at = UTC_TIMESTAMP(),
                                    fee_reminder_count = fee_reminder_count + 1 WHERE id = ?',
                    array((int) $row['id']));
            }
        }
    }

    audit('fee_reminder.sent', 'user', null, array(
        'targets' => $stats['targets'], 'sms' => $stats['sms_sent'], 'email' => $stats['mail_sent'],
        'rate' => $fx['rate'], 'rate_mode' => $fx['mode'],
    ));

    return $stats;
}
