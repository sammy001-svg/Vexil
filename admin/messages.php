<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Enquiries';
$pageSubtitle = 'Respond to messages from the contact form via email and SMS';

$hasReplyCols = column_exists('contact_messages', 'replied_at');
$hasReplyTbl  = table_exists('contact_replies');
$replyErrors  = array();
$replyDrafts  = array();
$openReplyId  = (int) query('reply', 0);

if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');
    $id     = (int) input('id');
    $filter = query('filter', '');
    $qs     = $filter !== '' ? '?filter=' . urlencode($filter) : '';

    if ($action === 'read') {
        update_row('contact_messages', array('is_read' => 1), 'id = ?', array($id));
        flash('success', 'Marked as read.');
        redirect('admin/messages.php' . $qs);

    } elseif ($action === 'unread') {
        update_row('contact_messages', array('is_read' => 0), 'id = ?', array($id));
        redirect('admin/messages.php' . $qs);

    } elseif ($action === 'read_all') {
        q('UPDATE contact_messages SET is_read = 1 WHERE is_read = 0');
        flash('success', 'All enquiries marked as read.');
        redirect('admin/messages.php' . $qs);

    } elseif ($action === 'delete') {
        require_super_admin();
        if ($hasReplyTbl) {
            q('DELETE FROM contact_replies WHERE message_id = ?', array($id));
        }
        q('DELETE FROM contact_messages WHERE id = ?', array($id));
        audit('message.delete', 'contact_message', $id);
        flash('success', 'Enquiry deleted.');
        redirect('admin/messages.php' . $qs);

    } elseif ($action === 'respond') {
        $msg = one('SELECT * FROM contact_messages WHERE id = ?', array($id));
        if (!$msg) {
            flash('error', 'Enquiry not found.');
            redirect('admin/messages.php' . $qs);
        }

        $subject   = trim((string) input('subject'));
        $body      = trim((string) input('message'));
        $smsCustom = trim((string) input('sms_message'));
        $byEmail   = input('by_email') !== '';
        $bySms     = input('by_sms') !== '';
        $smsToRaw  = trim((string) input('sms_to'));

        $openReplyId      = $id;
        $replyDrafts[$id] = array(
            'subject'     => $subject,
            'message'     => $body,
            'sms_message' => $smsCustom,
            'by_email'    => $byEmail,
            'by_sms'      => $bySms,
            'sms_to'      => $smsToRaw,
        );

        $err = '';
        $smsNumber = null;
        if (!$byEmail && !$bySms) {
            $err = 'Select at least one channel (Email or SMS).';
        } elseif ($body === '') {
            $err = 'Write a response message before sending.';
        } elseif ($byEmail && !valid_email($msg['email'])) {
            $err = 'This enquiry does not have a valid email address.';
        } elseif ($byEmail && $subject === '') {
            $err = 'Enter an email subject line.';
        } elseif ($bySms) {
            $smsNumber = msisdn($smsToRaw);
            if ($smsNumber === null) {
                $err = 'Enter a valid mobile number for SMS (e.g. 0712 345 678), or untick Send SMS.';
            }
        }

        if ($err !== '') {
            $replyErrors[$id] = $err;
        } else {
            $linkedUser = valid_email($msg['email'])
                ? one('SELECT * FROM users WHERE email = ? LIMIT 1', array($msg['email']))
                : null;

            $mailOk  = false;
            $smsOk   = false;
            $smsBody = '';

            if ($byEmail) {
                $mailOk = (bool) mail_enquiry_reply($msg, $subject, $body, (bool) $linkedUser);
            }

            if ($bySms) {
                $smsBody = sms_text_enquiry_reply($msg['name'], $smsCustom !== '' ? $smsCustom : $body);
                $smsOk   = (bool) send_sms($smsNumber, $smsBody, array(
                    'user_id'  => $linkedUser ? (int) $linkedUser['id'] : null,
                    'template' => 'enquiry_reply',
                ));
            }

            $via = array();
            if ($mailOk) { $via[] = 'email'; }
            if ($smsOk)  { $via[] = 'sms'; }

            if ($via) {
                $me = current_user();
                $updateFields = array('is_read' => 1);
                if ($hasReplyCols) {
                    $updateFields['replied_at'] = gmdate('Y-m-d H:i:s');
                    $updateFields['replied_by'] = (int) $me['id'];
                    $updateFields['reply_via']  = implode(',', $via);
                }
                update_row('contact_messages', $updateFields, 'id = ?', array($id));

                if ($hasReplyTbl) {
                    insert('contact_replies', array(
                        'message_id'      => $id,
                        'replied_by'      => (int) $me['id'],
                        'replied_by_name' => $me['full_name'],
                        'subject'         => substr($subject, 0, 190),
                        'body'            => $body,
                        'sms_text'        => $smsOk ? $smsBody : null,
                        'email_to'        => $mailOk ? substr($msg['email'], 0, 190) : null,
                        'sms_to'          => $smsOk ? $smsNumber : null,
                        'sent_email'      => $mailOk ? 1 : 0,
                        'sent_sms'        => $smsOk ? 1 : 0,
                    ));
                }

                if ($linkedUser) {
                    notify($linkedUser['id'], $subject, excerpt($body, 140), null, 'info');
                }

                audit('message.reply', 'contact_message', $id, array(
                    'email' => $mailOk,
                    'sms'   => $smsOk,
                    'to'    => $msg['email'],
                ));

                $sentParts = array();
                if ($mailOk) { $sentParts[] = 'email (' . $msg['email'] . ')'; }
                if ($smsOk)  { $sentParts[] = 'SMS (' . msisdn_display($smsNumber) . ')'; }

                $failedParts = array();
                if ($byEmail && !$mailOk) { $failedParts[] = 'email'; }
                if ($bySms && !$smsOk)    { $failedParts[] = 'SMS'; }

                if ($failedParts) {
                    flash('warning', 'Response delivered via ' . e(implode(' and ', $sentParts))
                        . ', but ' . e(implode(' and ', $failedParts))
                        . ' failed. Check the Email/SMS logs for details.');
                } else {
                    flash('success', 'Response sent to ' . e($msg['name']) . ' via '
                        . e(implode(' & ', $sentParts)) . '.');
                }
                redirect('admin/messages.php' . $qs);
            } else {
                $replyErrors[$id] = 'Could not send via the selected channel(s). '
                    . 'Check the Email Log and SMS Log for gateway or transport details.';
            }
        }
    }
}

require_once __DIR__ . '/_header.php';

$filter = query('filter', 'unread');
$allowedFilters = $hasReplyCols ? array('unread', 'unreplied', 'replied', 'all') : array('unread', 'all');
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'unread';
}
$page = max(1, (int) query('page', 1));

$where = '1=1';
if ($filter === 'unread') {
    $where = 'is_read = 0';
} elseif ($filter === 'unreplied' && $hasReplyCols) {
    $where = 'replied_at IS NULL';
} elseif ($filter === 'replied' && $hasReplyCols) {
    $where = 'replied_at IS NOT NULL';
}

$total = (int) scalar('SELECT COUNT(*) FROM contact_messages WHERE ' . $where, array(), 0);
$p     = paginate($total, 20, $page);
$rows  = all('SELECT * FROM contact_messages WHERE ' . $where
           . ' ORDER BY id DESC LIMIT ' . $p['per'] . ' OFFSET ' . $p['offset']);

$unread    = (int) scalar('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0', array(), 0);
$allN      = (int) scalar('SELECT COUNT(*) FROM contact_messages', array(), 0);
$unreplied = $hasReplyCols ? (int) scalar('SELECT COUNT(*) FROM contact_messages WHERE replied_at IS NULL', array(), 0) : 0;
$replied   = $hasReplyCols ? ($allN - $unreplied) : 0;

$repliesByMsg = array();
if ($hasReplyTbl && $rows) {
    $ids = array();
    foreach ($rows as $r) { $ids[] = (int) $r['id']; }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    foreach (all('SELECT * FROM contact_replies WHERE message_id IN (' . $placeholders . ') ORDER BY id ASC', $ids) as $rep) {
        $repliesByMsg[(int) $rep['message_id']][] = $rep;
    }
}

$mailR = mail_readiness();
$smsR  = sms_readiness();
?>

<?php if (!$hasReplyCols || !$hasReplyTbl): ?>
  <div class="callout callout--warn" style="margin-bottom:1.1rem">
    <strong>Database update needed.</strong> Import <code>sql/migrations/008_enquiry_replies.sql</code>
    (or re-open <code>install.php</code>) to store reply history and answered timestamps.
    You can still send email and SMS responses right now.
  </div>
<?php endif; ?>

<?php if ($mailR['logging'] || $smsR['driver'] === 'log' || !empty($mailR['missing']) || !empty($smsR['missing'])): ?>
  <div class="callout callout--warn" style="margin-bottom:1.1rem">
    <strong>Delivery transport notice:</strong>
    <?php
      $notices = array();
      if ($mailR['logging']) {
          $notices[] = 'Email is in <code>log</code> mode (saved to Email Log only)';
      } elseif (!empty($mailR['missing'])) {
          $notices[] = 'Email setup incomplete (' . e(implode(', ', $mailR['missing'])) . ')';
      }
      if ($smsR['driver'] === 'log') {
          $notices[] = 'SMS is in <code>log</code> mode (saved to SMS Log only)';
      } elseif (!empty($smsR['missing'])) {
          $notices[] = 'SMS setup incomplete (' . e(implode(', ', $smsR['missing'])) . ')';
      }
      echo implode(' &middot; ', $notices);
    ?>.
    Configure live sending under <a href="<?= e(url('admin/integrations.php')) ?>">Integrations</a>.
  </div>
<?php endif; ?>

<div class="tabs">
  <a href="<?= e(url('admin/messages.php?filter=unread')) ?>"<?= $filter === 'unread' ? ' class="is-active"' : '' ?>>
    Unread (<?= $unread ?>)</a>
  <?php if ($hasReplyCols): ?>
    <a href="<?= e(url('admin/messages.php?filter=unreplied')) ?>"<?= $filter === 'unreplied' ? ' class="is-active"' : '' ?>>
      Needs reply (<?= $unreplied ?>)</a>
    <a href="<?= e(url('admin/messages.php?filter=replied')) ?>"<?= $filter === 'replied' ? ' class="is-active"' : '' ?>>
      Replied (<?= $replied ?>)</a>
  <?php endif; ?>
  <a href="<?= e(url('admin/messages.php?filter=all')) ?>"<?= $filter === 'all' ? ' class="is-active"' : '' ?>>
    All (<?= $allN ?>)</a>
</div>

<?php if ($unread > 0): ?>
  <div class="toolbar">
    <span class="muted"><?= $unread ?> unread enquir<?= $unread === 1 ? 'y' : 'ies' ?></span>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="read_all">
      <button class="btn btn--ghost btn--sm" type="submit">Mark all as read</button>
    </form>
  </div>
<?php endif; ?>

<?php if ($rows): ?>
  <?php foreach ($rows as $m):
    $mid        = (int) $m['id'];
    $normPhone  = msisdn((string) $m['phone']);
    $draft      = isset($replyDrafts[$mid]) ? $replyDrafts[$mid] : null;
    $err        = isset($replyErrors[$mid]) ? $replyErrors[$mid] : null;
    $isOpen     = ($openReplyId === $mid || $err !== null);
    $replies    = isset($repliesByMsg[$mid]) ? $repliesByMsg[$mid] : array();
    $wasReplied = $hasReplyCols && !empty($m['replied_at']);

    $defSubj    = $draft ? $draft['subject'] : ('Re: ' . ($m['subject'] ? $m['subject'] : 'Your Vexil enquiry'));
    $defMsg     = $draft ? $draft['message'] : '';
    $defSmsMsg  = $draft ? $draft['sms_message'] : '';
    $defEmailOn = $draft ? $draft['by_email'] : valid_email($m['email']);
    $defSmsOn   = $draft ? $draft['by_sms'] : ($normPhone !== null);
    $defSmsTo   = $draft ? $draft['sms_to'] : ($normPhone !== null ? msisdn_display($normPhone) : (string) $m['phone']);
  ?>
    <div class="panel" style="margin-bottom:1.1rem<?= (int) $m['is_read'] ? '' : ';border-left:3px solid var(--primary)' ?>">
      <div class="panel__head">
        <div>
          <h2 style="font-size:1rem;margin-bottom:.15rem"><?= e($m['subject'] ?: 'No subject') ?></h2>
          <div class="muted" style="font-size:.84rem">
            <strong><?= e($m['name']) ?></strong> &middot;
            <a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a>
            <?php if ($m['phone']): ?>
              &middot; <?= e($normPhone ? msisdn_display($normPhone) : $m['phone']) ?>
            <?php endif; ?>
            &middot; <?= e(fmt_date($m['created_at'], 'j M Y, g:i A')) ?>
          </div>
        </div>
        <div class="btn-row">
          <?php if ($wasReplied): ?>
            <?= badge('approved', 'Replied') ?>
          <?php endif; ?>
          <?= (int) $m['is_read'] ? badge('completed', 'Read') : badge('pending', 'Unread') ?>
          <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= (int) $m['is_read'] ? 'unread' : 'read' ?>">
            <input type="hidden" name="id" value="<?= $mid ?>">
            <button class="btn btn--sm btn--ghost" type="submit">
              <?= (int) $m['is_read'] ? 'Mark unread' : 'Mark read' ?>
            </button>
          </form>
          <?php if (is_super_admin()): ?>
            <form method="post" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $mid ?>">
              <button class="btn btn--sm btn--ghost" type="submit" data-confirm="Delete this enquiry permanently?">
                Delete
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <div class="panel__body">
        <p style="white-space:pre-wrap;margin:0"><?= e($m['message']) ?></p>

        <?php if ($replies): ?>
          <div style="margin-top:1rem;padding-top:.9rem;border-top:1px solid var(--line)">
            <div style="font-size:.78rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);margin-bottom:.5rem">
              Responses sent (<?= count($replies) ?>)
            </div>
            <?php foreach ($replies as $rep):
              $ch = array();
              if ((int) $rep['sent_email']) { $ch[] = 'Email'; }
              if ((int) $rep['sent_sms'])   { $ch[] = 'SMS'; }
            ?>
              <div style="background-color:var(--bg-tint);border:1px solid var(--line);border-radius:var(--radius);padding:.75rem .9rem;margin-bottom:.55rem;font-size:.87rem">
                <div style="display:flex;justify-content:space-between;gap:.6rem;flex-wrap:wrap;margin-bottom:.35rem">
                  <strong><?= e($rep['replied_by_name'] ?: 'Admin') ?></strong>
                  <span class="muted" style="font-size:.8rem">
                    <?= e(implode(' & ', $ch)) ?> &middot; <?= e(fmt_date($rep['created_at'], 'j M Y, g:i A')) ?> UTC
                  </span>
                </div>
                <?php if ($rep['subject'] !== ''): ?>
                  <div style="font-size:.82rem;color:var(--muted);margin-bottom:.25rem">Subject: <?= e($rep['subject']) ?></div>
                <?php endif; ?>
                <div style="white-space:pre-wrap"><?= e($rep['body']) ?></div>
                <?php if (!empty($rep['sms_text'])): ?>
                  <div class="mono-sm" style="margin-top:.35rem;padding-top:.35rem;border-top:1px dashed var(--line)">
                    SMS (<?= e(msisdn_display($rep['sms_to'])) ?>): <?= e($rep['sms_text']) ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <details style="margin-top:1rem"<?= $isOpen ? ' open' : '' ?>>
          <summary class="btn btn--sm btn--outline" style="display:inline-flex;align-items:center;gap:.35rem;cursor:pointer;list-style:none">
            <?= $wasReplied ? 'Send another response (Email & SMS)' : 'Respond via Email & SMS' ?>
          </summary>

          <form method="post" data-guard style="margin-top:.9rem;padding:1rem 1.1rem;background-color:var(--bg-tint);border:1px solid var(--line);border-radius:var(--radius)">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="respond">
            <input type="hidden" name="id" value="<?= $mid ?>">

            <?php if ($err !== null): ?>
              <div class="alert alert--error" style="margin-bottom:.9rem"><?= e($err) ?></div>
            <?php endif; ?>

            <div style="display:flex;gap:1.4rem;flex-wrap:wrap;align-items:center;margin-bottom:.9rem">
              <strong style="font-size:.88rem">Deliver via:</strong>
              <label class="check" style="margin:0">
                <input type="checkbox" name="by_email" value="1"<?= $defEmailOn ? ' checked' : '' ?>>
                <span>Email (<code><?= e($m['email']) ?></code>)</span>
              </label>
              <label class="check" style="margin:0">
                <input type="checkbox" name="by_sms" value="1"<?= $defSmsOn ? ' checked' : '' ?>>
                <span>SMS<?= $normPhone ? '' : ' (enter phone number below)' ?></span>
              </label>
            </div>

            <div class="form-grid" style="gap:.85rem">
              <div class="field">
                <label class="label" for="subject-<?= $mid ?>">Email subject</label>
                <input class="input" type="text" id="subject-<?= $mid ?>" name="subject" value="<?= e($defSubj) ?>">
              </div>
              <div class="field">
                <label class="label" for="sms-to-<?= $mid ?>">SMS phone number</label>
                <input class="input" type="tel" id="sms-to-<?= $mid ?>" name="sms_to"
                       value="<?= e($defSmsTo) ?>" placeholder="0712 345 678">
                <span class="hint">Used when <em>SMS</em> is ticked above.</span>
              </div>
              <div class="field field--full">
                <label class="label" for="msg-<?= $mid ?>">Response message <span class="req">*</span></label>
                <textarea class="textarea" id="msg-<?= $mid ?>" name="message" rows="4" required
                          placeholder="Write your reply to <?= e($m['name']) ?>. Sent in the email body and, unless customised below, prefixed for SMS."><?= e($defMsg) ?></textarea>
              </div>
              <div class="field field--full">
                <details<?= $defSmsMsg !== '' ? ' open' : '' ?>>
                  <summary style="cursor:pointer;font-size:.82rem;color:var(--primary);font-weight:600">
                    Optional: use a shorter or different SMS summary
                  </summary>
                  <div style="margin-top:.55rem">
                    <textarea class="textarea" name="sms_message" rows="2" maxlength="450"
                              placeholder="Leave blank to send the response message above prefixed with &ldquo;<?= e(sms_brand()) ?>: Hi <?= e(sms_firstname($m['name'])) ?>, ...&rdquo;"><?= e($defSmsMsg) ?></textarea>
                    <span class="hint">160 characters = 1 SMS billing part. Email always sends the full response message above.</span>
                  </div>
                </details>
              </div>
            </div>

            <div class="btn-row mt-1">
              <button class="btn btn--sm" type="submit" data-busy="Sending response...">Send response</button>
              <a class="btn btn--sm btn--ghost"
                 href="mailto:<?= e($m['email']) ?>?subject=<?= e(rawurlencode('Re: ' . $m['subject'])) ?>">
                Open in external mail app
              </a>
            </div>
          </form>
        </details>
      </div>
      <div class="panel__foot muted">
        From <code class="mono-sm"><?= e($m['ip'] ?: 'unknown IP') ?></code>
        <?php if ($wasReplied): ?>
          &middot; Last replied <?= e(fmt_date($m['replied_at'], 'j M Y, g:i A')) ?> UTC
          <?php if (!empty($m['reply_via'])): ?>
            via <?= e(strtoupper(str_replace(',', ' & ', $m['reply_via']))) ?>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  <?php render_pagination($p, 'messages.php'); ?>
<?php else: ?>
  <div class="panel">
    <div class="empty">
      <h3>No enquiries<?= $filter !== 'all' ? ' in this view' : '' ?></h3>
      <p>Messages sent through the public contact form appear here.</p>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/_footer.php'; ?>
