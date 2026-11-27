<?php
/**
 * VEXIL - outbound HTTP helpers
 * ---------------------------------------------------------------------------
 * Used by the SMS gateway and the M-Pesa client. Prefers cURL and falls back
 * to stream wrappers, because some cPanel accounts have one and not the other.
 */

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
        'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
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
