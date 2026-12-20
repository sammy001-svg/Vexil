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
 *   3. a second, independent feed is queried to cross-check the rate (and
 *      serves as fallback when the first feed is unreachable). If both feeds
 *      answer and disagree by more than 5%, automatic use is blocked until
 *      an administrator checks and pins a rate manually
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
    if ($rate <= 0 || !is_finite($rate)) {
        return false;
    }
    if ($to === 'KES') {
        $bounds = array(
            'USD' => array(60, 400),
            'EUR' => array(70, 450),
            'GBP' => array(80, 500),
            'CAD' => array(45, 350),
            'AUD' => array(40, 350),
        );
        if (isset($bounds[$from])) {
            return $rate >= $bounds[$from][0] && $rate <= $bounds[$from][1];
        }
    }
    return $rate < 1000000;
}

/**
 * Fetch live rates from independent public feeds and cross-check them.
 * Returns array(rate, source, cross_rate, cross_source, verified) or null.
 */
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

    $ok       = array();
    $problems = array();

    foreach ($feeds as $feed) {
        $code = 0;
        $err  = '';
        $body = http_get($feed['url'], array('Accept: application/json'), 10, $code, $err);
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
        $ok[] = array('rate' => $rate, 'source' => $feed['name']);
    }

    if (!$ok) {
        $error = implode('; ', $problems);
        return null;
    }

    $primary = $ok[0];

    if (count($ok) >= 2) {
        $secondary = $ok[1];
        $diffRatio = abs($primary['rate'] - $secondary['rate']) / max($primary['rate'], $secondary['rate']);
        if ($diffRatio > 0.05) {
            $error = sprintf(
                'Live feeds disagree by %.1f%% (%s reports %.2f, %s reports %.2f). Pin a manual rate until checked.',
                $diffRatio * 100,
                $primary['source'], $primary['rate'],
                $secondary['source'], $secondary['rate']
            );
            return null;
        }
        return array(
            'rate'         => $primary['rate'],
            'source'       => $primary['source'],
            'cross_rate'   => $secondary['rate'],
            'cross_source' => $secondary['source'],
            'verified'     => true,
        );
    }

    return array(
        'rate'         => $primary['rate'],
        'source'       => $primary['source'],
        'cross_rate'   => null,
        'cross_source' => '',
        'verified'     => false,
    );
}

/**
 * Full description of the rate in force.
 *
 * @param  string $to
 * @param  bool   $forceRefresh  ignore the cache and ask the feeds now
 * @return array  from, to, rate (float|null), source, mode (same|manual|live|stale|none),
 *                fetched_at (UTC string|null), age_hours, verified (bool),
 *                cross_rate (float|null), cross_source, error
 */
function fx_rate_info($to = 'KES', $forceRefresh = false)
{
    $from = fx_base();
    $to   = strtoupper($to);
    $pair = $from . '_' . $to;
    $info = array(
        'from' => $from, 'to' => $to, 'rate' => null, 'source' => '',
        'mode' => 'none', 'fetched_at' => null, 'age_hours' => null,
        'verified' => false, 'cross_rate' => null, 'cross_source' => '', 'error' => '',
    );

    if ($from === $to) {
        return array_merge($info, array(
            'rate' => 1.0, 'source' => 'same currency', 'mode' => 'same', 'verified' => true,
        ));
    }

    $manual     = (float) setting('fx_manual_rate', '0');
    $manualPair = setting('fx_manual_pair', '');
    $pairMatch  = ($manualPair === $pair) || ($manualPair === '' && $pair === 'USD_KES');
    if ($manual > 0 && $pairMatch && fx_rate_plausible($from, $to, $manual)) {
        return array_merge($info, array(
            'rate'       => $manual,
            'source'     => 'Set manually by an administrator',
            'mode'       => 'manual',
            'fetched_at' => setting('fx_manual_rate_at', null),
            'verified'   => true,
        ));
    }

    $key       = 'fx_' . strtolower($pair);
    $cached    = (float) setting($key, '0');
    $cachedAt  = setting($key . '_at', '');
    $cachedSrc = setting($key . '_src', '');
    $crossRate = (float) setting($key . '_cross_rate', '0');
    $crossSrc  = setting($key . '_cross_src', '');
    $age       = $cachedAt !== '' ? (time() - strtotime($cachedAt . ' UTC')) / 3600 : null;

    $fresh = $cached > 0 && $age !== null && $age < FX_TTL_HOURS;

    if (!$fresh || $forceRefresh) {
        $live = fx_fetch_live($from, $to, $err);
        if ($live) {
            $now = gmdate('Y-m-d H:i:s');
            setting_set($key, sprintf('%.6F', $live['rate']));
            setting_set($key . '_at', $now);
            setting_set($key . '_src', $live['source']);
            setting_set($key . '_cross_rate', $live['cross_rate'] !== null ? sprintf('%.6F', $live['cross_rate']) : '0');
            setting_set($key . '_cross_src', $live['cross_source']);
            return array_merge($info, array(
                'rate'         => $live['rate'],
                'source'       => $live['source'],
                'mode'         => 'live',
                'fetched_at'   => $now,
                'age_hours'    => 0.0,
                'verified'     => $live['verified'],
                'cross_rate'   => $live['cross_rate'],
                'cross_source' => $live['cross_source'],
            ));
        }
        $info['error'] = $err;
        // If feeds actively disagreed right now, never silently fall back to an unverified cache.
        if (strpos($err, 'Live feeds disagree') !== false) {
            return $info;
        }
    }

    if ($cached > 0 && $age !== null && $age < FX_MAX_AGE_HOURS && fx_rate_plausible($from, $to, $cached)) {
        return array_merge($info, array(
            'rate'         => $cached,
            'source'       => $cachedSrc !== '' ? $cachedSrc : 'cached feed',
            'mode'         => $age < FX_TTL_HOURS ? 'live' : 'stale',
            'fetched_at'   => $cachedAt,
            'age_hours'    => $age,
            'verified'     => $crossRate > 0 && $crossSrc !== '',
            'cross_rate'   => $crossRate > 0 ? $crossRate : null,
            'cross_source' => $crossSrc,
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
