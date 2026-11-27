<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Audit Log';
$pageSubtitle = 'Every administrative action, with who and when';

require_once __DIR__ . '/_header.php';

$action = query('action', '');
$actor  = (int) query('actor', 0);
$page   = max(1, (int) query('page', 1));

$where  = array('1=1');
$params = array();
if ($action !== '') { $where[] = 'a.action LIKE ?'; $params[] = $action . '%'; }
if ($actor > 0)     { $where[] = 'a.actor_id = ?';  $params[] = $actor; }
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM audit_log a WHERE ' . $whereSql, $params, 0);
$p     = paginate($total, 50, $page);

$rows = all('SELECT a.* FROM audit_log a WHERE ' . $whereSql
          . ' ORDER BY a.id DESC LIMIT ' . $p['per'] . ' OFFSET ' . $p['offset'], $params);

$actions = all('SELECT DISTINCT SUBSTRING_INDEX(action, ".", 1) AS prefix FROM audit_log ORDER BY prefix');
$actors  = all('SELECT DISTINCT actor_id, actor_name FROM audit_log WHERE actor_id IS NOT NULL ORDER BY actor_name');
?>

<div class="panel">
  <form class="filters" method="get" action="<?= e(url('admin/audit.php')) ?>">
    <div class="field">
      <label class="label" for="action">Area</label>
      <select class="select" id="action" name="action" data-auto-submit>
        <option value="">All areas</option>
        <?php foreach ($actions as $a): ?>
          <option value="<?= e($a['prefix']) ?>"<?= $action === $a['prefix'] ? ' selected' : '' ?>>
            <?= e(ucfirst($a['prefix'])) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label class="label" for="actor">Who</label>
      <select class="select" id="actor" name="actor" data-auto-submit>
        <option value="0">Everyone</option>
        <?php foreach ($actors as $a): ?>
          <option value="<?= (int) $a['actor_id'] ?>"<?= $actor === (int) $a['actor_id'] ? ' selected' : '' ?>>
            <?= e($a['actor_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn--sm" type="submit">Filter</button>
    <?php if ($action !== '' || $actor > 0): ?>
      <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/audit.php')) ?>">Clear</a>
    <?php endif; ?>
  </form>

  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Target</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="mono-sm"><?= e(fmt_date($r['created_at'], 'j M Y')) ?>
                  <span class="table__sub"><?= e(fmt_date($r['created_at'], 'g:i:s A')) ?></span></td>
              <td><?= e($r['actor_name'] ?: 'system') ?></td>
              <td><span class="chip"><?= e($r['action']) ?></span></td>
              <td>
                <?php if ($r['entity'] === 'user' && $r['entity_id']): ?>
                  <a href="<?= e(url('admin/donor.php?id=' . (int) $r['entity_id'])) ?>">user #<?= (int) $r['entity_id'] ?></a>
                <?php elseif ($r['entity'] === 'application' && $r['entity_id']): ?>
                  <a href="<?= e(url('admin/application.php?id=' . (int) $r['entity_id'])) ?>">application #<?= (int) $r['entity_id'] ?></a>
                <?php elseif ($r['entity']): ?>
                  <span class="mono-sm"><?= e($r['entity']) ?><?= $r['entity_id'] ? ' #' . (int) $r['entity_id'] : '' ?></span>
                <?php else: ?>
                  <span class="muted">&mdash;</span>
                <?php endif; ?>
              </td>
              <td class="log-line"><?= e(excerpt($r['meta'], 70)) ?></td>
              <td class="mono-sm"><?= e($r['ip']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($p, 'audit.php'); ?>
    <div class="panel__foot muted">
      Showing <?= (int) $p['from'] ?>&ndash;<?= (int) $p['to'] ?> of <?= (int) $p['total'] ?> entries.
      The audit log is append-only and cannot be edited from this panel.
    </div>
  <?php else: ?>
    <div class="empty"><h3>Nothing logged yet</h3><p>Administrative actions are recorded here as they happen.</p></div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
