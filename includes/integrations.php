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
        // Drop the cache and then read as normal, so passing $flush gives a
        // fresh value rather than null. A null name says "flush only", which
        // is how cred(null, null, true) is used after a save.
        $cache = array();
        if ($name === null) {
            return null;
        }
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
/**
 * What the email setup looks like and whether it can actually send.
 *
 * 'log' is a working state, not a broken one - it records every message in
 * the email log without transmitting, which is right for a staging copy. It
 * is reported separately from 'not configured' so the two are never confused.
 */
function mail_readiness()
{
    $transport = cred('MAIL_TRANSPORT', 'log');
    $from      = trim((string) cred('MAIL_FROM', ''));

    $missing = array();
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $missing[] = 'a valid From address';
    }
    if ($transport === 'smtp') {
        if (trim((string) cred('SMTP_HOST', '')) === '') { $missing[] = 'SMTP host'; }
        if ((int) cred('SMTP_PORT', 0) <= 0)             { $missing[] = 'SMTP port'; }
        // User and password are allowed to be empty: some relays authenticate
        // by IP, so demanding them here would block a valid setup.
    }

    return array(
        'transport' => $transport,
        'live'      => $transport !== 'log' && empty($missing),
        'logging'   => $transport === 'log',
        'missing'   => $missing,
        'from'      => $from,
        'from_name' => cred('MAIL_FROM_NAME', ''),
        'reply_to'  => cred('MAIL_REPLY_TO', ''),
        'bcc'       => cred('MAIL_BCC_ADMIN', ''),
        'host'      => cred('SMTP_HOST', ''),
        'port'      => (int) cred('SMTP_PORT', 587),
        'secure'    => strtolower((string) cred('SMTP_SECURE', 'tls')),
        'user'      => cred('SMTP_USER', ''),
    );
}

/**
 * Open an SMTP conversation far enough to prove the host, the port, the
 * encryption and the login all work, then hang up without sending anything.
 *
 * Worth having separately from a test message: a test message that never
 * arrives leaves you unable to tell a refused login from a spam filter, and
 * this answers the first half of that in a second or two.
 */
function mail_connection_check()
{
    $r = mail_readiness();

    if ($r['transport'] !== 'smtp') {
        return array('ok' => false, 'message' =>
            'The transport is "' . $r['transport'] . '", which opens no connection. '
          . 'There is nothing to check unless you switch to SMTP.');
    }
    if ($r['missing']) {
        return array('ok' => false, 'message' => 'Still missing: ' . implode(', ', $r['missing']) . '.');
    }

    $host = $r['secure'] === 'ssl' ? 'ssl://' . $r['host'] : $r['host'];
    $sock = @stream_socket_client($host . ':' . $r['port'], $errno, $errstr, 15);
    if (!$sock) {
        return array('ok' => false, 'message' =>
            'Could not reach ' . $r['host'] . ':' . $r['port'] . ' - ' . $errstr . ' (' . $errno . '). '
          . 'Check the host and port, and that your hosting allows outbound connections on it.');
    }
    stream_set_timeout($sock, 15);

    $read = function () use ($sock) {
        $out = '';
        while (($line = fgets($sock, 1024)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') { break; }
        }
        return $out;
    };
    $code = function ($reply) { return (int) substr(trim($reply), 0, 3); };
    $fail = function ($msg) use ($sock) {
        @fwrite($sock, "QUIT\r\n");
        @fclose($sock);
        return array('ok' => false, 'message' => $msg);
    };

    $greeting = $read();
    if ($code($greeting) !== 220) {
        return $fail('The server answered "' . trim($greeting) . '" instead of a greeting.');
    }

    $ehlo = 'EHLO ' . (($h = parse_url(base_url(), PHP_URL_HOST)) ? $h : 'localhost');
    @fwrite($sock, $ehlo . "\r\n");
    $caps = $read();
    if ($code($caps) !== 250) {
        return $fail('The server refused EHLO: ' . trim($caps));
    }

    if ($r['secure'] === 'tls') {
        @fwrite($sock, "STARTTLS\r\n");
        $reply = $read();
        if ($code($reply) !== 220) {
            return $fail('STARTTLS was refused: ' . trim($reply)
                . ' - the server may want "SSL" or "None" on this port instead.');
        }
        if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return $fail('STARTTLS was accepted but the encrypted handshake failed. '
                . 'This is usually a certificate your PHP installation does not trust.');
        }
        @fwrite($sock, $ehlo . "\r\n");
        $caps = $read();
        if ($code($caps) !== 250) {
            return $fail('The server refused EHLO after STARTTLS: ' . trim($caps));
        }
    }

    $detail = 'Connected to ' . $r['host'] . ':' . $r['port']
            . ' over ' . ($r['secure'] === 'none' ? 'an unencrypted connection' : strtoupper($r['secure'])) . '.';

    if ($r['user'] !== '') {
        @fwrite($sock, "AUTH LOGIN\r\n");
        if ($code($read()) !== 334) {
            return $fail($detail . ' The server would not start a login - it may not accept '
                . 'AUTH LOGIN, or may require encryption first.');
        }
        @fwrite($sock, base64_encode($r['user']) . "\r\n");
        if ($code($read()) !== 334) {
            return $fail($detail . ' The server rejected the username.');
        }
        @fwrite($sock, base64_encode((string) cred('SMTP_PASS', '')) . "\r\n");
        $authReply = $read();
        if ($code($authReply) !== 235) {
            return $fail($detail . ' Signing in as ' . $r['user'] . ' failed: ' . trim($authReply)
                . ' - check the password, and whether this mailbox needs an app password.');
        }
        $detail .= ' Signed in as ' . $r['user'] . '.';
    } else {
        $detail .= ' No username set, so no login was attempted.';
    }

    @fwrite($sock, "QUIT\r\n");
    @fclose($sock);

    return array('ok' => true, 'message' => $detail . ' Nothing was sent.');
}

/** Send a real message and report what the transport said. */
function mail_test_send($to)
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return array('ok' => false, 'message' => 'That is not a valid email address.');
    }

    $r  = mail_readiness();
    $ok = mail_custom(
        array('full_name' => 'Administrator', 'email' => $to),
        'Vexil email test',
        'This is a test message from your donor platform. If you are reading it, email is '
      . 'configured correctly and your donors will receive their notifications.'
    );

    $row = one('SELECT status, error FROM email_log ORDER BY id DESC LIMIT 1');

    if ($r['logging']) {
        return array('ok' => true, 'message' =>
            'Recorded in the email log, but nothing was transmitted: the transport is "log". '
          . 'Switch it to SMTP or PHP mail to send for real.');
    }
    if ($ok) {
        return array('ok' => true, 'message' =>
            'Handed to the "' . $r['transport'] . '" transport for ' . $to . '. If it does not '
          . 'arrive, check the spam folder before changing anything here - delivery is out of '
          . 'our hands once the server accepts it.');
    }
    return array('ok' => false, 'message' =>
        $row && $row['error'] ? $row['error'] : 'The transport refused the message.');
}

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
        'sender'    => sms_sender_id(),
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
/**
 * Ask the gateway who we are, without sending anything.
 *
 * /api/v1/balance takes the same credentials as a send but costs nothing and
 * reaches nobody, so it separates three failures that otherwise look alike:
 * credentials wrong (401), account suspended (403), and a sender ID that is
 * simply not approved (400 on a send, but balance still succeeds).
 *
 * It also surfaces the unit balance, which is the next thing to fail once the
 * sender ID is sorted: an account at zero units cannot send either.
 *
 * @return array ok, message, and on success name and units
 */
function sms_account_check()
{
    $driver = cred('SMS_DRIVER', 'log');
    if ($driver !== 'shanfix') {
        return array('ok' => false, 'message' =>
            'The SMS driver is set to "' . $driver . '", so there is no account to check.');
    }

    $clientId = shanfix_client_id();
    $key      = trim((string) cred('SHANFIX_SMS_KEY', ''));
    if ($clientId === '' || $key === '') {
        return array('ok' => false, 'message' =>
            'Enter the Client ID and the API key first. Both are on the API page of your '
          . 'Shanfix Bulk SMS portal.');
    }
    if (!http_available()) {
        return array('ok' => false, 'message' =>
            'This server cannot make outbound HTTPS requests, so it cannot reach the gateway.');
    }

    // The balance endpoint sits beside the send one, so it is derived by
    // renaming the last path segment. That keeps whatever prefix and .php the
    // install actually uses, which rebuilding from the host would throw away.
    $send = shanfix_endpoint();
    $bits = parse_url($send);
    if (empty($bits['host'])) {
        return array('ok' => false, 'message' =>
            'The endpoint URL is not a valid address: ' . $send);
    }

    $path = isset($bits['path']) ? $bits['path'] : '';
    $url  = null;

    if (preg_match('#^(.*/)sendsms(\.php)?$#i', $path, $m)) {
        $url = (isset($bits['scheme']) ? $bits['scheme'] : 'https') . '://' . $bits['host']
             . (isset($bits['port']) ? ':' . $bits['port'] : '')
             . $m[1] . 'balance' . (isset($m[2]) ? $m[2] : '');
    }

    if ($url === null) {
        // Not a path we recognise. Refuse rather than guess: posting to an
        // unknown address is the one thing a check that promises to send
        // nothing must never do.
        return array('ok' => false, 'message' =>
            'The endpoint does not end in /sendsms, so Vexil cannot work out where the '
          . 'balance endpoint is without risking a send. Press "Find the right address" to '
          . 'set it properly, or point it at .../api/v1/sendsms.php');
    }
    $body = http_post_json($url, array('client_id' => $clientId, 'api_key' => $key), array(
        'Content-Type: application/json',
        'Accept: application/json',
        'X-Client-Id: ' . $clientId,
        'X-Api-Key: ' . $key,
    ), 20, $httpCode, $curlError);

    if ($body === false) {
        return array('ok' => false, 'message' => 'Could not reach Shanfix SMS: ' . $curlError);
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        return array('ok' => false, 'message' => sms_http_error_text($httpCode, $body));
    }

    $json = json_decode($body, true);
    if (!is_array($json) || empty($json['success'])) {
        return array('ok' => false, 'message' => is_array($json)
            ? sms_error_text($json) : 'The gateway gave an answer we could not read.');
    }

    $name  = isset($json['client_name']) ? (string) $json['client_name'] : '';
    $units = isset($json['sms_units']) ? (float) $json['sms_units'] : null;

    $msg = 'Connected' . ($name !== '' ? ' as ' . $name : '') . '.';
    if ($units !== null) {
        $msg .= ' Balance: ' . rtrim(rtrim(number_format($units, 2, '.', ','), '0'), '.') . ' SMS units.';
        if ($units < 1) {
            $msg .= ' That is not enough to send a message - top the account up.';
        }
    }

    return array('ok' => true, 'message' => $msg, 'name' => $name, 'units' => $units);
}

/**
 * Candidate API bases to try, derived from whatever the operator entered.
 *
 * A 404 means the platform is not at the address we asked for. The two ways
 * that happens are a host with the platform under a path (a shared host
 * serving it from /sms or /bulksms) and a URL already carrying a path that is
 * not the API. Both are recoverable by trying the ancestors of the path given
 * plus the host root, which is a handful of requests, not a scan.
 *
 * @return array of base URLs, no trailing slash, most likely first
 */
function shanfix_candidate_bases()
{
    $configured = trim((string) cred('SHANFIX_SMS_URL', ''));
    if ($configured === '') {
        return array();
    }

    $bits = parse_url($configured);
    if (empty($bits['host'])) {
        return array();
    }

    $root = (isset($bits['scheme']) ? $bits['scheme'] : 'https') . '://' . $bits['host']
          . (isset($bits['port']) ? ':' . $bits['port'] : '');

    $bases = array();

    // Each ancestor of the configured path, deepest first: /a/b/api/v1/sendsms
    // yields /a/b, then /a, before falling back to the host root.
    $path = isset($bits['path']) ? trim($bits['path'], '/') : '';
    if ($path !== '') {
        $parts = explode('/', $path);

        // A final segment with a dot in it is a file, not a directory, so it
        // is never a base. Dropped first, before the api/v1 suffix, because
        // "/clients/sms/send.php" must not yield "send.php/api/v1/...".
        if ($parts && strpos(end($parts), '.') !== false) {
            array_pop($parts);
        }

        // Drop a trailing api/v1/<endpoint> if the operator pasted a full one.
        while ($parts && in_array(strtolower(end($parts)),
                array('sendsms', 'bulksend', 'balance', 'v1', 'api'), true)) {
            array_pop($parts);
        }
        while ($parts) {
            $bases[] = $root . '/' . implode('/', $parts);
            array_pop($parts);
        }
    }

    $bases[] = $root;

    // Common sub-paths, in case the platform lives beside the main site.
    foreach (array('sms', 'bulksms', 'bulk-sms', 'portal') as $guess) {
        $bases[] = $root . '/' . $guess;
    }

    return array_values(array_unique($bases));
}

/**
 * Find the API by asking each candidate address who it is - with no
 * credentials at all.
 *
 * The API answers a request with no Client ID and no key with
 * 401 "Unauthorized: Missing Client ID or API Key", while an address that is
 * not the API answers 404 from the web server. That difference is enough to
 * locate it, which means two good things: the search works before any key has
 * been entered, and no credential is ever posted to an address we have not
 * yet confirmed is the gateway.
 *
 * Both spellings are tried. A live Shanfix install serves /api/v1/balance.php
 * and 404s on the extensionless form, so checking only the tidy one finds
 * nothing on exactly the installs that need finding.
 *
 * @return array ok, message, and on success base and send_url
 */
function shanfix_discover_endpoint()
{
    if (!http_available()) {
        return array('ok' => false, 'message' =>
            'This server cannot make outbound HTTPS requests, so it cannot reach the gateway.');
    }

    $bases = array_slice(shanfix_candidate_bases(), 0, 6);
    if (!$bases) {
        return array('ok' => false, 'message' =>
            'Enter the address of your Shanfix Bulk SMS platform first, even if it is only the '
          . 'host. Vexil works the rest out from there.');
    }

    $headers   = array('Content-Type: application/json', 'Accept: application/json');
    $tried     = array();
    $transport = null;   // first "could not connect at all" reason
    $reached   = false;  // did any address answer with an HTTP status?

    foreach ($bases as $base) {
        // .php first: it is what a live install serves.
        foreach (array('.php', '') as $suffix) {
            $probe = $base . '/api/v1/balance' . $suffix;
            $body  = http_post_json($probe, array(), $headers, 6, $code, $err);

            if ($body === false) {
                if ($transport === null) {
                    $transport = http_explain_error($err);
                }
                $tried[] = $probe . ' (could not connect)';
                continue;
            }
            $reached = true;

            $json = is_string($body) ? json_decode($body, true) : null;

            // The API identifying itself: a JSON answer that knows it is
            // missing credentials. An HTML 404 or a login page is not that.
            $isApi = is_array($json) && array_key_exists('success', $json)
                  && in_array((int) $code, array(200, 400, 401, 403), true);

            if ($isApi) {
                $send = $base . '/api/v1/sendsms' . $suffix;
                return array(
                    'ok'       => true,
                    'base'     => $base,
                    'suffix'   => $suffix,
                    'send_url' => $send,
                    'message'  => 'Found it: ' . $send
                                . ($suffix === '.php'
                                   ? ' - this install needs the .php, which is what the 404 was about.'
                                   : '.'),
                );
            }

            $tried[] = $probe . ' (HTTP ' . (int) $code . ')';
        }
    }

    // Nothing answered at all: the fault is this server's network or TLS, not
    // the address. Listing eight URLs would send the operator rewriting a URL
    // that was very likely correct.
    if (!$reached && $transport !== null) {
        return array('ok' => false, 'message' =>
            'None of the addresses could be reached, so this is not about the URL. ' . $transport);
    }

    return array('ok' => false, 'message' =>
        'No Shanfix API answered at any address derived from what you entered. Tried: '
      . implode(', ', array_slice($tried, 0, 8))
      . '. Open your Shanfix Bulk SMS portal and copy the address from its API page - it is the '
      . 'host you sign in to, which may not be your main website.');
}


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
