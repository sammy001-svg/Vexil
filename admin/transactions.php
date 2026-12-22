<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Ledger';
$pageSubtitle = 'Every credit and debit on the platform';

require_once __DIR__ . '/_header.php';

$userId = (int) query('user', 0);
$status = query('status', '');
$kind   = query('kind', '');
$page   = max(1, (int) query('page', 1));

$where  = array('1=1');
$params = array();

if ($userId > 0)  { $where[] = 't.user_id = ?'; $params[] = $userId; }
if (in_array($status, array('pending', 'available', 'paid', 'cancelled'), true)) {
    $where[] = 't.status = ?'; $params[] = $status;
}
if (in_array($kind, array('session', 'bonus', 'referral', 'adjustment', 'payout'), true)) {
    $where[] = 't.kind = ?'; $params[] = $kind;
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM transactions t WHERE ' . $whereSql, $params, 0);
$p     = paginate($total, 40, $page);

$rows = all(
    'SELECT t.*, u.full_name, u.username, u.role
       FROM transactions t JOIN users u ON u.id = t.user_id
      WHERE ' . $whereSql . '
      ORDER BY t.id DESC LIMIT ' . $p['per'] . ' OFFSET ' . $p['offset'],
    $params);

$sumPending = (int) scalar('SELECT COALESCE(SUM(amount_cents),0) FROM transactions WHERE status = "pending" AND direction = "credit"', array(), 0);
$sumAvail   = (int) scalar('SELECT COALESCE(SUM(CASE WHEN direction = "credit" THEN amount_cents ELSE -amount_cents END),0) FROM transactions WHERE status = "available"', array(), 0);
// Money that has left: payout debits, plus any credits an older install marked paid.
$sumPaid    = (int) scalar('SELECT COALESCE(SUM(amount_cents),0) FROM transactions
                             WHERE (direction = "debit" AND kind = "payout" AND status = "available")
                                OR (direction = "credit" AND status = "paid")', array(), 0);
$focusUser  = $userId ? one('SELECT full_name, username FROM users WHERE id = ?', array($userId)) : null;
?>

<div class="kpis">
  <div class="kpi kpi--warn">
    <span class="kpi__label">Pending credits</span>
    <span class="kpi__value"><?= e(money_short($sumPending)) ?></span>
    <span class="kpi__note">Booked sessions not yet collected</span>
  </div>
  <div class="kpi kpi--ok">
    <span class="kpi__label">Owed to donors</span>
    <span class="kpi__value"><?= e(money_short($sumAvail)) ?></span>
    <span class="kpi__note">Cleared, awaiting withdrawal</span>
  </div>
  <div class="kpi kpi--navy">
    <span class="kpi__label">Settled</span>
    <span class="kpi__value"><?= e(money_short($sumPaid)) ?></span>
    <span class="kpi__note">Marked as paid</span>
  </div>
</div>

<?php if ($focusUser): ?>
  <div class="callout" style="margin-bottom:1.2rem">
    Filtered to <strong><?= e($focusUser['full_name']) ?></strong> (<?= e($focusUser['username']) ?>).
    <a href="<?= e(url('admin/transactions.php')) ?>">Show everyone</a> &middot;
    <a href="<?= e(url('admin/donor.php?id=' . $userId)) ?>">Open donor record</a>
  </div>
<?php endif; ?>

<div class="panel">
  <form class="filters" method="get" action="<?= e(url('admin/transactions.php')) ?>">
    <?php if ($userId): ?><input type="hidden" name="user" value="<?= $userId ?>"><?php endif; ?>
    <div class="field">
      <label class="label" for="status">Status</label>
      <select class="select" id="status" name="status" data-auto-submit>
        <option value="">All statuses</option>
        <?php foreach (array('pending', 'available', 'paid', 'cancelled') as $k): ?>
          <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e(ucfirst($k)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label class="label" for="kind">Type</label>
      <select class="select" id="kind" name="kind" data-auto-submit>
        <option value="">All types</option>
        <?php foreach (array('session', 'bonus', 'referral', 'adjustment', 'payout') as $k): ?>
          <option value="<?= e($k) ?>"<?= $kind === $k ? ' selected' : '' ?>><?= e(ucfirst($k)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn--sm" type="submit">Filter</button>
  </form>

  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Date</th><th>Donor</th><th>Description</th><th>Type</th><th>Status</th><th class="num">Amount</th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $t): ?>
            <tr>
              <td><?= e(fmt_date($t['created_at'], 'j M Y')) ?>
                  <span class="table__sub"><?= e(fmt_date($t['created_at'], 'g:i A')) ?></span></td>
              <td>
                <a href="<?= e(url($t['role'] === 'marketer' ? 'admin/marketers.php?view=' . (int) $t['user_id'] : 'admin/donor.php?id=' . (int) $t['user_id'])) ?>"><?= e($t['full_name']) ?></a>
                <span class="table__sub"><?= e($t['username']) ?><?= $t['role'] === 'marketer' ? ' &middot; marketer' : '' ?></span>
              </td>
              <td><?= e($t['description']) ?>
                  <?php if ($t['reference']): ?><span class="table__sub"><?= e($t['reference']) ?></span><?php endif; ?></td>
              <td><span class="chip"><?= e(ucfirst($t['kind'])) ?></span></td>
              <td><?= badge($t['status']) ?></td>
              <td class="num" style="color:<?= $t['direction'] === 'credit' ? 'var(--ok)' : 'var(--bad)' ?>;font-weight:650">
                <?= $t['direction'] === 'credit' ? '+' : '&minus;' ?><?= e(money($t['amount_cents'])) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($p, 'transactions.php'); ?>
    <div class="panel__foot muted">
      Showing <?= (int) $p['from'] ?>&ndash;<?= (int) $p['to'] ?> of <?= (int) $p['total'] ?> entries.
      Add a manual entry from a donor record.
    </div>
  <?php else: ?>
    <div class="empty"><h3>No ledger entries</h3><p>Credits appear when sessions are scheduled.</p></div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
