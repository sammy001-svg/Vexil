<?php
/**
 * VEXIL - exchange rates
 * ---------------------------------------------------------------------------
 * Compensation is stored in CURRENCY cents (USD by default) but donors in
 * Kenya are told what it is worth in shillings. A wrong rate in a message
 * that promises money is worse than no message, so:
 *
 *   1. an administrator may pin a manual rate (setting fx_manual_rate); it
 *      always wins and is shown as "manual" everywhere it is used
 *   2. otherwise a live mid-market rate is fetched from a public feed and
 *      cached in settings for FX_TTL_HOURS
 *   3. a second, independent feed is tried when the first fails
 *   4. every rate is sanity-checked before it is stored or used
 *
 * fx_rate() returns null when no trustworthy rate is available; callers must
 * refuse to send rather than guess.
 */

if (!defined('FX_TTL_HOURS')) {
    define('FX_TTL_HOURS', 6);           // refresh the live rate after this long
}
if (!defined('FX_MAX_AGE_HOURS')) {
    define('FX_MAX_AGE_HOURS', 48);      // never use a cached live rate older than this
}

/** Base currency the compensation figures are stored in. */
function fx_base()
{
    $c = defined('CURRENCY') ? strtoupper(trim((string) CURRENCY)) : 'USD';
    return $c !== '' ? $c : 'USD';
}

/** Plausible bounds for a rate, so a broken feed cannot put 1.29 or 12,900 in a text. */
function fx_rate_plausible($from, $to, $rate)
{
    $rate = (float) $rate;
    if ($rate <= 0) {
        return false;
    }
    if ($from === 'USD' && $to === 'KES') {
        return $rate >= 60 && $rate <= 400;
    }
    return $rate < 1000000;
}

/** Fetch a live rate from the public feeds. Returns array(rate, source) or null. */
function fx_fetch_live($from, $to, &$error = null)
{
    $error = '';
    if (!function_exists('http_get') || !http_available()) {
        $error = 'This server cannot make outbound HTTPS requests.';
        return null;
    }

    $feeds = array(
        array(
            'name' => 'open.er-api.com',
            'url'  => 'https://open.er-api.com/v6/latest/' . rawurlencode($from),
            'read' => function ($json) use ($to) {
                return isset($json['result'], $json['rates'][$to]) && $json['result'] === 'success'
                    ? (float) $json['rates'][$to] : null;
            },
        ),
        array(
            'name' => 'fawazahmed0 currency-api',
            'url'  => 'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/'
                    . strtolower($from) . '.json',
            'read' => function ($json) use ($from, $to) {
                $f = strtolower($from);
                $t = strtolower($to);
                return isset($json[$f][$t]) ? (float) $json[$f][$t] : null;
            },
        ),
    );

    $problems = array();
    foreach ($feeds as $feed) {
        $code = 0;
        $err  = '';
        $body = http_get($feed['url'], array('Accept: application/json'), 12, $code, $err);
        if ($body === false || $code !== 200) {
            $problems[] = $feed['name'] . ': ' . ($err !== '' ? $err : 'HTTP ' . $code);
            continue;
        }
        $json = json_decode($body, true);
        $rate = is_array($json) ? call_user_func($feed['read'], $json) : null;
        if ($rate === null) {
            $problems[] = $feed['name'] . ': no ' . $to . ' rate in the reply';
            continue;
        }
        if (!fx_rate_plausible($from, $to, $rate)) {
            $problems[] = $feed['name'] . ': implausible rate ' . $rate;
            continue;
        }
        return array($rate, $feed['name']);
    }

    $error = implode('; ', $problems);
    return null;
}

/**
 * Full description of the rate in force.
 *
 * @param  bool $forceRefresh  ignore the cache and ask the feeds now
 * @return array rate (float|null), source, mode (same|manual|live|stale|none),
 *               fetched_at (UTC string|null), age_hours, error
 */
function fx_rate_info($to = 'KES', $forceRefresh = false)
{
    $from = fx_base();
    $to   = strtoupper($to);
    $info = array('from' => $from, 'to' => $to, 'rate' => null, 'source' => '',
                  'mode' => 'none', 'fetched_at' => null, 'age_hours' => null, 'error' => '');

    if ($from === $to) {
        return array_merge($info, array('rate' => 1.0, 'source' => 'same currency', 'mode' => 'same'));
    }

    $manual = (float) setting('fx_manual_rate', '0');
    if ($manual > 0 && fx_rate_plausible($from, $to, $manual)) {
        return array_merge($info, array(
            'rate'       => $manual,
            'source'     => 'Set manually by an administrator',
            'mode'       => 'manual',
            'fetched_at' => setting('fx_manual_rate_at', null),
        ));
    }

    $key       = 'fx_' . strtolower($from) . '_' . strtolower($to);
    $cached    = (float) setting($key, '0');
    $cachedAt  = setting($key . '_at', '');
    $cachedSrc = setting($key . '_src', '');
    $age       = $cachedAt !== '' ? (time() - strtotime($cachedAt . ' UTC')) / 3600 : null;

    $fresh = $cached > 0 && $age !== null && $age < FX_TTL_HOURS;

    if (!$fresh || $forceRefresh) {
        $live = fx_fetch_live($from, $to, $err);
        if ($live) {
            $now = gmdate('Y-m-d H:i:s');
            setting_set($key, sprintf('%.6F', $live[0]));
            setting_set($key . '_at', $now);
            setting_set($key . '_src', $live[1]);
            return array_merge($info, array(
                'rate' => $live[0], 'source' => $live[1], 'mode' => 'live',
                'fetched_at' => $now, 'age_hours' => 0.0,
            ));
        }
        $info['error'] = $err;
    }

    if ($cached > 0 && $age !== null && $age < FX_MAX_AGE_HOURS && fx_rate_plausible($from, $to, $cached)) {
        return array_merge($info, array(
            'rate'       => $cached,
            'source'     => $cachedSrc !== '' ? $cachedSrc : 'cached feed',
            'mode'       => $age < FX_TTL_HOURS ? 'live' : 'stale',
            'fetched_at' => $cachedAt,
            'age_hours'  => $age,
        ));
    }

    if ($info['error'] === '') {
        $info['error'] = 'No exchange rate has been fetched yet.';
    }
    return $info;
}

/** The rate in force, or null when none can be trusted. */
function fx_rate($to = 'KES')
{
    $info = fx_rate_info($to);
    return $info['rate'];
}

/**
 * Convert base-currency cents to whole shillings using a given rate.
 * Rounded to the nearest shilling - that is what a donor would be paid.
 */
function cents_to_kes($cents, $rate)
{
    return (int) round(((int) $cents / 100) * (float) $rate);
}

