<?php
/**
 * VEXIL - donor domain logic
 * ---------------------------------------------------------------------------
 * The business rules live here so that the admin pages, the donor pages and
 * the installer all behave identically.
 *
 * Lifecycle
 *   register -> (username emailed) -> first sign-in -> apply + choose category
 *   -> admin approves and sets the harvest date
 *   -> pending balance credited + approval email with the date
 *   -> admin marks the session complete -> balance becomes available
 *   -> donor requests a payout -> admin pays -> balance marked paid
 */

// ---------------------------------------------------------------------------
// Categories
// ---------------------------------------------------------------------------

function categories_active()
{
    return all('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, price_cents ASC');
}

function categories_all()
{
    return all('SELECT * FROM categories ORDER BY sort_order ASC, price_cents ASC');
}

function category_find($id)
{
    return one('SELECT * FROM categories WHERE id = ? LIMIT 1', array((int) $id));
}

function category_by_slug($slug)
{
    return one('SELECT * FROM categories WHERE slug = ? LIMIT 1', array($slug));
}

// ---------------------------------------------------------------------------
// Applications
// ---------------------------------------------------------------------------

/** The donor's most recent application, or null. */
function application_latest($userId)
{
    return one(
        'SELECT a.*, c.name AS category_name, c.slug AS category_slug, c.price_cents, c.screening_level
           FROM applications a
           JOIN categories c ON c.id = a.category_id
          WHERE a.user_id = ?
          ORDER BY a.id DESC LIMIT 1',
        array((int) $userId)
    );
}

function application_find($id)
{
    return one(
        'SELECT a.*, c.name AS category_name, c.slug AS category_slug, c.price_cents,
                c.screening_level, c.monthly_cap,
                u.full_name, u.username, u.email, u.phone, u.country, u.city, u.dob
           FROM applications a
           JOIN categories c ON c.id = a.category_id
           JOIN users u      ON u.id = a.user_id
          WHERE a.id = ? LIMIT 1',
        array((int) $id)
    );
}

/** True when the donor may submit a new application. */
function can_apply($user)
{
    if (!$user) {
        return false;
    }
    if (setting('applications_open', '1') !== '1') {
        return false;
    }
    $latest = application_latest($user['id']);
    if (!$latest) {
        return true;
    }
    return in_array($latest['status'], array('rejected', 'withdrawn'), true);
}

/**
 * Create an application and notify the donor.
 * @return int new application id
 */
function application_create($userId, $categoryId, array $data, $status = 'pending')
{
    $reference = make_reference('VX-APP');
    while (scalar('SELECT 1 FROM applications WHERE reference = ?', array($reference))) {
        $reference = make_reference('VX-APP');
    }

    $appId = insert('applications', array(
        'reference'       => $reference,
        'user_id'         => (int) $userId,
        'category_id'     => (int) $categoryId,
        'status'          => $status,
        'fee_kes'         => category_fee_kes($categoryId),
        'height_cm'       => $data['height_cm'] !== '' ? (int) $data['height_cm'] : null,
        'weight_kg'       => $data['weight_kg'] !== '' ? (int) $data['weight_kg'] : null,
        'blood_type'      => $data['blood_type'],
        'eye_color'       => $data['eye_color'],
        'hair_color'      => $data['hair_color'],
        'ethnicity'       => $data['ethnicity'],
        'education'       => $data['education'],
        'occupation'      => $data['occupation'],
        'marital_status'  => $data['marital_status'],
        'tobacco'         => $data['tobacco'],
        'alcohol'         => $data['alcohol'],
        'medications'     => $data['medications'],
        'medical_history' => $data['medical_history'],
        'family_history'  => $data['family_history'],
        'motivation'      => $data['motivation'],
        'consent_terms'   => !empty($data['consent_terms']) ? 1 : 0,
        'consent_screen'  => !empty($data['consent_screen']) ? 1 : 0,
    ));

    update_row('users', array(
        'donor_status' => 'pending',
        'category_id'  => (int) $categoryId,
        'must_apply'   => 0,
    ), 'id = ?', array((int) $userId));

    $cat = category_find($categoryId);
    audit('application.create', 'application', $appId, array(
        'category' => $cat['slug'],
        'status'   => $status,
    ));

    // When a registration fee is outstanding the donor hears nothing yet:
    // the confirmation goes out once the payment settles.
    if ($status === 'pending') {
        application_announce($appId);
    }

    return $appId;
}

/**
 * Tell the donor their application is in the queue.
 * Separated out so it can fire either at submission (free packages) or
 * after the registration fee settles (paid packages).
 */
function application_announce($appId)
{
    $app = one('SELECT * FROM applications WHERE id = ?', array((int) $appId));
    if (!$app) {
        return;
    }
    $user = one('SELECT * FROM users WHERE id = ?', array((int) $app['user_id']));
    $cat  = category_find($app['category_id']);
    if (!$user || !$cat) {
        return;
    }

    notify($user['id'], 'Application submitted',
        'Your application to the ' . $cat['name'] . ' programme is under review. Reference '
        . $app['reference'] . '.', 'application.php', 'clock');

    mail_application_received($user, $app, $cat);

    if (sms_wants('application')) {
        sms_user($user, sms_text_application_received($app['reference']), 'application_received');
    }
}

/**
 * Move an application out of awaiting_payment and into the review queue.
 * Called by payment_mark_paid() once the registration fee has settled.
 */
function application_activate($appId)
{
    $app = one('SELECT * FROM applications WHERE id = ?', array((int) $appId));
    if (!$app || $app['status'] !== 'awaiting_payment') {
        return false;
    }

    update_row('applications', array(
        'status'     => 'pending',
        'updated_at' => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $appId));

    update_row('users', array('donor_status' => 'pending'),
        'id = ?', array((int) $app['user_id']));

    application_announce($appId);

    // The fee has settled and the application is in the queue, which is the
    // point at which a referral becomes payable. Doing it here rather than on
    // registration is what stops bonuses being farmed from accounts that sign
    // up and go no further.
    referral_qualify((int) $app['user_id']);

    audit('application.activated', 'application', $appId);
    return true;
}

/**
 * Approve an application: enrol the donor, schedule the collection session,
 * credit the pending balance and send the approval email.
 *
 * @param int    $appId
 * @param string $sessionDate  Y-m-d, chosen by the administrator
 * @param string $sessionTime  H:i
 * @param array  $opts         facility, city, country, instructions, notes, credit (bool)
 * @return array               array(appointment, transactionId)
 */
function application_approve($appId, $sessionDate, $sessionTime, array $opts = array())
{
    $app = application_find($appId);
    if (!$app) {
        throw new RuntimeException('Application not found.');
    }

    $actor    = current_user();
    $actorId  = $actor ? (int) $actor['id'] : null;
    $facility = !empty($opts['facility']) ? $opts['facility'] : setting('collection_facility', 'Vexil Andrology Suite');
    $city     = !empty($opts['city'])     ? $opts['city']     : setting('collection_city', 'Nairobi');
    $country  = !empty($opts['country'])  ? $opts['country']  : setting('collection_country', 'Kenya');

    db()->beginTransaction();
    try {
        update_row('applications', array(
            'status'      => 'approved',
            'admin_notes' => isset($opts['notes']) ? $opts['notes'] : null,
            'reviewed_by' => $actorId,
            'reviewed_at' => gmdate('Y-m-d H:i:s'),
            'updated_at'  => gmdate('Y-m-d H:i:s'),
        ), 'id = ?', array((int) $appId));

        update_row('users', array(
            'donor_status' => 'approved',
            'category_id'  => (int) $app['category_id'],
            'must_apply'   => 0,
        ), 'id = ?', array((int) $app['user_id']));

        $apptId = insert('appointments', array(
            'user_id'        => (int) $app['user_id'],
            'application_id' => (int) $appId,
            'category_id'    => (int) $app['category_id'],
            'session_date'   => $sessionDate,
            'session_time'   => $sessionTime !== '' ? $sessionTime : '09:00',
            'facility'       => $facility,
            'city'           => $city,
            'country'        => $country,
            'status'         => 'scheduled',
            'instructions'   => isset($opts['instructions']) ? $opts['instructions'] : null,
            'created_by'     => $actorId,
        ));

        $txId = null;
        if (!isset($opts['credit']) || $opts['credit']) {
            $txId = insert('transactions', array(
                'user_id'        => (int) $app['user_id'],
                'appointment_id' => $apptId,
                'direction'      => 'credit',
                'kind'           => 'session',
                'amount_cents'   => (int) $app['price_cents'],
                'status'         => 'pending',
                'description'    => $app['category_name'] . ' collection - ' . fmt_date($sessionDate, 'j M Y'),
                'reference'      => $app['reference'],
                'created_by'     => $actorId,
            ));
        }

        db()->commit();
    } catch (Exception $e) {
        db()->rollBack();
        throw $e;
    }

    $user = one('SELECT * FROM users WHERE id = ?', array((int) $app['user_id']));
    $appt = one('SELECT * FROM appointments WHERE id = ?', array($apptId));
    $cat  = category_find($app['category_id']);
    $bal  = balances($app['user_id']);

    notify($user['id'], 'Application approved',
        'Welcome to the ' . $cat['name'] . ' programme. Your first collection is on '
        . fmt_date_long($sessionDate) . '.',
        'index.php', 'check');

    mail_application_approved($user, $app, $cat, $appt, $bal);

    if (sms_wants('approval')) {
        sms_user($user, sms_text_approved($cat['name'], fmt_date($sessionDate, 'j M Y')), 'approved');
    }

    audit('application.approve', 'application', $appId, array(
        'session_date' => $sessionDate,
        'category'     => $cat['slug'],
        'credited'     => $txId ? (int) $app['price_cents'] : 0,
    ));

    return array('appointment' => $appt, 'transaction_id' => $txId);
}

/** Reject an application and email the donor. */
function application_reject($appId, $reason)
{
    $app   = application_find($appId);
    if (!$app) {
        throw new RuntimeException('Application not found.');
    }
    $actor = current_user();

    update_row('applications', array(
        'status'        => 'rejected',
        'reject_reason' => $reason,
        'reviewed_by'   => $actor ? (int) $actor['id'] : null,
        'reviewed_at'   => gmdate('Y-m-d H:i:s'),
        'updated_at'    => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $appId));

    update_row('users', array('donor_status' => 'rejected'), 'id = ?', array((int) $app['user_id']));

    $user = one('SELECT * FROM users WHERE id = ?', array((int) $app['user_id']));
    $cat  = category_find($app['category_id']);

    notify($user['id'], 'Application decision',
        'Your application to the ' . $cat['name'] . ' programme was not approved.',
        'application.php', 'alert');

    mail_application_rejected($user, $app, $cat, $reason);

    if (sms_wants('approval')) {
        sms_user($user, sms_text_rejected(), 'rejected');
    }

    audit('application.reject', 'application', $appId, array('reason' => excerpt($reason, 180)));
}

/** Move an application into the "under review" state. */
function application_mark_review($appId)
{
    update_row('applications', array(
        'status'     => 'under_review',
        'updated_at' => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $appId));

    $app = application_find($appId);
    if ($app) {
        notify($app['user_id'], 'Application under review',
            'Our clinical team has begun reviewing application ' . $app['reference'] . '.',
            'application.php', 'clock');
    }
    audit('application.review', 'application', $appId);
}

// ---------------------------------------------------------------------------
// Appointments (collection / harvesting sessions)
// ---------------------------------------------------------------------------

function appointments_for_user($userId, $limit = 50)
{
    return all(
        'SELECT a.*, c.name AS category_name,
                (SELECT amount_cents FROM transactions t WHERE t.appointment_id = a.id LIMIT 1) AS amount_cents,
                (SELECT status FROM transactions t WHERE t.appointment_id = a.id LIMIT 1) AS tx_status
           FROM appointments a
           LEFT JOIN categories c ON c.id = a.category_id
          WHERE a.user_id = ?
          ORDER BY a.session_date DESC, a.id DESC
          LIMIT ' . (int) $limit,
        array((int) $userId)
    );
}

/** The next scheduled session for a donor, or null. */
function appointment_next($userId)
{
    return one(
        'SELECT * FROM appointments
          WHERE user_id = ? AND status = "scheduled" AND session_date >= CURDATE()
          ORDER BY session_date ASC LIMIT 1',
        array((int) $userId)
    );
}

/**
 * Schedule an extra session for an already-approved donor.
 * Credits the donor's category rate as a pending transaction.
 */
function appointment_create($userId, $sessionDate, $sessionTime, array $opts = array())
{
    $user = one('SELECT * FROM users WHERE id = ?', array((int) $userId));
    if (!$user) {
        throw new RuntimeException('Donor not found.');
    }
    $cat   = $user['category_id'] ? category_find($user['category_id']) : null;
    $actor = current_user();

    $apptId = insert('appointments', array(
        'user_id'      => (int) $userId,
        'category_id'  => $cat ? (int) $cat['id'] : null,
        'session_date' => $sessionDate,
        'session_time' => $sessionTime !== '' ? $sessionTime : '09:00',
        'facility'     => !empty($opts['facility']) ? $opts['facility'] : setting('collection_facility', 'Vexil Andrology Suite'),
        'city'         => !empty($opts['city'])     ? $opts['city']     : setting('collection_city', 'Nairobi'),
        'country'      => !empty($opts['country'])  ? $opts['country']  : setting('collection_country', 'Kenya'),
        'status'       => 'scheduled',
        'instructions' => isset($opts['instructions']) ? $opts['instructions'] : null,
        'created_by'   => $actor ? (int) $actor['id'] : null,
    ));

    if ($cat && (!isset($opts['credit']) || $opts['credit'])) {
        insert('transactions', array(
            'user_id'        => (int) $userId,
            'appointment_id' => $apptId,
            'direction'      => 'credit',
            'kind'           => 'session',
            'amount_cents'   => (int) $cat['price_cents'],
            'status'         => 'pending',
            'description'    => $cat['name'] . ' collection - ' . fmt_date($sessionDate, 'j M Y'),
            'created_by'     => $actor ? (int) $actor['id'] : null,
        ));
    }

    $appt = one('SELECT * FROM appointments WHERE id = ?', array($apptId));
    notify($userId, 'Collection session scheduled',
        'You are booked for ' . fmt_date_long($sessionDate) . ' at ' . $appt['facility'] . '.',
        'sessions.php', 'calendar');
    mail_session_scheduled($user, $appt, true);

    if (sms_wants('session')) {
        sms_user($user, sms_text_session(fmt_date($sessionDate, 'j M Y'),
            fmt_time($appt['session_time']), true), 'session_scheduled');
    }

    audit('appointment.create', 'appointment', $apptId, array('date' => $sessionDate));

    return $apptId;
}

/** Change the date or details of a session and email the donor. */
function appointment_reschedule($apptId, $sessionDate, $sessionTime, array $opts = array())
{
    $appt = one('SELECT * FROM appointments WHERE id = ?', array((int) $apptId));
    if (!$appt) {
        throw new RuntimeException('Session not found.');
    }

    $fields = array(
        'session_date' => $sessionDate,
        'session_time' => $sessionTime !== '' ? $sessionTime : $appt['session_time'],
        'updated_at'   => gmdate('Y-m-d H:i:s'),
    );
    foreach (array('facility', 'city', 'country', 'instructions') as $k) {
        if (isset($opts[$k]) && $opts[$k] !== '') {
            $fields[$k] = $opts[$k];
        }
    }
    update_row('appointments', $fields, 'id = ?', array((int) $apptId));

    // Keep the linked ledger entry description in step with the new date.
    q('UPDATE transactions SET description = ?, updated_at = UTC_TIMESTAMP()
        WHERE appointment_id = ? AND status = "pending"',
        array(
            (string) (($appt['category_id'] ? (category_find($appt['category_id'])['name'] . ' collection - ') : 'Collection - ')
                . fmt_date($sessionDate, 'j M Y')),
            (int) $apptId,
        ));

    $fresh = one('SELECT * FROM appointments WHERE id = ?', array((int) $apptId));
    $user  = one('SELECT * FROM users WHERE id = ?', array((int) $appt['user_id']));

    notify($user['id'], 'Your collection date has changed',
        'Your session is now scheduled for ' . fmt_date_long($sessionDate) . '.',
        'sessions.php', 'calendar');
    mail_session_scheduled($user, $fresh, false);

    if (sms_wants('session')) {
        sms_user($user, sms_text_session(fmt_date($sessionDate, 'j M Y'),
            fmt_time($fresh['session_time']), false), 'session_moved');
    }

    audit('appointment.reschedule', 'appointment', $apptId, array(
        'from' => $appt['session_date'], 'to' => $sessionDate,
    ));
}

/**
 * Change a session status.
 * completed -> the linked pending credit becomes available
 * missed / cancelled -> the linked pending credit is cancelled
 */
function appointment_set_status($apptId, $status, $notes = null)
{
    $appt = one('SELECT * FROM appointments WHERE id = ?', array((int) $apptId));
    if (!$appt) {
        throw new RuntimeException('Session not found.');
    }
    $user = one('SELECT * FROM users WHERE id = ?', array((int) $appt['user_id']));

    update_row('appointments', array(
        'status'     => $status,
        'notes'      => $notes !== null ? $notes : $appt['notes'],
        'updated_at' => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $apptId));

    if ($status === 'completed') {
        q('UPDATE transactions SET status = "available", updated_at = UTC_TIMESTAMP()
            WHERE appointment_id = ? AND status = "pending" AND direction = "credit"',
            array((int) $apptId));

        $credit = one('SELECT * FROM transactions
                        WHERE appointment_id = ? AND direction = "credit" AND kind = "session"
                        ORDER BY id LIMIT 1', array((int) $apptId));

        // Whoever referred this donor earns their share of it. Funded by
        // Vexil: the credit above is not reduced by a single cent.
        if ($credit) {
            referral_pay_bonus((int) $credit['id']);
        }

        $amount = (int) scalar('SELECT amount_cents FROM transactions WHERE appointment_id = ? LIMIT 1',
            array((int) $apptId), 0);
        $bal = balances($appt['user_id']);

        notify($user['id'], 'Compensation cleared',
            money($amount) . ' from your session on ' . fmt_date($appt['session_date'], 'j M Y')
            . ' is now available to withdraw.',
            'wallet.php', 'money');
        mail_session_completed($user, $appt, $bal, $amount);

        if (sms_wants('session')) {
            sms_user($user, sms_text_session_done(money($amount)), 'session_completed');
        }

    } elseif (in_array($status, array('missed', 'cancelled'), true)) {
        // Read the held amount before cancelling it, so the donor can be told
        // exactly what was released rather than finding a tile has changed.
        $held = (int) scalar(
            'SELECT amount_cents FROM transactions
              WHERE appointment_id = ? AND status = "pending" AND direction = "credit" LIMIT 1',
            array((int) $apptId), 0);

        q('UPDATE transactions SET status = "cancelled", updated_at = UTC_TIMESTAMP()
            WHERE appointment_id = ? AND status = "pending"', array((int) $apptId));

        notify($user['id'], 'Session ' . $status,
            'Your session on ' . fmt_date($appt['session_date'], 'j M Y') . ' was marked as '
            . $status . '.' . ($held > 0 ? ' The ' . money($held) . ' held against it has been released.' : ''),
            'sessions.php', 'alert');

        mail_session_missed($user, $appt, $status, $held);

        if (sms_wants('session')) {
            sms_user($user, sms_text_session_missed(fmt_date($appt['session_date'], 'j M'), $status),
                'session_' . $status);
        }
    }

    audit('appointment.' . $status, 'appointment', $apptId);
}

// ---------------------------------------------------------------------------
// Ledger and payouts
// ---------------------------------------------------------------------------

function transactions_for_user($userId, $limit = 100, $offset = 0)
{
    return all(
        'SELECT * FROM transactions WHERE user_id = ?
          ORDER BY created_at DESC, id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset,
        array((int) $userId)
    );
}

/** Manual credit or debit entered by an administrator. */
function transaction_manual($userId, $direction, $kind, $amountCents, $description, $status = 'available')
{
    $actor = current_user();
    $id = insert('transactions', array(
        'user_id'      => (int) $userId,
        'direction'    => $direction,
        'kind'         => $kind,
        'amount_cents' => (int) $amountCents,
        'status'       => $status,
        'description'  => $description,
        'created_by'   => $actor ? (int) $actor['id'] : null,
    ));

    notify($userId, ($direction === 'credit' ? 'Account credited' : 'Account adjusted'),
        ($direction === 'credit' ? '+' : '-') . money($amountCents) . ' - ' . $description,
        'wallet.php', 'money');

    audit('transaction.manual', 'transaction', $id, array(
        'direction' => $direction, 'amount' => $amountCents,
    ));
    return $id;
}

/** Donor-initiated withdrawal request. */
function payout_request($userId, $amountCents, $method, $destination, array $payee = null)
{
    $bal = balances($userId);
    if ($amountCents <= 0) {
        throw new RuntimeException('Enter an amount greater than zero.');
    }
    if ($amountCents > $bal['available']) {
        throw new RuntimeException('That amount is more than your available balance of ' . money($bal['available']) . '.');
    }
    $reqRole = scalar('SELECT role FROM users WHERE id = ?', array((int) $userId), 'user');
    $min     = ($reqRole === 'marketer' && function_exists('marketer_min_payout_cents'))
             ? marketer_min_payout_cents()
             : (int) setting('min_payout_cents', 5000);
    if ($amountCents < $min) {
        throw new RuntimeException('The minimum withdrawal is ' . money($min) . '.');
    }

    $reference = make_reference('VX-PAY');
    while (scalar('SELECT 1 FROM payouts WHERE reference = ?', array($reference))) {
        $reference = make_reference('VX-PAY');
    }

    // The full payee - account number included - is encrypted with the payout
    // so staff can pay it, and so later edits to the donor's saved details
    // cannot redirect a payment that has already been asked for.
    $payeeEnc = null;
    if ($payee !== null) {
        $payeeEnc = encrypt_value(json_encode($payee));
        if ($payeeEnc === null) {
            throw new RuntimeException('Your payment details could not be stored securely. '
                . 'Please tell your coordinator.');
        }
    }

    $id = insert('payouts', array(
        'reference'    => $reference,
        'user_id'      => (int) $userId,
        'amount_cents' => (int) $amountCents,
        'method'       => $method,
        'destination'  => $destination,
        'payee_enc'    => $payeeEnc,
        'status'       => 'requested',
    ));

    // Acknowledge it at once. A donor who has just asked for their money
    // should never be left wondering whether the request registered.
    $user  = one('SELECT * FROM users WHERE id = ?', array((int) $userId));
    $fresh = one('SELECT * FROM payouts WHERE id = ?', array($id));

    if ($user && $fresh) {
        notify($userId, 'Withdrawal requested',
            money($amountCents) . ' to ' . $destination . '. Reference ' . $reference
            . '. We will email you a receipt once it is sent.', 'wallet.php', 'money');

        mail_payout_requested($user, $fresh, balances($userId));

        if (sms_wants('payment')) {
            sms_user($user, sms_text_payout_requested(money($amountCents), $reference),
                'payout_requested');
        }
    }

    audit('payout.request', 'payout', $id, array('amount' => $amountCents));
    return $id;
}

/** Administrator marks a payout as sent and the ledger is settled. */
function payout_mark_paid($payoutId, $notes = null)
{
    $payout = one('SELECT * FROM payouts WHERE id = ?', array((int) $payoutId));
    if (!$payout) {
        throw new RuntimeException('Payout not found.');
    }
    $actor = current_user();

    db()->beginTransaction();
    try {
        update_row('payouts', array(
            'status'       => 'paid',
            'notes'        => $notes !== null ? $notes : $payout['notes'],
            'processed_by' => $actor ? (int) $actor['id'] : null,
            'processed_at' => gmdate('Y-m-d H:i:s'),
        ), 'id = ?', array((int) $payoutId));

        // A debit against the available balance records the money leaving.
        insert('transactions', array(
            'user_id'      => (int) $payout['user_id'],
            'direction'    => 'debit',
            'kind'         => 'payout',
            'amount_cents' => (int) $payout['amount_cents'],
            'status'       => 'available',
            'description'  => 'Withdrawal ' . $payout['reference'],
            'reference'    => $payout['reference'],
            'created_by'   => $actor ? (int) $actor['id'] : null,
        ));

        db()->commit();
    } catch (Exception $e) {
        db()->rollBack();
        throw $e;
    }

    $user  = one('SELECT * FROM users WHERE id = ?', array((int) $payout['user_id']));
    $fresh = one('SELECT * FROM payouts WHERE id = ?', array((int) $payoutId));
    $bal   = balances($payout['user_id']);

    notify($user['id'], 'Payout sent',
        money($payout['amount_cents']) . ' has been sent. Reference ' . $payout['reference'] . '.',
        'wallet.php', 'money');
    mail_payout_paid($user, $fresh, $bal);

    if (sms_wants('payment')) {
        sms_user($user, sms_text_payout(money($payout['amount_cents']), $payout['reference']), 'payout_paid');
    }

    audit('payout.paid', 'payout', $payoutId, array('amount' => $payout['amount_cents']));
}

function payout_set_status($payoutId, $status, $notes = null)
{
    $payout = one('SELECT * FROM payouts WHERE id = ?', array((int) $payoutId));
    if (!$payout) {
        throw new RuntimeException('Payout not found.');
    }
    $actor = current_user();
    update_row('payouts', array(
        'status'       => $status,
        'notes'        => $notes,
        'processed_by' => $actor ? (int) $actor['id'] : null,
        'processed_at' => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $payoutId));

    notify($payout['user_id'], 'Withdrawal ' . $status,
        'Your request ' . $payout['reference'] . ' for ' . money($payout['amount_cents'])
        . ' is now ' . $status . '.', 'wallet.php', 'money');

    // Being told "rejected" with no explanation reads as money lost. Spell
    // out that the balance is untouched.
    if ($status === 'rejected') {
        $pu = one('SELECT * FROM users WHERE id = ?', array((int) $payout['user_id']));
        if ($pu) {
            mail_payout_rejected($pu, $payout, (string) $notes);
            if (sms_wants('payment')) {
                sms_user($pu, sms_text_payout_rejected(money($payout['amount_cents']),
                    $payout['reference']), 'payout_rejected');
            }
        }
    }

    audit('payout.' . $status, 'payout', $payoutId);
}

// ---------------------------------------------------------------------------
// Notifications
// ---------------------------------------------------------------------------

function notifications_unread_count($userId)
{
    return (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0',
        array((int) $userId), 0);
}

function notifications_recent($userId, $limit = 8)
{
    return all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $limit,
        array((int) $userId));
}

function notifications_mark_all_read($userId)
{
    q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', array((int) $userId));
}

// ---------------------------------------------------------------------------
// Dashboard statistics for the admin home page
// ---------------------------------------------------------------------------

function admin_stats()
{
    return array(
        'donors_total'     => (int) scalar('SELECT COUNT(*) FROM users WHERE role = "user"', array(), 0),
        'donors_approved'  => (int) scalar('SELECT COUNT(*) FROM users WHERE role = "user" AND donor_status = "approved"', array(), 0),
        'apps_pending'     => (int) scalar('SELECT COUNT(*) FROM applications WHERE status IN ("pending","under_review")', array(), 0),
        'apps_total'       => (int) scalar('SELECT COUNT(*) FROM applications', array(), 0),
        'sessions_upcoming'=> (int) scalar('SELECT COUNT(*) FROM appointments WHERE status = "scheduled" AND session_date >= CURDATE()', array(), 0),
        'sessions_done'    => (int) scalar('SELECT COUNT(*) FROM appointments WHERE status = "completed"', array(), 0),
        'payouts_pending'  => (int) scalar('SELECT COUNT(*) FROM payouts WHERE status IN ("requested","approved")', array(), 0),
        'messages_unread'  => (int) scalar('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0', array(), 0),
        'liability_pending'=> (int) scalar('SELECT COALESCE(SUM(amount_cents),0) FROM transactions WHERE status = "pending" AND direction = "credit"', array(), 0),
        'liability_avail'  => (int) scalar('SELECT COALESCE(SUM(CASE WHEN direction="credit" THEN amount_cents ELSE -amount_cents END),0) FROM transactions WHERE status = "available"', array(), 0),
        'paid_total'       => (int) scalar('SELECT COALESCE(SUM(amount_cents),0) FROM payouts WHERE status = "paid"', array(), 0),
    );
}
