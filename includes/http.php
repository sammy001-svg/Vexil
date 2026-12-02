<?php
/**
 * VEXIL - outbound HTTP helpers
 * ---------------------------------------------------------------------------
 * Used by the SMS gateway and the M-Pesa client. Prefers cURL and falls back
 * to stream wrappers, because some cPanel accounts have one and not the other.
 */

/**
 * A CA bundle to verify TLS against, or '' to use whatever the system has.
 *
 * Certificate verification is never switched off. Where a host has no trust
 * store - a fresh Windows PHP, or a stripped-down container - the fix is to
 * supply one, not to stop checking. Drop cacert.pem from https://curl.se/ca/
 * into storage/ and it is picked up, with no php.ini access needed.
 */
function http_ca_bundle()
{
    static $path = null;
    if ($path !== null) {
        return $path;
    }

    $configured = defined('CA_BUNDLE') ? trim((string) CA_BUNDLE) : '';
    if ($configured !== '' && is_readable($configured)) {
        return $path = $configured;
    }

    $local = STORAGE_PATH . '/cacert.pem';
    if (is_readable($local)) {
        return $path = $local;
    }

    return $path = '';
}

/** True when this host can make outbound HTTPS requests at all. */
function http_available()
{
    return function_exists('curl_init') || ini_get('allow_url_fopen');
}

/**
 * POST a JSON body.
 *
 * @param  string $url
 * @param  array  $data     encoded as JSON
 * @param  array  $headers  e.g. array('Authorization: Bearer x')
 * @param  int    $timeout  seconds
 * @param  int    $code     out: HTTP status
 * @param  string $error    out: transport error
 * @return string|false     response body, or false on transport failure
 */
function http_post_json($url, array $data, array $headers = array(), $timeout = 20, &$code = null, &$error = null)
{
    $body = json_encode($data);
    $code = 0;
    $error = '';

    $has = false;
    foreach ($headers as $h) {
        if (stripos($h, 'content-type:') === 0) {
            $has = true;
            break;
        }
    }
    if (!$has) {
        $headers[] = 'Content-Type: application/json';
    }

    return http_request('POST', $url, $body, $headers, $timeout, $code, $error);
}

/**
 * GET a URL.
 *
 * @return string|false response body, or false on transport failure
 */
function http_get($url, array $headers = array(), $timeout = 20, &$code = null, &$error = null)
{
    $code = 0;
    $error = '';
    return http_request('GET', $url, null, $headers, $timeout, $code, $error);
}

/**
 * Turn a raw transport error into something an operator can act on.
 *
 * The common one on a fresh Windows PHP is a missing CA bundle, which reads
 * as a certificate problem and looks alarming. Certificate verification is
 * never weakened to work around it: an unverified TLS connection to a payment
 * gateway is worse than a failed one.
 */
function http_explain_error($raw)
{
    $r = strtolower((string) $raw);

    // Already explained. Callers hand this to each other freely, and a second
    // pass used to staple the same paragraph on twice.
    if (strpos($r, ' -- this usually means') !== false
        || strpos($r, ' -- the server has no working dns') !== false
        || strpos($r, ' -- the remote service did not answer') !== false
        || strpos($r, ' -- nothing is listening') !== false) {
        return $raw;
    }

    if (strpos($r, 'certificate') !== false || strpos($r, 'ssl') !== false) {
        return $raw . ' -- this usually means PHP has no CA bundle configured, '
             . 'not that the remote server is untrustworthy. Download cacert.pem from '
             . 'https://curl.se/ca/cacert.pem and point curl.cainfo and openssl.cafile at it '
             . 'in php.ini, then restart PHP. Most Linux and cPanel hosts already have this '
             . 'set up, so it is normally only a local development problem.';
    }
    if (strpos($r, 'could not resolve host') !== false) {
        return $raw . ' -- the server has no working DNS or no internet access.';
    }
    if (strpos($r, 'timed out') !== false || strpos($r, 'timeout') !== false) {
        return $raw . ' -- the remote service did not answer in time. Try again shortly.';
    }
    if (strpos($r, 'connection refused') !== false) {
        return $raw . ' -- nothing is listening at that address. Check the endpoint URL.';
    }
    return $raw;
}

/** Shared transport. */
function http_request($method, $url, $body, array $headers, $timeout, &$code, &$error)
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => (int) $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_USERAGENT      => 'Vexil/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        );
        $ca = http_ca_bundle();
        if ($ca !== '') {
            $opts[CURLOPT_CAINFO] = $ca;
        }
        if (strtoupper($method) === 'POST') {
            $opts[CURLOPT_POST] = true;
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = $body;
            }
        }
        curl_setopt_array($ch, $opts);

        $response = curl_exec($ch);
        $code     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr     = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            $error = $cerr !== '' ? $cerr : 'cURL request failed';
            $error = http_explain_error($error);
            return false;
        }
        return $response;
    }

    if (!ini_get('allow_url_fopen')) {
        $error = 'This server has neither cURL nor allow_url_fopen, so it cannot '
               . 'reach external services. Ask your host to enable the cURL extension.';
        return false;
    }

    $ctx = stream_context_create(array(
        'http' => array(
            'method'        => strtoupper($method),
            'header'        => implode("\r\n", $headers),
            'content'       => $body,
            'timeout'       => (int) $timeout,
            'ignore_errors' => true,
        ),
        'ssl' => array_filter(array(
            'verify_peer'      => true,
            'verify_peer_name' => true,
            'cafile'           => http_ca_bundle(),
        ), function ($v) { return $v !== ''; }),
    ));

    $response = @file_get_contents($url, false, $ctx);

    $code = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $code = (int) $m[1];
            }
        }
    }
    if ($response === false) {
        $error = 'Request failed (allow_url_fopen transport)';
        return false;
    }
    return $response;
}
