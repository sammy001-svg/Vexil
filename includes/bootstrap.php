<?php
/**
 * VEXIL - bootstrap. Every entry point includes this file first.
 */

if (version_compare(PHP_VERSION, '7.0.0', '<')) {
    exit('Vexil requires PHP 7.0 or newer. This server is running PHP ' . PHP_VERSION
        . '. Change the version in cPanel under "Select PHP Version".');
}

// .env and config.php are never committed (they hold the database password,
// the SMS API key and the M-Pesa secrets). A fresh clone loads .env via
// config.sample.php once .env is created, or uses includes/config.php.
if (is_file(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
} elseif (is_file(dirname(__DIR__) . '/.env')) {
    require_once __DIR__ . '/config.sample.php';
} else {
    http_response_code(503);
    exit('<!doctype html><meta charset="utf-8"><title>Configuration missing</title>'
        . '<div style="font:16px/1.65 system-ui,sans-serif;max-width:38rem;margin:10vh auto;'
        . 'padding:0 1.2rem;color:#16242E">'
        . '<h1 style="font-size:1.4rem;margin-bottom:.4rem">Configuration missing</h1>'
        . '<p style="color:#45596B">This Vexil installation has no '
        . '<code>.env</code> or <code>includes/config.php</code>. Both are excluded from '
        . 'version control on purpose, because they hold the database password, the '
        . 'Shanfix SMS API key and the M-Pesa consumer secret and passkey.</p>'
        . '<p style="color:#45596B"><strong>To fix it:</strong> copy '
        . '<code>.env.example</code> to <code>.env</code> in the site root '
        . '(or copy <code>includes/config.sample.php</code> to <code>includes/config.php</code>), '
        . 'then fill in your cPanel database details.</p>'
        . '<pre style="background:#F4F7F9;border:1px solid #DCE4EA;border-radius:6px;'
        . 'padding:.9rem;font-size:.86rem;overflow:auto">cp .env.example .env</pre>'
        . '</div>');
}

// --- Error reporting --------------------------------------------------------
if (DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
if (is_dir(STORAGE_PATH . '/logs') || @mkdir(STORAGE_PATH . '/logs', 0775, true)) {
    ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');
}

date_default_timezone_set(APP_TIMEZONE);

// --- Session ----------------------------------------------------------------
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    session_name(SESSION_NAME);
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_start();
}

// --- Security headers -------------------------------------------------------
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-XSS-Protection: 0');
}

// --- Core libraries ---------------------------------------------------------
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/images.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/integrations.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/mpesa.php';
require_once __DIR__ . '/donor.php';
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/manual_pay.php';
require_once __DIR__ . '/marketers.php';
require_once __DIR__ . '/upgrades.php';
require_once __DIR__ . '/fx.php';
require_once __DIR__ . '/fee_reminders.php';

// --- First-run guard --------------------------------------------------------
// Send the operator to the installer until the schema exists.
$selfFile = basename(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '');
if ($selfFile !== 'install.php' && !db_installed()) {
    if (is_file(BASE_PATH . '/install.php')) {
        redirect('install.php');
    }
    http_response_code(503);
    exit('<!doctype html><meta charset="utf-8"><title>Setup required</title>'
        . '<div style="font:16px/1.6 system-ui,sans-serif;max-width:36rem;margin:12vh auto;padding:0 1rem">'
        . '<h1 style="font-size:1.4rem">Setup required</h1>'
        . '<p>The Vexil database tables have not been created yet. Import '
        . '<code>sql/schema.sql</code> and <code>sql/seed.sql</code> through phpMyAdmin, '
        . 'then reload this page.</p></div>');
}

// --- Pending migration guard ------------------------------------------------
// Fail clearly rather than letting half the pages break on a missing table.
if ($selfFile !== 'install.php' && !table_exists('payments')) {
    http_response_code(503);
    exit('<!doctype html><meta charset="utf-8"><title>Database update needed</title>'
        . '<div style="font:16px/1.65 system-ui,sans-serif;max-width:38rem;margin:10vh auto;padding:0 1.2rem;color:#16242E">'
        . '<h1 style="font-size:1.4rem;margin-bottom:.4rem">One database update is pending</h1>'
        . '<p style="color:#45596B">This copy of Vexil now supports SMS notifications and M-Pesa '
        . 'registration fees, but the database has not been updated for them yet.</p>'
        . '<p style="color:#45596B"><strong>To apply it, either:</strong></p>'
        . '<ul style="color:#45596B">'
        . '<li>open <a href="' . e(url('install.php')) . '" style="color:#0B5D8A">install.php</a> '
        . 'and press <em>Create the tables</em> &mdash; it skips anything already in place, or</li>'
        . '<li>import <code>sql/migrations/001_sms_mpesa.sql</code> through phpMyAdmin.</li>'
        . '</ul>'
        . '<p style="color:#6E8290;font-size:.9rem">Nothing is lost by running it; existing donors, '
        . 'applications and balances are untouched.</p></div>');
}
