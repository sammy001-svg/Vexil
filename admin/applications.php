<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Applications';
$pageSubtitle = 'Review donor applications and set collection dates';

require_once __DIR__ . '/_header.php';

$status   = query('status', '');
$category = (int) query('category', 0);
$search   = query('q', '');
$page     = max(1, (int) query('page', 1));

$where  = array('1=1');
$params = array();

if ($status === 'pending') {
    $where[] = 'a.status IN ("pending","under_review")';
} elseif ($status !== '' && in_array($status, array('approved', 'rejected', 'withdrawn', 'under_review'), true)) {
    $where[]  = 'a.status = ?';
    $params[] = $status;
}
if ($category > 0) {
    $where[]  = 'a.category_id = ?';
    $params[] = $category;
}
if ($search !== '') {
    $where[]  = '(u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ? OR a.reference LIKE ?)';
    $like     = '%' . $search . '%';
    $params   = array_merge($params, array($like, $like, $like, $like));
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar(
    'SELECT COUNT(*) FROM applications a JOIN users u ON u.id = a.user_id WHERE ' . $whereSql,
    $params, 0);
$p = paginate($total, 25, $page);

$rows = all(
    'SELECT a.*, c.name AS category_name, c.price_cents,
            u.full_name, u.username, u.email, u.country, u.city
       FROM applications a
       JOIN categories c ON c.id = a.category_id
       JOIN users u      ON u.id = a.user_id
      WHERE ' . $whereSql . '
      ORDER BY FIELD(a.status, "pending","under_review","approved","rejected","withdrawn"), a.id DESC
      LIMIT ' . $p['per'] . ' OFFSET ' . $p['offset'],
    $params);

$categories = categories_all();
$counts = array(
    'all'       => (int) scalar('SELECT COUNT(*) FROM applications', array(), 0),
    'pending'   => (int) scalar('SELECT COUNT(*) FROM applications WHERE status IN ("pending","under_review")', array(), 0),
    'approved'  => (int) scalar('SELECT COUNT(*) FROM applications WHERE status = "approved"', array(), 0),
    'rejected'  => (int) scalar('SELECT COUNT(*) FROM applications WHERE status = "rejected"', array(), 0),
);
?>

<div class="tabs">
  <a href="<?= e(url('admin/applications.php')) ?>"<?= $status === '' ? ' class="is-active"' : '' ?>>
    All (<?= $counts['all'] ?>)</a>
  <a href="<?= e(url('admin/applications.php?status=pending')) ?>"<?= $status === 'pending' ? ' class="is-active"' : '' ?>>
    Awaiting review (<?= $counts['pending'] ?>)</a>
  <a href="<?= e(url('admin/applications.php?status=approved')) ?>"<?= $status === 'approved' ? ' class="is-active"' : '' ?>>
    Approved (<?= $counts['approved'] ?>)</a>
  <a href="<?= e(url('admin/applications.php?status=rejected')) ?>"<?= $status === 'rejected' ? ' class="is-active"' : '' ?>>
    Declined (<?= $counts['rejected'] ?>)</a>
</div>

<div class="panel">
  <form class="filters" method="get" action="<?= e(url('admin/applications.php')) ?>">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="field">
      <label class="label" for="q">Search</label>
      <input class="input" type="search" id="q" name="q" value="<?= e($search) ?>"
             placeholder="Name, email, username or reference">
    </div>
    <div class="field">
      <label class="label" for="category">Category</label>
      <select class="select" id="category" name="category" data-auto-submit>
        <option value="0">All categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>"<?= $category === (int) $c['id'] ? ' selected' : '' ?>>
            <?= e($c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn--sm" type="submit">Filter</button>
    <?php if ($search !== '' || $category > 0): ?>
      <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/applications.php?status=' . urlencode($status))) ?>">Clear</a>
    <?php endif; ?>
  </form>

  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Donor</th><th>Reference</th><th>Category</th>
            <th class="num">Rate</th><th>Submitted</th><th>Status</th><th class="num">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r):
            $ini = strtoupper(substr($r['full_name'], 0, 1)); ?>
            <tr>
              <td>
                <div class="person">
                  <span class="avatar-sm"><?= e($ini) ?></span>
                  <div>
                    <div class="person__name"><?= e($r['full_name']) ?></div>
                    <div class="person__meta"><?= e($r['username']) ?> &middot; <?= e($r['email']) ?></div>
                  </div>
                </div>
              </td>
              <td><code class="mono-sm"><?= e($r['reference']) ?></code></td>
              <td><?= e($r['category_name']) ?></td>
              <td class="num"><?= e(money_short($r['price_cents'])) ?></td>
              <td><?= e(fmt_date($r['created_at'])) ?></td>
              <td><?= badge($r['status']) ?></td>
              <td class="num">
                <div class="table__actions">
                  <a class="btn btn--sm<?= in_array($r['status'], array('pending','under_review'), true) ? '' : ' btn--outline' ?>"
                     href="<?= e(url('admin/application.php?id=' . (int) $r['id'])) ?>">
                    <?= in_array($r['status'], array('pending','under_review'), true) ? 'Review' : 'View' ?>
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($p, 'applications.php'); ?>
    <div class="panel__foot muted">
      Showing <?= (int) $p['from'] ?>&ndash;<?= (int) $p['to'] ?> of <?= (int) $p['total'] ?> applications.
    </div>
  <?php else: ?>
    <div class="empty">
      <h3>No applications match</h3>
      <p>Try a different filter, or clear the search.</p>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
