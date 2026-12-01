<?php
/**
 * VEXIL - M-Pesa Daraja client (STK Push / Lipa na M-Pesa Online)
 * ---------------------------------------------------------------------------
 * Flow
 *   1. mpesa_oauth_token()      exchange consumer key/secret for a token
 *   2. mpesa_stk_push()         push the PIN prompt to the donor's handset
 *   3. mpesa-callback.php       Safaricom POSTs the outcome back to us
 *   4. mpesa_stk_query()        ask Safaricom directly, for reconciliation
 *
 * Safaricom only accepts whole shillings, so every amount here is an integer
 * number of KES. Never pass cents.
 *
 * The callback URL must be a public HTTPS address. Safaricom will not deliver
 * to localhost, to a self-signed certificate, or over plain HTTP.
 */

// ---------------------------------------------------------------------------
// Configuration helpers
// ---------------------------------------------------------------------------

function mpesa_base_url()
{
    $env = cred('MPESA_ENV', 'sandbox');
    return $env === 'production'
        ? 'https://api.safaricom.co.ke'
        : 'https://sandbox.safaricom.co.ke';
}

/** True when enough is configured to attempt a push. */
function mpesa_configured()
{
    foreach (array('MPESA_CONSUMER_KEY', 'MPESA_CONSUMER_SECRET', 'MPESA_SHORTCODE', 'MPESA_PASSKEY') as $c) {
        if (trim((string) cred($c, '')) === '') {
            return false;
        }
    }
    return true;
}

/** True when M-Pesa should be used at all. */
function mpesa_enabled()
{
    return cred('MPESA_ENABLED', true)
        && setting('mpesa_enabled', '1') === '1'
        && mpesa_configured();
}

/** A specific, human-readable reason M-Pesa is unavailable, or null. */
function mpesa_unavailable_reason()
{
    if (!cred('MPESA_ENABLED', true)) {
        return 'M-Pesa is switched off in your configuration (MPESA_ENABLED).';
    }
    if (setting('mpesa_enabled', '1') !== '1') {
        return 'M-Pesa is switched off in Admin > Settings.';
    }
    if (!mpesa_configured()) {
        return 'M-Pesa credentials are not filled in yet. Set them in Admin > Integrations '
             . '(consumer key, consumer secret, shortcode and passkey are all required).';
    }
    if (!http_available()) {
        return 'This server cannot make outbound HTTPS requests, so it cannot reach Safaricom.';
    }
    return null;
}

/** The callback URL Safaricom will POST the result to. */
function mpesa_callback_url()
{
    $custom = trim((string) cred('MPESA_CALLBACK_URL', ''));
    if ($custom !== '') {
        return $custom;
    }
    return url('mpesa-callback.php');
}

// ---------------------------------------------------------------------------
// 1. OAuth
// ---------------------------------------------------------------------------

/**
 * Daraja access token. Cached for its lifetime, because Safaricom rate-limits
 * token requests and a token is good for about an hour.
 */
function mpesa_oauth_token(&$error = null)
{
    static $memo = null;
    if ($memo !== null && $memo['expires'] > time() + 30) {
        return $memo['token'];
    }

    $cacheFile = STORAGE_PATH . '/mpesa_token.json';
    if (is_file($cacheFile)) {
        $c = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($c) && !empty($c['token']) && isset($c['expires']) && $c['expires'] > time() + 30) {
            $memo = $c;
            return $c['token'];
        }
    }

    $url  = mpesa_base_url() . '/oauth/v1/generate?grant_type=client_credentials';
    $auth = base64_encode(cred('MPESA_CONSUMER_KEY') . ':' . cred('MPESA_CONSUMER_SECRET'));

    $body = http_get($url, array('Authorization: Basic ' . $auth), 20, $code, $cerr);

    if ($body === false) {
        $error = 'Could not reach Safaricom: ' . $cerr;
        return null;
    }
    if ($code !== 200) {
        $error = 'Safaricom rejected the credentials (HTTP ' . $code . '). '
               . 'Check MPESA_CONSUMER_KEY and MPESA_CONSUMER_SECRET, and that your '
               . 'Daraja app is for the ' . cred('MPESA_ENV', 'sandbox') . ' environment.';
        return null;
    }

    $json = json_decode($body, true);
    if (!is_array($json) || empty($json['access_token'])) {
        $error = 'Safaricom returned no access token.';
        return null;
    }

    $memo = array(
        'token'   => $json['access_token'],
        'expires' => time() + (isset($json['expires_in']) ? max(60, (int) $json['expires_in'] - 60) : 3000),
    );
    if (is_dir(STORAGE_PATH) || @mkdir(STORAGE_PATH, 0775, true)) {
        @file_put_contents($cacheFile, json_encode($memo));
        @chmod($cacheFile, 0600);
    }
    return $memo['token'];
}

// ---------------------------------------------------------------------------
// 2. STK Push
// ---------------------------------------------------------------------------

/** The Lipa na M-Pesa password: base64(shortcode + passkey + timestamp). */
function mpesa_password($timestamp)
{
    return base64_encode(cred('MPESA_SHORTCODE') . cred('MPESA_PASSKEY') . $timestamp);
}

/**
 * Push a PIN prompt to a handset.
 *
 * @param string $number     any accepted phone format
 * @param int    $amountKes  whole shillings, at least 1
 * @param string $reference  shown on the donor's statement (max 12 chars used)
 * @param string $desc       short description
 * @param array  $out        out: merchant_request_id, checkout_request_id, raw
 * @param string $error      out: a message fit to show the donor
 * @return bool
 */
function mpesa_stk_push($number, $amountKes, $reference, $desc, array &$out = array(), &$error = null)
{
    $out = array();

    $reason = mpesa_unavailable_reason();
    if ($reason !== null) {
        $error = $reason;
        return false;
    }

    $msisdn = msisdn($number);
    if ($msisdn === null) {
        $error = 'That phone number does not look like a valid M-Pesa number.';
        return false;
    }
    if (strpos($msisdn, '254') !== 0) {
        $error = 'M-Pesa payments can only be made from a Kenyan number.';
        return false;
    }

    $amountKes = (int) $amountKes;
    if ($amountKes < 1) {
        $error = 'The amount must be at least KES 1.';
        return false;
    }

    $token = mpesa_oauth_token($tokErr);
    if (!$token) {
        $error = $tokErr ? $tokErr : 'Could not authenticate with Safaricom.';
        return false;
    }

    $timestamp = date('YmdHis');
    $isTill    = cred('MPESA_TYPE', 'paybill') === 'till';

    $payload = array(
        'BusinessShortCode' => cred('MPESA_SHORTCODE'),
        'Password'          => mpesa_password($timestamp),
        'Timestamp'         => $timestamp,
        'TransactionType'   => $isTill ? 'CustomerBuyGoodsOnline' : 'CustomerPayBillOnline',
        'Amount'            => $amountKes,
        'PartyA'            => $msisdn,
        'PartyB'            => trim((string) cred('MPESA_PARTY_B', '')) !== ''
                               ? cred('MPESA_PARTY_B') : cred('MPESA_SHORTCODE'),
        'PhoneNumber'       => $msisdn,
        'CallBackURL'       => mpesa_callback_url(),
        'AccountReference'  => substr(preg_replace('/[^A-Za-z0-9\-]/', '', $reference), 0, 12),
        'TransactionDesc'   => substr($desc, 0, 60),
    );

    $body = http_post_json(
        mpesa_base_url() . '/mpesa/stkpush/v1/processrequest',
        $payload,
        array('Authorization: Bearer ' . $token),
        30, $code, $cerr
    );

    $out['raw'] = is_string($body) ? substr($body, 0, 4000) : '';

    if ($body === false) {
        $error = 'Could not reach Safaricom: ' . $cerr;
        return false;
    }

    $json = json_decode($body, true);
    if (!is_array($json)) {
        $error = 'Safaricom sent back something we could not read.';
        return false;
    }

    // Success looks like ResponseCode "0".
    if (isset($json['ResponseCode']) && (string) $json['ResponseCode'] === '0') {
        $out['merchant_request_id'] = isset($json['MerchantRequestID']) ? $json['MerchantRequestID'] : null;
        $out['checkout_request_id'] = isset($json['CheckoutRequestID']) ? $json['CheckoutRequestID'] : null;
        return true;
    }

    $error = mpesa_friendly_error($json, $code);
    return false;
}

// ---------------------------------------------------------------------------
// 3. Query (reconciliation)
// ---------------------------------------------------------------------------

/**
 * Ask Safaricom what happened to a push. Used when the callback never arrived.
 *
 * @return array|null  array(result_code, result_desc, raw) or null on failure
 */
function mpesa_stk_query($checkoutRequestId, &$error = null)
{
    $reason = mpesa_unavailable_reason();
    if ($reason !== null) {
        $error = $reason;
        return null;
    }

    $token = mpesa_oauth_token($tokErr);
    if (!$token) {
        $error = $tokErr;
        return null;
    }

    $timestamp = date('YmdHis');
    $payload = array(
        'BusinessShortCode' => cred('MPESA_SHORTCODE'),
        'Password'          => mpesa_password($timestamp),
        'Timestamp'         => $timestamp,
        'CheckoutRequestID' => $checkoutRequestId,
    );

    $body = http_post_json(
        mpesa_base_url() . '/mpesa/stkpushquery/v1/query',
        $payload,
        array('Authorization: Bearer ' . $token),
        30, $code, $cerr
    );

    if ($body === false) {
        $error = $cerr;
        return null;
    }
    $json = json_decode($body, true);
    if (!is_array($json)) {
        $error = 'Unreadable response from Safaricom.';
        return null;
    }

    // While the prompt is still on the handset Safaricom answers 500.001.1001.
    return array(
        'result_code' => isset($json['ResultCode']) ? (int) $json['ResultCode'] : null,
        'result_desc' => isset($json['ResultDesc']) ? $json['ResultDesc']
                        : (isset($json['errorMessage']) ? $json['errorMessage'] : ''),
        'pending'     => isset($json['errorCode']) && $json['errorCode'] === '500.001.1001',
        'raw'         => substr($body, 0, 4000),
    );
}

// ---------------------------------------------------------------------------
// Result interpretation
// ---------------------------------------------------------------------------

/**
 * Turn a Safaricom ResultCode into something a donor can act on.
 * 0 is success; everything else is a reason it did not happen.
 */
function mpesa_result_text($code, $fallback = '')
{
    $map = array(
        0    => 'Paid successfully.',
        1    => 'There was not enough money in the M-Pesa account.',
        17   => 'Safaricom could not process the request. Please try again.',
        26   => 'The account is busy with another transaction. Wait a moment and try again.',
        1001 => 'Another M-Pesa prompt is already open on that phone. Finish or cancel it first.',
        1019 => 'The request expired before it was completed.',
        1032 => 'The prompt was cancelled on the phone.',
        1037 => 'The phone did not respond in time. Check it is on and has signal.',
        2001 => 'The M-Pesa PIN entered was wrong.',
        9999 => 'Safaricom reported an error completing the request.',
    );
    $code = (int) $code;
    if (isset($map[$code])) {
        return $map[$code];
    }
    return $fallback !== '' ? $fallback : 'The payment did not complete (code ' . $code . ').';
}

/** Readable message from a failed push response. */
function mpesa_friendly_error(array $json, $httpCode)
{
    $raw = '';
    foreach (array('errorMessage', 'ResponseDescription', 'CustomerMessage', 'ResultDesc') as $k) {
        if (!empty($json[$k]) && is_string($json[$k])) {
            $raw = $json[$k];
            break;
        }
    }

    if (stripos($raw, 'invalid access token') !== false) {
        @unlink(STORAGE_PATH . '/mpesa_token.json');
        return 'The Safaricom session expired. Please try again.';
    }
    if (stripos($raw, 'subscriber') !== false || stripos($raw, 'msisdn') !== false) {
        return 'That number is not registered for M-Pesa.';
    }
    if (stripos($raw, 'shortcode') !== false || stripos($raw, 'merchant') !== false) {
        return 'The M-Pesa shortcode or passkey is not configured correctly. '
             . 'Check the shortcode and passkey in Admin > Integrations.';
    }
    if ($httpCode === 404) {
        return 'Safaricom endpoint not found. Check the environment in Admin > Integrations.';
    }
    if ($raw !== '') {
        return $raw;
    }
    return 'Safaricom declined the request (HTTP ' . $httpCode . ').';
}

/** Flatten the CallbackMetadata array Safaricom sends. */
function mpesa_callback_items($callback)
{
    $out = array();
    if (!isset($callback['CallbackMetadata']['Item']) || !is_array($callback['CallbackMetadata']['Item'])) {
        return $out;
    }
    foreach ($callback['CallbackMetadata']['Item'] as $item) {
        if (isset($item['Name'])) {
            $out[$item['Name']] = isset($item['Value']) ? $item['Value'] : null;
        }
    }
    return $out;
}
