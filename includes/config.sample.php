<?php
/**
 * VEXIL - configuration TEMPLATE
 * ===========================================================================
 *   Preferred for cPanel & local: copy .env.example to .env in the project
 *   root and fill in your values there (no PHP edits required).
 *   Or copy this file to includes/config.php and customise directly.
 *   Never commit .env or includes/config.php.
 *
 * Tip: on cPanel your database name and user are usually prefixed with your
 * account name, e.g. "cpanelusr_vexil" and "cpanelusr_vexiluser".
 */

require_once __DIR__ . '/env.php';
load_env_file(dirname(__DIR__) . '/.env');

// ---------------------------------------------------------------------------
// 1. DATABASE  (cPanel > MySQL Databases)
// ---------------------------------------------------------------------------
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_NAME', env('DB_NAME', 'vexil'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_PORT', env('DB_PORT', 3306));

// ---------------------------------------------------------------------------
// 2. SITE
// ---------------------------------------------------------------------------
define('APP_NAME',       env('APP_NAME', 'Vexil'));
define('APP_LEGAL_NAME', env('APP_LEGAL_NAME', 'Vexil Reproductive Services, Inc.'));

/**
 * Public base URL with no trailing slash, e.g. 'https://vexil.com'.
 * Leave it empty to auto-detect, which works on cPanel and on a local
 * XAMPP/WAMP install without any change.
 */
define('APP_URL', env('APP_URL', ''));

define('APP_TIMEZONE',        env('APP_TIMEZONE', 'America/New_York')); // company timezone (USA)
define('COLLECTION_TIMEZONE', env('COLLECTION_TIMEZONE', 'Africa/Nairobi')); // collection suite timezone

define('CURRENCY',        env('CURRENCY', 'USD'));
define('CURRENCY_SYMBOL', env('CURRENCY_SYMBOL', '$'));

// ---------------------------------------------------------------------------
// 3. MAIL
// ---------------------------------------------------------------------------
/**
 * All of these can also be set in Admin > Integrations, which stores them in
 * the database and overrides what is here. Only SMTP_PASS is treated as a
 * secret: set in .env it is pinned and the panel cannot change it.
 *
 * MAIL_TRANSPORT options:
 *   'mail' - PHP mail(). The right choice on almost every cPanel host.
 *   'smtp' - authenticated SMTP using the SMTP_* values below.
 *   'log'  - do not send anything, only record it. Use while developing.
 *
 * Use 'log' locally (a Windows dev machine has no mail server and every send
 * stalls for seconds); switch to 'mail' on cPanel.
 */
define('MAIL_TRANSPORT', env('MAIL_TRANSPORT', 'log'));

define('MAIL_FROM',      env('MAIL_FROM', 'no-reply@example.com'));
define('MAIL_FROM_NAME', env('MAIL_FROM_NAME', 'Vexil Donor Services'));
define('MAIL_REPLY_TO',  env('MAIL_REPLY_TO', 'donors@example.com'));
define('MAIL_BCC_ADMIN', env('MAIL_BCC_ADMIN', ''));   // optional: copy every outgoing mail here

define('SMTP_HOST',   env('SMTP_HOST', 'mail.example.com'));
define('SMTP_PORT',   env('SMTP_PORT', 587));
define('SMTP_USER',   env('SMTP_USER', ''));
define('SMTP_PASS',   env('SMTP_PASS', ''));      // SECRET
define('SMTP_SECURE', env('SMTP_SECURE', 'tls'));   // 'tls', 'ssl' or 'none'

// ---------------------------------------------------------------------------
// 4. SMS  (Shanfix SMS)
// ---------------------------------------------------------------------------
/**
 * SMS_DRIVER options:
 *   shanfix - POST to the Shanfix SMS endpoint below
 *   log     - record only, send nothing (development)
 */
define('SMS_ENABLED', env('SMS_ENABLED', true));
define('SMS_DRIVER',  env('SMS_DRIVER', 'log'));           // 'shanfix' once the URL below is set

// Shanfix authenticates on BOTH a Client ID and an API key. A request missing
// either one is refused with 401, so neither is optional.
define('SHANFIX_SMS_URL',       env('SHANFIX_SMS_URL', ''));      // host, or .../api/v1/sendsms.php

// Only needed where PHP has no CA bundle and you cannot edit php.ini. Leave
// empty and storage/cacert.pem is used if present. Verification is never
// switched off; this supplies the trust store, it does not skip the check.
define('CA_BUNDLE',             env('CA_BUNDLE', ''));
define('SHANFIX_SMS_CLIENT_ID', env('SHANFIX_SMS_CLIENT_ID', env('SHANFIX_SMS_USERNAME', '')));
define('SHANFIX_SMS_KEY',       env('SHANFIX_SMS_KEY', ''));      // SECRET - the key for that Client ID
define('SHANFIX_SMS_SENDER',    env('SHANFIX_SMS_SENDER', 'VEXIL')); // approved alphanumeric sender id
define('SHANFIX_SMS_USERNAME',  env('SHANFIX_SMS_USERNAME', '')); // legacy name for the Client ID

// ---------------------------------------------------------------------------
// 5. M-PESA  (Safaricom Daraja - STK Push / Lipa na M-Pesa Online)
// ---------------------------------------------------------------------------
/**
 * MPESA_CALLBACK_URL must be a PUBLIC HTTPS address Safaricom can reach.
 * It will not deliver to localhost, to plain HTTP, or to a self-signed
 * certificate. Leave it empty to use <your site>/mpesa-callback.php, and
 * whitelist that exact URL in the Daraja portal.
 */
define('MPESA_ENABLED',         env('MPESA_ENABLED', true));
define('MPESA_ENV',             env('MPESA_ENV', 'sandbox'));  // 'production' or 'sandbox'

define('MPESA_CONSUMER_KEY',    env('MPESA_CONSUMER_KEY', ''));    // SECRET
define('MPESA_CONSUMER_SECRET', env('MPESA_CONSUMER_SECRET', '')); // SECRET
define('MPESA_SHORTCODE',       env('MPESA_SHORTCODE', ''));       // your paybill or till number
define('MPESA_PASSKEY',         env('MPESA_PASSKEY', ''));         // SECRET - Lipa na M-Pesa Online passkey
define('MPESA_TYPE',            env('MPESA_TYPE', 'paybill'));     // 'paybill' or 'till'
define('MPESA_PARTY_B',         env('MPESA_PARTY_B', ''));         // only for a till: head office store number
define('MPESA_CALLBACK_URL',    env('MPESA_CALLBACK_URL', ''));    // leave empty to auto-detect

// ---------------------------------------------------------------------------
// 6. SECURITY / BEHAVIOUR
// ---------------------------------------------------------------------------
define('DEBUG', env('DEBUG', false));                // true only while developing
define('SESSION_NAME', env('SESSION_NAME', 'VEXILSESSID'));
define('LOGIN_MAX_ATTEMPTS', env('LOGIN_MAX_ATTEMPTS', 6));       // per IP
define('LOGIN_LOCKOUT_MINUTES', env('LOGIN_LOCKOUT_MINUTES', 15));
define('PASSWORD_MIN_LENGTH', env('PASSWORD_MIN_LENGTH', 8));
define('RESET_TOKEN_HOURS', env('RESET_TOKEN_HOURS', 2));
define('MIN_DONOR_AGE', env('MIN_DONOR_AGE', 18));
define('MAX_DONOR_AGE', env('MAX_DONOR_AGE', 45));

// ---------------------------------------------------------------------------
// Paths - do not edit below this line
// ---------------------------------------------------------------------------
define('BASE_PATH',    dirname(__DIR__));
define('INCLUDE_PATH', BASE_PATH . '/includes');
define('STORAGE_PATH', BASE_PATH . '/storage');
