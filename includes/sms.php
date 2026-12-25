<?php
/**
 * VEXIL - SMS gateway
 * ---------------------------------------------------------------------------
 * Sends through Shanfix SMS. The transport is isolated in sms_driver_shanfix()
 * so that pointing it at a different gateway later means changing one function.
 *
 * Drivers (SMS_DRIVER in config.php):
 *   shanfix - POST to the Shanfix SMS endpoint
 *   log     - record only, send nothing (development)
 *
 * Every attempt is written to the sms_log table and storage/logs/sms.log,
 * whichever driver is in use, and is visible under Admin > SMS Log.
 */

// ---------------------------------------------------------------------------
// Numbers
// ---------------------------------------------------------------------------

/**
 * Normalise a Kenyan number to the 2547XXXXXXXX / 2541XXXXXXXX form that both
 * Shanfix SMS and Safaricom Daraja expect.
 *
 * Accepts 0712345678, +254712345678, 254712345678, 712345678.
 * Returns null when it cannot be made into a plausible MSISDN.
 */
function msisdn($raw)
{
    $d = preg_replace('/\D/', '', (string) $raw);
    if ($d === '') {
        return null;
    }

    // 0712345678 -> 254712345678
    if (strlen($d) === 10 && $d[0] === '0') {
        $d = '254' . substr($d, 1);
    } elseif (strlen($d) === 9 && ($d[0] === '7' || $d[0] === '1')) {
        // 712345678 -> 254712345678
        $d = '254' . $d;
    } elseif (strlen($d) === 12 && strpos($d, '254') === 0) {
        // already correct
    } elseif (strlen($d) === 13 && strpos($d, '0254') === 0) {
        $d = substr($d, 1);
    } else {
        // Not Kenyan: accept 10-15 digits as an international number.
        return (strlen($d) >= 10 && strlen($d) <= 15) ? $d : null;
    }

    if (strlen($d) !== 12 || strpos($d, '254') !== 0) {
        return null;
    }
    // Safaricom/Airtel/Telkom mobile prefixes start 2547 or 2541.
    if ($d[3] !== '7' && $d[3] !== '1') {
        return null;
    }
    return $d;
}

/** Pretty form for display: 0712 345 678. */
function msisdn_display($e164)
{
    $m = msisdn($e164);
    if (!$m || strpos($m, '254') !== 0) {
        return (string) $e164;
    }
    $local = '0' . substr($m, 3);
    return substr($local, 0, 4) . ' ' . substr($local, 4, 3) . ' ' . substr($local, 7);
}

/** How many 160-character parts a message will cost. */
function sms_parts($message)
{
    $len = function_exists('mb_strlen') ? mb_strlen($message, 'UTF-8') : strlen($message);
    // GSM-7 is 160 for a single part, 153 per part once concatenated.
    if ($len <= 160) {
        return 1;
    }
    return (int) ceil($len / 153);
}

// ---------------------------------------------------------------------------
// Public API
// ---------------------------------------------------------------------------

/**
 * Send one SMS.
 *
 * @param string   $to       any accepted phone format
 * @param string   $message  plain text
 * @param array    $opts     user_id, template
 * @return bool              true when the gateway accepted it
 */
function send_sms($to, $message, array $opts = array())
{
    $userId   = isset($opts['user_id'])  ? (int) $opts['user_id'] : null;
    $template = isset($opts['template']) ? $opts['template'] : null;

    if (!cred('SMS_ENABLED', true) || setting('sms_enabled', '1') !== '1') {
        sms_record($userId, (string) $to, $message, $template, 'logged', null,
            'SMS is switched off', null);
        return false;
    }

    $number = msisdn($to);
    if ($number === null) {
        sms_record($userId, (string) $to, $message, $template, 'failed', null,
            'Unusable phone number', null);
        return false;
    }

    $message = trim($message);
    if ($message === '') {
        return false;
    }

    $driver   = cred('SMS_DRIVER', 'log');
    $error    = null;
    $provId   = null;
    $response = null;

    if ($driver === 'shanfix') {
        // 'sender' overrides the configured sender ID for this one message.
        // An empty string is a real choice: omit it and let the gateway use
        // the account default. Hence array_key_exists, not isset.
        $override = array_key_exists('sender', $opts) ? $opts['sender'] : null;

        $ok = sms_driver_shanfix($number, $message, $provId, $error, $response, $override);
        $status = $ok ? 'sent' : 'failed';
    } else {
        $ok       = true;
        $status   = 'logged';
        $response = 'driver=log, nothing transmitted';
    }

    sms_record($userId, $number, $message, $template, $status, $provId, $error, $response);
    return $ok;
}

/** Send to a user row, using their stored phone number. */
function sms_user(array $user, $message, $template = null)
{
    if (empty($user['phone'])) {
        return false;
    }
    return send_sms($user['phone'], $message, array(
        'user_id'  => isset($user['id']) ? $user['id'] : null,
        'template' => $template,
    ));
}

// ---------------------------------------------------------------------------
// Shanfix SMS driver
// ---------------------------------------------------------------------------

/**
 * The Shanfix send endpoint.
 *
 * The send path, including the .php. Both spellings are routes rather than
 * files in the current platform, but a live Shanfix install serves only the
 * .php one - the extensionless form returns the web server's own 404, not the
 * API's. Defaulting to the form that is known to work beats defaulting to the
 * tidier one that is not.
 */
define('SHANFIX_SEND_PATH', '/api/v1/sendsms.php');

/**
 * The full send address.
 *
 * Operators routinely paste just the portal host, which would otherwise 404
 * or return an HTML login page, so a URL carrying no path of its own gets the
 * send path added. A URL with any path is left exactly as given: guessing at
 * one would mangle a perfectly good endpoint spelled some other way.
 */
function shanfix_endpoint()
{
    $url = trim((string) cred('SHANFIX_SMS_URL', ''));
    if ($url === '') {
        return '';
    }

    $path = (string) parse_url($url, PHP_URL_PATH);
    if ($path !== '' && trim($path, '/') !== '') {
        return $url;
    }

    return rtrim($url, '/') . SHANFIX_SEND_PATH;
}

/**
 * The Client ID half of the credential pair.
 *
 * Shanfix identifies a caller by Client ID *and* API key. Earlier versions of
 * Vexil stored this under SHANFIX_SMS_USERNAME and sent it as a "username"
 * field, which the API ignores - so the Client ID never arrived and every
 * request came back 401. The old name is still read so an existing install
 * keeps working without being re-entered.
 */
function shanfix_client_id()
{
    $id = trim((string) cred('SHANFIX_SMS_CLIENT_ID', ''));
    if ($id !== '') {
        return $id;
    }
    return trim((string) cred('SHANFIX_SMS_USERNAME', ''));
}

/**
 * POST a message to Shanfix SMS.
 *
 * The contract, from the gateway's own API controller:
 *
 *   POST <base>/api/v1/sendsms
 *   X-Client-Id: <client id>      (or client_id in the body)
 *   X-Api-Key:   <api key>        (or api_key in the body)
 *   {"to": "2547...", "message": "...", "sender_id": "VEXIL"}
 *
 *   200 {"success":true,"message_id":123,"units_charged":1,"remaining_units":"498.00"}
 *   4xx {"success":false,"error":"Unauthorized: Missing Client ID or API Key"}
 *
 * sender_id is optional: left out, the gateway uses the account's default
 * approved sender. It is sent when one is configured, because an operator who
 * has set one expects it to be used.
 *
 * Credentials go in both the headers and the body. The headers are what the
 * gateway reads first; the body is its documented fallback, and it survives a
 * proxy that strips unknown headers.
 */
function sms_driver_shanfix($number, $message, &$providerId, &$error, &$response, $senderOverride = null)
{
    $url = shanfix_endpoint();
    if ($url === '') {
        $error = 'No SMS endpoint is configured. Set it in Admin > Integrations.';
        return false;
    }

    $clientId = shanfix_client_id();
    $key      = trim((string) cred('SHANFIX_SMS_KEY', ''));

    // Fail here rather than spend a request learning it: the gateway answers
    // this exact case with 401, which reads like a wrong key and sends people
    // off regenerating credentials that were never the problem.
    if ($clientId === '' || $key === '') {
        $error = 'Shanfix needs a Client ID and an API key, and '
               . ($clientId === '' && $key === '' ? 'neither is'
                 : ($clientId === '' ? 'the Client ID is' : 'the API key is'))
               . ' missing. Both are on the API page of your Shanfix Bulk SMS portal. '
               . 'Enter them in Admin > Integrations.';
        return false;
    }

    $payload = array(
        'to'        => $number,
        'message'   => $message,
        'client_id' => $clientId,
        'api_key'   => $key,
    );

    // Left out when blank, so Shanfix falls back to the account's own default
    // approved sender instead of being handed something it will refuse.
    $sender = $senderOverride !== null
        ? substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $senderOverride)), 0, 11)
        : sms_sender_id();

    if ($sender !== '') {
        $payload['sender_id'] = $sender;
    }

    $headers = array(
        'Content-Type: application/json',
        'Accept: application/json',
        'X-Client-Id: ' . $clientId,
        'X-Api-Key: ' . $key,
    );

    $body     = http_post_json($url, $payload, $headers, 20, $httpCode, $curlError);
    $response = is_string($body) ? substr($body, 0, 2000) : '';

    if ($body === false) {
        $error = 'Could not reach Shanfix SMS: ' . $curlError;
        return false;
    }

    // A sender ID the account has not had approved is a configuration fault,
    // not a fault with this message. Dropping a donor's appointment reminder
    // over it would be the wrong trade, so the message goes again under the
    // account's default sender and the operator is told, on every admin page,
    // until they fix it.
    if ($sender !== '' && sms_sender_was_rejected($httpCode, $body)) {
        $firstError = sms_http_error_text($httpCode, $body, $url);
        sms_note_sender_rejected($sender, $firstError);

        unset($payload['sender_id']);
        $retry = http_post_json($url, $payload, $headers, 20, $httpCode, $curlError);

        if ($retry !== false && $httpCode >= 200 && $httpCode < 300
            && sms_shanfix_accepted($retry, $providerId, $error)) {
            $response = 'sender_id "' . $sender . '" was refused, so this was re-sent under the '
                      . 'account default sender. ' . substr((string) $retry, 0, 1700);
            $error = null;
            return true;
        }

        // The fallback did not help either. Report the original refusal,
        // because the sender ID is still the thing to fix.
        $response = is_string($retry) ? substr($retry, 0, 2000) : $response;
        $error    = $firstError;
        return false;
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        // Show what the gateway actually said. "HTTP 401" on its own tells an
        // operator nothing about which of the two credentials is at fault.
        $error = sms_http_error_text($httpCode, $body, $url);
        return false;
    }

    $accepted = sms_shanfix_accepted($body, $providerId, $error);
    if ($accepted && $sender !== '') {
        // The configured sender worked, so any standing warning is stale.
        sms_clear_sender_rejected();
    }
    return $accepted;
}

/** True when the gateway refused the message because of the sender ID. */
function sms_sender_was_rejected($httpCode, $body)
{
    if ((int) $httpCode !== 400) {
        return false;
    }

    $text = (string) $body;
    $json = json_decode($text, true);
    if (is_array($json)) {
        $text = sms_error_text($json);
    }

    return stripos($text, 'sender') !== false
        && preg_match('/not\s+(approved|permitted|allowed|authorised|authorized)|unapproved|invalid\s+sender/i', $text) === 1;
}

/**
 * Remember that the configured sender ID was refused, so every admin page can
 * say so until it is fixed. Written only when it changes, because this runs
 * on the send path.
 */
function sms_note_sender_rejected($sender, $detail)
{
    if (setting('sms_sender_rejected', '') === $sender) {
        return;
    }
    setting_set('sms_sender_rejected', $sender);
    setting_set('sms_sender_rejected_at', gmdate('Y-m-d H:i:s'));
    setting_set('sms_sender_rejected_note', substr((string) $detail, 0, 300));
    error_log('Vexil: Shanfix refused sender ID "' . $sender . '", sending under the account default.');
}

/** Called after a send that used the configured sender ID and was accepted. */
function sms_clear_sender_rejected()
{
    if (setting('sms_sender_rejected', '') !== '') {
        setting_set('sms_sender_rejected', '');
        setting_set('sms_sender_rejected_note', '');
    }
}

/** The standing warning for the admin pages, or null when all is well. */
function sms_sender_warning()
{
    $sender = setting('sms_sender_rejected', '');
    if ($sender === '') {
        return null;
    }
    return array(
        'sender' => $sender,
        'since'  => setting('sms_sender_rejected_at', ''),
        'note'   => setting('sms_sender_rejected_note', ''),
    );
}

/**
 * Read a reply and decide whether the gateway accepted the message, pulling
 * out whichever field it used for the message id.
 */
function sms_shanfix_accepted($body, &$providerId, &$error)
{
    $json = json_decode($body, true);
    if (!is_array($json)) {
        // A bare "OK" or an id. Treat 2xx as success.
        $providerId = null;
        return true;
    }

    // Pull an id out of whichever key the gateway used.
    foreach (array('message_id', 'messageId', 'id', 'msg_id', 'uuid', 'reference') as $k) {
        if (!empty($json[$k]) && is_scalar($json[$k])) {
            $providerId = (string) $json[$k];
            break;
        }
    }
    if ($providerId === null && isset($json['data']) && is_array($json['data'])) {
        foreach (array('message_id', 'messageId', 'id') as $k) {
            if (!empty($json['data'][$k]) && is_scalar($json['data'][$k])) {
                $providerId = (string) $json['data'][$k];
                break;
            }
        }
    }

    // Decide success from whatever the gateway calls it.
    if (array_key_exists('success', $json)) {
        if ($json['success']) {
            return true;
        }
        $error = sms_error_text($json);
        return false;
    }
    if (array_key_exists('status', $json)) {
        $s = is_string($json['status']) ? strtolower($json['status']) : $json['status'];
        if (in_array($s, array('success', 'sent', 'queued', 'ok', 'accepted', 1, '1', true), true)) {
            return true;
        }
        if (in_array($s, array('failed', 'error', 'rejected', 0, '0', false), true)) {
            $error = sms_error_text($json);
            return false;
        }
    }
    if (array_key_exists('error', $json) && $json['error']) {
        $error = sms_error_text($json);
        return false;
    }

    return true; // 2xx with nothing that looks like a failure
}

/**
 * Turn a non-2xx reply into something an operator can act on: the gateway's
 * own words, plus what that status usually means on this API.
 */
function sms_http_error_text($httpCode, $body, $url = '')
{
    $said = '';
    $json = is_string($body) ? json_decode($body, true) : null;
    if (is_array($json)) {
        $said = sms_error_text($json);
    } elseif (is_string($body) && trim($body) !== '' && stripos($body, '<html') === false) {
        $said = substr(trim($body), 0, 240);
    }

    $hints = array(
        400 => 'The gateway rejected the message itself. The usual cause is a sender ID that '
             . 'is not approved on your Shanfix account - change it in Admin > Integrations, '
             . 'or clear it to use whichever sender Shanfix has as your account default.',
        401 => 'Shanfix did not accept the credentials. Both the Client ID and the API key '
             . 'must match a pair on the API page of your Shanfix Bulk SMS portal.',
        403 => 'The credentials are valid but the account is suspended. Check its balance '
             . 'and standing in the Shanfix portal.',
        404 => 'There is nothing at that address. The commonest cause is the missing ".php": '
             . 'a live Shanfix install serves /api/v1/sendsms.php, and the extensionless '
             . 'spelling gets a 404 from the web server rather than from the API. Press '
             . '"Find the right address" in '
             . 'Admin > Integrations and Vexil will locate it.',
        429 => 'Too many requests in one minute (the limit is 60 single sends). This one was '
             . 'not sent; it will need sending again.',
        503 => 'Shanfix reports the SMS service is unavailable. Nothing is wrong at this end.',
    );

    $out = 'Shanfix SMS returned HTTP ' . (int) $httpCode;
    if ($said !== '') {
        $out .= ': ' . $said;
    }
    // Name the address that failed. Without it an operator cannot tell what
    // Vexil actually asked for, which is the only thing a 404 is about.
    if ($url !== '') {
        $out .= ' (asked: ' . $url . ')';
    }
    if (isset($hints[(int) $httpCode])) {
        $out .= ' - ' . $hints[(int) $httpCode];
    }
    return substr($out, 0, 600);
}

/** Best-effort error string out of a gateway response. */
function sms_error_text(array $json)
{
    foreach (array('message', 'error', 'error_message', 'description', 'detail', 'reason') as $k) {
        if (!empty($json[$k]) && is_scalar($json[$k])) {
            return substr((string) $json[$k], 0, 240);
        }
    }
    return substr(json_encode($json), 0, 240);
}

// ---------------------------------------------------------------------------
// Logging
// ---------------------------------------------------------------------------

function sms_record($userId, $number, $message, $template, $status, $providerId, $error, $response)
{
    $dir = STORAGE_PATH . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents(
        $dir . '/sms.log',
        sprintf("[%s] %s to %s template=%s%s\n", gmdate('Y-m-d H:i:s'), strtoupper($status),
            $number, (string) $template, $error ? ' error=' . str_replace("\n", ' ', $error) : ''),
        FILE_APPEND
    );

    try {
        insert('sms_log', array(
            'user_id'     => $userId ? (int) $userId : null,
            'msisdn'      => substr($number, 0, 20),
            'message'     => $message,
            'template'    => $template,
            'provider'    => cred('SMS_DRIVER', 'log'),
            'status'      => $status,
            'provider_id' => $providerId ? substr($providerId, 0, 80) : null,
            'parts'       => sms_parts($message),
            'error'       => $error ? substr($error, 0, 255) : null,
            'response'    => $response,
        ));
    } catch (Exception $e) {
        error_log('Vexil sms_log insert failed: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// Message templates
//
// Kept short on purpose: one SMS part is 160 characters, and every extra part
// is billed separately. Each returns the text actually sent.
// ---------------------------------------------------------------------------

function sms_text_welcome($name, $username)
{
    return sprintf('%s: Hi %s, your donor account is ready. Username: %s. Sign in at %s',
        sms_brand(), sms_firstname($name), $username, sms_shortlink('login.php'));
}

function sms_text_payment_prompt($amountKes, $categoryName)
{
    return sprintf('%s: Enter your M-Pesa PIN to pay KES %s for %s registration. We never ask for your PIN by phone or SMS.',
        sms_brand(), sms_kes($amountKes), $categoryName);
}

function sms_text_payment_received($amountKes, $receipt)
{
    return sprintf('%s: Payment received. KES %s, receipt %s. Your application is now with our clinical team.',
        sms_brand(), sms_kes($amountKes), $receipt);
}

function sms_text_payment_failed($amountKes, $reason)
{
    return sprintf('%s: Your KES %s payment did not go through (%s). You can try again from your dashboard.',
        sms_brand(), sms_kes($amountKes), $reason);
}

function sms_text_application_received($reference)
{
    return sprintf('%s: Application %s received. Our clinical team reviews it in 3-5 business days.',
        sms_brand(), $reference);
}

function sms_text_approved($categoryName, $dateText)
{
    return sprintf('%s: Approved for %s. Your first collection is %s in Nairobi. Details in your email and dashboard.',
        sms_brand(), $categoryName, $dateText);
}

function sms_text_rejected()
{
    return sprintf('%s: An update on your application is waiting in your dashboard and email.', sms_brand());
}

function sms_text_session($dateText, $timeText, $isNew = true)
{
    return sprintf('%s: Collection session %s %s at %s, Nairobi. Abstain 48-72h before. Bring your ID.',
        sms_brand(), $isNew ? 'booked for' : 'moved to', $dateText . ' ' . $timeText,
        setting('collection_facility', 'our suite'));
}

function sms_text_reminder($dateText, $timeText)
{
    return sprintf('%s: Reminder, your collection is %s at %s. %s. Bring your ID, arrive 20 min early.',
        sms_brand(), $dateText, $timeText, setting('collection_facility', 'Nairobi'));
}

function sms_text_session_done($amountUsd)
{
    return sprintf('%s: Session complete and cleared. %s is now available to withdraw from your dashboard.',
        sms_brand(), $amountUsd);
}

function sms_text_payout($amountUsd, $reference)
{
    return sprintf('%s: Payout sent. %s, reference %s. Allow up to 3 business days.',
        sms_brand(), $amountUsd, $reference);
}

function sms_text_fee_due($amountKes, $categoryName)
{
    return sprintf('%s: Your %s application is saved but needs its KES %s registration fee. Pay from your dashboard to start the review.',
        sms_brand(), $categoryName, sms_kes($amountKes));
}

function sms_text_session_missed($dateText, $status)
{
    return sprintf('%s: Your session on %s was %s. Compensation for it has been released. Contact your coordinator to rebook.',
        sms_brand(), $dateText, $status);
}

function sms_text_payout_requested($amountUsd, $reference)
{
    return sprintf('%s: Withdrawal of %s requested, ref %s. Nothing sent yet. Expect it within 3 business days.',
        sms_brand(), $amountUsd, $reference);
}

function sms_text_payout_rejected($amountUsd, $reference)
{
    return sprintf('%s: Withdrawal %s (%s) was not processed. Your money is still in your balance. Check your dashboard.',
        sms_brand(), $reference, $amountUsd);
}

function sms_text_referral_qualified($firstName, $percent)
{
    return sprintf('%s: %s has joined and paid their registration fee. You now earn %d%% of '
        . 'everything they are paid. Track it in your dashboard.',
        sms_brand(), $firstName, (int) $percent);
}

function sms_text_referral_bonus($amountUsd, $firstName)
{
    return sprintf('%s: Referral bonus %s added to your balance from %s latest collection.',
        sms_brand(), $amountUsd, $firstName . "'s");
}

function sms_text_enquiry_reply($fullName, $replyText)
{
    $brand = sms_brand();
    $clean = trim(preg_replace('/\s+/', ' ', (string) $replyText));
    if ($clean === '') {
        return '';
    }
    if (stripos($clean, $brand . ':') === 0) {
        return $clean;
    }
    return sprintf('%s: Hi %s, %s', $brand, sms_firstname($fullName), $clean);
}

function sms_text_marketer_welcome($name, $username, $promoCode, $pct)
{
    return sprintf('%s: Hi %s, your marketer account is ready. Username: %s, promo code: %s (%d%% on paid fees). Log in: %s',
        sms_brand(), sms_firstname($name), $username, $promoCode, (int) $pct, sms_shortlink('login.php'));
}

function sms_text_marketer_signup($donorName, $promoCode, $pct)
{
    return sprintf('%s: New donor %s registered with your promo code %s. You earn %d%% of their fee once they pay.',
        sms_brand(), sms_firstname($donorName), $promoCode, (int) $pct);
}

function sms_text_marketer_commission($commKes, $donorName, $availCents)
{
    return sprintf('%s: Income alert! You earned KES %s commission from %s registration fee. Available balance: %s. Withdraw: %s',
        sms_brand(), sms_kes($commKes), sms_firstname($donorName) . "'s", money($availCents), sms_shortlink('marketer/wallet.php'));
}

function sms_text_upgrade_approved($fullName, $toCategoryName, $newRateText, $topUpKes, $payRef)
{
    return sprintf('%s: Congratulations %s! You are approved to upgrade to %s (%s/collection). Top up KES %s to activate: %s',
        sms_brand(), sms_firstname($fullName), $toCategoryName, $newRateText,
        sms_kes($topUpKes), sms_shortlink('account/payment.php?ref=' . urlencode($payRef)));
}

function sms_text_upgrade_completed($fullName, $toCategoryName, $paidKesText, $newRateText)
{
    return sprintf('%s: Welcome to %s, %s! Your %s top-up is confirmed (%s/collection). Details in your dashboard.',
        sms_brand(), $toCategoryName, sms_firstname($fullName), $paidKesText, $newRateText);
}

/**
 * Shillings for an SMS body. Accepts an int, a numeric string, or an already
 * formatted "KES 5,000", because a caller passing the display form is an easy
 * mistake and used to be a fatal TypeError under PHP 8.
 */
function sms_kes($amount)
{
    if (is_string($amount)) {
        $amount = preg_replace('/[^0-9.\-]/', '', $amount);
    }
    return number_format((float) $amount);
}

/** Short brand prefix used on every message. */
/**
 * The sender ID transmitted to the gateway, normalised the way an
 * alphanumeric sender must be: letters and digits only, upper case, at most
 * eleven characters.
 *
 * An empty string is meaningful - it tells the driver to omit sender_id
 * entirely so Shanfix uses whichever sender is the default on the account.
 * That is the right answer when nothing here has been approved yet.
 *
 * This is the single source of truth. It used to be resolved three different
 * ways with three different fallbacks, so a site with SHANFIX_SMS_SENDER set
 * but no saved setting branded its message bodies "VEXIL:", handed the
 * gateway "ELURO", and told the operator in Admin > SMS that it was sending
 * as "VEXIL" - three answers, none of them checkable against the others.
 */
function sms_sender_id()
{
    $saved = setting('sms_sender_id', null);
    $value = $saved !== null ? $saved : cred('SHANFIX_SMS_SENDER', '');

    $value = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $value));

    return substr($value, 0, 11);
}

/**
 * Short prefix on the body of every message.
 *
 * Normally the sender ID, so the text agrees with the name on the handset.
 * When no sender ID is set the gateway picks one we cannot predict, so the
 * site name is used rather than a hardcoded word that may be nobody's brand.
 */
function sms_brand()
{
    $sender = sms_sender_id();
    if ($sender !== '') {
        return $sender;
    }

    $name = preg_replace('/[^A-Za-z0-9 ]/', '', (string) setting('site_name', APP_NAME));
    $name = strtoupper(trim($name));

    return $name !== '' ? $name : 'VEXIL';
}

function sms_firstname($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    return $parts && $parts[0] !== '' ? $parts[0] : 'there';
}

/** Host + path, with the scheme dropped to save characters. */
function sms_shortlink($path)
{
    return preg_replace('#^https?://#', '', url($path));
}

/** True when this event type should send an SMS. */
function sms_wants($event)
{
    return setting('sms_on_' . $event, '1') === '1';
}
