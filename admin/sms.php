<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'SMS';
$pageSubtitle = 'Messages sent through Shanfix SMS';

if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');

    try {
        if ($action === 'test') {
            $to  = input('to');
            $msg = input('message');
            if (msisdn($to) === null) {
                throw new RuntimeException('Enter a valid phone number, for example 0712 345 678.');
            }
            if (trim($msg) === '') {
                throw new RuntimeException('Write a message to send.');
            }
            $ok = send_sms($to, $msg, array('template' => 'test'));
            $ok ? flash('success', 'Handed to the "' . e(SMS_DRIVER) . '" driver for '
                    . e(msisdn_display($to)) . '. Check the log row below for the gateway reply.')
                : flash('error', 'The gateway did not accept it. The reason is on the log row below.');

        } elseif ($action === 'broadcast') {
            require_super_admin();
            $msg   = trim(input('message'));
            $group = input('group');
            if ($msg === '') {
                throw new RuntimeException('Write a message to send.');
            }

            $sql = 'SELECT * FROM users WHERE role = "user" AND status = "active" AND phone <> ""';
            if ($group === 'approved') {
                $sql .= ' AND donor_status = "approved"';
            } elseif ($group === 'pending') {
                $sql .= ' AND donor_status = "pending"';
            } elseif ($group === 'upcoming') {
                $sql = 'SELECT DISTINCT u.* FROM users u
                          JOIN appointments a ON a.user_id = u.id
                         WHERE u.status = "active" AND u.phone <> ""
                           AND a.status = "scheduled" AND a.session_date >= CURDATE()';
            }

            $people = all($sql);
            if (!$people) {
                throw new RuntimeException('No donors in that group have a phone number on file.');
            }

            $sent = 0;
            foreach ($people as $p) {
                if (sms_user($p, $msg, 'broadcast')) {
                    $sent++;
                }
            }
            audit('sms.broadcast', null, null, array('group' => $group, 'sent' => $sent, 'total' => count($people)));
            flash('success', 'Sent to ' . $sent . ' of ' . count($people) . ' donors in that group.');
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/sms.php');
}

require_once __DIR__ . '/_header.php';

$status = query('status', '');
$page   = max(1, (int) query('page', 1));

$where  = array('1=1');
$params = array();
if (in_array($status, array('sent', 'failed', 'logged', 'queued'), true)) {
    $where[]  = 's.status = ?';
    $params[] = $status;
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM sms_log s WHERE ' . $whereSql, $params, 0);
$pg    = paginate($total, 30, $page);

$rows = all('SELECT s.*, u.full_name FROM sms_log s
             LEFT JOIN users u ON u.id = s.user_id
             WHERE ' . $whereSql . '
             ORDER BY s.id DESC LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], $params);

$counts = array();
foreach (array('sent', 'failed', 'logged') as $k) {
    $counts[$k] = (int) scalar('SELECT COUNT(*) FROM sms_log WHERE status = ?', array($k), 0);
}
$partsTotal = (int) scalar('SELECT COALESCE(SUM(parts),0) FROM sms_log WHERE status = "sent"', array(), 0);

$driver    = defined('SMS_DRIVER') ? SMS_DRIVER : 'log';
$configured = defined('SHANFIX_SMS_URL') && trim(SHANFIX_SMS_URL) !== '';
?>

<?php if ($driver === 'log'): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    <strong>SMS is in log-only mode.</strong> Messages are recorded here but nothing is
    transmitted. Set <code>SMS_DRIVER</code> to <code>'shanfix'</code> in
    <code>includes/config.php</code> and fill in <code>SHANFIX_SMS_URL</code> and
    <code>SHANFIX_SMS_KEY</code> to start sending.
  </div>
<?php elseif (!$configured): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    <strong>Shanfix SMS is selected but has no endpoint.</strong> Set
    <code>SHANFIX_SMS_URL</code> in <code>includes/config.php</code>.
  </div>
<?php else: ?>
  <div class="callout callout--ok" style="margin-bottom:1.3rem">
    <strong>Sending through Shanfix SMS</strong> as
    <code><?= sms_sender_id() !== '' ? e(sms_sender_id()) : 'your Shanfix account default' ?></code>
    &middot; endpoint <code><?= e(SHANFIX_SMS_URL) ?></code>
  </div>
<?php endif; ?>

<div class="kpis">
  <div class="kpi kpi--ok">
    <span class="kpi__label">Delivered to gateway</span>
    <span class="kpi__value"><?= $counts['sent'] ?></span>
    <span class="kpi__note"><?= $partsTotal ?> billable parts</span>
  </div>
  <div class="kpi kpi--bad">
    <span class="kpi__label">Failed</span>
    <span class="kpi__value"><?= $counts['failed'] ?></span>
    <a href="<?= e(url('admin/sms.php?status=failed')) ?>">Investigate</a>
  </div>
  <div class="kpi kpi--navy">
    <span class="kpi__label">Logged only</span>
    <span class="kpi__value"><?= $counts['logged'] ?></span>
    <span class="kpi__note">Not transmitted</span>
  </div>
</div>

<div class="admin-cols">

  <div class="panel">
    <div class="panel__head">
      <h2>Message log</h2>
      <span class="muted" style="font-size:.85rem"><?= (int) $total ?> entries</span>
    </div>

    <div class="tabs" style="padding:0 1.3rem">
      <a href="<?= e(url('admin/sms.php')) ?>"<?= $status === '' ? ' class="is-active"' : '' ?>>All</a>
      <a href="<?= e(url('admin/sms.php?status=sent')) ?>"<?= $status === 'sent' ? ' class="is-active"' : '' ?>>Sent</a>
      <a href="<?= e(url('admin/sms.php?status=failed')) ?>"<?= $status === 'failed' ? ' class="is-active"' : '' ?>>Failed</a>
      <a href="<?= e(url('admin/sms.php?status=logged')) ?>"<?= $status === 'logged' ? ' class="is-active"' : '' ?>>Logged</a>
    </div>

    <?php if ($rows): ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr><th>When</th><th>To</th><th>Message</th><th>Type</th><th>Status</th></tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><?= e(fmt_date($r['created_at'], 'j M')) ?>
                    <span class="table__sub"><?= e(fmt_date($r['created_at'], 'g:i A')) ?></span></td>
                <td>
                  <span class="table__primary"><?= e(msisdn_display($r['msisdn'])) ?></span>
                  <?php if ($r['full_name']): ?>
                    <span class="table__sub">
                      <a href="<?= e(url('admin/donor.php?id=' . (int) $r['user_id'])) ?>"><?= e($r['full_name']) ?></a>
                    </span>
                  <?php endif; ?>
                </td>
                <td style="max-width:360px">
                  <span style="font-size:.85rem"><?= e($r['message']) ?></span>
                  <?php if ($r['error']): ?>
                    <span class="table__sub" style="color:var(--bad)"><?= e(excerpt($r['error'], 80)) ?></span>
                  <?php endif; ?>
                  <?php if ((int) $r['parts'] > 1): ?>
                    <span class="table__sub"><?= (int) $r['parts'] ?> parts</span>
                  <?php endif; ?>
                </td>
                <td><span class="chip"><?= e($r['template'] ? $r['template'] : 'custom') ?></span></td>
                <td><?= badge($r['status']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php render_pagination($pg, 'sms.php'); ?>
    <?php else: ?>
      <div class="empty">
        <h3>Nothing sent yet</h3>
        <p>Messages appear here as donors register, pay and get scheduled.</p>
      </div>
    <?php endif; ?>
  </div>

  <div>
    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head"><h2>Send a test</h2></div>
      <div class="panel__body">
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="test">
          <div class="field">
            <label class="label" for="to">To</label>
            <input class="input" type="tel" id="to" name="to"
                   value="<?= e(current_user()['phone']) ?>" placeholder="0712 345 678" required>
          </div>
          <div class="field">
            <label class="label" for="message">Message</label>
            <textarea class="textarea" id="message" name="message" rows="3" required
                      maxlength="320">VEXIL: This is a test message from your donor platform.</textarea>
            <span class="hint">160 characters is one billable part; longer messages cost more.</span>
          </div>
          <button class="btn btn--block" type="submit" data-busy="Sending...">Send test SMS</button>
        </form>
      </div>
    </div>

    <?php if (is_super_admin()): ?>
      <div class="panel" style="margin-bottom:1.4rem">
        <div class="panel__head"><h2>Broadcast</h2></div>
        <div class="panel__body">
          <form method="post" data-guard>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="broadcast">
            <div class="field">
              <label class="label" for="group">Send to</label>
              <select class="select" id="group" name="group">
                <option value="approved">Enrolled donors</option>
                <option value="upcoming">Donors with an upcoming session</option>
                <option value="pending">Applicants awaiting a decision</option>
                <option value="all">Every active donor</option>
              </select>
            </div>
            <div class="field">
              <label class="label" for="bmessage">Message</label>
              <textarea class="textarea" id="bmessage" name="message" rows="4" required maxlength="320"
                        placeholder="Keep it under 160 characters to stay at one billable part."></textarea>
            </div>
            <button class="btn btn--ghost btn--block" type="submit"
                    data-busy="Sending..."
                    data-confirm="This sends a real SMS to every donor in that group and will be billed. Continue?">
              Send broadcast
            </button>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <div class="panel">
      <div class="panel__head"><h2>Which events send an SMS</h2></div>
      <div class="panel__body">
        <dl class="definition">
          <dt>Registration</dt><dd><?= sms_wants('register') ? badge('approved', 'On') : badge('cancelled', 'Off') ?></dd>
          <dt>Application</dt><dd><?= sms_wants('application') ? badge('approved', 'On') : badge('cancelled', 'Off') ?></dd>
          <dt>Approval / decline</dt><dd><?= sms_wants('approval') ? badge('approved', 'On') : badge('cancelled', 'Off') ?></dd>
          <dt>Sessions</dt><dd><?= sms_wants('session') ? badge('approved', 'On') : badge('cancelled', 'Off') ?></dd>
          <dt>Payments</dt><dd><?= sms_wants('payment') ? badge('approved', 'On') : badge('cancelled', 'Off') ?></dd>
        </dl>
        <p class="hint mt-2">Change these under <a href="<?= e(url('admin/settings.php')) ?>">Settings</a>.</p>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
