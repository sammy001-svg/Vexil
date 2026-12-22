<?php
/**
 * VEXIL - donor profile extras
 * ---------------------------------------------------------------------------
 * Profile photographs, bank details for withdrawals, and the referral
 * programme. Kept out of donor.php, which is already the longest file here.
 *
 * UPLOAD SAFETY
 *
 * Nothing uploaded is ever written inside the web root. Avatars live in
 * storage/uploads/avatars, which Apache is told to refuse outright, and are
 * served by account/avatar.php, which sets the type itself. So even a file
 * that is somehow both a valid image and valid PHP cannot be executed: there
 * is no URL that would reach it as a script.
 *
 * On top of that the file must pass getimagesize(), the stored name is
 * generated rather than taken from the upload, and the extension comes from
 * the detected type. Where GD is available the image is re-encoded, which
 * discards any metadata or appended payload entirely.
 */

// ---------------------------------------------------------------------------
// Profile photographs
// ---------------------------------------------------------------------------

/** Where avatars are kept. Outside the web root on purpose. */
function avatar_dir()
{
    return STORAGE_PATH . '/uploads/avatars';
}

/** The stored file for a user row, or '' when they have none. */
function avatar_file(array $user)
{
    $name = isset($user['avatar_file']) ? trim((string) $user['avatar_file']) : '';
    if ($name === '') {
        return '';
    }

    // Defend the read as well as the write: only ever a bare generated name.
    if (!preg_match('/^[A-Za-z0-9_\-]+\.(jpg|png|gif|webp)$/', $name)) {
        return '';
    }

    $path = avatar_dir() . '/' . $name;
    return is_readable($path) ? $path : '';
}

/** True when this donor has a usable photograph on file. */
function has_avatar($user)
{
    return is_array($user) && avatar_file($user) !== '';
}

/** The URL that serves a donor's photograph, cache-busted by file time. */
function avatar_url(array $user)
{
    $path = avatar_file($user);
    if ($path === '') {
        return '';
    }
    return url('account/avatar.php?u=' . (int) $user['id'] . '&v=' . (int) @filemtime($path));
}

/** Largest upload accepted, in bytes. */
function avatar_max_bytes()
{
    $kb = (int) setting('avatar_max_kb', 4096);
    return max(256, min(10240, $kb)) * 1024;
}

/**
 * Validate and store an uploaded photograph.
 *
 * @param  int    $userId
 * @param  array  $file   one entry from $_FILES
 * @param  string $error  out: a message fit to show the donor
 * @return bool
 */
function avatar_store($userId, array $file, &$error = null)
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        $error = avatar_upload_error(isset($file['error']) ? $file['error'] : UPLOAD_ERR_NO_FILE);
        return false;
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        $error = 'That file did not arrive as an upload. Please try again.';
        return false;
    }

    $max = avatar_max_bytes();
    if ((int) $file['size'] > $max) {
        $error = 'That picture is ' . size_human((int) $file['size']) . '. The limit is '
               . size_human($max) . ' - most phones can shrink a photo before sending.';
        return false;
    }

    // The only thing that decides the type is what the bytes actually are.
    $info = @getimagesize($file['tmp_name']);
    if ($info === false || empty($info[2])) {
        $error = 'That file is not an image we can read. Use a JPEG, PNG, GIF or WebP.';
        return false;
    }

    $allowed = array(
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
    );
    if (defined('IMAGETYPE_WEBP')) {
        $allowed[IMAGETYPE_WEBP] = 'webp';
    }

    if (!isset($allowed[$info[2]])) {
        $error = 'That image type is not supported. Use a JPEG, PNG, GIF or WebP.';
        return false;
    }
    $ext = $allowed[$info[2]];

    if ($info[0] < 60 || $info[1] < 60) {
        $error = 'That picture is only ' . (int) $info[0] . ' by ' . (int) $info[1]
               . ' pixels, which is too small to recognise anyone. Use at least 200 by 200.';
        return false;
    }

    $dir = avatar_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        $error = 'The uploads folder could not be created. Your host may have it read-only.';
        error_log('Vexil: cannot create ' . $dir);
        return false;
    }

    $name = 'u' . (int) $userId . '-' . random_hex(8) . '.' . $ext;
    $dest = $dir . '/' . $name;

    // Re-encode where we can, which throws away EXIF, colour profiles and
    // anything appended after the image data. Where GD is missing the file is
    // stored as uploaded, which is safe because it is never served as code.
    if (!avatar_reencode($file['tmp_name'], $dest, $info[2])
        && !@move_uploaded_file($file['tmp_name'], $dest)) {
        $error = 'The picture could not be saved. Please try again.';
        return false;
    }
    @chmod($dest, 0644);

    $previous = scalar('SELECT avatar_file FROM users WHERE id = ?', array((int) $userId));
    update_row('users', array('avatar_file' => $name), 'id = ?', array((int) $userId));

    // Only now that the new one is in place is the old one expendable.
    if ($previous && preg_match('/^[A-Za-z0-9_\-]+\.(jpg|png|gif|webp)$/', $previous)) {
        @unlink($dir . '/' . $previous);
    }

    audit('profile.avatar', 'user', $userId);
    return true;
}

/**
 * Re-encode through GD, shrinking to a sane square-ish size.
 * Returns false when GD cannot do it, so the caller can fall back.
 */
function avatar_reencode($src, $dest, $type)
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        return false;
    }

    $raw = @file_get_contents($src);
    if ($raw === false) {
        return false;
    }

    $img = @imagecreatefromstring($raw);
    unset($raw);
    if ($img === false) {
        return false;
    }

    $w = imagesx($img);
    $h = imagesy($img);
    $maxSide = 512;

    if ($w > $maxSide || $h > $maxSide) {
        $scale = $maxSide / max($w, $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $resized = imagecreatetruecolor($nw, $nh);
        if ($resized !== false) {
            // Keep transparency for the formats that have it.
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $img = $resized;
        }
    }

    $ok = false;
    if ($type === IMAGETYPE_PNG && function_exists('imagepng')) {
        $ok = @imagepng($img, $dest, 6);
    } elseif ($type === IMAGETYPE_GIF && function_exists('imagegif')) {
        $ok = @imagegif($img, $dest);
    } elseif (defined('IMAGETYPE_WEBP') && $type === IMAGETYPE_WEBP && function_exists('imagewebp')) {
        $ok = @imagewebp($img, $dest, 85);
    } else {
        $ok = @imagejpeg($img, $dest, 85);
    }

    imagedestroy($img);
    return (bool) $ok;
}

/** Remove a donor's photograph. */
function avatar_remove($userId)
{
    $user = one('SELECT * FROM users WHERE id = ?', array((int) $userId));
    if (!$user) {
        return false;
    }
    $path = avatar_file($user);
    if ($path !== '') {
        @unlink($path);
    }
    update_row('users', array('avatar_file' => null), 'id = ?', array((int) $userId));
    audit('profile.avatar_removed', 'user', $userId);
    return true;
}

/** PHP's upload error codes, in words a donor can act on. */
function avatar_upload_error($code)
{
    switch ((int) $code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'That picture is larger than this server accepts. Try one under '
                 . size_human(avatar_max_bytes()) . '.';
        case UPLOAD_ERR_PARTIAL:
            return 'The upload was interrupted. Please try again.';
        case UPLOAD_ERR_NO_FILE:
            return 'Choose a picture first.';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
            return 'This server could not save the upload. Tell your coordinator.';
        case UPLOAD_ERR_EXTENSION:
            return 'The upload was blocked by the server configuration.';
    }
    return 'The picture could not be uploaded. Please try again.';
}

/** Bytes as something readable. */
function size_human($bytes)
{
    $bytes = (int) $bytes;
    if ($bytes >= 1048576) {
        return rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.') . ' MB';
    }
    return max(1, (int) round($bytes / 1024)) . ' KB';
}

// ---------------------------------------------------------------------------
// Bank details
// ---------------------------------------------------------------------------

/**
 * A donor's saved bank details, with the account number decrypted.
 * Returns null when nothing has been saved.
 */
function bank_details(array $user)
{
    if (empty($user['bank_account_name']) && empty($user['bank_account_enc'])) {
        return null;
    }

    $number = '';
    if (!empty($user['bank_account_enc'])) {
        $plain = decrypt_value($user['bank_account_enc']);
        $number = $plain === null ? '' : $plain;
    }

    return array(
        'account_name' => (string) $user['bank_account_name'],
        'bank_name'    => (string) $user['bank_name'],
        'branch'       => (string) $user['bank_branch'],
        'account'      => $number,
        'swift'        => (string) $user['bank_swift'],
        'updated_at'   => $user['bank_updated_at'],
    );
}

/** True when there is enough on file to pay this donor by bank transfer. */
function bank_details_complete($user)
{
    $b = is_array($user) ? bank_details($user) : null;
    return $b !== null && $b['account_name'] !== '' && $b['bank_name'] !== '' && $b['account'] !== '';
}

/**
 * Save bank details. The account number is encrypted at rest; everything else
 * is readable, because staff processing a payout have to see it.
 *
 * @param  array  $in     account_name, bank_name, branch, account, swift
 * @param  array  $errors out: field => message
 * @return bool
 */
function bank_details_save($userId, array $in, array &$errors = array())
{
    $clean = array(
        'account_name' => trim(isset($in['account_name']) ? $in['account_name'] : ''),
        'bank_name'    => trim(isset($in['bank_name'])    ? $in['bank_name']    : ''),
        'branch'       => trim(isset($in['branch'])       ? $in['branch']       : ''),
        'account'      => preg_replace('/\s+/', '', trim(isset($in['account']) ? $in['account'] : '')),
        'swift'        => strtoupper(trim(isset($in['swift']) ? $in['swift'] : '')),
    );

    // The full number is never sent back to the browser, so an empty box
    // means "keep the one on file", not "remove it".
    if ($clean['account'] === '') {
        $current = one('SELECT * FROM users WHERE id = ?', array((int) $userId));
        $saved   = $current ? bank_details($current) : null;
        if ($saved && $saved['account'] !== '') {
            $clean['account'] = $saved['account'];
        }
    }

    if (strlen($clean['account_name']) < 3) {
        $errors['account_name'] = 'Enter the name exactly as the bank holds it.';
    }
    if (strlen($clean['bank_name']) < 2) {
        $errors['bank_name'] = 'Enter your bank.';
    }
    if (!preg_match('/^[A-Za-z0-9\-]{5,34}$/', $clean['account'])) {
        $errors['account'] = 'Enter the account number, 5 to 34 letters or digits.';
    }
    if ($clean['swift'] !== '' && !preg_match('/^[A-Z0-9]{8}([A-Z0-9]{3})?$/', $clean['swift'])) {
        $errors['swift'] = 'A SWIFT or BIC code is 8 or 11 letters and digits.';
    }

    if ($errors) {
        return false;
    }

    $enc = encrypt_value($clean['account']);
    if ($enc === null) {
        // Storing an account number in the clear is not an acceptable
        // fallback, so refuse rather than quietly downgrade.
        $errors['account'] = 'This server cannot encrypt the account number, so it has not '
                           . 'been saved. Tell your coordinator: OpenSSL is missing.';
        error_log('Vexil: OpenSSL unavailable, refusing to store a bank account number.');
        return false;
    }

    update_row('users', array(
        'bank_account_name' => $clean['account_name'],
        'bank_name'         => $clean['bank_name'],
        'bank_branch'       => $clean['branch'] !== '' ? $clean['branch'] : null,
        'bank_account_enc'  => $enc,
        'bank_swift'        => $clean['swift'] !== '' ? $clean['swift'] : null,
        'bank_updated_at'   => gmdate('Y-m-d H:i:s'),
    ), 'id = ?', array((int) $userId));

    audit('profile.bank', 'user', $userId);
    return true;
}

/** A one-line description of where a payout is going, for the payout record. */
function bank_destination(array $user)
{
    $b = bank_details($user);
    if ($b === null) {
        return '';
    }
    $tail = $b['account'] !== '' ? '****' . substr($b['account'], -4) : '';
    return trim($b['bank_name'] . ' ' . $tail . ' - ' . $b['account_name'], ' -');
}

/** The last four digits only, for showing a saved account back to its owner. */
function bank_masked(array $user)
{
    $b = bank_details($user);
    if ($b === null || $b['account'] === '') {
        return '';
    }
    return $b['bank_name'] . ' ••••' . substr($b['account'], -4);
}

// ---------------------------------------------------------------------------
// PayPal
// ---------------------------------------------------------------------------

function paypal_email($user)
{
    return is_array($user) && !empty($user['paypal_email']) ? (string) $user['paypal_email'] : '';
}

/** "j•••@gmail.com" - enough to recognise, not enough to harvest. */
function paypal_masked($email)
{
    $email = (string) $email;
    $at = strpos($email, '@');
    if ($at === false || $at < 1) {
        return $email;
    }
    return substr($email, 0, 1) . '•••' . substr($email, $at);
}

/**
 * Save the address PayPal payouts go to. An empty value leaves the saved one
 * alone, so a form that only changes the bank account does not erase it.
 */
function paypal_save($userId, $email, &$error = null)
{
    $email = strtolower(trim((string) $email));
    if ($email === '') {
        return true;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Enter the email address your PayPal account uses.';
        return false;
    }
    update_row('users', array('paypal_email' => $email), 'id = ?', array((int) $userId));
    audit('profile.paypal', 'user', $userId);
    return true;
}

// ---------------------------------------------------------------------------
// Payout methods
// ---------------------------------------------------------------------------

/** The ways a withdrawal can be paid. */
function payout_methods()
{
    return array('bank' => 'Bank transfer', 'paypal' => 'PayPal');
}

/** A label for any method, including ones no longer offered. */
function payout_method_label($method)
{
    $all = payout_methods() + array('mpesa' => 'M-Pesa', 'wire' => 'International wire');
    return isset($all[$method]) ? $all[$method] : ucfirst((string) $method);
}

/** For each method: is it ready to use, and what to show for it. */
function payout_options(array $user)
{
    $bank = bank_details_complete($user) ? bank_masked($user) : '';
    $pp   = paypal_email($user);
    return array(
        'bank'   => array('ready' => $bank !== '', 'summary' => $bank),
        'paypal' => array('ready' => $pp !== '',   'summary' => $pp !== '' ? paypal_masked($pp) : ''),
    );
}

/**
 * Where a payout is to go, in full, frozen at the moment it is requested.
 * Returns array(destination text, payee details) or null when the method is
 * not set up.
 */
function payout_payee(array $user, $method)
{
    if ($method === 'bank' && bank_details_complete($user)) {
        $b = bank_details($user);
        return array(bank_destination($user), array(
            'method'       => 'bank',
            'account_name' => $b['account_name'],
            'bank_name'    => $b['bank_name'],
            'branch'       => $b['branch'],
            'account'      => $b['account'],
            'swift'        => $b['swift'],
        ));
    }
    if ($method === 'paypal' && paypal_email($user) !== '') {
        $pp = paypal_email($user);
        return array('PayPal - ' . $pp, array('method' => 'paypal', 'email' => $pp));
    }
    return null;
}

/** Read a payout's frozen payee back, or null when it has none. */
function payout_payee_read(array $payout)
{
    if (empty($payout['payee_enc'])) {
        return null;
    }
    $plain = decrypt_value($payout['payee_enc']);
    $data  = $plain === null ? null : json_decode($plain, true);
    return is_array($data) ? $data : null;
}

// ---------------------------------------------------------------------------
// Referrals
// ---------------------------------------------------------------------------

/** The share of a referred donor's compensation paid to their referrer. */
function referral_percent()
{
    $p = (int) setting('referral_percent', 15);
    return max(0, min(100, $p));
}

function referrals_open()
{
    return setting('referrals_open', '1') === '1' && referral_percent() > 0;
}

/**
 * This donor's referral code, generated on first use.
 *
 * Built from the alphabet make_reference() uses, which has no characters that
 * can be misread aloud - these get repeated over the phone.
 */
function referral_code(array $user)
{
    $code = isset($user['referral_code']) ? trim((string) $user['referral_code']) : '';
    if ($code !== '') {
        return $code;
    }

    for ($i = 0; $i < 8; $i++) {
        $candidate = make_reference('VX');
        $candidate = substr($candidate, 3);   // drop the "VX-" prefix
        if (!scalar('SELECT 1 FROM users WHERE referral_code = ?', array($candidate))) {
            update_row('users', array('referral_code' => $candidate), 'id = ?', array((int) $user['id']));
            return $candidate;
        }
    }

    // Vanishingly unlikely; fall back to something certainly unique.
    $candidate = strtoupper(substr(random_hex(5), 0, 8));
    update_row('users', array('referral_code' => $candidate), 'id = ?', array((int) $user['id']));
    return $candidate;
}

/** The link a donor shares. */
function referral_link(array $user)
{
    return url('register.php?ref=' . urlencode(referral_code($user)));
}

/** Find a donor or marketer by referral / promo code. */
function referral_find($code)
{
    $code = strtoupper(preg_replace('/\s+/', '', (string) $code));
    if ($code === '' || !preg_match('/^[A-Z0-9_-]{3,20}$/', $code)) {
        return null;
    }
    return one('SELECT * FROM users WHERE UPPER(referral_code) = ? AND role IN ("user","marketer") AND status = "active" LIMIT 1',
        array($code));
}

/**
 * Record who referred a newly registered donor.
 *
 * Refuses self-referral, and refuses to overwrite an existing referrer: the
 * first one to bring someone in is the one who gets paid, and letting a later
 * code replace it would be a way to steal a bonus.
 */
function referral_attach($userId, $code)
{
    $referrer = referral_find($code);
    if (!$referrer || (int) $referrer['id'] === (int) $userId) {
        return false;
    }
    if ($referrer['role'] === 'user' && !referrals_open()) {
        return false;
    }
    if ($referrer['role'] === 'marketer' && function_exists('marketer_commission_percent')
        && marketer_commission_percent() <= 0) {
        return false;
    }

    $existing = scalar('SELECT referred_by FROM users WHERE id = ?', array((int) $userId));
    if ($existing) {
        return false;
    }

    update_row('users', array('referred_by' => (int) $referrer['id']), 'id = ?', array((int) $userId));
    audit('referral.attached', 'user', $userId, array(
        'referrer'      => (int) $referrer['id'],
        'referrer_role' => $referrer['role'],
    ));

    if ($referrer['role'] === 'marketer' && function_exists('marketer_notify_signup')) {
        $donor = one('SELECT * FROM users WHERE id = ?', array((int) $userId));
        if ($donor) {
            marketer_notify_signup($referrer, $donor);
        }
    }

    return true;
}

/**
 * Mark a referral as payable.
 *
 * Called once the referred donor's application has been released into review,
 * which only happens with the registration fee settled. Before that moment
 * nothing is owed, which is what stops a bonus being farmed by registering
 * accounts that never go anywhere.
 */
function referral_qualify($userId)
{
    $user = one('SELECT * FROM users WHERE id = ?', array((int) $userId));
    if (!$user || empty($user['referred_by']) || !empty($user['referral_qualified_at'])) {
        return false;
    }

    update_row('users', array('referral_qualified_at' => gmdate('Y-m-d H:i:s')),
        'id = ?', array((int) $userId));

    $referrer = one('SELECT * FROM users WHERE id = ?', array((int) $user['referred_by']));
    if ($referrer && $referrer['role'] === 'user') {
        notify($referrer['id'], 'Your referral is confirmed',
            explode(' ', $user['full_name'])[0] . ' has completed their application and paid '
            . 'their registration fee. You now earn ' . referral_percent()
            . '% of everything they are paid.', 'referrals.php', 'users');

        if (sms_wants('referral')) {
            sms_user($referrer, sms_text_referral_qualified(
                explode(' ', $user['full_name'])[0], referral_percent()), 'referral_qualified');
        }

        mail_referral_qualified($referrer, $user, referral_percent());
    }

    audit('referral.qualified', 'user', $userId);
    return true;
}

/**
 * Pay the referrer their share of a compensation credit.
 *
 * The bonus is funded by the company: the referred donor's own transaction is
 * never touched, so nobody is quietly paying for having been recruited.
 *
 * Idempotent through the unique key on (user_id, kind, source_transaction_id),
 * so running it twice over the same earning pays once.
 *
 * @param  int $transactionId  the referred donor's compensation credit
 * @return int|null            the bonus transaction id, or null
 */
function referral_pay_bonus($transactionId)
{
    if (!referrals_open() || !column_exists('transactions', 'source_transaction_id')) {
        return null;
    }

    $tx = one('SELECT * FROM transactions WHERE id = ?', array((int) $transactionId));
    if (!$tx || $tx['direction'] !== 'credit' || $tx['kind'] !== 'session') {
        return null;
    }

    $earner = one('SELECT * FROM users WHERE id = ?', array((int) $tx['user_id']));
    if (!$earner || empty($earner['referred_by']) || empty($earner['referral_qualified_at'])) {
        return null;
    }

    $referrer = one('SELECT * FROM users WHERE id = ? AND role = "user" AND status = "active"',
        array((int) $earner['referred_by']));
    if (!$referrer) {
        return null;
    }

    $percent = referral_percent();
    $amount  = (int) floor(((int) $tx['amount_cents'] * $percent) / 100);
    if ($amount <= 0) {
        return null;
    }

    try {
        $id = insert('transactions', array(
            'user_id'               => (int) $referrer['id'],
            'source_transaction_id' => (int) $tx['id'],
            'direction'             => 'credit',
            'kind'                  => 'referral',
            'amount_cents'          => $amount,
            'status'                => 'available',
            'description'           => $percent . '% referral bonus - '
                                     . explode(' ', $earner['full_name'])[0] . "'s collection",
            'reference'             => 'REF-' . (int) $tx['id'],
        ));
    } catch (Exception $e) {
        // The unique key did its job: this earning has already paid a bonus.
        return null;
    }

    notify($referrer['id'], 'Referral bonus earned',
        money($amount) . ' added to your balance - ' . $percent . '% of '
        . explode(' ', $earner['full_name'])[0] . "'s latest collection.", 'referrals.php', 'money');

    if (sms_wants('referral')) {
        sms_user($referrer, sms_text_referral_bonus(money($amount),
            explode(' ', $earner['full_name'])[0]), 'referral_bonus');
    }

    mail_referral_bonus($referrer, $earner, $amount, $percent, balances($referrer['id']));

    audit('referral.bonus', 'transaction', $id, array(
        'from' => (int) $earner['id'], 'amount' => $amount, 'percent' => $percent,
    ));
    return $id;
}

/** Everyone this donor has brought in. */
function referrals_for($userId)
{
    return all(
        'SELECT id, full_name, created_at, donor_status, referral_qualified_at
           FROM users WHERE referred_by = ? ORDER BY created_at DESC',
        array((int) $userId)
    );
}

/** Headline numbers for the referral panel. */
function referral_stats($userId)
{
    $rows = referrals_for($userId);

    $qualified = 0;
    foreach ($rows as $r) {
        if (!empty($r['referral_qualified_at'])) {
            $qualified++;
        }
    }

    return array(
        'total'     => count($rows),
        'qualified' => $qualified,
        'pending'   => count($rows) - $qualified,
        'earned'    => (int) scalar(
            'SELECT COALESCE(SUM(amount_cents),0) FROM transactions
              WHERE user_id = ? AND kind = "referral" AND direction = "credit"',
            array((int) $userId), 0),
        'people'    => $rows,
    );
}
