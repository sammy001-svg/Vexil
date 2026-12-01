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
        $ok = sms_driver_shanfix($number, $message, $provId, $error, $response);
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
 * POST a message to Shanfix SMS.
 *
 * Shanfix is configured through SHANFIX_SMS_URL / _KEY / _SENDER in config.php.
 * The request body and the success test are deliberately tolerant, because
 * gateways differ in what they call things.
 */
function sms_driver_shanfix($number, $message, &$providerId, &$error, &$response)
{
    $url = trim((string) cred('SHANFIX_SMS_URL', ''));
    if ($url === '') {
        $error = 'No SMS endpoint is configured. Set it in Admin > Integrations.';
        return false;
    }

    $payload = array(
        'api_key'   => cred('SHANFIX_SMS_KEY', ''),
        'sender_id' => setting('sms_sender_id', cred('SHANFIX_SMS_SENDER', 'VEXIL')),
        'phone'     => $number,
        'message'   => $message,
    );
    $smsUser = trim((string) cred('SHANFIX_SMS_USERNAME', ''));
    if ($smsUser !== '') {
        $payload['username'] = $smsUser;
    }

    $headers = array('Content-Type: application/json', 'Accept: application/json');
    $smsKey = trim((string) cred('SHANFIX_SMS_KEY', ''));
    if ($smsKey !== '') {
        $headers[] = 'Authorization: Bearer ' . $smsKey;
        $headers[] = 'X-API-Key: ' . $smsKey;
    }

    $body = http_post_json($url, $payload, $headers, 20, $httpCode, $curlError);
    $response = is_string($body) ? substr($body, 0, 2000) : '';

    if ($body === false) {
        $error = 'Could not reach Shanfix SMS: ' . $curlError;
        return false;
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        $error = 'Shanfix SMS returned HTTP ' . $httpCode;
        return false;
    }

    $json = json_decode($body, true);
    if (!is_array($json)) {
        // Some gateways answer with a bare "OK" or an id. Treat 2xx as success.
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
function sms_brand()
{
    return strtoupper(setting('sms_sender_id', 'VEXIL'));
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
