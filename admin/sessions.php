<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Collection Sessions';
$pageSubtitle = 'The harvesting calendar at ' . setting('collection_facility', 'the Nairobi suite');

if (is_post()) {
    require_admin();
    csrf_verify();
    try {
        if (input('action') === 'session_status') {
            appointment_set_status((int) input('appointment_id'), input('new_status'));
            flash('success', 'Session updated and the donor notified.');
        } elseif (input('action') === 'reschedule') {
            $date = input('session_date');
            if ($date === '' || !strtotime($date)) {
                throw new RuntimeException('Choose the new date.');
            }
            appointment_reschedule((int) input('appointment_id'), date('Y-m-d', strtotime($date)),
                input('session_time'));
            flash('success', 'Session moved and the donor emailed.');
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/sessions.php' . (query('status', '') !== '' ? '?status=' . urlencode(query('status', '')) : ''));
}

require_once __DIR__ . '/_header.php';

$status = query('status', 'scheduled');
$month  = query('month', '');
$page   = max(1, (int) query('page', 1));

$where  = array('1=1');
$params = array();

if (in_array($status, array('scheduled', 'completed', 'missed', 'cancelled'), true)) {
    $where[]  = 'ap.status = ?';
    $params[] = $status;
}
if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
    $where[]  = 'DATE_FORMAT(ap.session_date, "%Y-%m") = ?';
    $params[] = $month;
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM appointments ap WHERE ' . $whereSql, $params, 0);
$p     = paginate($total, 30, $page);

$rows = all(
    'SELECT ap.*, u.full_name, u.username, u.email, u.phone, c.name AS category_name,
            (SELECT t.amount_cents FROM transactions t WHERE t.appointment_id = ap.id LIMIT 1) AS amount_cents,
            (SELECT t.status FROM transactions t WHERE t.appointment_id = ap.id LIMIT 1) AS tx_status
       FROM appointments ap
       JOIN users u ON u.id = ap.user_id
       LEFT JOIN categories c ON c.id = ap.category_id
      WHERE ' . $whereSql . '
      ORDER BY ap.session_date ' . ($status === 'scheduled' ? 'ASC' : 'DESC') . ', ap.session_time ASC
      LIMIT ' . $p['per'] . ' OFFSET ' . $p['offset'],
    $params);

$counts = array();
foreach (array('scheduled', 'completed', 'missed', 'cancelled') as $k) {
    $counts[$k] = (int) scalar('SELECT COUNT(*) FROM appointments WHERE status = ?', array($k), 0);
}
$months = all('SELECT DISTINCT DATE_FORMAT(session_date, "%Y-%m") AS m FROM appointments ORDER BY m DESC LIMIT 24');
?>

<div class="tabs">
  <?php foreach (array('scheduled' => 'Scheduled', 'completed' => 'Completed',
                       'missed' => 'Missed', 'cancelled' => 'Cancelled') as $k => $label): ?>
    <a href="<?= e(url('admin/sessions.php?status=' . $k)) ?>"<?= $status === $k ? ' class="is-active"' : '' ?>>
      <?= e($label) ?> (<?= $counts[$k] ?>)
    </a>
  <?php endforeach; ?>
  <a href="<?= e(url('admin/sessions.php?status=all')) ?>"<?= $status === 'all' ? ' class="is-active"' : '' ?>>All</a>
</div>

<div class="panel">
  <form class="filters" method="get" action="<?= e(url('admin/sessions.php')) ?>">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="field">
      <label class="label" for="month">Month</label>
      <select class="select" id="month" name="month" data-auto-submit>
        <option value="">All months</option>
        <?php foreach ($months as $m): ?>
          <option value="<?= e($m['m']) ?>"<?= $month === $m['m'] ? ' selected' : '' ?>>
            <?= e(date('F Y', strtotime($m['m'] . '-01'))) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <span class="muted" style="font-size:.85rem;margin-left:auto">
      All collections take place in <?= e(setting('collection_city', 'Nairobi')) ?>,
      <?= e(setting('collection_country', 'Kenya')) ?>
    </span>
  </form>

  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Date</th><th>Donor</th><th>Programme</th>
            <th class="num">Amount</th><th>Funds</th><th>Status</th><th class="num">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r):
            $days = days_until($r['session_date']); ?>
            <tr>
              <td>
                <span class="table__primary"><?= e(fmt_date($r['session_date'], 'j M Y')) ?></span>
                <span class="table__sub">
                  <?= e(fmt_time($r['session_time'])) ?> EAT
                  <?php if ($r['status'] === 'scheduled'): ?>
                    &middot; <?= $days === 0 ? 'today' : ($days === 1 ? 'tomorrow'
                        : ($days > 0 ? 'in ' . $days . ' days' : abs($days) . ' days ago')) ?>
                  <?php endif; ?>
                </span>
              </td>
              <td>
                <div class="person">
                  <span class="avatar-sm"><?= e(strtoupper(substr($r['full_name'], 0, 1))) ?></span>
                  <div>
                    <div class="person__name">
                      <a href="<?= e(url('admin/donor.php?id=' . (int) $r['user_id'])) ?>"><?= e($r['full_name']) ?></a>
                    </div>
                    <div class="person__meta"><?= e($r['phone'] ?: $r['email']) ?></div>
                  </div>
                </div>
              </td>
              <td><?= e($r['category_name'] ?: '--') ?></td>
              <td class="num"><?= $r['amount_cents'] !== null ? e(money($r['amount_cents'])) : '--' ?></td>
              <td><?= $r['tx_status'] ? badge($r['tx_status']) : '--' ?></td>
              <td><?= badge($r['status']) ?></td>
              <td class="num">
                <?php if ($r['status'] === 'scheduled'): ?>
                  <div class="table__actions">
                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="session_status">
                      <input type="hidden" name="appointment_id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="new_status" value="completed">
                      <button class="btn btn--sm btn--ok" type="submit"
                              data-confirm="Mark complete? Funds become available and the donor is emailed.">Complete</button>
                    </form>
                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="session_status">
                      <input type="hidden" name="appointment_id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="new_status" value="missed">
                      <button class="btn btn--sm btn--ghost" type="submit"
                              data-confirm="Mark as missed? The pending credit is cancelled.">Missed</button>
                    </form>
                    <a class="btn btn--sm btn--outline" href="<?= e(url('admin/donor.php?id=' . (int) $r['user_id'])) ?>">Open</a>
                  </div>
                <?php else: ?>
                  <a class="btn btn--sm btn--outline" href="<?= e(url('admin/donor.php?id=' . (int) $r['user_id'])) ?>">Open</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($p, 'sessions.php'); ?>
    <div class="panel__foot muted">
      Showing <?= (int) $p['from'] ?>&ndash;<?= (int) $p['to'] ?> of <?= (int) $p['total'] ?> sessions.
      Schedule a new session from a donor record.
    </div>
  <?php else: ?>
    <div class="empty">
      <h3>No sessions here</h3>
      <p>Approve an application, or schedule a session from a donor record, and it will appear.</p>
      <p class="mt-2"><a class="btn btn--sm" href="<?= e(url('admin/donors.php?status=approved')) ?>">Open enrolled donors</a></p>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
