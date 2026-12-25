<?php
/**
 * VEXIL - shared helpers
 */

// ---------------------------------------------------------------------------
// Output + URLs
// ---------------------------------------------------------------------------

/** HTML-escape. */
function e($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Base URL with no trailing slash (auto-detected when APP_URL is empty). */
function base_url()
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    if (APP_URL !== '') {
        return $base = rtrim(APP_URL, '/');
    }

    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
           || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    $scheme = $https ? 'https' : 'http';
    $host   = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';

    // Work out the folder the application lives in, so it also runs from a
    // sub-directory such as http://localhost/vexil/
    $self = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
    $dir  = str_replace('\\', '/', dirname($self));
    $dir  = preg_replace('#/(account|admin|marketer)$#', '', $dir);
    $dir  = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');

    return $base = $scheme . '://' . $host . $dir;
}

/** Absolute URL for a path inside the app. */
function url($path = '')
{
    return base_url() . '/' . ltrim((string) $path, '/');
}

/** Absolute URL for an asset. */
/**
 * URL for a file in assets/, with a cache-busting version stamp.
 *
 * .htaccess asks browsers to hold CSS and JS for a month, which is right for
 * production but means an edit would otherwise never reach anyone who had
 * already loaded the old file. Appending the file's modification time gives
 * each revision its own URL, so a change is picked up immediately and an
 * unchanged file still comes from cache.
 */
function asset($path)
{
    $path = ltrim($path, '/');
    $url  = url('assets/' . $path);

    // Only stamp things that are actually cached hard and change often.
    if (preg_match('/\.(css|js)$/i', $path)) {
        $file = BASE_PATH . '/assets/' . $path;
        if (is_file($file)) {
            $stamp = @filemtime($file);
            if ($stamp) {
                $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . $stamp;
            }
        }
    }
    return $url;
}

/** Redirect and stop. */
function redirect($path, $code = 302)
{
    $to = (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) ? $path : url($path);
    header('Location: ' . $to, true, $code);
    exit;
}

/** True when the request is a POST. */
function is_post()
{
    return isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST';
}

/** Read and trim a request value. */
function input($key, $default = '')
{
    $src = is_post() ? $_POST : $_GET;
    if (!isset($src[$key])) {
        return $default;
    }
    $v = $src[$key];
    return is_string($v) ? trim($v) : $v;
}

/** Read a GET value regardless of method. */
function query($key, $default = '')
{
    return isset($_GET[$key]) ? (is_string($_GET[$key]) ? trim($_GET[$key]) : $_GET[$key]) : $default;
}

/** Current page file name, used to highlight navigation. */
function current_page()
{
    return basename(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '');
}

/**
 * True on a donor portal page for a signed-in donor.
 *
 * The portal gets its own chrome - a slim top bar and a one-line footer -
 * rather than the public site's. A signed-in donor managing their account
 * should not be wading through "Donor Categories" and "How It Works" to do it.
 */
function in_portal()
{
    static $in = null;
    if ($in !== null) {
        return $in;
    }
    $script = strtr(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '', chr(92), '/');
    $u = function_exists('current_user') ? current_user() : null;
    return $in = (
        ($u && $u['role'] === 'user' && strpos($script, '/account/') !== false)
        || ($u && $u['role'] === 'marketer' && strpos($script, '/marketer/') !== false)
    );
}

/** `active` when the given file is the current page. */
function nav_active($file)
{
    return current_page() === $file ? ' class="is-active"' : '';
}

// ---------------------------------------------------------------------------
// Formatting
// ---------------------------------------------------------------------------

/** Format an integer number of cents as currency. */
/**
 * The symbol to print in front of an amount, validated.
 *
 * A configured symbol is only trusted when it looks like one. A value that is
 * long, or contains digits, is a misconfiguration rather than a currency sign,
 * and printing it would corrupt every figure on the site: "262145200.00"
 * instead of "$200.00". In that case fall back to the symbol for the currency
 * code, and then to the code itself, which is always safe to show.
 */
function currency_symbol()
{
    static $symbol = null;
    if ($symbol !== null) {
        return $symbol;
    }

    $known = array(
        'USD' => '$',  'KES' => 'KSh', 'EUR' => '&euro;', 'GBP' => '&pound;',
        'JPY' => '&yen;', 'NGN' => '&#8358;', 'ZAR' => 'R', 'UGX' => 'USh',
        'TZS' => 'TSh', 'CAD' => 'CA$', 'AUD' => 'A$', 'INR' => '&#8377;',
    );
    $code = defined('CURRENCY') ? strtoupper(trim((string) CURRENCY)) : 'USD';

    $configured = defined('CURRENCY_SYMBOL') ? trim((string) CURRENCY_SYMBOL) : '';

    // A real currency sign is short and has no digits in it.
    $looksValid = $configured !== ''
               && strlen($configured) <= 4
               && !preg_match('/\d/', $configured);

    if ($looksValid) {
        return $symbol = $configured;
    }

    if ($configured !== '') {
        error_log('Vexil: CURRENCY_SYMBOL is "' . $configured . '", which is not a usable '
            . 'currency sign. Falling back to the symbol for ' . $code . '. '
            . 'Check CURRENCY_SYMBOL in your .env.');
    }

    if (isset($known[$code])) {
        return $symbol = $known[$code];
    }
    return $symbol = ($code !== '' ? $code . ' ' : '$');
}

/** True when the configured symbol was rejected, so the admin can be told. */
function currency_symbol_is_fallback()
{
    $configured = defined('CURRENCY_SYMBOL') ? trim((string) CURRENCY_SYMBOL) : '';
    if ($configured === '') {
        return false;
    }
    return !(strlen($configured) <= 4 && !preg_match('/\d/', $configured));
}

function money($cents, $withCode = false)
{
    $s = currency_symbol() . number_format(((int) $cents) / 100, 2);
    return $withCode ? $s . ' ' . CURRENCY : $s;
}

/** Format currency with no decimals, for headline prices. */
function money_short($cents)
{
    return currency_symbol() . number_format(((int) $cents) / 100, 0);
}

/** Format a date stored in the database. */
function fmt_date($value, $format = 'j M Y')
{
    if (empty($value) || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return '--';
    }
    $ts = strtotime($value);
    return $ts ? date($format, $ts) : '--';
}

/** Long, friendly date, e.g. "Tuesday, 14 April 2026". */
function fmt_date_long($value)
{
    return fmt_date($value, 'l, j F Y');
}

/** Format a TIME column as 9:00 AM. */
function fmt_time($value)
{
    if (empty($value)) {
        return '';
    }
    $ts = strtotime('2000-01-01 ' . $value);
    return $ts ? date('g:i A', $ts) : '';
}

/** Whole days from today until a date; negative when in the past. */
function days_until($date)
{
    $target = strtotime(date('Y-m-d', strtotime($date)));
    $today  = strtotime(date('Y-m-d'));
    return (int) round(($target - $today) / 86400);
}

/** Turn one-bullet-per-line text into an array. */
function lines_to_array($text)
{
    $out = array();
    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
        $line = trim($line);
        if ($line !== '') {
            $out[] = $line;
        }
    }
    return $out;
}

/** Shorten text for table cells. */
function excerpt($text, $len = 90)
{
    $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $text)));
    if (function_exists('mb_strlen') ? mb_strlen($text) <= $len : strlen($text) <= $len) {
        return $text;
    }
    $cut = function_exists('mb_substr') ? mb_substr($text, 0, $len) : substr($text, 0, $len);
    return rtrim($cut) . '...';
}

/** A slug from arbitrary text. */
function slugify($text)
{
    $text = strtolower(trim((string) $text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

// ---------------------------------------------------------------------------
// Random values + references
// ---------------------------------------------------------------------------

/** Cryptographically strong random hex string. */
function random_hex($bytes = 16)
{
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes($bytes));
    }
    return bin2hex(openssl_random_pseudo_bytes($bytes));
}

/** Random digits, used inside generated usernames. */
function random_digits($n = 4)
{
    $out = '';
    for ($i = 0; $i < $n; $i++) {
        $out .= (string) random_int(0, 9);
    }
    return $out;
}

/** A human-friendly reference such as VX-APP-7Q2F4M. */
function make_reference($prefix = 'VX')
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code     = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $prefix . '-' . $code;
}

// ---------------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------------

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = random_hex(32);
    }
    return $_SESSION['csrf'];
}

/** Hidden input for forms. */
function csrf_field()
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/** Validate the posted token, or stop the request. */
function csrf_verify()
{
    $posted = isset($_POST['_token']) ? $_POST['_token'] : '';
    if (!is_string($posted) || $posted === '' || empty($_SESSION['csrf'])
        || !hash_equals($_SESSION['csrf'], $posted)) {
        http_response_code(419);
        exit('<!doctype html><meta charset="utf-8"><title>Session expired</title>'
            . '<div style="font:16px/1.6 system-ui,sans-serif;max-width:34rem;margin:12vh auto;padding:0 1rem">'
            . '<h1 style="font-size:1.4rem">Your session expired</h1>'
            . '<p>For your security this form is no longer valid. Please go back, reload the page and try again.</p>'
            . '<p><a href="' . e(url('/')) . '">Return to Vexil</a></p></div>');
    }
}

// ---------------------------------------------------------------------------
// Flash messages
// ---------------------------------------------------------------------------

function flash($type, $message)
{
    if (!isset($_SESSION['flash'])) {
        $_SESSION['flash'] = array();
    }
    $_SESSION['flash'][] = array('type' => $type, 'message' => $message);
}

/** Return and clear queued flash messages. */
function flash_take()
{
    $out = isset($_SESSION['flash']) ? $_SESSION['flash'] : array();
    unset($_SESSION['flash']);
    return $out;
}

function render_flashes()
{
    foreach (flash_take() as $f) {
        $type = in_array($f['type'], array('success', 'error', 'warning', 'info'), true) ? $f['type'] : 'info';
        echo '<div class="alert alert--' . $type . '" role="status">' . $f['message'] . '</div>';
    }
}

// ---------------------------------------------------------------------------
// Validation
// ---------------------------------------------------------------------------

function valid_email($email)
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

/** Age in whole years from a Y-m-d date of birth. */
function age_from_dob($dob)
{
    if (empty($dob)) {
        return null;
    }
    try {
        $birth = new DateTime($dob);
        $now   = new DateTime('today');
        return (int) $birth->diff($now)->y;
    } catch (Exception $e) {
        return null;
    }
}

/** Password strength check. Returns an error string or null. */
function password_problem($password)
{
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'Your password must be at least ' . PASSWORD_MIN_LENGTH . ' characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Your password must contain at least one letter and one number.';
    }
    return null;
}

// ---------------------------------------------------------------------------
// Request metadata
// ---------------------------------------------------------------------------

function client_ip()
{
    foreach (array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR') as $key) {
        if (!empty($_SERVER[$key])) {
            $ip = trim(explode(',', $_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '0.0.0.0';
}

// ---------------------------------------------------------------------------
// Settings, notifications, audit
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// Donor identity and portal chrome
// ---------------------------------------------------------------------------

/** Stable, human-quotable donor reference, e.g. VX-000142. */
function donor_ref($user)
{
    $id = is_array($user) ? (int) $user['id'] : (int) $user;
    return 'VX-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
}

/** Up to two initials from a full name. */
function initials($fullName)
{
    $out = '';
    foreach (preg_split('/\s+/', trim((string) $fullName)) as $part) {
        if ($part !== '') {
            $out .= strtoupper(substr($part, 0, 1));
        }
    }
    return $out === '' ? '?' : substr($out, 0, 2);
}

/**
 * Inline SVG icon from a small, consistent set.
 * Stroke-based at 1.75px so they sit well beside text.
 */
function icon($name, $size = 20)
{
    $paths = array(
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/>',
        'money'    => '<path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'alert'    => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>',
        'doc'      => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
        'user'     => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'lock'     => '<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'users'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>'
                    . '<path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'camera'   => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>'
                    . '<circle cx="12" cy="13" r="4"/>',
        'bank'     => '<path d="M3 21h18M4 10h16M12 3 3 8h18l-9-5z"/><path d="M6 10v8M10 10v8M14 10v8M18 10v8"/>',
        'at'       => '<circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-3.9 7.9"/>',
        'bell'     => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'card'     => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'flask'    => '<path d="M9 2v6L4 18a2 2 0 0 0 1.7 3h12.6A2 2 0 0 0 20 18L15 8V2"/><path d="M8 2h8M7 14h10"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5M12 15V3"/>',
        'print'    => '<path d="M6 9V2h12v7"/><rect x="6" y="14" width="12" height="8"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>',
        'shield'   => '<path d="M12 2 4 6v6c0 5 3.4 9.2 8 10 4.6-.8 8-5 8-10V6l-8-4z"/>',
        'pin'      => '<path d="M21 10c0 6-9 13-9 13s-9-7-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'home'     => '<path d="M3 10.2 12 3l9 7.2V20a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'login'    => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5M15 12H3"/>',
        'route'    => '<circle cx="6" cy="19" r="3"/><circle cx="18" cy="5" r="3"/><path d="M9 19h6a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h6"/>',
        'chart'    => '<path d="M3 3v18h18"/><path d="M7 15l4-5 3 3 5-7"/>',
    );
    if (!isset($paths[$name])) {
        $name = 'info';
    }
    return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" '
         . 'fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" '
         . 'stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>';
}

/** True when a table is present. Cached for the request. */
/**
 * True when a column is present. Used by the cron runners so a missing
 * migration gives a readable instruction instead of a fatal SQL error.
 */
function column_exists($table, $column)
{
    static $cache = array();
    $table  = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
    $column = preg_replace('/[^A-Za-z0-9_]/', '', (string) $column);
    $key    = $table . '.' . $column;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    try {
        q('SELECT `' . $column . '` FROM `' . $table . '` LIMIT 1');
        return $cache[$key] = true;
    } catch (Exception $e) {
        return $cache[$key] = false;
    }
}

function table_exists($table)
{
    static $cache = array();
    $table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
    if (isset($cache[$table])) {
        return $cache[$table];
    }
    try {
        q('SELECT 1 FROM `' . $table . '` LIMIT 1');
        return $cache[$table] = true;
    } catch (Exception $e) {
        return $cache[$table] = false;
    }
}

/** Scalar query that returns the default instead of throwing. */
function scalar_safe($sql, $params = array(), $default = 0)
{
    try {
        return scalar($sql, $params, $default);
    } catch (Exception $e) {
        return $default;
    }
}

/** Read a setting from the database with an in-request cache. */
/**
 * Forget the cached settings so the next read hits the database.
 * Called by setting_set(), so a save followed by a read in the same request
 * sees the new value rather than the one loaded at the top of the page.
 */
function setting_cache_clear()
{
    setting(null, null, true);
}

function setting($key, $default = '', $flush = false)
{
    static $cache = null;
    if ($flush) {
        // Drop the cache and then read as normal, so passing $flush gives a
        // fresh value rather than null. setting_cache_clear() is the
        // flush-only call, and passes a null key to say "nothing to read".
        $cache = null;
        if ($key === null) {
            return null;
        }
    }
    if ($cache === null) {
        $cache = array();
        try {
            foreach (all('SELECT skey, sval FROM settings') as $row) {
                $cache[$row['skey']] = $row['sval'];
            }
        } catch (Exception $e) {
            $cache = array();
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== null ? $cache[$key] : $default;
}

/**
 * Shared secret that lets the cron runners be triggered over HTTP, for hosts
 * that offer a URL-based scheduler instead of shell cron. Generated on first
 * use and shown in the admin panel, so no config file has to be edited.
 */
function cron_key()
{
    $key = setting('cron_key', '');
    if ($key === '' || strlen($key) < 24) {
        $key = random_hex(16);
        setting_set('cron_key', $key);
    }
    return $key;
}

function setting_set($key, $value)
{
    q('INSERT INTO settings (skey, sval) VALUES (?, ?) ON DUPLICATE KEY UPDATE sval = VALUES(sval)',
        array($key, (string) $value));
    setting_cache_clear();
}

/** Queue an in-app notification for a donor. */
function notify($userId, $title, $body = '', $link = null, $icon = 'info')
{
    return insert('notifications', array(
        'user_id' => (int) $userId,
        'icon'    => $icon,
        'title'   => $title,
        'body'    => $body,
        'link'    => $link,
    ));
}

/** Record an administrative action. */
function audit($action, $entity = null, $entityId = null, $meta = null)
{
    $actor = function_exists('current_user') ? current_user() : null;
    try {
        insert('audit_log', array(
            'actor_id'   => $actor ? (int) $actor['id'] : null,
            'actor_name' => $actor ? $actor['full_name'] : 'system',
            'action'     => $action,
            'entity'     => $entity,
            'entity_id'  => $entityId !== null ? (int) $entityId : null,
            'meta'       => is_array($meta) ? json_encode($meta) : $meta,
            'ip'         => client_ip(),
        ));
    } catch (Exception $e) {
        error_log('Vexil audit failed: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// Donor balances
// ---------------------------------------------------------------------------

/**
 * Balance summary for a donor.
 *  pending   - credited for a scheduled session, not yet collected
 *  available - cleared and ready to withdraw
 *  paid      - already paid out
 *  lifetime  - pending + available + paid
 */
function balances($userId)
{
    $row = one(
        'SELECT
            COALESCE(SUM(CASE WHEN status = "pending"   AND direction = "credit" THEN amount_cents ELSE 0 END),0) AS pending,
            COALESCE(SUM(CASE WHEN status = "available" AND direction = "credit" THEN amount_cents ELSE 0 END),0) AS credited,
            COALESCE(SUM(CASE WHEN status = "available" AND direction = "debit"  THEN amount_cents ELSE 0 END),0) AS held,
            COALESCE(SUM(CASE WHEN status = "available" AND direction = "debit" AND kind = "payout"
                              THEN amount_cents ELSE 0 END),0) AS withdrawn,
            COALESCE(SUM(CASE WHEN status = "paid"      AND direction = "credit" THEN amount_cents ELSE 0 END),0) AS paid_legacy,
            COUNT(*) AS entries
         FROM transactions WHERE user_id = ?',
        array((int) $userId)
    );

    // A payout is recorded as a debit of kind "payout" (see payout_mark_paid),
    // and nothing ever marks a credit as "paid". Counting only paid credits
    // made "Paid out" read $0.00 for every donor, and made "Lifetime" fall by
    // the amount withdrawn the moment a withdrawal went through. Paid credits
    // are still counted in case an older install recorded them that way.
    $pending   = (int) $row['pending'];
    $available = (int) $row['credited'] - (int) $row['held'];
    $paid      = (int) $row['withdrawn'] + (int) $row['paid_legacy'];

    return array(
        'pending'   => $pending,
        'available' => max(0, $available),
        'paid'      => $paid,
        'lifetime'  => $pending + max(0, $available) + $paid,
        'entries'   => (int) $row['entries'],
    );
}

// ---------------------------------------------------------------------------
// Status badges
// ---------------------------------------------------------------------------

/** Map a status string to a badge CSS modifier. */
function badge_class($status)
{
    $map = array(
        'pending'           => 'badge--warn',
        'requested'         => 'badge--warn',
        'awaiting_payment'  => 'badge--warn',
        'processing'        => 'badge--info',
        'queued'            => 'badge--muted',
        'submitted'         => 'badge--warn',
        'verified'          => 'badge--ok',
        'expired'           => 'badge--bad',
        'under_review' => 'badge--info',
        'scheduled'    => 'badge--info',
        'approved'     => 'badge--ok',
        'available'    => 'badge--ok',
        'completed'    => 'badge--ok',
        'active'       => 'badge--ok',
        'paid'         => 'badge--navy',
        'rejected'     => 'badge--bad',
        'cancelled'    => 'badge--muted',
        'withdrawn'    => 'badge--muted',
        'missed'       => 'badge--bad',
        'suspended'    => 'badge--bad',
        'closed'       => 'badge--muted',
        'none'         => 'badge--muted',
        'retired'      => 'badge--muted',
        'sent'         => 'badge--ok',
        'failed'       => 'badge--bad',
        'logged'       => 'badge--muted',
    );
    return isset($map[$status]) ? $map[$status] : 'badge--muted';
}

function badge($status, $label = null)
{
    $text = $label !== null ? $label : ucwords(str_replace('_', ' ', (string) $status));
    return '<span class="badge ' . badge_class($status) . '">' . e($text) . '</span>';
}

// ---------------------------------------------------------------------------
// Pagination
// ---------------------------------------------------------------------------

function paginate($total, $perPage, $page)
{
    $total   = max(0, (int) $total);
    $perPage = max(1, (int) $perPage);
    $pages   = max(1, (int) ceil($total / $perPage));
    $page    = min($pages, max(1, (int) $page));
    return array(
        'total'   => $total,
        'per'     => $perPage,
        'pages'   => $pages,
        'page'    => $page,
        'offset'  => ($page - 1) * $perPage,
        'from'    => $total ? (($page - 1) * $perPage) + 1 : 0,
        'to'      => min($total, $page * $perPage),
    );
}

/** Render pagination links preserving the current query string. */
function render_pagination(array $p, $baseFile = null)
{
    if ($p['pages'] < 2) {
        return;
    }
    $baseFile = $baseFile !== null ? $baseFile : current_page();
    $params   = $_GET;
    echo '<nav class="pager" aria-label="Pagination">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        if ($p['pages'] > 9 && $i > 2 && $i < $p['pages'] - 1 && abs($i - $p['page']) > 1) {
            if ($i === 3) {
                echo '<span class="pager__gap">...</span>';
            }
            continue;
        }
        $params['page'] = $i;
        $cls = $i === $p['page'] ? ' class="is-current"' : '';
        echo '<a href="' . e($baseFile . '?' . http_build_query($params)) . '"' . $cls . '>' . $i . '</a>';
    }
    echo '</nav>';
}

// ---------------------------------------------------------------------------
// Floating WhatsApp chat link
// ---------------------------------------------------------------------------

/**
 * Normalise a WhatsApp phone number to international digits with no '+' or
 * punctuation (the format https://wa.me/<digits> expects).
 * Returns null when blank or not a plausible 8-15 digit international number.
 */
function whatsapp_normalize($raw)
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    if (function_exists('msisdn')) {
        $ke = msisdn($raw);
        if ($ke !== null) {
            return $ke;
        }
    }
    $digits = preg_replace('/\D/', '', $raw);
    if (strpos($digits, '00') === 0) {
        $digits = substr($digits, 2);
    }
    if ($digits === '' || $digits[0] === '0') {
        return null;
    }
    return (strlen($digits) >= 8 && strlen($digits) <= 15) ? $digits : null;
}

/** Configured WhatsApp number (digits only), or null when not set. */
function whatsapp_number()
{
    return whatsapp_normalize(setting('whatsapp_number', ''));
}

/** Build the https://wa.me/<digits> link when a WhatsApp number is configured. */
function whatsapp_url($message = null)
{
    $num = whatsapp_number();
    if ($num === null) {
        return null;
    }
    $url = 'https://wa.me/' . rawurlencode($num);
    $msg = $message !== null ? trim((string) $message) : trim((string) setting('whatsapp_message', ''));
    if ($msg !== '') {
        $url .= '?text=' . rawurlencode($msg);
    }
    return $url;
}

/** Starter questions displayed inside the floating WhatsApp quick-chat box. */
function whatsapp_questions()
{
    $defaults = array(
        'How do I register and apply as a donor?',
        'What are the donor categories and payment rates?',
        'I need help with my registration fee payment.',
        'When and where are screening and collection sessions?',
    );
    $raw = trim((string) setting('whatsapp_questions', ''));
    if ($raw === '') {
        return $defaults;
    }
    $lines = preg_split('/\R+/', $raw);
    $out   = array();
    foreach ($lines as $line) {
        $q = trim((string) $line);
        if ($q !== '') {
            $out[] = $q;
        }
        if (count($out) >= 6) {
            break;
        }
    }
    return $out ? $out : $defaults;
}
