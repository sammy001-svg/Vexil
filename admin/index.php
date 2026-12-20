<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Dashboard';
$pageSubtitle = 'Donor programme at a glance';

require_once __DIR__ . '/_header.php';

$s = admin_stats();

$recentApps = all(
    'SELECT a.id, a.reference, a.status, a.created_at, c.name AS category_name, c.price_cents,
            u.full_name, u.username, u.email
       FROM applications a
       JOIN categories c ON c.id = a.category_id
       JOIN users u      ON u.id = a.user_id
      ORDER BY a.id DESC LIMIT 8');

$upcoming = all(
    'SELECT ap.*, u.full_name, u.username, c.name AS category_name
       FROM appointments ap
       JOIN users u ON u.id = ap.user_id
       LEFT JOIN categories c ON c.id = ap.category_id
      WHERE ap.status = "scheduled" AND ap.session_date >= CURDATE()
      ORDER BY ap.session_date ASC LIMIT 8');

$byCategory = all(
    'SELECT c.name, c.price_cents,
            COUNT(u.id) AS donors
       FROM categories c
       LEFT JOIN users u ON u.category_id = c.id AND u.donor_status = "approved"
      GROUP BY c.id ORDER BY c.sort_order ASC');
?>

<div class="kpis">
  <div class="kpi kpi--warn">
    <span class="kpi__label">Awaiting review</span>
    <span class="kpi__value"><?= (int) $s['apps_pending'] ?></span>
    <a href="<?= e(url('admin/applications.php?status=pending')) ?>">Review applications</a>
  </div>
  <div class="kpi kpi--ok">
    <span class="kpi__label">Enrolled donors</span>
    <span class="kpi__value"><?= (int) $s['donors_approved'] ?></span>
    <span class="kpi__note"><?= (int) $s['donors_total'] ?> registered in total</span>
  </div>
  <div class="kpi">
    <span class="kpi__label">Upcoming sessions</span>
    <span class="kpi__value"><?= (int) $s['sessions_upcoming'] ?></span>
    <a href="<?= e(url('admin/sessions.php')) ?>">Open the calendar</a>
  </div>
  <div class="kpi kpi--bad">
    <span class="kpi__label">Payouts to process</span>
    <span class="kpi__value"><?= (int) $s['payouts_pending'] ?></span>
    <a href="<?= e(url('admin/payouts.php')) ?>">Process payouts</a>
  </div>
  <div class="kpi kpi--navy">
    <span class="kpi__label">Pending liability</span>
    <span class="kpi__value"><?= e(money_short($s['liability_pending'])) ?></span>
    <span class="kpi__note">Credited for booked sessions</span>
  </div>
  <div class="kpi kpi--gold">
    <span class="kpi__label">Owed to donors</span>
    <span class="kpi__value"><?= e(money_short($s['liability_avail'])) ?></span>
    <span class="kpi__note"><?= e(money_short($s['paid_total'])) ?> paid out to date</span>
  </div>
  <?php $fees = payment_stats(); $unpaidCnt = fee_reminder_count(); ?>
  <div class="kpi kpi--ok">
    <span class="kpi__label">Fees collected</span>
    <span class="kpi__value">KES <?= number_format($fees['collected_kes']) ?></span>
    <a href="<?= e(url('admin/payments.php')) ?>"><?= (int) $fees['pending_count'] ?> still awaiting payment</a>
  </div>
  <div class="kpi kpi--warn">
    <span class="kpi__label">Unpaid registrations</span>
    <span class="kpi__value"><?= (int) $unpaidCnt ?></span>
    <a href="<?= e(url('admin/fee-reminders.php')) ?>">Notify via SMS &amp; email</a>
  </div>
</div>

<div class="admin-cols">

  <div class="panel">
    <div class="panel__head">
      <h2>Latest applications</h2>
      <a href="<?= e(url('admin/applications.php')) ?>" style="font-size:.85rem">See all</a>
    </div>
    <?php if ($recentApps): ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr><th>Donor</th><th>Category</th><th class="num">Rate</th><th>Submitted</th><th>Status</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($recentApps as $a):
              $ini = strtoupper(substr($a['full_name'], 0, 1)); ?>
              <tr>
                <td>
                  <div class="person">
                    <span class="avatar-sm"><?= e($ini) ?></span>
                    <div>
                      <div class="person__name"><?= e($a['full_name']) ?></div>
                      <div class="person__meta"><?= e($a['reference']) ?></div>
                    </div>
                  </div>
                </td>
                <td><?= e($a['category_name']) ?></td>
                <td class="num"><?= e(money_short($a['price_cents'])) ?></td>
                <td><?= e(fmt_date($a['created_at'])) ?></td>
                <td><?= badge($a['status']) ?></td>
                <td class="num">
                  <a class="btn btn--sm btn--outline" href="<?= e(url('admin/application.php?id=' . (int) $a['id'])) ?>">Open</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="empty"><h3>No applications yet</h3><p>They will appear here as donors apply.</p></div>
    <?php endif; ?>
  </div>

  <div>
    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head">
        <h2>Next collection sessions</h2>
        <a href="<?= e(url('admin/sessions.php')) ?>" style="font-size:.85rem">All</a>
      </div>
      <?php if ($upcoming): ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Date</th><th>Donor</th></tr></thead>
            <tbody>
              <?php foreach ($upcoming as $u): ?>
                <tr>
                  <td>
                    <span class="table__primary"><?= e(fmt_date($u['session_date'], 'j M')) ?></span>
                    <span class="table__sub"><?= e(fmt_time($u['session_time'])) ?> EAT</span>
                  </td>
                  <td>
                    <span class="table__primary"><?= e($u['full_name']) ?></span>
                    <span class="table__sub"><?= e($u['category_name'] ?: 'No category') ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty"><p>No sessions scheduled.</p></div>
      <?php endif; ?>
    </div>

    <div class="panel">
      <div class="panel__head">
        <h2>Donors by category</h2>
        <a href="<?= e(url('admin/categories.php')) ?>" style="font-size:.85rem">Edit prices</a>
      </div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Category</th><th class="num">Rate</th><th class="num">Enrolled</th></tr></thead>
          <tbody>
            <?php foreach ($byCategory as $c): ?>
              <tr>
                <td class="table__primary"><?= e($c['name']) ?></td>
                <td class="num"><?= e(money_short($c['price_cents'])) ?></td>
                <td class="num"><?= (int) $c['donors'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php if ($s['messages_unread'] > 0): ?>
  <div class="callout callout--warn" style="margin-top:1.4rem">
    <strong><?= (int) $s['messages_unread'] ?> unread website
    enquir<?= $s['messages_unread'] === 1 ? 'y' : 'ies' ?>.</strong>
    <a href="<?= e(url('admin/messages.php')) ?>">Read them</a>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/_footer.php'; ?>
