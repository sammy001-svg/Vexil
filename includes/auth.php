<?php
/**
 * VEXIL - authentication and access control
 */

/** The signed-in user row, or null. */
function current_user($refresh = false)
{
    static $user = null;
    if ($user !== null && !$refresh) {
        return $user;
    }
    if (empty($_SESSION['uid'])) {
        return $user = null;
    }
    $row = one('SELECT * FROM users WHERE id = ? LIMIT 1', array((int) $_SESSION['uid']));
    if (!$row || $row['status'] !== 'active') {
        auth_logout();
        return $user = null;
    }
    return $user = $row;
}

function is_logged_in()
{
    return current_user() !== null;
}

function is_admin()
{
    $u = current_user();
    return $u && in_array($u['role'], array('admin', 'staff'), true);
}

function is_super_admin()
{
    $u = current_user();
    return $u && $u['role'] === 'admin';
}

function is_marketer()
{
    $u = current_user();
    return $u && $u['role'] === 'marketer';
}

/** Default portal home path for a user role. */
function portal_home_url($user = null)
{
    $u = is_array($user) ? $user : current_user();
    if (!$u) {
        return 'login.php';
    }
    if (in_array($u['role'], array('admin', 'staff'), true)) {
        return 'admin/index.php';
    }
    if ($u['role'] === 'marketer') {
        return 'marketer/';
    }
    return 'account/';
}

/** Start a session for a user id. */
function auth_login_user($userId, $remember = false)
{
    session_regenerate_id(true);
    $_SESSION['uid']       = (int) $userId;
    $_SESSION['logged_at'] = time();

    $user = one('SELECT has_logged_in FROM users WHERE id = ?', array((int) $userId));
    $first = $user && (int) $user['has_logged_in'] === 0;

    update_row('users', array(
        'has_logged_in' => 1,
        'last_login_at' => gmdate('Y-m-d H:i:s'),
        'last_login_ip' => client_ip(),
    ), 'id = ?', array((int) $userId));

    $_SESSION['is_first_login'] = $first ? 1 : 0;
    if ($remember) {
        // Extend the session cookie lifetime to 30 days.
        $params = session_get_cookie_params();
        setcookie(session_name(), session_id(), time() + 2592000, $params['path'], $params['domain'],
            !empty($params['secure']), true);
    }
    return $first;
}

function auth_logout()
{
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], !empty($p['secure']), true);
    }
    session_destroy();
}

/**
 * True when this account must set a new password before doing anything else.
 * Used for seeded or staff-reset accounts, so a documented default credential
 * is useless to anyone who did not set it.
 */
function password_change_required()
{
    $u = current_user();
    if (!$u || !array_key_exists('must_change_password', $u)) {
        return false;
    }
    return (int) $u['must_change_password'] === 1;
}

/**
 * Send an account with an outstanding forced password change to the change
 * screen. Called from require_login() and require_admin(), so it covers every
 * protected page without each one having to remember.
 */
function enforce_password_change()
{
    if (!password_change_required()) {
        return;
    }
    // These pages must stay reachable or the account would be stuck in a loop.
    $allowed = array('change-password.php', 'logout.php');
    if (in_array(current_page(), $allowed, true)) {
        return;
    }
    redirect('change-password.php');
}

/** Require a signed-in donor. */
function require_login()
{
    if (!is_logged_in()) {
        $_SESSION['intended'] = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : null;
        flash('warning', 'Please sign in to continue.');
        redirect('login.php');
    }
    enforce_password_change();
    if (is_marketer()) {
        redirect('marketer/');
    }
}

/** Require a signed-in marketer / promoter. */
function require_marketer()
{
    if (!is_logged_in()) {
        $_SESSION['intended'] = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : null;
        flash('warning', 'Please sign in with your marketer account.');
        redirect('login.php');
    }
    enforce_password_change();
    if (!is_marketer()) {
        redirect(portal_home_url());
    }
}

/** Require an admin or staff member. */
function require_admin()
{
    if (!is_logged_in()) {
        flash('warning', 'Please sign in with your staff account.');
        redirect('admin/login.php');
    }
    enforce_password_change();
    if (!is_admin()) {
        http_response_code(403);
        exit('<!doctype html><meta charset="utf-8"><title>Not permitted</title>'
            . '<div style="font:16px/1.6 system-ui,sans-serif;max-width:34rem;margin:12vh auto;padding:0 1rem">'
            . '<h1 style="font-size:1.4rem">Not permitted</h1>'
            . '<p>Your account does not have access to the Vexil administration area.</p>'
            . '<p><a href="' . e(url('account/')) . '">Go to your donor dashboard</a></p></div>');
    }
}

/** Require full admin rights for destructive actions. */
function require_super_admin()
{
    require_admin();
    if (!is_super_admin()) {
        flash('error', 'That action requires a full administrator account.');
        redirect('admin/index.php');
    }
}

// ---------------------------------------------------------------------------
// Username generation
// ---------------------------------------------------------------------------

/**
 * Build a unique, memorable username from the donor's name.
 * Example: "John Otieno Doe" -> "jodoe4821"
 */
function generate_username($fullName)
{
    $parts = preg_split('/\s+/', trim(preg_replace('/[^A-Za-z\s]/', '', (string) $fullName)));
    $parts = array_values(array_filter($parts));

    if (count($parts) >= 2) {
        $stem = strtolower(substr($parts[0], 0, 2) . substr(end($parts), 0, 5));
    } elseif (count($parts) === 1) {
        $stem = strtolower(substr($parts[0], 0, 7));
    } else {
        $stem = 'donor';
    }
    $stem = preg_replace('/[^a-z]/', '', $stem);
    if (strlen($stem) < 3) {
        $stem = 'donor';
    }

    for ($attempt = 0; $attempt < 25; $attempt++) {
        $candidate = $stem . random_digits(4);
        $exists    = scalar('SELECT 1 FROM users WHERE username = ? LIMIT 1', array($candidate));
        if (!$exists) {
            return $candidate;
        }
    }
    return $stem . random_digits(7);
}

// ---------------------------------------------------------------------------
// Login throttling
// ---------------------------------------------------------------------------

function login_attempts_recent($ip)
{
    return (int) scalar(
        'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL ? MINUTE)',
        array($ip, LOGIN_LOCKOUT_MINUTES),
        0
    );
}

function login_attempt_record($ip, $identifier)
{
    insert('login_attempts', array('ip' => $ip, 'identifier' => substr((string) $identifier, 0, 190)));
    // Opportunistic cleanup of rows older than a day.
    if (random_int(1, 20) === 1) {
        q('DELETE FROM login_attempts WHERE created_at < (UTC_TIMESTAMP() - INTERVAL 1 DAY)');
    }
}

function login_attempts_clear($ip)
{
    q('DELETE FROM login_attempts WHERE ip = ?', array($ip));
}

function login_is_locked($ip)
{
    return login_attempts_recent($ip) >= LOGIN_MAX_ATTEMPTS;
}

/**
 * Verify credentials. $identifier may be a username or an email address.
 * Returns the user row, or null.
 */
function auth_attempt($identifier, $password)
{
    $user = one(
        'SELECT * FROM users WHERE (username = ? OR email = ?) LIMIT 1',
        array($identifier, $identifier)
    );
    if (!$user || !password_verify($password, $user['password_hash'])) {
        return null;
    }
    if ($user['status'] !== 'active') {
        return null;
    }
    // Upgrade the stored hash if PHP's default cost has changed.
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        update_row('users', array('password_hash' => password_hash($password, PASSWORD_DEFAULT)),
            'id = ?', array($user['id']));
    }
    return $user;
}
