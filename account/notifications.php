<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Notifications';

if (is_post() && input('action') === 'read_all') {
    csrf_verify();
    notifications_mark_all_read($me['id']);
    flash('success', 'All notifications marked as read.');
    redirect('account/notifications.php');
}

$page  = max(1, (int) query('page', 1));
$total = (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ?', array($me['id']), 0);
$p     = paginate($total, 25, $page);
$items = all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . $p['per']
           . ' OFFSET ' . $p['offset'], array($me['id']));

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $unreadNow = notifications_unread_count($me['id']);
        $phead = array(
            'title' => 'Notifications',
            'sub'   => 'Everything the platform has told you, newest first.',
            'crumb' => 'Notifications',
            'meta'  => array(
                '<span class="chip">' . icon('bell', 14) . ' ' . (int) $unreadNow . ' unread</span>',
                '<span class="chip">' . (int) $total . ' in total</span>',
            ),
            'actions' => $unreadNow > 0
                ? '<form method="post">' . csrf_field()
                  . '<input type="hidden" name="action" value="read_all">'
                  . '<button class="btn btn--ghost btn--sm" type="submit">Mark all as read</button></form>'
                : '',
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <div class="panel">
          <?php if ($items): ?>
            <ul class="notes">
              <?php foreach ($items as $n): ?>
                <li class="<?= (int) $n['is_read'] ? '' : 'is-unread' ?>">
                  <span class="notes__dot" aria-hidden="true"></span>
                  <div style="flex:1">
                    <div class="notes__title"><?= e($n['title']) ?></div>
                    <?php if ($n['body']): ?><div class="notes__body"><?= e($n['body']) ?></div><?php endif; ?>
                    <div class="notes__time">
                      <?= e(fmt_date($n['created_at'], 'j M Y, g:i A')) ?>
                      <?php if ($n['link']): ?>
                        &middot; <a href="<?= e(url('account/' . ltrim($n['link'], '/'))) ?>">Open</a>
                      <?php endif; ?>
                    </div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
            <?php render_pagination($p, 'notifications.php'); ?>
          <?php else: ?>
            <div class="empty">
              <div class="empty__icon"><?= icon('bell', 24) ?></div>
              <h3>Nothing yet</h3>
              <p>Updates about your application, your collection dates and your payments will
                 appear here, and the important ones are emailed and texted to you as well.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
