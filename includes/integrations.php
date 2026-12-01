<?php
/**
 * VEXIL - integration credentials (Shanfix SMS, Safaricom Daraja)
 * ---------------------------------------------------------------------------
 * Credentials can come from two places, and the order matters:
 *
 *   1. config.php / .env     a constant with a non-empty value always wins
 *   2. the admin panel       stored encrypted in the settings table
 *
 * That ordering means a production server can keep its secrets in .env, out
 * of the database entirely, while an operator with only cPanel and a browser
 * can still configure the system without editing files. Whichever is in use,
 * the panel says so rather than silently ignoring what you typed.
 */

/** Settings key used to hold a credential in the database. */
function cred_key($name)
{
    return 'cred_' . strtolower($name);
}

/**
 * True when the environment actually supplies this key.
 *
 * This is deliberately not "is the constant non-empty". config.php defines
 * fallbacks such as SMS_DRIVER='log' and MPESA_ENV='sandbox', which are
 * non-empty but are defaults, not decisions. Treating those as "set in .env"
 * would make them unchangeable from the admin panel, which is the opposite of
 * what an operator needs.
 */
function env_is_set($name)
{
    $v = getenv($name);
    if ($v !== false && trim((string) $v) !== '') {
        return true;
    }
    foreach (array($_ENV, $_SERVER) as $bag) {
        if (isset($bag[$name]) && trim((string) $bag[$name]) !== '') {
            return true;
        }
    }
    return false;
}

/**
 * True when a value is a secret rather than an operational choice.
 *
 * The two are governed differently:
 *
 *   secrets          .env always wins and the panel cannot override it, so a
 *                    compromised admin session cannot swap your live payment
 *                    keys for someone else's.
 *
 *   everything else  the panel wins once set, with .env as the starting
 *                    default. These are switches an operator legitimately
 *                    flips day to day, and locking them in a file an operator
 *                    cannot edit from cPanel is what made the panel useless.
 */
function cred_is_secret($name)
{
    // The Client ID is an identifier, not a secret - it is shown in the panel
    // so an operator can check it against the portal at a glance. Only the key
    // beside it is hidden.
    return in_array($name, array(
        'SHANFIX_SMS_KEY',
        'MPESA_CONSUMER_KEY',
        'MPESA_CONSUMER_SECRET',
        'MPESA_PASSKEY',
        'SMTP_PASS',
        'DB_PASS',
    ), true);
}

/**
 * Resolve a credential.
 *
 *   secrets:  .env  ->  panel  ->  config default
 *   settings: panel ->  .env   ->  config default
 *
 * @param string $name  constant name, e.g. MPESA_CONSUMER_KEY
 */
function cred($name, $default = '', $flush = false)
{
    static $cache = array();
    if ($flush) {
        $cache = array();
        return null;
    }
    if (array_key_exists($name, $cache)) {
        return $cache[$name];
    }

    // Secrets: the environment is authoritative.
    if (cred_is_secret($name) && env_is_set($name) && defined($name)) {
        return $cache[$name] = constant($name);
    }

    // Operational settings: a saved choice beats the file.
    if (!cred_is_secret($name)) {
        $saved = setting(cred_key($name), null);
        if ($saved !== null && $saved !== '') {
            return $cache[$name] = decrypt_value($saved);
        }
    }

    // Then whatever the environment provides.
    if (env_is_set($name) && defined($name)) {
        return $cache[$name] = constant($name);
    }

    // 2. saved in the admin panel, encrypted
    $stored = setting(cred_key($name), null);
    if ($stored !== null && $stored !== '') {
        return $cache[$name] = decrypt_value($stored);
    }

    // 3. the fallback compiled into config.php
    if (defined($name)) {
        $v = constant($name);
        if (is_bool($v) || is_int($v) || trim((string) $v) !== '') {
            return $cache[$name] = $v;
        }
    }

    return $cache[$name] = $default;
}

/** Where a credential is actually coming from: 'env', 'panel' or 'unset'. */
function cred_source($name)
{
    // A secret in the environment can never be overridden.
    if (cred_is_secret($name) && env_is_set($name)) {
        return 'env';
    }
    $stored = setting(cred_key($name), null);
    if ($stored !== null && $stored !== '') {
        return 'panel';
    }
    if (env_is_set($name)) {
        return 'env';
    }
    return 'unset';
}

/**
 * Only a secret pinned in .env is truly uneditable. An operational setting
 * sitting in .env is just the current default and the panel may replace it.
 */
function cred_locked($name)
{
    return cred_is_secret($name) && env_is_set($name);
}

/**
 * Save a credential from the admin panel.
 * Secrets are encrypted; a blank value leaves the stored one untouched, so
 * the form can show a mask instead of the real secret.
 */
function cred_save($name, $value, $isSecret = true)
{
    $value = trim((string) $value);

    if ($value === '') {
        return false;                      // leave what is already stored
    }
    if ($value === '__CLEAR__') {
        setting_set(cred_key($name), '');
        cred(null, null, true);
        return true;
    }

    if ($isSecret) {
        $enc = encrypt_value($value);
        if ($enc === null) {
            // No OpenSSL: store in the clear rather than lose the value, and
            // make sure somebody knows.
            error_log('Vexil: OpenSSL unavailable, storing ' . $name . ' unencrypted.');
            $enc = $value;
        }
        setting_set(cred_key($name), $enc);
    } else {
        setting_set(cred_key($name), $value);
    }
    cred(null, null, true);
    return true;
}

// ---------------------------------------------------------------------------
// Readiness
// ---------------------------------------------------------------------------

/** Everything the SMS gateway needs, and whether it has it. */
function sms_readiness()
{
    $driver   = cred('SMS_DRIVER', 'log');
    $url      = cred('SHANFIX_SMS_URL', '');
    $key      = cred('SHANFIX_SMS_KEY', '');
    $clientId = shanfix_client_id();

    // Shanfix authenticates on a Client ID *and* an API key. Treating the key
    // alone as "configured" is what let a half-filled setup look ready and
    // then fail with a bare 401 on every send.
    $missing = array();
    if ($driver === 'shanfix') {
        if ($url === '')      { $missing[] = 'endpoint URL'; }
        if ($clientId === '') { $missing[] = 'Client ID'; }
        if ($key === '')      { $missing[] = 'API key'; }
    }

    return array(
        'driver'    => $driver,
        'live'      => $driver === 'shanfix' && empty($missing),
        'missing'   => $missing,
        'url'       => $url,
        'endpoint'  => shanfix_endpoint(),
        'client_id' => $clientId,
        'sender'    => setting('sms_sender_id', cred('SHANFIX_SMS_SENDER', 'VEXIL')),
        'outbound'  => http_available(),
    );
}

/** Everything Daraja needs, and whether it has it. */
function mpesa_readiness()
{
    $fields = array(
        'MPESA_CONSUMER_KEY'    => 'consumer key',
        'MPESA_CONSUMER_SECRET' => 'consumer secret',
        'MPESA_SHORTCODE'       => 'shortcode',
        'MPESA_PASSKEY'         => 'passkey',
    );

    $missing = array();
    foreach ($fields as $const => $label) {
        if (trim((string) cred($const, '')) === '') {
            $missing[] = $label;
        }
    }

    $callback = mpesa_callback_url();
    $https    = strpos($callback, 'https://') === 0;
    $local    = (bool) preg_match('#//(localhost|127\.0\.0\.1|\[?::1\]?|.*\.local)([:/]|$)#i', $callback);

    return array(
        'env'          => cred('MPESA_ENV', 'sandbox'),
        'configured'   => empty($missing),
        'missing'      => $missing,
        'callback'     => $callback,
        'callback_ok'  => $https && !$local,
        'callback_why' => !$https ? 'Safaricom only delivers to HTTPS.'
                        : ($local ? 'Safaricom cannot reach a local address.' : ''),
        'outbound'     => http_available(),
        'shortcode'    => cred('MPESA_SHORTCODE', ''),
        'type'         => cred('MPESA_TYPE', 'paybill'),
    );
}

/**
 * Ask Safaricom for a token using whatever credentials are configured.
 * This is the only honest way to tell an operator their keys work.
 *
 * @return array{ok:bool,message:string}
 */
function mpesa_test_credentials()
{
    $r = mpesa_readiness();
    if (!$r['outbound']) {
        return array('ok' => false, 'message' =>
            'This server cannot make outbound HTTPS requests, so it cannot reach Safaricom. '
          . 'Ask your host to enable the cURL extension.');
    }
    if (!$r['configured']) {
        return array('ok' => false, 'message' =>
            'Still missing: ' . implode(', ', $r['missing']) . '.');
    }

    // Force a fresh token so a stale cached one cannot mask bad keys.
    @unlink(STORAGE_PATH . '/mpesa_token.json');

    $err   = null;
    $token = mpesa_oauth_token($err);

    if ($token) {
        return array('ok' => true, 'message' =>
            'Safaricom accepted these credentials on the ' . $r['env'] . ' environment. '
          . 'A token was issued successfully.');
    }
    return array('ok' => false, 'message' =>
        $err ? $err : 'Safaricom rejected the credentials.');
}

/**
 * Send a harmless request to the SMS gateway to prove the endpoint and key
 * are right, without necessarily delivering a message.
 *
 * @return array{ok:bool,message:string}
 */
function sms_test_credentials($toNumber)
{
    $r = sms_readiness();

    if ($r['driver'] !== 'shanfix') {
        return array('ok' => false, 'message' =>
            'The SMS driver is set to "' . $r['driver'] . '", so nothing is transmitted. '
          . 'Switch it to Shanfix SMS below to send for real.');
    }
    if ($r['missing']) {
        return array('ok' => false, 'message' => 'Still missing: ' . implode(', ', $r['missing']) . '.');
    }
    if (!$r['outbound']) {
        return array('ok' => false, 'message' =>
            'This server cannot make outbound HTTPS requests, so it cannot reach the gateway.');
    }
    if (msisdn($toNumber) === null) {
        return array('ok' => false, 'message' => 'That is not a usable phone number.');
    }

    $ok = send_sms($toNumber, sms_brand() . ': test message from your donor platform. '
        . 'If you received this, SMS is configured correctly.', array('template' => 'test'));

    $row = one('SELECT status, error FROM sms_log ORDER BY id DESC LIMIT 1');

    if ($ok) {
        return array('ok' => true, 'message' =>
            'The gateway accepted the message for ' . msisdn_display($toNumber)
          . '. Check the handset: delivery is now up to your provider.');
    }
    return array('ok' => false, 'message' =>
        $row && $row['error'] ? $row['error'] : 'The gateway rejected the request.');
}
