<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Email Log';
$pageSubtitle = 'Every message the platform has generated';

// Send a test message so you can confirm mail works on this host.
if (is_post()) {
    require_admin();
    csrf_verify();
    if (input('action') === 'test') {
        $to = input('to');
        if (!valid_email($to)) {
            flash('error', 'Enter a valid email address to test.');
        } else {
            $ok = send_mail($to, 'Vexil test message', mail_layout(
                'Mail is working',
                '<p>This is a test message from your Vexil installation.</p>'
                . mail_detail_rows(array(
                    'Transport' => cred('MAIL_TRANSPORT', 'log'),
                    'From'      => cred('MAIL_FROM', ''),
                    'Sent at'   => date('j F Y, g:i A'),
                    'Server'    => isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'cli',
                ))
                . '<p>If this arrived in the inbox rather than the spam folder, donor emails will '
                . 'reach your donors too.</p>'
            ), array('template' => 'test'));
            $ok ? flash('success', 'Test message handed to the "' . e(cred('MAIL_TRANSPORT', 'log')) . '" transport for ' . e($to) . '.')
                : flash('error', 'The transport refused the message. Check the log row below for the error.');
        }
    }
    redirect('admin/emails.php');
}

require_once __DIR__ . '/_header.php';

$viewId = (int) query('view', 0);
$view   = $viewId ? one('SELECT * FROM email_log WHERE id = ?', array($viewId)) : null;

$status = query('status', '');
$page   = max(1, (int) query('page', 1));

$where  = array('1=1');
$params = array();
if (in_array($status, array('sent', 'failed', 'logged'), true)) {
    $where[] = 'status = ?'; $params[] = $status;
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM email_log WHERE ' . $whereSql, $params, 0);
$p     = paginate($total, 30, $page);
$rows  = all('SELECT id, to_email, to_name, subject, template, status, error, created_at
                FROM email_log WHERE ' . $whereSql . '
               ORDER BY id DESC LIMIT ' . $p['per'] . ' OFFSET ' . $p['offset'], $params);

$counts = array();
foreach (array('sent', 'failed', 'logged') as $k) {
    $counts[$k] = (int) scalar('SELECT COUNT(*) FROM email_log WHERE status = ?', array($k), 0);
}
?>

<?php $mailR = mail_readiness(); ?>
<div class="callout <?= $mailR['logging'] ? 'callout--warn' : '' ?>" style="margin-bottom:1.3rem">
  <strong>Mail transport: <?= e($mailR['transport']) ?></strong>
  <?php if ($mailR['logging']): ?>
    &mdash; nothing is actually being delivered. Messages are recorded here only.
    Set <code>MAIL_TRANSPORT</code> to <code>mail</code> in <code>includes/config.php</code> when
    you go live on cPanel.
  <?php elseif ($mailR['transport'] === 'mail'): ?>
    &mdash; using PHP mail(). Sending from <code><?= e($mailR['from']) ?></code>.
  <?php else: ?>
    &mdash; using SMTP at <code><?= e($mailR['host']) ?>:<?= (int) $mailR['port'] ?></code>
    as <code><?= e($mailR['from']) ?></code>.
  <?php endif; ?>
</div>

<div class="panel" style="margin-bottom:1.4rem">
  <div class="panel__head"><h2>Send a test message</h2></div>
  <div class="panel__body">
    <form method="post" style="display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="test">
      <div class="field" style="margin:0;flex:1;min-width:240px">
        <label class="label" for="to">Send to</label>
        <input class="input" type="email" id="to" name="to" value="<?= e(current_user()['email']) ?>" required>
      </div>
      <button class="btn" type="submit" data-busy="Sending...">Send test</button>
    </form>
  </div>
</div>

<?php if ($view): ?>
  <div class="panel" style="margin-bottom:1.4rem">
    <div class="panel__head">
      <div>
        <h2 style="font-size:1rem"><?= e($view['subject']) ?></h2>
        <div class="muted" style="font-size:.84rem">
          To <?= e($view['to_email']) ?> &middot; <?= e(fmt_date($view['created_at'], 'j M Y, g:i A')) ?>
          &middot; <?= badge($view['status']) ?>
        </div>
      </div>
      <a href="<?= e(url('admin/emails.php')) ?>" style="font-size:.85rem">Close</a>
    </div>
    <div class="panel__body">
      <?php if ($view['error']): ?>
        <div class="alert alert--error"><strong>Error:</strong> <?= e($view['error']) ?></div>
      <?php endif; ?>
      <div class="email-preview">
        <iframe srcdoc="<?= e($view['body']) ?>" title="Email preview" sandbox></iframe>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="tabs">
  <a href="<?= e(url('admin/emails.php')) ?>"<?= $status === '' ? ' class="is-active"' : '' ?>>
    All (<?= (int) scalar('SELECT COUNT(*) FROM email_log', array(), 0) ?>)</a>
  <?php foreach (array('sent' => 'Sent', 'failed' => 'Failed', 'logged' => 'Logged only') as $k => $label): ?>
    <a href="<?= e(url('admin/emails.php?status=' . $k)) ?>"<?= $status === $k ? ' class="is-active"' : '' ?>>
      <?= e($label) ?> (<?= $counts[$k] ?>)</a>
  <?php endforeach; ?>
</div>

<div class="panel">
  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Sent</th><th>Recipient</th><th>Subject</th><th>Template</th><th>Status</th><th class="num"></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e(fmt_date($r['created_at'], 'j M Y')) ?>
                  <span class="table__sub"><?= e(fmt_date($r['created_at'], 'g:i A')) ?></span></td>
              <td><span class="table__primary"><?= e($r['to_name'] ?: $r['to_email']) ?></span>
                  <span class="table__sub"><?= e($r['to_email']) ?></span></td>
              <td><?= e(excerpt($r['subject'], 60)) ?>
                  <?php if ($r['error']): ?>
                    <span class="table__sub" style="color:var(--bad)"><?= e(excerpt($r['error'], 70)) ?></span>
                  <?php endif; ?></td>
              <td><span class="chip"><?= e($r['template'] ?: 'custom') ?></span></td>
              <td><?= badge($r['status']) ?></td>
              <td class="num">
                <a class="btn btn--sm btn--outline" href="<?= e(url('admin/emails.php?view=' . (int) $r['id'])) ?>">View</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($p, 'emails.php'); ?>
  <?php else: ?>
    <div class="empty"><h3>No messages logged</h3><p>Every email the platform generates is recorded here.</p></div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
