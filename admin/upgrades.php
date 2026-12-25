<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Category Upgrades';
$pageSubtitle = 'Approve registered, paid donors for a higher category on the fee difference alone';

$hasSchema = upgrades_installed();

if (is_post()) {
    require_admin();
    csrf_verify();
    $admin  = current_user();
    $action = input('action');

    try {
        if ($action === 'approve') {
            $uid     = (int) input('user_id');
            $toCatId = (int) input('to_category_id');
            $note    = input('note');
            $res     = upgrade_approve($uid, $toCatId, $admin ? (int) $admin['id'] : null, $note);
            flash('success', 'Upgrade to <strong>' . e($res['to_name'])
                . '</strong> approved. Donor notified by SMS and email (top-up due: <strong>'
                . e(kes($res['difference_kes'])) . '</strong>).');
            redirect('admin/upgrades.php?status=approved');

        } elseif ($action === 'resend') {
            $upgId = (int) input('id');
            upgrade_resend_notice($upgId);
            flash('success', 'Congratulatory upgrade SMS and email re-sent to the donor.');
            redirect('admin/upgrades.php?status=' . urlencode(query('status', 'approved')));

        } elseif ($action === 'cancel') {
            $upgId = (int) input('id');
            upgrade_cancel($upgId, $admin ? (int) $admin['id'] : null);
            flash('success', 'Category upgrade cancelled and its pending payment closed.');
            redirect('admin/upgrades.php?status=' . urlencode(query('status', 'approved')));
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
        $preUid = (int) input('user_id');
        redirect('admin/upgrades.php' . ($preUid > 0 ? '?user_id=' . $preUid : ''));
    }
    redirect('admin/upgrades.php');
}

require_once __DIR__ . '/_header.php';

$status = query('status', 'approved');
if (!in_array($status, array('approved', 'completed', 'cancelled', 'all'), true)) {
    $status = 'approved';
}
$search = trim((string) query('q', ''));
$preUid = (int) query('user_id', 0);

$eligibleDonors   = array();
$donorOptionsJson = array();
$counts           = array('approved' => 0, 'completed' => 0, 'cancelled' => 0, 'all' => 0);
$collectedKes     = 0;
$rows             = array();

if ($hasSchema) {
    $candidates = all(
        'SELECT u.*
           FROM users u
          WHERE u.role = "user" AND u.status = "active"
          ORDER BY u.full_name ASC'
    );
    foreach ($candidates as $u) {
        if (!upgrade_user_is_eligible($u)) {
            continue;
        }
        if (upgrade_open_for_user($u['id'])) {
            continue;
        }
        $higher = upgrade_eligible_categories($u);
        if (!$higher) {
            continue;
        }
        $cur  = upgrade_current_category($u);
        $paid = upgrade_paid_kes($u);
        $u['_cur_cat']    = $cur;
        $u['_paid_kes']   = $paid;
        $u['_higher']     = $higher;
        $eligibleDonors[] = $u;

        $opts = array();
        foreach ($higher as $hc) {
            $opts[] = array(
                'id'         => (int) $hc['id'],
                'name'       => $hc['name'],
                'target_kes' => (int) $hc['target_fee_kes'],
                'diff_kes'   => (int) $hc['difference_kes'],
                'rate_short' => money_short($hc['price_cents']),
            );
        }
        $donorOptionsJson[(string) $u['id']] = array(
            'current_name' => $cur ? $cur['name'] : '--',
            'paid_kes'     => (int) $paid,
            'options'      => $opts,
        );
    }

    $counts['approved']  = (int) scalar('SELECT COUNT(*) FROM category_upgrades WHERE status = "approved"', array(), 0);
    $counts['completed'] = (int) scalar('SELECT COUNT(*) FROM category_upgrades WHERE status = "completed"', array(), 0);
    $counts['cancelled'] = (int) scalar('SELECT COUNT(*) FROM category_upgrades WHERE status = "cancelled"', array(), 0);
    $counts['all']       = $counts['approved'] + $counts['completed'] + $counts['cancelled'];
    $collectedKes        = (int) scalar(
        'SELECT COALESCE(SUM(difference_kes), 0) FROM category_upgrades WHERE status = "completed"',
        array(), 0
    );

    $where  = array();
    $params = array();
    if ($status !== 'all') {
        $where[]  = 'cu.status = ?';
        $params[] = $status;
    }
    if ($search !== '') {
        $where[] = '(cu.reference LIKE ? OR usr.full_name LIKE ? OR usr.username LIKE ? OR usr.email LIKE ? OR p.reference LIKE ?)';
        $like    = '%' . $search . '%';
        $params  = array_merge($params, array($like, $like, $like, $like, $like));
    }
    $sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $rows = all(
        'SELECT cu.*,
                usr.full_name, usr.username, usr.email, usr.phone,
                fc.name AS from_name, fc.price_cents AS from_price_cents,
                tc.name AS to_name,   tc.price_cents AS to_price_cents,
                p.reference AS payment_reference, p.status AS payment_status,
                p.mpesa_receipt,
                au.full_name AS approved_by_name
           FROM category_upgrades cu
           JOIN users usr      ON usr.id = cu.user_id
           JOIN categories fc  ON fc.id = cu.from_category_id
           JOIN categories tc  ON tc.id = cu.to_category_id
           LEFT JOIN payments p ON p.id = cu.payment_id
           LEFT JOIN users au   ON au.id = cu.approved_by
          ' . $sqlWhere . '
          ORDER BY cu.id DESC
          LIMIT 200',
        $params
    );
}
?>

<?php if (!$hasSchema): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    <strong>Database update needed.</strong> Import <code>sql/migrations/010_category_upgrades.sql</code>
    (or re-open <code>install.php</code>) before approving category upgrades.
  </div>
<?php endif; ?>

<div class="kpis">
  <div class="kpi kpi--navy">
    <span class="kpi__label">Ready to upgrade</span>
    <span class="kpi__value"><?= count($eligibleDonors) ?></span>
    <span class="kpi__note">Paid donors below top category</span>
  </div>
  <div class="kpi kpi--gold">
    <span class="kpi__label">Awaiting top-up</span>
    <span class="kpi__value"><?= (int) $counts['approved'] ?></span>
    <span class="kpi__note">Approved upgrades awaiting payment</span>
  </div>
  <div class="kpi kpi--ok">
    <span class="kpi__label">Completed upgrades</span>
    <span class="kpi__value"><?= (int) $counts['completed'] ?></span>
    <span class="kpi__note">Switched to higher tier</span>
  </div>
  <div class="kpi kpi--ok">
    <span class="kpi__label">Top-up fees collected</span>
    <span class="kpi__value">KES <?= number_format($collectedKes) ?></span>
    <a href="<?= e(url('admin/payments.php')) ?>">View fee ledger</a>
  </div>
</div>

<?php if ($hasSchema): ?>
  <div class="panel" style="margin-bottom:1.5rem">
    <div class="panel__head">
      <div>
        <h2>Approve a donor for a higher category</h2>
        <div class="muted" style="font-size:.84rem">
          Choose a registered, paid donor and the higher category they can move into. They receive an SMS
          and email congratulating them and stating only the fee difference to top up.
        </div>
      </div>
    </div>
    <div class="panel__body">
      <?php if (!$eligibleDonors): ?>
        <div class="callout callout--info" style="margin:0">
          No paid donors currently qualify for a new upgrade (either none have completed initial
          registration payment yet, every eligible donor already has an open upgrade waiting for top-up,
          or they are already on the highest active tier).
        </div>
      <?php else: ?>
        <?php
          $selectedDonor = $eligibleDonors[0];
          foreach ($eligibleDonors as $ed) {
              if ((int) $ed['id'] === $preUid) {
                  $selectedDonor = $ed;
                  break;
              }
          }
          $selUid = (int) $selectedDonor['id'];
        ?>
        <form method="post" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="approve">

          <div class="grid grid--2" style="gap:1rem">
            <div class="field" style="margin:0">
              <label class="label" for="upg-user">Registered &amp; paid donor</label>
              <select class="select" id="upg-user" name="user_id" required>
                <?php foreach ($eligibleDonors as $ed): ?>
                  <option value="<?= (int) $ed['id'] ?>"<?= (int) $ed['id'] === $selUid ? ' selected' : '' ?>>
                    <?= e($ed['full_name']) ?> (@<?= e($ed['username']) ?>) &mdash;
                    Current: <?= e($ed['_cur_cat'] ? $ed['_cur_cat']['name'] : '--') ?>
                    (paid <?= e(kes($ed['_paid_kes'])) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field" style="margin:0">
              <label class="label" for="upg-cat">Target higher category</label>
              <select class="select" id="upg-cat" name="to_category_id" required>
                <?php foreach ($selectedDonor['_higher'] as $hc): ?>
                  <option value="<?= (int) $hc['id'] ?>">
                    <?= e($hc['name']) ?> &mdash; Top-up <?= e(kes($hc['difference_kes'])) ?>
                    (new fee <?= e(kes($hc['target_fee_kes'])) ?> &middot; <?= e(money_short($hc['price_cents'])) ?>/collection)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div id="upg-preview" class="callout callout--info" style="margin:.2rem 0 0">
            <?php $firstOpt = $selectedDonor['_higher'][0]; ?>
            <strong>Preview:</strong>
            Current category <strong><?= e($selectedDonor['_cur_cat']['name']) ?></strong>
            (paid credit <strong><?= e(kes($selectedDonor['_paid_kes'])) ?></strong>)
            &rarr; <strong><?= e($firstOpt['name']) ?></strong>
            (new fee <strong><?= e(kes($firstOpt['target_fee_kes'])) ?></strong>).
            Top-up due: <strong><?= e(kes($firstOpt['difference_kes'])) ?></strong>.
          </div>

          <div class="field" style="margin:0">
            <label class="label" for="upg-note">Internal note (optional)</label>
            <input class="input" id="upg-note" name="note" maxlength="500"
                   placeholder="Reason or clinical clearance note for this upgrade approval">
          </div>

          <div class="btn-row" style="justify-content:space-between;align-items:center">
            <span class="muted" style="font-size:.82rem">
              Approving immediately sends an SMS, email, and portal notification to the donor with the top-up amount.
            </span>
            <button class="btn" type="submit" data-busy="Approving & notifying...">
              Approve upgrade &amp; notify donor
            </button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="panel">
  <div class="panel__head">
    <div class="tabs" style="margin:0">
      <?php foreach (array(
          'approved'  => 'Awaiting top-up',
          'completed' => 'Completed',
          'cancelled' => 'Cancelled',
          'all'       => 'All',
      ) as $k => $lbl): ?>
        <a class="tab<?= $status === $k ? ' is-active' : '' ?>"
           href="<?= e(url('admin/upgrades.php?status=' . $k . ($search !== '' ? '&q=' . urlencode($search) : ''))) ?>">
          <?= e($lbl) ?> <span class="tab__count"><?= (int) $counts[$k] ?></span>
        </a>
      <?php endforeach; ?>
    </div>

    <form method="get" style="display:flex;gap:.45rem;align-items:center">
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <input class="input" type="search" name="q" value="<?= e($search) ?>"
             placeholder="Search donor or VX-UPG ref..." style="width:220px">
      <button class="btn btn--sm btn--outline" type="submit">Filter</button>
    </form>
  </div>

  <?php if (!$rows): ?>
    <div class="panel__body">
      <p class="empty">No category upgrades match this view yet.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Donor &amp; Ref</th>
            <th>Category upgrade</th>
            <th>Top-up math</th>
            <th>Payment</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td>
                <div class="person">
                  <span class="avatar-sm"><?= e(strtoupper(substr($r['full_name'], 0, 1))) ?></span>
                  <div>
                    <div class="person__name">
                      <a href="<?= e(url('admin/donor.php?id=' . (int) $r['user_id'])) ?>"><?= e($r['full_name']) ?></a>
                    </div>
                    <div class="person__meta">
                      <code><?= e($r['reference']) ?></code>
                      &middot; <?= e(fmt_date($r['approved_at'], 'j M Y')) ?>
                    </div>
                  </div>
                </div>
              </td>
              <td>
                <div>
                  <span class="muted"><?= e($r['from_name']) ?></span>
                  &rarr; <strong><?= e($r['to_name']) ?></strong>
                </div>
                <div class="muted" style="font-size:.78rem">
                  <?= e(money($r['to_price_cents'])) ?>/collection
                </div>
              </td>
              <td class="mono-sm">
                <strong><?= e(kes($r['difference_kes'])) ?></strong>
                <div class="muted" style="font-size:.76rem">
                  <?= e(kes($r['target_fee_kes'])) ?> &minus; <?= e(kes($r['paid_so_far_kes'])) ?> paid
                </div>
              </td>
              <td>
                <?php if ($r['payment_reference']): ?>
                  <a class="mono-sm" href="<?= e(url('admin/payments.php?q=' . urlencode($r['payment_reference']))) ?>">
                    <?= e($r['payment_reference']) ?>
                  </a>
                  <div style="margin-top:.2rem"><?= badge($r['payment_status']) ?></div>
                <?php else: ?>
                  <span class="muted">--</span>
                <?php endif; ?>
              </td>
              <td>
                <?= badge($r['status']) ?>
                <?php if (!empty($r['note'])): ?>
                  <div class="muted" style="font-size:.76rem;max-width:190px;margin-top:.2rem"><?= e($r['note']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <div class="btn-row" style="gap:.35rem">
                  <?php if ($r['status'] === 'approved'): ?>
                    <form method="post" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="resend">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <button class="btn btn--sm btn--outline" type="submit" data-busy="Sending...">Resend notice</button>
                    </form>
                    <form method="post" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="cancel">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <button class="btn btn--sm btn--ghost" type="submit"
                              data-confirm="Cancel this approved upgrade and its unpaid top-up payment?">
                        Cancel
                      </button>
                    </form>
                  <?php else: ?>
                    <a class="btn btn--sm btn--ghost" href="<?= e(url('admin/donor.php?id=' . (int) $r['user_id'])) ?>">
                      Profile
                    </a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($eligibleDonors): ?>
<script>
(function () {
  'use strict';
  var data = <?= json_encode($donorOptionsJson) ?>;
  var uSel = document.getElementById('upg-user');
  var cSel = document.getElementById('upg-cat');
  var prev = document.getElementById('upg-preview');
  if (!uSel || !cSel || !prev) { return; }

  function fmtKes(n) {
    return 'KES ' + Number(n || 0).toLocaleString();
  }

  function renderPreview() {
    var d = data[uSel.value];
    if (!d || !d.options || !d.options.length) { prev.textContent = ''; return; }
    var opt = d.options[0];
    for (var i = 0; i < d.options.length; i++) {
      if (String(d.options[i].id) === String(cSel.value)) { opt = d.options[i]; break; }
    }
    prev.innerHTML = '<strong>Preview:</strong> Current category <strong>' + d.current_name
      + '</strong> (paid credit <strong>' + fmtKes(d.paid_kes) + '</strong>) &rarr; <strong>'
      + opt.name + '</strong> (new fee <strong>' + fmtKes(opt.target_kes)
      + '</strong>). Top-up due: <strong>' + fmtKes(opt.diff_kes) + '</strong>.';
  }

  uSel.addEventListener('change', function () {
    var d = data[uSel.value];
    cSel.innerHTML = '';
    if (d && d.options) {
      d.options.forEach(function (opt) {
        var o = document.createElement('option');
        o.value = String(opt.id);
        o.textContent = opt.name + ' — Top-up ' + fmtKes(opt.diff_kes)
          + ' (new fee ' + fmtKes(opt.target_kes) + ' · ' + opt.rate_short + '/collection)';
        cSel.appendChild(o);
      });
    }
    renderPreview();
  });

  cSel.addEventListener('change', renderPreview);
}());
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/_footer.php'; ?>

