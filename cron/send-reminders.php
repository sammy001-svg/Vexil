<?php
/**
 * VEXIL - scheduled donor reminders
 * ---------------------------------------------------------------------------
 * Two jobs, both driven by the clock rather than by someone clicking
 * something, which is why neither can live in a page:
 *
 *   1. SESSION REMINDERS   one per booked collection, a configurable number
 *                          of days before the date.
 *   2. OUTSTANDING FEES    one nudge to a donor who started an application,
 *                          never finished the M-Pesa prompt, and so has an
 *                          application sitting outside the clinical queue.
 *
 * It is safe to run as often as you like. Each appointment carries
 * appointments.reminder_sent_at and each payment carries
 * payments.fee_reminder_sent_at, stamped the moment the donor is contacted,
 * so a second run in the same hour sends nothing.
 *
 * HOW TO SCHEDULE IT
 *
 *   cPanel -> Cron Jobs, once a day at 08:00 Nairobi time:
 *
 *     /usr/local/bin/php /home/USER/public_html/cron/send-reminders.php
 *
 *   If your host has no shell cron, use its URL scheduler or an external
 *   service against:
 *
 *     https://your-site/cron/send-reminders.php?key=YOUR_CRON_KEY
 *
 *   The key is shown in the admin panel under Settings. Requests without it
 *   are refused, so the URL cannot be used to spam your donors.
 *
 * OPTIONS (command line only)
 *
 *   --dry-run     Report what would be sent without sending or stamping.
 *   --days=N      Override the configured reminder window for this run.
 *   --limit=N     Stop after N donors per job. Default 200, to stay inside
 *                 the hourly send quota of a shared host.
 *   --only=X      Run one job only: "sessions" or "fees".
 *   --quiet       Print only the closing summary line.
 *
 * EXIT CODES
 *   0  ran, whether or not anything needed sending
 *   1  could not run (configuration or database problem)
 */

$cli = (PHP_SAPI === 'cli');

// Keep bootstrap's first-run guard happy when there is no web request.
if ($cli && empty($_SERVER['SCRIPT_NAME'])) {
    $_SERVER['SCRIPT_NAME'] = '/cron/send-reminders.php';
}

require_once dirname(__DIR__) . '/includes/bootstrap.php';

// ---------------------------------------------------------------------------
// Who is allowed to run this
// ---------------------------------------------------------------------------

if (!$cli) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');

    $given = isset($_GET['key']) ? (string) $_GET['key'] : '';
    if ($given === '' || !hash_equals(cron_key(), $given)) {
        http_response_code(403);
        // Deliberately terse: a wrong key learns nothing about the schedule.
        exit("Forbidden.\n");
    }
}

// ---------------------------------------------------------------------------
// Arguments
// ---------------------------------------------------------------------------

$args = array('dry-run' => false, 'quiet' => false, 'days' => null,
              'limit' => 200, 'only' => 'all');

if ($cli) {
    foreach (array_slice($argv, 1) as $a) {
        if ($a === '--dry-run')       { $args['dry-run'] = true; }
        elseif ($a === '--quiet')     { $args['quiet']   = true; }
        elseif (strpos($a, '--days=')  === 0) { $args['days']  = (int) substr($a, 7); }
        elseif (strpos($a, '--limit=') === 0) { $args['limit'] = (int) substr($a, 8); }
        elseif (strpos($a, '--only=')  === 0) { $args['only']  = substr($a, 7); }
        else {
            fwrite(STDERR, "Unknown option: " . $a . "\n"
                . "Use --dry-run, --quiet, --days=N, --limit=N or --only=sessions|fees.\n");
            exit(1);
        }
    }
}

if (!in_array($args['only'], array('all', 'sessions', 'fees'), true)) {
    fwrite(STDERR, "--only must be \"sessions\" or \"fees\".\n");
    exit(1);
}

$limit = max(1, min(1000, (int) $args['limit']));

function cron_say($line = '')
{
    global $args;
    if (!$args['quiet']) {
        echo $line . "\n";
    }
}

function cron_fail($line)
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $line . "\n");
    } else {
        http_response_code(500);
        echo $line . "\n";
    }
    exit(1);
}

/**
 * Leave a trace that the schedule is alive, so the admin panel can warn when
 * a cron job has quietly stopped firing. Dry runs do not count.
 */
function cron_stamp_run($note)
{
    global $args;
    if ($args['dry-run']) {
        return;
    }
    setting_set('cron_reminders_last_run', gmdate('Y-m-d H:i:s'));
    setting_set('cron_reminders_last_note', $note);
}

// ---------------------------------------------------------------------------
// Preconditions
// ---------------------------------------------------------------------------

if (!column_exists('appointments', 'reminder_sent_at')) {
    cron_fail('Cannot run: appointments.reminder_sent_at is missing. Import '
        . 'sql/migrations/003_notifications.sql, or open install.php and press '
        . '"Create the tables" - it skips anything already in place.');
}

// In log-driver mode nothing actually leaves the server, so a "sent" SMS must
// not be allowed to stand in for a message the donor never received.
$smsReal = cred('SMS_DRIVER', 'log') !== 'log';

cron_say('Vexil scheduled reminders - ' . gmdate('Y-m-d H:i') . ' UTC');
if ($args['dry-run']) {
    cron_say('DRY RUN - nothing will be sent and nothing will be stamped.');
}

$totalSent = 0;
$totalFail = 0;
$summary   = array();

// ===========================================================================
// JOB 1 - session reminders
// ===========================================================================

if ($args['only'] === 'all' || $args['only'] === 'sessions') {
    cron_say();
    cron_say('[1] Session reminders');

    $days = $args['days'] !== null ? (int) $args['days'] : (int) setting('sms_reminder_days', 2);

    if ($days <= 0) {
        cron_say('    Switched off (sms_reminder_days = ' . $days . ').');
        $summary[] = 'sessions off';

    } else {
        $days = min(30, $days);

        // "Today" means today in Nairobi, where the suite is, not wherever the
        // web server happens to be hosted.
        $clinicNow   = new DateTime('now', new DateTimeZone(COLLECTION_TIMEZONE));
        $windowStart = $clinicNow->format('Y-m-d');
        $windowEnd   = $clinicNow->modify('+' . $days . ' day')->format('Y-m-d');

        cron_say('    Window ' . $windowStart . ' to ' . $windowEnd . ' (' . $days
            . ' day' . ($days === 1 ? '' : 's') . ' ahead, ' . COLLECTION_TIMEZONE . ')');

        $due = all(
            'SELECT a.*, u.email, u.full_name, u.phone, u.username
               FROM appointments a
               JOIN users u ON u.id = a.user_id
              WHERE a.status = "scheduled"
                AND a.reminder_sent_at IS NULL
                AND a.session_date BETWEEN ? AND ?
              ORDER BY a.session_date ASC, a.session_time ASC
              LIMIT ' . $limit,
            array($windowStart, $windowEnd)
        );

        if (!$due) {
            cron_say('    Nothing due.');
            $summary[] = '0 reminders';
        } else {
            cron_say('    ' . count($due) . ' due.');
            $smsOn = sms_wants('reminder');
            $sent  = $failed = 0;

            foreach ($due as $row) {
                $user = array(
                    'id'        => (int) $row['user_id'],
                    'email'     => $row['email'],
                    'full_name' => $row['full_name'],
                    'phone'     => $row['phone'],
                    'username'  => $row['username'],
                );

                // Whole days between today and the session, in clinic time.
                $sessionDay = new DateTime($row['session_date'] . ' 00:00:00', new DateTimeZone(COLLECTION_TIMEZONE));
                $todayDay   = new DateTime($windowStart . ' 00:00:00', new DateTimeZone(COLLECTION_TIMEZONE));
                $daysAway   = (int) $todayDay->diff($sessionDay)->days;
                $awayText   = $daysAway === 0 ? 'today' : ($daysAway === 1 ? 'tomorrow' : $daysAway . ' days');

                $label = '    ' . str_pad('#' . $row['id'], 7) . ' '
                       . str_pad($row['session_date'], 12) . str_pad($awayText, 10)
                       . $row['full_name'];

                if ($args['dry-run']) {
                    cron_say('  would' . $label);
                    $sent++;
                    continue;
                }

                $mailed = $texted = false;

                try {
                    $mailed = (bool) mail_session_reminder($user, $row, $daysAway);
                } catch (Exception $e) {
                    error_log('Vexil reminder email failed for appointment ' . $row['id'] . ': ' . $e->getMessage());
                }

                if ($smsOn) {
                    try {
                        $texted = (bool) sms_user($user,
                            sms_text_reminder(fmt_date($row['session_date'], 'j M'), fmt_time($row['session_time'])),
                            'session_reminder');
                    } catch (Exception $e) {
                        error_log('Vexil reminder SMS failed for appointment ' . $row['id'] . ': ' . $e->getMessage());
                    }
                }

                if ($mailed || ($texted && $smsReal)) {
                    // Stamp only on success, so a transient mail outage is
                    // retried next run rather than swallowing the reminder.
                    update_row('appointments',
                        array('reminder_sent_at' => gmdate('Y-m-d H:i:s')),
                        'id = ?', array((int) $row['id']));

                    notify($user['id'], 'Session reminder',
                        'Your collection session is ' . ($daysAway === 0 ? 'today'
                            : ($daysAway === 1 ? 'tomorrow' : 'in ' . $daysAway . ' days'))
                        . ' at ' . fmt_time($row['session_time']) . '.', 'sessions.php', 'calendar');

                    $ch = array();
                    if ($mailed) { $ch[] = 'email'; }
                    if ($texted) { $ch[] = $smsReal ? 'sms' : 'sms logged only'; }

                    cron_say('   sent' . $label . '  (' . implode(' + ', $ch) . ')');
                    $sent++;
                } else {
                    cron_say(' FAILED' . $label . '  (will retry next run)');
                    $failed++;
                }
            }

            $totalSent += $sent;
            $totalFail += $failed;
            $summary[]  = $sent . ' reminder' . ($sent === 1 ? '' : 's')
                        . ($failed ? ' (' . $failed . ' failed)' : '');
        }
    }
}

// ===========================================================================
// JOB 2 - outstanding registration fees
// ===========================================================================

if ($args['only'] === 'all' || $args['only'] === 'fees') {
    cron_say();
    cron_say('[2] Outstanding registration fees');

    if (!column_exists('payments', 'fee_reminder_sent_at')) {
        cron_say('    Skipped: payments.fee_reminder_sent_at is missing. Import '
            . 'sql/migrations/003_notifications.sql.');
        $summary[] = 'fees skipped';

    } else {
        $stuck = payments_awaiting_nudge(24, $limit);

        if (!$stuck) {
            cron_say('    Nothing due.');
            $summary[] = '0 fee nudges';
        } else {
            cron_say('    ' . count($stuck) . ' application' . (count($stuck) === 1 ? '' : 's')
                . ' held more than 24 hours.');
            $sent = $failed = 0;

            foreach ($stuck as $row) {
                $label = '    ' . str_pad('#' . $row['id'], 7) . ' '
                       . str_pad(kes($row['amount_kes']), 12)
                       . str_pad(excerpt((string) $row['category_name'], 22), 24)
                       . $row['full_name'];

                if ($args['dry-run']) {
                    cron_say('  would' . $label);
                    $sent++;
                    continue;
                }

                $ok = false;
                try {
                    // The SMS is on here, unlike at the moment of applying: a
                    // day has passed and the STK prompt text is long gone.
                    $ok = fee_due_announce((int) $row['id'], true);
                } catch (Exception $e) {
                    error_log('Vexil fee nudge failed for payment ' . $row['id'] . ': ' . $e->getMessage());
                }

                if ($ok) {
                    payment_mark_nudged((int) $row['id']);
                    cron_say('   sent' . $label);
                    $sent++;
                } else {
                    cron_say(' FAILED' . $label . '  (will retry next run)');
                    $failed++;
                }
            }

            $totalSent += $sent;
            $totalFail += $failed;
            $summary[]  = $sent . ' fee nudge' . ($sent === 1 ? '' : 's')
                        . ($failed ? ' (' . $failed . ' failed)' : '');
        }
    }
}

// ---------------------------------------------------------------------------

cron_stamp_run($summary ? implode(', ', $summary) : 'nothing due');

cron_say();
echo 'Done: ' . $totalSent . ($args['dry-run'] ? ' would be sent' : ' sent')
   . ($totalFail ? ', ' . $totalFail . ' failed' : '')
   . ($summary ? ' [' . implode(' | ', $summary) . ']' : '') . ".\n";

exit(0);
