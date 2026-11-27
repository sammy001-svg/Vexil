<?php
/**
 * VEXIL - calendar download for a collection session.
 * Serves a single-event .ics file the donor can add to any calendar app.
 *
 * Named calendar.php rather than something.ics.php on purpose: Apache with
 * MultiViews enabled can misread a double extension on shared hosting.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me = current_user();
$id = (int) query('id', 0);

$appt = $id
    ? one('SELECT * FROM appointments WHERE id = ? AND user_id = ? LIMIT 1',
          array($id, (int) $me['id']))
    : appointment_next($me['id']);

if (!$appt) {
    flash('error', 'That session could not be found on your account.');
    redirect('account/sessions.php');
}

/** Escape a value for an iCalendar property. */
function ics_escape($text)
{
    $text = str_replace(array("\\", "\n", "\r"), array("\\\\", "\\n", ''), (string) $text);
    return str_replace(array(',', ';'), array('\,', '\;'), $text);
}

/** Fold a long line, as RFC 5545 requires. */
function ics_fold($line)
{
    if (strlen($line) <= 73) {
        return $line;
    }
    $out  = substr($line, 0, 73);
    $rest = substr($line, 73);
    while (strlen($rest) > 0) {
        $out .= "\r\n " . substr($rest, 0, 72);
        $rest = substr($rest, 72);
    }
    return $out;
}

// The stored date and time are local to the collection suite.
$tz   = new DateTimeZone(defined('COLLECTION_TIMEZONE') ? COLLECTION_TIMEZONE : 'Africa/Nairobi');
$time = $appt['session_time'] ? substr($appt['session_time'], 0, 8) : '09:00:00';

try {
    $start = new DateTime($appt['session_date'] . ' ' . $time, $tz);
} catch (Exception $e) {
    $start = new DateTime('now', $tz);
}
$end = clone $start;
$end->modify('+1 hour');

$utc = new DateTimeZone('UTC');
$start->setTimezone($utc);
$end->setTimezone($utc);

$host = isset($_SERVER['HTTP_HOST'])
      ? preg_replace('/[^A-Za-z0-9.\-]/', '', $_SERVER['HTTP_HOST'])
      : 'vexil';
$site     = setting('site_name', APP_NAME);
$location = trim($appt['facility'] . ', ' . $appt['city'] . ', ' . $appt['country'], ', ');

$description = 'Your ' . $site . ' collection session. Reference ' . donor_ref($me) . '. '
    . setting('session_instructions', 'Please follow the preparation instructions you were sent.')
    . ' Bring photo identification and arrive 20 minutes early.';

$statusMap = array(
    'scheduled' => 'CONFIRMED',
    'completed' => 'CONFIRMED',
    'cancelled' => 'CANCELLED',
    'missed'    => 'CANCELLED',
);
$icsStatus = isset($statusMap[$appt['status']]) ? $statusMap[$appt['status']] : 'TENTATIVE';

$lines = array(
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//' . ics_escape($site) . '//Donor Portal//EN',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    'BEGIN:VEVENT',
    'UID:vexil-session-' . (int) $appt['id'] . '@' . $host,
    'DTSTAMP:' . gmdate('Ymd\THis\Z'),
    'DTSTART:' . $start->format('Ymd\THis\Z'),
    'DTEND:' . $end->format('Ymd\THis\Z'),
    'SUMMARY:' . ics_escape($site . ' collection session'),
    'LOCATION:' . ics_escape($location),
    'DESCRIPTION:' . ics_escape($description),
    'STATUS:' . $icsStatus,
    'SEQUENCE:0',
    'TRANSP:OPAQUE',
    'BEGIN:VALARM',
    'TRIGGER:-P1D',
    'ACTION:DISPLAY',
    'DESCRIPTION:' . ics_escape($site . ' collection session tomorrow'),
    'END:VALARM',
    'BEGIN:VALARM',
    'TRIGGER:-PT2H',
    'ACTION:DISPLAY',
    'DESCRIPTION:' . ics_escape($site . ' collection session in 2 hours'),
    'END:VALARM',
    'END:VEVENT',
    'END:VCALENDAR',
);

$folded = array();
foreach ($lines as $line) {
    $folded[] = ics_fold($line);
}
$body = implode("\r\n", $folded) . "\r\n";

$filename = 'vexil-session-' . date('Y-m-d', strtotime($appt['session_date'])) . '.ics';

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($body));
header('Cache-Control: private, max-age=0, must-revalidate');
echo $body;
