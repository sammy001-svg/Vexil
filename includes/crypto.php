<?php
/**
 * VEXIL - encryption for credentials held in the database
 * ---------------------------------------------------------------------------
 * API keys and payment secrets configured through the admin panel are stored
 * encrypted, so a database dump or a read-only SQL injection does not hand
 * someone your Daraja passkey.
 *
 * Encrypt-then-MAC with AES-256-CBC and HMAC-SHA256, which is available on
 * every PHP 7 build. The key comes from APP_KEY when you set one, otherwise
 * from storage/app.key, which is generated once and must not be committed.
 *
 * Losing the key does not lose data: re-enter the credentials in the panel.
 */

/** The 32-byte master key, created on first use if absent. */
function crypto_key()
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }

    // An explicit key in config.php or .env always wins.
    if (defined('APP_KEY') && strlen(trim(APP_KEY)) >= 32) {
        return $key = hash('sha256', trim(APP_KEY), true);
    }

    $file = STORAGE_PATH . '/app.key';
    if (is_file($file)) {
        $raw = trim((string) @file_get_contents($file));
        if ($raw !== '') {
            return $key = hash('sha256', $raw, true);
        }
    }

    // Generate once, then reuse.
    $raw = random_hex(32);
    if (!is_dir(STORAGE_PATH)) {
        @mkdir(STORAGE_PATH, 0775, true);
    }
    if (@file_put_contents($file, $raw) !== false) {
        @chmod($file, 0600);
    } else {
        error_log('Vexil: could not write ' . $file . '. Stored credentials will not '
            . 'survive a restart; set APP_KEY in your .env instead.');
    }
    return $key = hash('sha256', $raw, true);
}

/** True when this server can encrypt at all. */
function crypto_available()
{
    return function_exists('openssl_encrypt') && function_exists('openssl_decrypt');
}

/**
 * Encrypt a string for storage. Returns a self-describing token.
 *
 * @return string|null null when encryption is unavailable
 */
function encrypt_value($plain)
{
    if ($plain === null || $plain === '') {
        return '';
    }
    if (!crypto_available()) {
        return null;
    }

    $key  = crypto_key();
    $iv   = random_bytes(16);
    $ct   = openssl_encrypt((string) $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($ct === false) {
        return null;
    }
    // MAC covers the IV as well as the ciphertext.
    $mac = hash_hmac('sha256', $iv . $ct, $key, true);

    return 'enc:v1:' . base64_encode($iv . $mac . $ct);
}

/**
 * Decrypt a token produced by encrypt_value().
 * A value that was never encrypted is returned unchanged, so an installation
 * that predates this file keeps working.
 */
function decrypt_value($token)
{
    if ($token === null || $token === '') {
        return '';
    }
    if (strpos($token, 'enc:v1:') !== 0) {
        return $token;             // stored before encryption existed
    }
    if (!crypto_available()) {
        return '';
    }

    $raw = base64_decode(substr($token, 7), true);
    if ($raw === false || strlen($raw) < 49) {
        return '';
    }

    $iv  = substr($raw, 0, 16);
    $mac = substr($raw, 16, 32);
    $ct  = substr($raw, 48);
    $key = crypto_key();

    if (!hash_equals(hash_hmac('sha256', $iv . $ct, $key, true), $mac)) {
        error_log('Vexil: stored credential failed its integrity check. '
            . 'Has APP_KEY or storage/app.key changed?');
        return '';
    }

    $plain = openssl_decrypt($ct, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return $plain === false ? '' : $plain;
}

/** Show only the tail of a secret, for display in the admin panel. */
function mask_secret($value, $keep = 4)
{
    $value = (string) $value;
    $len   = strlen($value);
    if ($len === 0) {
        return '';
    }
    if ($len <= $keep) {
        return str_repeat('&bull;', $len);
    }
    return str_repeat('&bull;', min(12, $len - $keep)) . substr($value, -$keep);
}
