<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Donors';
$pageSubtitle = 'Everyone registered on the platform';

require_once __DIR__ . '/_header.php';

$status   = query('status', '');
$category = (int) query('category', 0);
$search   = query('q', '');
$page     = max(1, (int) query('page', 1));

$where  = array('u.role = "user"');
$params = array();

if (in_array($status, array('none', 'pending', 'approved', 'rejected', 'retired'), true)) {
    $where[]  = 'u.donor_status = ?';
    $params[] = $status;
}
if ($category > 0) {
    $where[]  = 'u.category_id = ?';
    $params[] = $category;
}
if ($search !== '') {
    $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ? OR u.phone LIKE ?)';
    $like    = '%' . $search . '%';
    $params  = array_merge($params, array($like, $like, $like, $like));
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM users u WHERE ' . $whereSql, $params, 0);
$p     = paginate($total, 25, $page);

$rows = all(
    'SELECT u.*, c.name AS category_name, c.price_cents,
            (SELECT COALESCE(SUM(CASE WHEN t.direction = "credit" THEN t.amount_cents ELSE -t.amount_cents END),0)
               FROM transactions t WHERE t.user_id = u.id AND t.status = "available") AS available_cents,
            (SELECT COALESCE(SUM(t.amount_cents),0)
               FROM transactions t WHERE t.user_id = u.id AND t.status = "pending" AND t.direction = "credit") AS pending_cents,
            (SELECT MIN(ap.session_date) FROM appointments ap
              WHERE ap.user_id = u.id AND ap.status = "scheduled" AND ap.session_date >= CURDATE()) AS next_session
       FROM users u
       LEFT JOIN categories c ON c.id = u.category_id
      WHERE ' . $whereSql . '
      ORDER BY u.id DESC
      LIMIT ' . $p['per'] . ' OFFSET ' . $p['offset'],
    $params);

$categories = categories_all();
$unpaidCnt  = fee_reminder_count();
?>

<div class="toolbar">
  <div class="tabs" style="margin-bottom:0;flex:1">
    <?php
    $tabs = array(
        ''         => 'All donors',
        'none'     => 'Not applied',
        'pending'  => 'Pending',
        'approved' => 'Enrolled',
        'rejected' => 'Declined',
    );
    foreach ($tabs as $k => $label):
        $n = (int) scalar('SELECT COUNT(*) FROM users WHERE role = "user"'
              . ($k !== '' ? ' AND donor_status = ?' : ''), $k !== '' ? array($k) : array(), 0); ?>
      <a href="<?= e(url('admin/donors.php' . ($k !== '' ? '?status=' . $k : ''))) ?>"<?= $status === $k ? ' class="is-active"' : '' ?>>
        <?= e($label) ?> (<?= $n ?>)
      </a>
    <?php endforeach; ?>
  </div>
  <?php if ($unpaidCnt > 0): ?>
    <a class="btn btn--sm btn--outline" href="<?= e(url('admin/fee-reminders.php')) ?>">
      Notify unpaid (<?= (int) $unpaidCnt ?>)
    </a>
  <?php endif; ?>
</div>

<div class="panel">
  <form class="filters" method="get" action="<?= e(url('admin/donors.php')) ?>">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="field">
      <label class="label" for="q">Search</label>
      <input class="input" type="search" id="q" name="q" value="<?= e($search) ?>"
             placeholder="Name, email, username or phone">
    </div>
    <div class="field">
      <label class="label" for="category">Programme</label>
      <select class="select" id="category" name="category" data-auto-submit>
        <option value="0">All programmes</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>"<?= $category === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn--sm" type="submit">Filter</button>
    <?php if ($search !== '' || $category > 0): ?>
      <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/donors.php?status=' . urlencode($status))) ?>">Clear</a>
    <?php endif; ?>
  </form>

  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Donor</th><th>Programme</th><th>Status</th>
            <th>Next session</th><th class="num">Pending</th><th class="num">Available</th><th class="num"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td>
                <div class="person">
                  <span class="avatar-sm"><?= e(strtoupper(substr($r['full_name'], 0, 1))) ?></span>
                  <div>
                    <div class="person__name"><?= e($r['full_name']) ?></div>
                    <div class="person__meta"><?= e($r['username']) ?> &middot; <?= e($r['email']) ?></div>
                  </div>
                </div>
              </td>
              <td>
                <?php if ($r['category_name']): ?>
                  <span class="table__primary"><?= e($r['category_name']) ?></span>
                  <span class="table__sub"><?= e(money_short($r['price_cents'])) ?> / collection</span>
                <?php else: ?>
                  <span class="muted">&mdash;</span>
                <?php endif; ?>
              </td>
              <td>
                <?= badge($r['donor_status']) ?>
                <?php if ($r['status'] !== 'active'): ?><?= badge($r['status']) ?><?php endif; ?>
              </td>
              <td><?= $r['next_session'] ? e(fmt_date($r['next_session'])) : '<span class="muted">&mdash;</span>' ?></td>
              <td class="num"><?= e(money($r['pending_cents'])) ?></td>
              <td class="num"><strong><?= e(money(max(0, (int) $r['available_cents']))) ?></strong></td>
              <td class="num">
                <a class="btn btn--sm btn--outline" href="<?= e(url('admin/donor.php?id=' . (int) $r['id'])) ?>">Manage</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($p, 'donors.php'); ?>
    <div class="panel__foot muted">
      Showing <?= (int) $p['from'] ?>&ndash;<?= (int) $p['to'] ?> of <?= (int) $p['total'] ?> donors.
    </div>
  <?php else: ?>
    <div class="empty"><h3>No donors match</h3><p>Try a different filter.</p></div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
