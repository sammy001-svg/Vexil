<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Payouts';
$pageSubtitle = 'Withdrawal requests from donors';

if (is_post()) {
    require_admin();
    csrf_verify();
    $pid = (int) input('payout_id');

    try {
        $action = input('action');
        if ($action === 'pay') {
            payout_mark_paid($pid, input('notes'));
            flash('success', 'Payout marked as sent. A receipt has been emailed to the donor.');
        } elseif (in_array($action, array('approved', 'rejected'), true)) {
            payout_set_status($pid, $action, input('notes'));
            flash('success', 'Payout marked as ' . $action . '.');
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/payouts.php');
}

require_once __DIR__ . '/_header.php';

$status = query('status', 'requested');
$page   = max(1, (int) query('page', 1));

$where  = array('1=1');
$params = array();
if (in_array($status, array('requested', 'approved', 'paid', 'rejected'), true)) {
    $where[]  = 'p.status = ?';
    $params[] = $status;
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM payouts p WHERE ' . $whereSql, $params, 0);
$pg    = paginate($total, 25, $page);

$rows = all(
    'SELECT p.*, u.full_name, u.username, u.email, u.phone, u.role, c.name AS category_name
       FROM payouts p
       JOIN users u ON u.id = p.user_id
       LEFT JOIN categories c ON c.id = u.category_id
      WHERE ' . $whereSql . '
      ORDER BY FIELD(p.status, "requested","approved","paid","rejected"), p.id DESC
      LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'],
    $params);

$counts = array();
foreach (array('requested', 'approved', 'paid', 'rejected') as $k) {
    $counts[$k] = (int) scalar('SELECT COUNT(*) FROM payouts WHERE status = ?', array($k), 0);
}
$owed = (int) scalar('SELECT COALESCE(SUM(amount_cents),0) FROM payouts WHERE status IN ("requested","approved")', array(), 0);
?>

<div class="kpis">
  <div class="kpi kpi--bad">
    <span class="kpi__label">Awaiting processing</span>
    <span class="kpi__value"><?= $counts['requested'] + $counts['approved'] ?></span>
    <span class="kpi__note"><?= e(money($owed)) ?> requested</span>
  </div>
  <div class="kpi kpi--ok">
    <span class="kpi__label">Paid to date</span>
    <span class="kpi__value">
      <?= e(money_short((int) scalar('SELECT COALESCE(SUM(amount_cents),0) FROM payouts WHERE status = "paid"', array(), 0))) ?>
    </span>
    <span class="kpi__note"><?= $counts['paid'] ?> payments sent</span>
  </div>
  <div class="kpi kpi--navy">
    <span class="kpi__label">Minimum withdrawal</span>
    <span class="kpi__value"><?= e(money((int) setting('min_payout_cents', 5000))) ?></span>
    <a href="<?= e(url('admin/settings.php')) ?>">Change in settings</a>
  </div>
</div>

<div class="tabs">
  <?php foreach (array('requested' => 'Requested', 'approved' => 'Approved',
                       'paid' => 'Paid', 'rejected' => 'Rejected') as $k => $label): ?>
    <a href="<?= e(url('admin/payouts.php?status=' . $k)) ?>"<?= $status === $k ? ' class="is-active"' : '' ?>>
      <?= e($label) ?> (<?= $counts[$k] ?>)
    </a>
  <?php endforeach; ?>
  <a href="<?= e(url('admin/payouts.php?status=all')) ?>"<?= $status === 'all' ? ' class="is-active"' : '' ?>>All</a>
</div>

<div class="panel">
  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Reference</th><th>Donor</th><th>Method / destination</th>
            <th class="num">Amount</th><th class="num">Available</th><th>Status</th><th class="num">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r):
            $b = balances($r['user_id']); ?>
            <tr>
              <td><code class="mono-sm"><?= e($r['reference']) ?></code>
                  <span class="table__sub"><?= e(fmt_date($r['created_at'], 'j M Y')) ?></span></td>
              <td>
                <div class="person">
                  <span class="avatar-sm"><?= e(strtoupper(substr($r['full_name'], 0, 1))) ?></span>
                  <div>
                    <div class="person__name">
                      <a href="<?= e(url($r['role'] === 'marketer' ? 'admin/marketers.php?view=' . (int) $r['user_id'] : 'admin/donor.php?id=' . (int) $r['user_id'])) ?>"><?= e($r['full_name']) ?></a>
                    </div>
                    <div class="person__meta"><?= e($r['role'] === 'marketer' ? 'Marketer' : ($r['category_name'] ?: 'No programme')) ?></div>
                  </div>
                </div>
              </td>
              <td>
                <span class="table__primary"><?= e(payout_method_label($r['method'])) ?></span>
                <span class="table__sub"><?= e($r['destination']) ?></span>
                <?php
                // Staff paying an open payout need the full details, account
                // number included - without them a bank transfer cannot be
                // made. They come from the copy frozen when the donor asked,
                // so later edits cannot redirect this payment. Closed payouts
                // show only the summary above.
                $payee = null; $payeeIsCurrent = false;
                if (in_array($r['status'], array('requested', 'approved'), true)) {
                    $payee = payout_payee_read($r);
                    if ($payee === null) {
                        // Requested before payouts froze their details: fall back
                        // to what the donor has on file now, and say so.
                        $pu = one('SELECT * FROM users WHERE id = ?', array((int) $r['user_id']));
                        $cur = $pu ? payout_payee($pu, $r['method']) : null;
                        if ($cur) { $payee = $cur[1]; $payeeIsCurrent = true; }
                    }
                }
                ?>
                <?php if ($payee): ?>
                  <details class="payee">
                    <summary>Payment details<?= $payeeIsCurrent ? ' (current, not as requested)' : '' ?></summary>
                    <dl>
                      <?php if ($payee['method'] === 'paypal'): ?>
                        <dt>PayPal</dt><dd class="mono-sm"><?= e($payee['email']) ?></dd>
                      <?php elseif ($payee['method'] === 'mpesa'): ?>
                        <dt>M-Pesa name</dt><dd><?= e($payee['name']) ?></dd>
                        <dt>Phone</dt><dd class="mono-sm"><?= e(msisdn_display($payee['phone'])) ?></dd>
                      <?php else: ?>
                        <dt>Name</dt><dd><?= e($payee['account_name']) ?></dd>
                        <dt>Bank</dt><dd><?= e($payee['bank_name']) ?><?= $payee['branch'] !== '' ? ', ' . e($payee['branch']) : '' ?></dd>
                        <dt>Account</dt><dd class="mono-sm"><?= e($payee['account']) ?></dd>
                        <?php if ($payee['swift'] !== ''): ?><dt>SWIFT</dt><dd class="mono-sm"><?= e($payee['swift']) ?></dd><?php endif; ?>
                      <?php endif; ?>
                    </dl>
                  </details>
                <?php elseif (in_array($r['status'], array('requested', 'approved'), true)): ?>
                  <span class="table__sub" style="color:var(--warn)">No payment details on file &mdash; confirm them with the donor.</span>
                <?php endif; ?>
              </td>
              <td class="num"><strong><?= e(money($r['amount_cents'])) ?></strong></td>
              <td class="num"><?= e(money($b['available'])) ?></td>
              <td><?= badge($r['status']) ?></td>
              <td class="num">
                <?php if (in_array($r['status'], array('requested', 'approved'), true)): ?>
                  <div class="table__actions">
                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="pay">
                      <input type="hidden" name="payout_id" value="<?= (int) $r['id'] ?>">
                      <button class="btn btn--sm btn--ok" type="submit"
                              data-confirm="Confirm you have sent <?= e(money($r['amount_cents'])) ?> to <?= e($r['destination']) ?>. The donor will be emailed a receipt.">
                        Mark as sent
                      </button>
                    </form>
                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="rejected">
                      <input type="hidden" name="payout_id" value="<?= (int) $r['id'] ?>">
                      <button class="btn btn--sm btn--ghost" type="submit"
                              data-confirm="Reject this withdrawal request?">Reject</button>
                    </form>
                  </div>
                <?php else: ?>
                  <span class="mono-sm"><?= $r['processed_at'] ? e(fmt_date($r['processed_at'])) : '&mdash;' ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($pg, 'payouts.php'); ?>
    <div class="panel__foot muted">
      Marking a payout as sent writes a debit against the donor's available balance and emails a receipt.
      Send the money through your bank or M-Pesa first, then record it here.
    </div>
  <?php else: ?>
    <div class="empty">
      <h3>Nothing to process</h3>
      <p>Withdrawal requests from donors will appear here.</p>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
