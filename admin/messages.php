<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Enquiries';
$pageSubtitle = 'Messages from the public contact form';

if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');
    $id     = (int) input('id');

    if ($action === 'read') {
        update_row('contact_messages', array('is_read' => 1), 'id = ?', array($id));
        flash('success', 'Marked as read.');
    } elseif ($action === 'unread') {
        update_row('contact_messages', array('is_read' => 0), 'id = ?', array($id));
    } elseif ($action === 'read_all') {
        q('UPDATE contact_messages SET is_read = 1 WHERE is_read = 0');
        flash('success', 'All enquiries marked as read.');
    } elseif ($action === 'delete') {
        require_super_admin();
        q('DELETE FROM contact_messages WHERE id = ?', array($id));
        audit('message.delete', 'contact_message', $id);
        flash('success', 'Enquiry deleted.');
    }
    redirect('admin/messages.php' . (query('filter', '') !== '' ? '?filter=' . urlencode(query('filter', '')) : ''));
}

require_once __DIR__ . '/_header.php';

$filter = query('filter', 'unread');
$page   = max(1, (int) query('page', 1));

$where  = $filter === 'unread' ? 'is_read = 0' : '1=1';
$total  = (int) scalar('SELECT COUNT(*) FROM contact_messages WHERE ' . $where, array(), 0);
$p      = paginate($total, 20, $page);
$rows   = all('SELECT * FROM contact_messages WHERE ' . $where
            . ' ORDER BY id DESC LIMIT ' . $p['per'] . ' OFFSET ' . $p['offset']);

$unread = (int) scalar('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0', array(), 0);
$allN   = (int) scalar('SELECT COUNT(*) FROM contact_messages', array(), 0);
?>

<div class="tabs">
  <a href="<?= e(url('admin/messages.php?filter=unread')) ?>"<?= $filter === 'unread' ? ' class="is-active"' : '' ?>>
    Unread (<?= $unread ?>)</a>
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
  <?php foreach ($rows as $m): ?>
    <div class="panel" style="margin-bottom:1rem<?= (int) $m['is_read'] ? '' : ';border-left:3px solid var(--primary)' ?>">
      <div class="panel__head">
        <div>
          <h2 style="font-size:1rem;margin-bottom:.15rem"><?= e($m['subject'] ?: 'No subject') ?></h2>
          <div class="muted" style="font-size:.84rem">
            <strong><?= e($m['name']) ?></strong> &middot;
            <a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a>
            <?php if ($m['phone']): ?> &middot; <?= e($m['phone']) ?><?php endif; ?>
            &middot; <?= e(fmt_date($m['created_at'], 'j M Y, g:i A')) ?>
          </div>
        </div>
        <div class="btn-row">
          <?= (int) $m['is_read'] ? badge('completed', 'Read') : badge('pending', 'Unread') ?>
          <a class="btn btn--sm btn--outline"
             href="mailto:<?= e($m['email']) ?>?subject=<?= e(rawurlencode('Re: ' . $m['subject'])) ?>">Reply</a>
          <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= (int) $m['is_read'] ? 'unread' : 'read' ?>">
            <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
            <button class="btn btn--sm btn--ghost" type="submit">
              <?= (int) $m['is_read'] ? 'Mark unread' : 'Mark read' ?>
            </button>
          </form>
          <?php if (is_super_admin()): ?>
            <form method="post" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
              <button class="btn btn--sm btn--ghost" type="submit" data-confirm="Delete this enquiry permanently?">
                Delete
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <div class="panel__body">
        <p style="white-space:pre-wrap;margin:0"><?= e($m['message']) ?></p>
      </div>
      <div class="panel__foot muted">From <code class="mono-sm"><?= e($m['ip'] ?: 'unknown IP') ?></code></div>
    </div>
  <?php endforeach; ?>
  <?php render_pagination($p, 'messages.php'); ?>
<?php else: ?>
  <div class="panel">
    <div class="empty">
      <h3>No enquiries<?= $filter === 'unread' ? ' unread' : '' ?></h3>
      <p>Messages sent through the public contact form appear here.</p>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/_footer.php'; ?>
