<?php
/**
 * VEXIL - outgoing mail
 * ---------------------------------------------------------------------------
 * Three transports, chosen in Admin > Integrations or by MAIL_TRANSPORT:
 *   mail  - PHP mail(), the normal choice on cPanel
 *   smtp  - authenticated SMTP (self-contained, no Composer needed)
 *   log   - write only, send nothing (development)
 *
 * Every attempt is written to the email_log table and storage/logs/mail.log.
 */

// ---------------------------------------------------------------------------
// Public API
// ---------------------------------------------------------------------------

/**
 * Send an HTML email.
 *
 * @param string $to       recipient address
 * @param string $subject  subject line
 * @param string $html     full HTML body (use mail_layout() to build it)
 * @param array  $opts     to_name, template, reply_to
 * @return bool            true when the transport accepted the message
 */
function send_mail($to, $subject, $html, array $opts = array())
{
    $toName   = isset($opts['to_name'])  ? $opts['to_name']  : '';
    $template = isset($opts['template']) ? $opts['template'] : null;
    $replyTo  = isset($opts['reply_to']) ? $opts['reply_to'] : cred('MAIL_REPLY_TO', '');

    $status = 'logged';
    $error  = null;

    try {
        $transport = cred('MAIL_TRANSPORT', 'log');

        if ($transport === 'smtp') {
            $ok     = mail_send_smtp($to, $toName, $subject, $html, $replyTo, $error);
            $status = $ok ? 'sent' : 'failed';
        } elseif ($transport === 'mail') {
            $ok     = mail_send_php($to, $toName, $subject, $html, $replyTo, $error);
            $status = $ok ? 'sent' : 'failed';
        } else {
            $ok     = true;
            $status = 'logged';
        }
    } catch (Exception $e) {
        $ok     = false;
        $status = 'failed';
        $error  = $e->getMessage();
    }

    mail_record($to, $toName, $subject, $html, $template, $status, $error);
    return $ok;
}

/** Append to the file log and the database log. */
function mail_record($to, $toName, $subject, $html, $template, $status, $error)
{
    $dir = STORAGE_PATH . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents(
        $dir . '/mail.log',
        sprintf("[%s] %s to <%s> subject=%s%s\n",
            gmdate('Y-m-d H:i:s'), strtoupper($status), $to, $subject,
            $error ? ' error=' . str_replace("\n", ' ', $error) : ''),
        FILE_APPEND
    );

    try {
        insert('email_log', array(
            'to_email' => substr($to, 0, 190),
            'to_name'  => substr((string) $toName, 0, 120),
            'subject'  => substr($subject, 0, 190),
            'body'     => $html,
            'template' => $template,
            'status'   => $status,
            'error'    => $error ? substr($error, 0, 255) : null,
        ));
    } catch (Exception $e) {
        error_log('Vexil email_log insert failed: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// Transports
// ---------------------------------------------------------------------------

function mail_headers($replyTo)
{
    $h   = array();
    $h[] = 'MIME-Version: 1.0';
    $h[] = 'Content-Type: text/html; charset=UTF-8';
    $h[] = 'Content-Transfer-Encoding: 8bit';
    $h[] = 'From: ' . mail_encode_name(cred('MAIL_FROM_NAME', 'Vexil')) . ' <' . cred('MAIL_FROM', '') . '>';
    if ($replyTo) {
        $h[] = 'Reply-To: ' . $replyTo;
    }
    if (cred('MAIL_BCC_ADMIN', '') !== '') {
        $h[] = 'Bcc: ' . cred('MAIL_BCC_ADMIN', '');
    }
    $h[] = 'X-Mailer: Vexil Donor Platform';
    return $h;
}

function mail_encode_name($name)
{
    return preg_match('/[^\x20-\x7e]/', $name)
        ? '=?UTF-8?B?' . base64_encode($name) . '?='
        : '"' . str_replace('"', '', $name) . '"';
}

function mail_send_php($to, $toName, $subject, $html, $replyTo, &$error)
{
    $headers  = implode("\r\n", mail_headers($replyTo));
    $subjEnc  = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $envelope = '-f' . cred('MAIL_FROM', '');

    $ok = @mail($to, $subjEnc, $html, $headers, $envelope);
    if (!$ok) {
        // Retry without the envelope sender, which some hosts disallow.
        $ok = @mail($to, $subjEnc, $html, $headers);
    }
    if (!$ok) {
        $error = 'PHP mail() returned false. Check the cPanel email configuration.';
    }
    return (bool) $ok;
}

/** Minimal but complete SMTP client with STARTTLS and AUTH LOGIN. */
/**
 * The hostname this server announces itself as, for EHLO and for Message-ID.
 *
 * It must be a bare hostname: no port, no scheme, no path. Stripping the
 * punctuation out of "example.com:8080" leaves "example.com8080", which is
 * not a name any server will recognise, and an invalid Message-ID domain is
 * the kind of thing spam filters quietly count against you.
 *
 * The From address is the best source, since its domain is one the operator
 * actually controls; the site URL and the request host are fallbacks.
 */
function mail_hostname()
{
    $from = (string) cred('MAIL_FROM', '');
    if (strpos($from, '@') !== false) {
        $domain = substr(strrchr($from, '@'), 1);
        if (preg_match('/^[A-Za-z0-9.\-]+\.[A-Za-z]{2,}$/', $domain)) {
            return strtolower($domain);
        }
    }

    foreach (array(parse_url(base_url(), PHP_URL_HOST),
                   isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '') as $candidate) {
        $host = preg_replace('/:\d+$/', '', (string) $candidate);
        $host = preg_replace('/[^A-Za-z0-9.\-]/', '', $host);
        if ($host !== '') {
            return strtolower($host);
        }
    }

    return 'localhost';
}

function mail_send_smtp($to, $toName, $subject, $html, $replyTo, &$error)
{
    $host    = trim((string) cred('SMTP_HOST', ''));
    $port    = (int) cred('SMTP_PORT', 587);
    $secure  = strtolower(trim((string) cred('SMTP_SECURE', 'tls')));
    $user    = (string) cred('SMTP_USER', '');
    $from    = (string) cred('MAIL_FROM', '');
    $timeout = 20;

    if ($host === '') {
        $error = 'No SMTP host is configured. Set it in Admin > Integrations.';
        return false;
    }

    if ($secure === 'ssl') {
        $host = 'ssl://' . $host;
    }

    $socket = @stream_socket_client($host . ':' . $port, $errno, $errstr, $timeout);
    if (!$socket) {
        $error = 'SMTP connect failed: ' . $errstr . ' (' . $errno . ')';
        return false;
    }
    stream_set_timeout($socket, $timeout);

    $read = function () use ($socket) {
        $data = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $write = function ($cmd) use ($socket) {
        fwrite($socket, $cmd . "\r\n");
    };
    $expect = function ($response, $codes) use (&$error) {
        $code = (int) substr(trim($response), 0, 3);
        if (!in_array($code, (array) $codes, true)) {
            $error = 'SMTP unexpected reply: ' . trim($response);
            return false;
        }
        return true;
    };

    if (!$expect($read(), 220)) { fclose($socket); return false; }

    $ehloHost = mail_hostname();
    $write('EHLO ' . $ehloHost);
    if (!$expect($read(), 250)) { fclose($socket); return false; }

    if ($secure === 'tls') {
        $write('STARTTLS');
        if (!$expect($read(), 220)) { fclose($socket); return false; }
        if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $error = 'SMTP STARTTLS negotiation failed.';
            fclose($socket);
            return false;
        }
        $write('EHLO ' . $ehloHost);
        if (!$expect($read(), 250)) { fclose($socket); return false; }
    }

    if ($user !== '') {
        $write('AUTH LOGIN');
        if (!$expect($read(), 334)) { fclose($socket); return false; }
        $write(base64_encode($user));
        if (!$expect($read(), 334)) { fclose($socket); return false; }
        $write(base64_encode((string) cred('SMTP_PASS', '')));
        if (!$expect($read(), 235)) { fclose($socket); return false; }
    }

    $write('MAIL FROM:<' . $from . '>');
    if (!$expect($read(), 250)) { fclose($socket); return false; }

    $recipients = array($to);
    if (cred('MAIL_BCC_ADMIN', '') !== '') {
        $recipients[] = cred('MAIL_BCC_ADMIN', '');
    }
    foreach ($recipients as $rcpt) {
        $write('RCPT TO:<' . $rcpt . '>');
        if (!$expect($read(), array(250, 251))) { fclose($socket); return false; }
    }

    $write('DATA');
    if (!$expect($read(), 354)) { fclose($socket); return false; }

    $headers = array(
        'Date: ' . date('r'),
        'To: ' . ($toName !== '' ? mail_encode_name($toName) . ' <' . $to . '>' : $to),
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Message-ID: <' . random_hex(12) . '@' . mail_hostname() . '>',
    );
    $headers = array_merge($headers, mail_headers($replyTo));

    // Dot-stuff the body so a leading "." cannot terminate the message early.
    $body = preg_replace('/^\./m', '..', str_replace("\r\n", "\n", $html));
    $body = str_replace("\n", "\r\n", $body);

    $write(implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.");
    if (!$expect($read(), 250)) { fclose($socket); return false; }

    $write('QUIT');
    @fclose($socket);
    return true;
}

// ---------------------------------------------------------------------------
// HTML layout for every message
// ---------------------------------------------------------------------------

/**
 * Wrap body HTML in the Vexil email shell.
 * Table-based, inline styles, light background, no gradients - this renders
 * correctly in Outlook, Gmail and Apple Mail.
 */
function mail_layout($heading, $bodyHtml, $cta = null)
{
    $site   = setting('site_name', APP_NAME);
    $year   = date('Y');
    $brand  = '#0B5D8A';
    $ink    = '#16242E';
    $muted  = '#5A6B7B';
    $line   = '#DCE4EA';
    $navy   = '#0C2B3E';

    $ctaHtml = '';
    if (is_array($cta) && !empty($cta['url']) && !empty($cta['text'])) {
        $ctaHtml =
            '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0 8px">'
          . '<tr><td bgcolor="' . $brand . '" style="border-radius:4px">'
          . '<a href="' . e($cta['url']) . '" style="display:inline-block;padding:13px 26px;font:600 15px/1 Helvetica,Arial,sans-serif;'
          . 'color:#ffffff;text-decoration:none;border-radius:4px">' . e($cta['text']) . '</a>'
          . '</td></tr></table>';
    }

    return '<!doctype html>'
      . '<html lang="en"><head><meta charset="utf-8">'
      . '<meta name="viewport" content="width=device-width,initial-scale=1">'
      . '<title>' . e($heading) . '</title></head>'
      . '<body style="margin:0;padding:0;background-color:#F4F7F9;-webkit-text-size-adjust:100%">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F4F7F9">'
      . '<tr><td align="center" style="padding:28px 14px">'

      . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" '
      . 'style="width:600px;max-width:100%;background-color:#ffffff;border:1px solid ' . $line . ';border-radius:6px">'

      // Masthead
      . '<tr><td bgcolor="' . $navy . '" style="padding:20px 32px;border-radius:5px 5px 0 0">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
      . '<td style="font:700 21px/1 Helvetica,Arial,sans-serif;color:#ffffff;letter-spacing:.06em">' . e(strtoupper($site)) . '</td>'
      . '<td align="right" style="font:500 11px/1.4 Helvetica,Arial,sans-serif;color:#A9BECD;letter-spacing:.08em">'
      . 'UNITED STATES &nbsp;&middot;&nbsp; KENYA</td>'
      . '</tr></table></td></tr>'

      // Accent rule using the two national colours
      . '<tr><td style="padding:0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
      . '<td bgcolor="#B22234" height="3" style="height:3px;line-height:3px;font-size:0">&nbsp;</td>'
      . '<td bgcolor="#006B3F" height="3" style="height:3px;line-height:3px;font-size:0">&nbsp;</td>'
      . '</tr></table></td></tr>'

      // Body
      . '<tr><td style="padding:34px 32px 10px">'
      . '<h1 style="margin:0 0 16px;font:600 22px/1.3 Helvetica,Arial,sans-serif;color:' . $ink . '">' . e($heading) . '</h1>'
      . '<div style="font:400 15px/1.65 Helvetica,Arial,sans-serif;color:#45596B">' . $bodyHtml . '</div>'
      . $ctaHtml
      . '</td></tr>'

      // Footer
      . '<tr><td style="padding:22px 32px 28px">'
      . '<div style="border-top:1px solid ' . $line . ';padding-top:18px;font:400 12px/1.6 Helvetica,Arial,sans-serif;color:' . $muted . '">'
      . '<p style="margin:0 0 8px">' . e(APP_LEGAL_NAME) . ' &mdash; ' . e(setting('address_us', '')) . '</p>'
      . '<p style="margin:0 0 8px">Collection suite: ' . e(setting('address_ke', '')) . '</p>'
      . '<p style="margin:0 0 8px">Questions? Write to <a href="mailto:' . e(setting('contact_email', cred('MAIL_REPLY_TO', ''))) . '" '
      . 'style="color:' . $brand . '">' . e(setting('contact_email', cred('MAIL_REPLY_TO', ''))) . '</a> '
      . 'or call ' . e(setting('contact_phone_us', '')) . '.</p>'
      . '<p style="margin:12px 0 0;color:#8A9BA8">This message is confidential and intended only for the named recipient. '
      . '&copy; ' . $year . ' ' . e(APP_LEGAL_NAME) . '. All rights reserved.</p>'
      . '</div></td></tr>'

      . '</table></td></tr></table></body></html>';
}

// ---------------------------------------------------------------------------
// Templates
// ---------------------------------------------------------------------------

/** 1. Registration complete - delivers the generated username. */
function mail_welcome(array $user, $plainUsername)
{
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>Thank you for registering with ' . e(setting('site_name', APP_NAME))
      . '. Your donor account has been created and your password is already set.</p>'
      . '<p><strong>Your username is shown below. You will need it every time you sign in, '
      . 'so please keep this message.</strong></p>'
      . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" '
      . 'style="margin:20px 0;background-color:#F4F7F9;border:1px solid #DCE4EA;border-radius:5px">'
      . '<tr><td style="padding:18px 20px">'
      . '<div style="font:600 11px/1 Helvetica,Arial,sans-serif;color:#6E8290;letter-spacing:.1em;text-transform:uppercase">Your username</div>'
      . '<div style="margin-top:7px;font:700 24px/1.2 Menlo,Consolas,monospace;color:#0C2B3E;letter-spacing:.02em">'
      . e($plainUsername) . '</div>'
      . '<div style="margin-top:14px;font:600 11px/1 Helvetica,Arial,sans-serif;color:#6E8290;letter-spacing:.1em;text-transform:uppercase">Registered email</div>'
      . '<div style="margin-top:6px;font:400 15px/1.4 Helvetica,Arial,sans-serif;color:#16242E">' . e($user['email']) . '</div>'
      . '</td></tr></table>'
      . '<p>You can sign in with either your username or your email address, together with the '
      . 'password you chose during registration.</p>'
      . '<p><strong>What happens next:</strong> the first time you sign in you will be invited to apply '
      . 'to become a Vexil donor and to choose the compensation category you would like to join. '
      . 'Our clinical team reviews every application and you will receive an email as soon as a '
      . 'decision has been made.</p>'
      . '<p>We never ask for your password by email or telephone.</p>';

    return send_mail($user['email'], 'Your Vexil username and sign-in details', mail_layout(
        'Welcome to Vexil',
        $body,
        array('text' => 'Sign in to your account', 'url' => url('login.php'))
    ), array('to_name' => $user['full_name'], 'template' => 'welcome'));
}

/** 2. Application received. */
function mail_application_received(array $user, array $app, array $cat)
{
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>We have received your application to join the <strong>' . e($cat['name'])
      . '</strong> programme and it is now in the review queue.</p>'
      . mail_detail_rows(array(
            'Application reference' => $app['reference'],
            'Category applied for'  => $cat['name'],
            'Compensation rate'     => money($cat['price_cents']) . ' per approved collection',
            'Submitted'             => fmt_date($app['created_at'], 'j F Y'),
            'Status'                => 'Pending review',
        ))
      . '<p>Our clinical team reviews applications in the order they are received, usually within '
      . 'three to five business days. You will receive an email the moment a decision is made, and '
      . 'your dashboard always shows the current status.</p>'
      . '<p>If approved, your account balance and your first scheduled collection date will appear '
      . 'on your dashboard straight away.</p>';

    return send_mail($user['email'], 'We have received your Vexil application (' . $app['reference'] . ')',
        mail_layout('Application received', $body,
            array('text' => 'View application status', 'url' => url('account/application.php'))),
        array('to_name' => $user['full_name'], 'template' => 'application_received'));
}

/** 3. Approved - includes category, balance and the scheduled harvest date. */
function mail_application_approved(array $user, array $app, array $cat, array $appt, array $bal)
{
    $instructions = setting('session_instructions', '');

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>We are pleased to confirm that your application has been <strong>approved</strong>. '
      . 'You are now an enrolled Vexil donor in the <strong>' . e($cat['name']) . '</strong> programme.</p>'
      . mail_detail_rows(array(
            'Application reference'    => $app['reference'],
            'Programme'               => $cat['name'],
            'Compensation per session' => money($cat['price_cents']),
            'Account balance (pending)'=> money($bal['pending']),
            'Available balance'        => money($bal['available']),
        ))
      . '<h2 style="margin:26px 0 10px;font:600 17px/1.3 Helvetica,Arial,sans-serif;color:#16242E">'
      . 'Your collection date</h2>'
      . '<p>Your first collection session has been scheduled by our clinical coordinator:</p>'
      . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" '
      . 'style="margin:16px 0;background-color:#EAF3F8;border:1px solid #BBD6E6;border-radius:5px">'
      . '<tr><td style="padding:20px">'
      . '<div style="font:700 20px/1.3 Helvetica,Arial,sans-serif;color:#0C2B3E">'
      . e(fmt_date_long($appt['session_date'])) . '</div>'
      . '<div style="margin-top:6px;font:400 15px/1.5 Helvetica,Arial,sans-serif;color:#45596B">'
      . e(fmt_time($appt['session_time'])) . ' East Africa Time<br>'
      . e($appt['facility']) . '<br>' . e($appt['city']) . ', ' . e($appt['country'])
      . '</div></td></tr></table>'
      . ($instructions !== ''
            ? '<p><strong>Please prepare as follows:</strong><br>' . e($instructions) . '</p>'
            : '')
      . ($appt['instructions'] !== null && $appt['instructions'] !== ''
            ? '<p><strong>Notes from your coordinator:</strong><br>' . e($appt['instructions']) . '</p>'
            : '')
      . '<p>The pending amount shown above is credited to your Vexil account for this scheduled '
      . 'session. It becomes available for withdrawal once the collection has been completed and '
      . 'the sample has passed laboratory assessment.</p>'
      . '<p>If you cannot attend on this date, please contact your coordinator at least 48 hours '
      . 'beforehand so that we can reschedule you.</p>';

    return send_mail($user['email'], 'Your Vexil application has been approved',
        mail_layout('Application approved', $body,
            array('text' => 'Open your dashboard', 'url' => url('account/'))),
        array('to_name' => $user['full_name'], 'template' => 'application_approved'));
}

/** 4. Declined. */
function mail_application_rejected(array $user, array $app, array $cat, $reason)
{
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>Thank you for your interest in the <strong>' . e($cat['name']) . '</strong> programme. '
      . 'After reviewing your application (' . e($app['reference']) . '), we are not able to enrol '
      . 'you in this programme at the present time.</p>'
      . ($reason !== '' && $reason !== null
            ? '<p><strong>Reviewer notes:</strong><br>' . nl2br(e($reason)) . '</p>'
            : '')
      . '<p>This decision relates to the specific eligibility criteria of this programme and is not '
      . 'a judgement about your health in general. You are welcome to apply again after six months, '
      . 'or to apply to a different category whose criteria may suit you better.</p>'
      . '<p>If you would like to discuss the decision, our donor services team is happy to speak with you.</p>';

    return send_mail($user['email'], 'An update on your Vexil application (' . $app['reference'] . ')',
        mail_layout('Application update', $body,
            array('text' => 'View donor categories', 'url' => url('categories.php'))),
        array('to_name' => $user['full_name'], 'template' => 'application_rejected'));
}

/** 5. A session was scheduled or rescheduled. */
function mail_session_scheduled(array $user, array $appt, $isNew = true)
{
    $heading = $isNew ? 'Collection session scheduled' : 'Your collection date has changed';
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>' . ($isNew
            ? 'A collection session has been scheduled for you.'
            : 'Your collection session has been rescheduled by our clinical coordinator.') . '</p>'
      . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" '
      . 'style="margin:16px 0;background-color:#EAF3F8;border:1px solid #BBD6E6;border-radius:5px">'
      . '<tr><td style="padding:20px">'
      . '<div style="font:700 20px/1.3 Helvetica,Arial,sans-serif;color:#0C2B3E">'
      . e(fmt_date_long($appt['session_date'])) . '</div>'
      . '<div style="margin-top:6px;font:400 15px/1.5 Helvetica,Arial,sans-serif;color:#45596B">'
      . e(fmt_time($appt['session_time'])) . ' East Africa Time<br>'
      . e($appt['facility']) . '<br>' . e($appt['city']) . ', ' . e($appt['country'])
      . '</div></td></tr></table>'
      . ($appt['instructions'] !== null && $appt['instructions'] !== ''
            ? '<p><strong>Notes from your coordinator:</strong><br>' . nl2br(e($appt['instructions'])) . '</p>'
            : '')
      . '<p>Please arrive 20 minutes early with your photo identification. '
      . 'If the date does not suit you, contact your coordinator at least 48 hours in advance.</p>';

    return send_mail($user['email'], $heading . ' - ' . fmt_date($appt['session_date'], 'j M Y'),
        mail_layout($heading, $body,
            array('text' => 'View your sessions', 'url' => url('account/sessions.php'))),
        array('to_name' => $user['full_name'], 'template' => 'session_scheduled'));
}

/** 6. Session completed - funds cleared. */
function mail_session_completed(array $user, array $appt, array $bal, $amountCents)
{
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>Thank you for attending your collection session on '
      . e(fmt_date_long($appt['session_date'])) . '. The sample has passed laboratory assessment '
      . 'and your compensation has now cleared.</p>'
      . mail_detail_rows(array(
            'Session'           => fmt_date($appt['session_date'], 'j F Y'),
            'Amount cleared'    => money($amountCents),
            'Available balance' => money($bal['available']),
            'Pending balance'   => money($bal['pending']),
            'Lifetime earnings' => money($bal['lifetime']),
        ))
      . '<p>You can request a withdrawal from your available balance at any time from your dashboard. '
      . 'Payments are issued by bank transfer or M-Pesa, normally within three business days.</p>';

    return send_mail($user['email'], 'Your Vexil compensation has cleared',
        mail_layout('Compensation cleared', $body,
            array('text' => 'View your wallet', 'url' => url('account/wallet.php'))),
        array('to_name' => $user['full_name'], 'template' => 'session_completed'));
}

/** 7. Password reset link. */
function mail_password_reset(array $user, $token)
{
    $link = url('reset-password.php?token=' . urlencode($token));
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>We received a request to reset the password on your Vexil account '
      . '(<strong>' . e($user['username']) . '</strong>).</p>'
      . '<p>This link is valid for ' . (int) RESET_TOKEN_HOURS . ' hours and can be used once:</p>'
      . '<p style="word-break:break-all"><a href="' . e($link) . '" style="color:#0B5D8A">' . e($link) . '</a></p>'
      . '<p>If you did not ask for a reset you can safely ignore this message. Your password will '
      . 'not change until you open the link above and choose a new one.</p>';

    return send_mail($user['email'], 'Reset your Vexil password',
        mail_layout('Password reset', $body, array('text' => 'Choose a new password', 'url' => $link)),
        array('to_name' => $user['full_name'], 'template' => 'password_reset'));
}

/** 8. Payout processed. */
function mail_payout_paid(array $user, array $payout, array $bal)
{
    $methods = payout_methods() + array('mpesa' => 'M-Pesa', 'wire' => 'International wire');
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>Your withdrawal request has been processed and the funds have been released.</p>'
      . mail_detail_rows(array(
            'Payout reference'  => $payout['reference'],
            'Amount'            => money($payout['amount_cents']),
            'Method'            => isset($methods[$payout['method']]) ? $methods[$payout['method']] : $payout['method'],
            'Sent to'           => $payout['destination'],
            'Remaining balance' => money($bal['available']),
        ))
      . '<p>Depending on your bank or mobile provider, funds normally arrive within one to three '
      . 'business days. Keep this message as your receipt.</p>';

    $walletUrl = url((isset($user['role']) && $user['role'] === 'marketer' ? 'marketer/' : 'account/') . 'wallet.php');
    return send_mail($user['email'], 'Vexil payout ' . $payout['reference'] . ' has been sent',
        mail_layout('Payout sent', $body,
            array('text' => 'View your wallet', 'url' => $walletUrl)),
        array('to_name' => $user['full_name'], 'template' => 'payout_paid'));
}

/** 9. Registration fee received - acts as the donor's receipt. */
function mail_payment_received(array $user, array $payment)
{
    $cat = !empty($payment['category_id']) ? category_find($payment['category_id']) : null;

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>We have received your registration fee. This email is your receipt &mdash; '
      . 'please keep it.</p>'
      . mail_detail_rows(array(
            'Amount paid'      => 'KES ' . number_format((int) $payment['amount_kes']),
            'M-Pesa receipt'   => $payment['mpesa_receipt'] ? $payment['mpesa_receipt'] : 'pending confirmation',
            'Our reference'    => $payment['reference'],
            'Paid from'        => msisdn_display($payment['msisdn']),
            'Programme'        => $cat ? $cat['name'] : 'Registration',
            'Date'             => fmt_date($payment['paid_at'] ? $payment['paid_at'] : $payment['created_at'], 'j F Y, g:i A'),
        ))
      . '<p>Your application has now entered the review queue. Our clinical team reads '
      . 'applications in the order they arrive, usually within three to five business days, '
      . 'and we will email you as soon as a decision is made.</p>'
      . '<p><strong>What this fee covers:</strong> processing and verification of your '
      . 'application, and your initial screening appointment. It is separate from the '
      . 'compensation you earn per approved collection, which is paid to you in US dollars.</p>'
      . '<p>If you believe this payment was taken in error, contact us straight away at '
      . '<a href="mailto:' . e(setting('contact_email', cred('MAIL_REPLY_TO', ''))) . '" style="color:#0B5D8A">'
      . e(setting('contact_email', cred('MAIL_REPLY_TO', ''))) . '</a>.</p>';

    return send_mail($user['email'], 'Receipt for your Vexil registration fee',
        mail_layout('Payment received', $body,
            array('text' => 'View your application', 'url' => url('account/application.php'))),
        array('to_name' => $user['full_name'], 'template' => 'payment_received'));
}

/** 10. Registration fee outstanding - the application is held until it clears. */
function mail_fee_due(array $user, array $payment, array $cat)
{
    $payDetails = array(
        'Programme'     => $cat['name'],
        'Fee due'       => 'KES ' . number_format((int) $payment['amount_kes']),
        'Reference'     => $payment['reference'],
        'Pay from'      => msisdn_display($payment['msisdn']),
    );
    if (function_exists('manual_pay_enabled') && manual_pay_enabled()) {
        $payDetails['Paybill no.']    = manual_paybill_number() . ' (' . manual_paybill_name() . ')';
        $payDetails['Account number'] = payment_account_ref($payment);
    }

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>Your application to the <strong>' . e($cat['name']) . '</strong> programme has been '
      . 'saved, but it has not reached our clinical team yet. It is released for review as soon '
      . 'as the one-off registration fee is received.</p>'
      . mail_detail_rows($payDetails)
      . '<p>Open your dashboard and press <em>Pay by M-Pesa</em> for a prompt on your handset, '
      . (function_exists('manual_pay_enabled') && manual_pay_enabled()
          ? 'or pay manually via M-Pesa Paybill using the Business and Account numbers above and '
            . 'enter your M-Pesa transaction code on the payment page.</p>'
          : 'and confirm it with your PIN. Nothing is taken until you do.</p>')
      . '<p><strong>What the fee covers:</strong> processing and verification of your application '
      . 'and your initial screening appointment. It is separate from your compensation, which is '
      . 'paid to you in ' . e(CURRENCY) . ' for every approved collection. It does not guarantee '
      . 'acceptance &mdash; applications are assessed on clinical criteria alone, and if you are '
      . 'declined on grounds already clear from what you told us, the fee is refunded.</p>'
      . '<p>We will never phone or text you asking for your M-Pesa PIN.</p>';

    return send_mail($user['email'], 'Your Vexil registration fee is outstanding',
        mail_layout('One step left', $body,
            array('text' => 'Pay by M-Pesa', 'url' => url('account/payment.php?ref=' . urlencode($payment['reference'])))),
        array('to_name' => $user['full_name'], 'template' => 'fee_due'));
}

/** 11. Reminder ahead of a booked collection session. */
function mail_session_reminder(array $user, array $appt, $daysAway)
{
    $when = $daysAway === 0 ? 'today'
          : ($daysAway === 1 ? 'tomorrow' : 'in ' . (int) $daysAway . ' days');

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>This is a reminder that your collection session is <strong>' . e($when) . '</strong>.</p>'
      . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" '
      . 'style="margin:16px 0;background-color:#EAF3F8;border:1px solid #BBD6E6;border-radius:5px">'
      . '<tr><td style="padding:20px">'
      . '<div style="font:700 20px/1.3 Helvetica,Arial,sans-serif;color:#0C2B3E">'
      . e(fmt_date_long($appt['session_date'])) . '</div>'
      . '<div style="margin-top:6px;font:400 15px/1.5 Helvetica,Arial,sans-serif;color:#45596B">'
      . e(fmt_time($appt['session_time'])) . ' East Africa Time<br>'
      . e($appt['facility']) . '<br>' . e($appt['city']) . ', ' . e($appt['country'])
      . '</div></td></tr></table>'
      . '<p><strong>Please prepare as follows:</strong><br>'
      . e(setting('session_instructions', '')) . '</p>'
      . ($appt['instructions'] !== null && $appt['instructions'] !== ''
            ? '<p><strong>From your coordinator:</strong><br>' . nl2br(e($appt['instructions'])) . '</p>'
            : '')
      . '<p>Bring your photo identification and arrive 20 minutes early. If you cannot attend, '
      . 'tell your coordinator as soon as possible so the slot can be reassigned and your session '
      . 'rebooked.</p>';

    return send_mail($user['email'], 'Reminder: your Vexil collection session is ' . $when,
        mail_layout('Collection session ' . $when, $body,
            array('text' => 'View your sessions', 'url' => url('account/sessions.php'))),
        array('to_name' => $user['full_name'], 'template' => 'session_reminder'));
}

/** 12. A session was missed or cancelled, and its pending credit withdrawn. */
function mail_session_missed(array $user, array $appt, $status, $amountCents)
{
    $word = $status === 'cancelled' ? 'cancelled' : 'recorded as missed';

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>Your collection session on <strong>' . e(fmt_date_long($appt['session_date']))
      . '</strong> has been ' . e($word) . '.</p>'
      . ($amountCents > 0
            ? mail_detail_rows(array(
                'Session'            => fmt_date($appt['session_date'], 'j F Y'),
                'Status'             => ucfirst($status),
                'Compensation held'  => money($amountCents) . ' (now released)',
              ))
            . '<p>The ' . e(money($amountCents)) . ' that was reserved against this session has '
            . 'been returned to the pool, because compensation is only payable for a collection '
            . 'that took place and passed laboratory assessment. Nothing has been taken from you, '
            . 'and any balance you have already earned is untouched.</p>'
            : '')
      . '<p>This does not affect your standing in the programme. Contact your coordinator and '
      . 'they will book you a new date.</p>';

    return send_mail($user['email'], 'Your Vexil session on '
            . fmt_date($appt['session_date'], 'j M Y') . ' was ' . $word,
        mail_layout('Session ' . $word, $body,
            array('text' => 'Book another date', 'url' => url('contact.php'))),
        array('to_name' => $user['full_name'], 'template' => 'session_missed'));
}

/** 13. Withdrawal request received - acts as the donor's acknowledgement. */
function mail_payout_requested(array $user, array $payout, array $bal)
{
    $methods = payout_methods() + array('mpesa' => 'M-Pesa', 'wire' => 'International wire');

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>We have received your request to withdraw from your Vexil balance. Nothing has been '
      . 'sent yet &mdash; this email confirms the request so you have a record of it.</p>'
      . mail_detail_rows(array(
            'Reference'          => $payout['reference'],
            'Amount requested'   => money($payout['amount_cents']),
            'Method'             => isset($methods[$payout['method']]) ? $methods[$payout['method']] : $payout['method'],
            'To be sent to'      => $payout['destination'],
            'Requested'          => fmt_date($payout['created_at'], 'j F Y, g:i A'),
            'Remaining available'=> money($bal['available']),
        ))
      . '<p>Withdrawals are processed within three business days. You will get a second email, '
      . 'with a receipt, the moment the money leaves us.</p>'
      . '<p><strong>Not you?</strong> If you did not make this request, contact us immediately at '
      . '<a href="mailto:' . e(setting('contact_email', cred('MAIL_REPLY_TO', ''))) . '" style="color:#0B5D8A">'
      . e(setting('contact_email', cred('MAIL_REPLY_TO', ''))) . '</a> and we will hold it.</p>';

    $walletUrl = url((isset($user['role']) && $user['role'] === 'marketer' ? 'marketer/' : 'account/') . 'wallet.php');
    return send_mail($user['email'], 'Withdrawal request received (' . $payout['reference'] . ')',
        mail_layout('Withdrawal requested', $body,
            array('text' => 'View your wallet', 'url' => $walletUrl)),
        array('to_name' => $user['full_name'], 'template' => 'payout_requested'));
}

/** 14. Withdrawal declined - the money stays in the donor's balance. */
function mail_payout_rejected(array $user, array $payout, $reason = '')
{
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>Your withdrawal request <strong>' . e($payout['reference']) . '</strong> for '
      . e(money($payout['amount_cents'])) . ' has not been processed.</p>'
      . ($reason !== '' && $reason !== null
            ? '<p><strong>Reason given:</strong><br>' . nl2br(e($reason)) . '</p>'
            : '')
      . '<p><strong>Your money has not gone anywhere.</strong> The amount remains in your '
      . 'available balance and you can request it again at any time, or ask us to send it a '
      . 'different way.</p>'
      . '<p>The usual causes are a destination that does not match the name on your account, or '
      . 'an M-Pesa number we could not verify. Check the details and try again, or contact your '
      . 'coordinator and we will sort it out with you.</p>';

    $walletUrl = url((isset($user['role']) && $user['role'] === 'marketer' ? 'marketer/' : 'account/') . 'wallet.php');
    return send_mail($user['email'], 'About your withdrawal request ' . $payout['reference'],
        mail_layout('Withdrawal not processed', $body,
            array('text' => 'Open your wallet', 'url' => $walletUrl)),
        array('to_name' => $user['full_name'], 'template' => 'payout_rejected'));
}

/** 15. A referral has paid its registration fee and now earns the referrer. */
function mail_referral_qualified(array $user, array $referred, $percent)
{
    $first = explode(' ', $referred['full_name'])[0];

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p><strong>' . e($first) . '</strong> joined Vexil using your referral link, has '
      . 'completed their application and has paid their registration fee. Your referral is '
      . 'now active.</p>'
      . mail_detail_rows(array(
            'Who'        => $first,
            'Joined'     => fmt_date($referred['created_at'], 'j F Y'),
            'You earn'   => $percent . '% of every payment they receive',
        ))
      . '<p>From their first approved collection onwards, ' . (int) $percent . '% of whatever '
      . 'they are paid is added to your balance. It is paid by Vexil on top of their '
      . 'compensation &mdash; <strong>nothing is taken from them</strong>, and what they earn '
      . 'is exactly what they would have earned without you.</p>'
      . '<p>There is no cap and no end date. Keep sharing your link.</p>';

    return send_mail($user['email'], 'Your referral is now earning',
        mail_layout('Referral confirmed', $body,
            array('text' => 'See your referrals', 'url' => url('account/referrals.php'))),
        array('to_name' => $user['full_name'], 'template' => 'referral_qualified'));
}

/** 16. A referral bonus has been credited. */
function mail_referral_bonus(array $user, array $earner, $amountCents, $percent, array $bal)
{
    $first = explode(' ', $earner['full_name'])[0];

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>' . e($first) . ' completed a collection, so your referral bonus has been added '
      . 'to your balance.</p>'
      . mail_detail_rows(array(
            'Bonus'              => money($amountCents),
            'Your share'         => $percent . '% of their compensation',
            'From'               => $first,
            'Available to withdraw' => money($bal['available']),
        ))
      . '<p>This is yours to withdraw now, on the same terms as your own compensation. '
      . e($first) . ' was paid in full &mdash; the bonus comes from Vexil, not from them.</p>';

    return send_mail($user['email'], 'Referral bonus: ' . money($amountCents) . ' added',
        mail_layout('Referral bonus earned', $body,
            array('text' => 'Open your wallet', 'url' => url('account/wallet.php'))),
        array('to_name' => $user['full_name'], 'template' => 'referral_bonus'));
}

/** 17. Free-form message composed by an administrator. */
function mail_custom(array $user, $subject, $messageText)
{
    $body = '<p>Hello ' . e($user['full_name']) . ',</p>' . '<p>' . nl2br(e($messageText)) . '</p>';
    return send_mail($user['email'], $subject,
        mail_layout($subject, $body, array('text' => 'Open your dashboard', 'url' => url('account/'))),
        array('to_name' => $user['full_name'], 'template' => 'custom'));
}

/** 18. Staff response to a public contact-form enquiry. */
function mail_enquiry_reply(array $enquiry, $subject, $replyText, $hasAccount = false)
{
    $origSnippet = '<div style="margin:22px 0 4px;padding:14px 16px;background-color:#F4F7F9;'
                 . 'border:1px solid #DCE4EA;border-left:3px solid #9CB0BE;border-radius:4px;'
                 . 'font:400 13px/1.55 Helvetica,Arial,sans-serif;color:#5A6B7B">'
                 . '<div style="font-weight:700;color:#16242E;margin-bottom:4px">Your enquiry ('
                 . e(fmt_date($enquiry['created_at'], 'j M Y'))
                 . (!empty($enquiry['subject']) ? ' &middot; ' . e($enquiry['subject']) : '')
                 . ')</div>'
                 . '<div style="white-space:pre-line">' . e(excerpt($enquiry['message'], 500)) . '</div>'
                 . '</div>';

    $body = '<p>Hello ' . e($enquiry['name']) . ',</p>'
          . '<p>' . nl2br(e(trim((string) $replyText))) . '</p>'
          . $origSnippet
          . '<p style="font-size:13px;color:#5A6B7B">If you have follow-up questions, simply reply '
          . 'to this email or visit our contact page.</p>';

    $cta = $hasAccount
        ? array('text' => 'Sign in to your account', 'url' => url('login.php'))
        : array('text' => 'Contact donor services', 'url' => url('contact.php'));

    $replyTo = trim((string) setting('contact_email', cred('MAIL_REPLY_TO', '')));

    return send_mail($enquiry['email'], $subject,
        mail_layout($subject, $body, $cta),
        array(
            'to_name'  => $enquiry['name'],
            'template' => 'enquiry_reply',
            'reply_to' => $replyTo !== '' ? $replyTo : cred('MAIL_REPLY_TO', ''),
        ));
}

/** 19. Welcome email sent when an administrator registers a marketer account. */
function mail_marketer_welcome(array $marketer, $username, $promoCode, $refLink, $pct)
{
    $body =
        '<p>Hello ' . e($marketer['full_name']) . ',</p>'
      . '<p>Your Vexil marketer account has been created. Share your referral link or promo code with prospective donors &mdash; you earn <strong>' . (int) $pct . '%</strong> of the registration fee every time someone you refer completes payment.</p>'
      . mail_detail_rows(array(
            'Username'      => $username,
            'Promo code'    => $promoCode,
            'Commission'    => (int) $pct . '% of each registration fee paid',
            'Referral link' => $refLink,
        ))
      . '<p>Sign in with your username (or email) and the initial password given to you by your administrator to track your registered donors, commissions and withdrawals.</p>';

    return send_mail($marketer['email'], 'Your Vexil marketer account and promo code ' . $promoCode,
        mail_layout('Welcome to Vexil Marketers', $body,
            array('text' => 'Sign in to marketer portal', 'url' => url('login.php?u=' . rawurlencode($username)))),
        array('to_name' => $marketer['full_name'], 'template' => 'marketer_welcome'));
}

/** 20. Immediate alert to marketer when a donor registers via their link or promo code. */
function mail_marketer_signup(array $marketer, array $donor, $pct)
{
    $body =
        '<p>Hello ' . e($marketer['full_name']) . ',</p>'
      . '<p>A new donor just registered on Vexil using your promo code <strong>' . e(referral_code($marketer)) . '</strong>.</p>'
      . mail_detail_rows(array(
            'Donor'        => $donor['full_name'],
            'Username'     => $donor['username'],
            'Registered'   => fmt_date($donor['created_at'], 'j F Y, g:i A'),
            'Fee status'   => 'Pending application & registration payment',
            'Your rate'    => (int) $pct . '% once fee is paid',
        ))
      . '<p>We will email and SMS you as soon as their registration payment settles and your commission is credited.</p>';

    return send_mail($marketer['email'], 'New donor registration under your code: ' . $donor['full_name'],
        mail_layout('New donor registered', $body,
            array('text' => 'View registered donors', 'url' => url('marketer/donors.php'))),
        array('to_name' => $marketer['full_name'], 'template' => 'marketer_signup'));
}

/** 21. Commission income alert to marketer when a referred donor pays their registration fee. */
function mail_marketer_commission(array $marketer, array $donor, array $payment, $commKes, $amountCents, $pct, array $bal)
{
    $cat    = !empty($payment['category_id']) ? category_find($payment['category_id']) : null;
    $kesStr = 'KES ' . number_format((float) $commKes, $commKes == floor($commKes) ? 0 : 2);

    $body =
        '<p>Hello ' . e($marketer['full_name']) . ',</p>'
      . '<p><strong>' . e($donor['full_name']) . '</strong> has paid their registration fee and your <strong>'
      . (int) $pct . '% commission</strong> is now in your available balance.</p>'
      . mail_detail_rows(array(
            'Income earned'      => $kesStr . ' (' . money($amountCents) . ')',
            'Fee paid by donor'  => 'KES ' . number_format((int) $payment['amount_kes']),
            'Commission rate'    => (int) $pct . '%',
            'Donor'              => $donor['full_name'],
            'Programme'          => $cat ? $cat['name'] : 'Registration',
            'Available balance'  => money($bal['available']) . ' (~KES ' . number_format(marketer_cents_to_kes($bal['available'])) . ')',
        ))
      . '<p>You can withdraw your earnings anytime from your Marketer Wallet once you reach the minimum withdrawal.</p>';

    return send_mail($marketer['email'], 'Commission earned: ' . $kesStr . ' from ' . $donor['full_name'],
        mail_layout('Commission earned', $body,
            array('text' => 'Open your wallet', 'url' => url('marketer/wallet.php'))),
        array('to_name' => $marketer['full_name'], 'template' => 'marketer_commission'));
}

/** 22. Congratulations email sent when an admin approves a donor for a category upgrade. */
function mail_upgrade_approved(array $user, array $upgrade, array $fromCat, array $toCat, array $payment)
{
    $payUrl = url('account/payment.php?ref=' . urlencode($payment['reference']));
    $rows   = array(
        'Current category'  => $fromCat['name'] . ' (' . money_short($fromCat['price_cents']) . ' / collection)',
        'Approved upgrade'  => $toCat['name'] . ' (' . money_short($toCat['price_cents']) . ' / collection)',
        'New category fee'  => 'KES ' . number_format((int) $upgrade['target_fee_kes']),
        'Already paid'      => 'KES ' . number_format((int) $upgrade['paid_so_far_kes']),
        'Top-up amount due' => 'KES ' . number_format((int) $upgrade['difference_kes']),
        'Reference'         => $payment['reference'],
    );
    if (function_exists('manual_pay_enabled') && manual_pay_enabled()) {
        $rows['Paybill no.']    = manual_paybill_number() . ' (' . manual_paybill_name() . ')';
        $rows['Account number'] = $payment['reference'];
    }

    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p><strong>Congratulations!</strong> You have been approved to upgrade your donor category '
      . 'from <strong>' . e($fromCat['name']) . '</strong> to <strong>' . e($toCat['name']) . '</strong> '
      . 'at <strong>' . e(money($toCat['price_cents'])) . '</strong> per approved collection. '
      . 'No separate application is needed.</p>'
      . '<p>To complete your upgrade, please top up the fee difference of '
      . '<strong>KES ' . number_format((int) $upgrade['difference_kes']) . '</strong>.</p>'
      . mail_detail_rows($rows)
      . (!empty($upgrade['note'])
            ? '<p><strong>Note from our team:</strong><br>' . nl2br(e($upgrade['note'])) . '</p>'
            : '')
      . '<p>Use the button below to pay by M-Pesa Express or Paybill. Your upgraded category takes '
      . 'effect immediately once the top-up confirms.</p>'
      . '<p style="font-size:13px;color:#5A6B7B">Direct link: <a href="' . e($payUrl) . '" style="color:#0B5D8A">'
      . e($payUrl) . '</a></p>';

    return send_mail($user['email'], 'Congratulations! Approved to upgrade to ' . $toCat['name'],
        mail_layout('Category upgrade approved', $body,
            array('text' => 'Pay KES ' . number_format((int) $upgrade['difference_kes']) . ' top-up', 'url' => $payUrl)),
        array('to_name' => $user['full_name'], 'template' => 'upgrade_approved'));
}

/** 23. Confirmation email once the donor has paid their category upgrade top-up. */
function mail_upgrade_completed(array $user, array $upgrade, array $fromCat, array $toCat, array $payment)
{
    $body =
        '<p>Hello ' . e($user['full_name']) . ',</p>'
      . '<p>Your top-up payment has been confirmed and your donor category upgrade is now active.</p>'
      . mail_detail_rows(array(
            'Upgraded from'    => $fromCat['name'],
            'New category'     => $toCat['name'],
            'New compensation' => money($toCat['price_cents']) . ' per approved collection',
            'Top-up paid'      => 'KES ' . number_format((int) $payment['amount_kes']),
            'M-Pesa receipt'   => $payment['mpesa_receipt'] ? $payment['mpesa_receipt'] : 'Confirmed',
            'Reference'        => $payment['reference'],
        ))
      . '<p>All future approved collections are credited at your new ' . e($toCat['name']) . ' rate.</p>';

    return send_mail($user['email'], 'Category upgraded to ' . $toCat['name'],
        mail_layout('Upgrade complete', $body,
            array('text' => 'Open your dashboard', 'url' => url('account/'))),
        array('to_name' => $user['full_name'], 'template' => 'upgrade_completed'));
}

/** Shared two-column detail table used by several templates. */
function mail_detail_rows(array $rows)
{
    $html = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" '
          . 'style="margin:20px 0;border:1px solid #DCE4EA;border-radius:5px;border-collapse:separate">';
    $i = 0;
    foreach ($rows as $label => $value) {
        $bg = ($i % 2 === 0) ? '#F9FBFC' : '#FFFFFF';
        $html .= '<tr>'
              . '<td bgcolor="' . $bg . '" style="padding:11px 16px;font:400 13px/1.4 Helvetica,Arial,sans-serif;'
              . 'color:#6E8290;border-bottom:1px solid #EDF1F4;width:46%">' . e($label) . '</td>'
              . '<td bgcolor="' . $bg . '" style="padding:11px 16px;font:600 13px/1.4 Helvetica,Arial,sans-serif;'
              . 'color:#16242E;border-bottom:1px solid #EDF1F4">' . e($value) . '</td>'
              . '</tr>';
        $i++;
    }
    return $html . '</table>';
}
