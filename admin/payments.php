<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Registration Fees';
$pageSubtitle = 'M-Pesa payments collected from applicants';

if (is_post()) {
    require_admin();
    csrf_verify();
    $pid = (int) input('payment_id');

    try {
        $action = input('action');

        if ($action === 'recheck') {
            payment_reconcile($pid, $note);
            flash('info', e($note));

        } elseif ($action === 'confirm') {
            require_super_admin();
            $receipt = trim(input('receipt'));
            if ($receipt === '') {
                throw new RuntimeException('Enter the M-Pesa receipt number you are confirming against.');
            }
            $payment = payment_find($pid);
            if (!$payment) {
                throw new RuntimeException('Payment not found.');
            }
            if ($payment['status'] === 'paid') {
                throw new RuntimeException('That payment is already settled.');
            }
            payment_mark_paid($pid, $receipt, null, current_user()['id']);
            flash('success', 'Payment marked as received against receipt ' . e($receipt)
                . '. The applicant has been notified and their application released for review.');

        } elseif ($action === 'waive') {
            require_super_admin();
            $payment = payment_find($pid);
            if (!$payment) {
                throw new RuntimeException('Payment not found.');
            }
            if ($payment['status'] === 'paid') {
                throw new RuntimeException('That payment is already settled.');
            }
            payment_mark_paid($pid, 'WAIVED', null, current_user()['id']);
            audit('payment.waived', 'payment', $pid);
            flash('success', 'Fee waived. The application has been released for review.');

        } elseif ($action === 'cancel') {
            payment_mark_failed($pid, 1032, 'Cancelled by staff');
            flash('success', 'Payment marked as cancelled.');
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/payments.php' . (query('status', '') !== '' ? '?status=' . urlencode(query('status', '')) : ''));
}

require_once __DIR__ . '/_header.php';

payments_expire_stale();

$status = query('status', '');
$search = query('q', '');
$page   = max(1, (int) query('page', 1));

$where  = array('1=1');
$params = array();

if ($status === 'open') {
    $where[] = 'p.status IN ("pending","processing")';
} elseif ($status === 'problem') {
    $where[] = 'p.status IN ("failed","cancelled","expired")';
} elseif (in_array($status, array('paid', 'pending', 'processing', 'failed', 'cancelled', 'expired'), true)) {
    $where[]  = 'p.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where[] = '(u.full_name LIKE ? OR u.username LIKE ? OR p.reference LIKE ? OR p.mpesa_receipt LIKE ? OR p.msisdn LIKE ?)';
    $like    = '%' . $search . '%';
    $params  = array_merge($params, array($like, $like, $like, $like, $like));
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM payments p JOIN users u ON u.id = p.user_id WHERE ' . $whereSql,
    $params, 0);
$pg = paginate($total, 25, $page);

$rows = all(
    'SELECT p.*, u.full_name, u.username, u.email, c.name AS category_name
       FROM payments p
       JOIN users u ON u.id = p.user_id
       LEFT JOIN categories c ON c.id = p.category_id
      WHERE ' . $whereSql . '
      ORDER BY FIELD(p.status, "processing","pending","failed","expired","cancelled","paid"), p.id DESC
      LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'],
    $params);

$stats  = payment_stats();
$reason = mpesa_unavailable_reason();
?>

<?php if ($reason): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    <strong>M-Pesa is not live yet.</strong> <?= e($reason) ?>
    <div class="mt-1" style="font-size:.85rem">
      Applicants cannot pay until this is fixed. Fill in the <code>MPESA_*</code> values in
      <code>includes/config.php</code>, and whitelist
      <code><?= e(mpesa_callback_url()) ?></code> in the Daraja portal.
    </div>
  </div>
<?php else: ?>
  <div class="callout callout--ok" style="margin-bottom:1.3rem">
    <strong>M-Pesa is live</strong> on the <?= e(MPESA_ENV) ?> environment, shortcode
    <code><?= e(MPESA_SHORTCODE) ?></code>. Callback:
    <code><?= e(mpesa_callback_url()) ?></code>
  </div>
<?php endif; ?>

<div class="kpis">
  <div class="kpi kpi--ok">
    <span class="kpi__label">Collected</span>
    <span class="kpi__value">KES <?= number_format($stats['collected_kes']) ?></span>
    <span class="kpi__note"><?= (int) $stats['paid_count'] ?> payments received</span>
  </div>
  <div class="kpi kpi--gold">
    <span class="kpi__label">Today</span>
    <span class="kpi__value">KES <?= number_format($stats['today_kes']) ?></span>
    <span class="kpi__note">Settled since midnight UTC</span>
  </div>
  <div class="kpi kpi--warn">
    <span class="kpi__label">Awaiting payment</span>
    <span class="kpi__value"><?= (int) $stats['pending_count'] ?></span>
    <a href="<?= e(url('admin/payments.php?status=open')) ?>">See them</a>
  </div>
  <div class="kpi kpi--bad">
    <span class="kpi__label">Failed or cancelled</span>
    <span class="kpi__value"><?= (int) $stats['failed_count'] ?></span>
    <a href="<?= e(url('admin/payments.php?status=problem')) ?>">Review</a>
  </div>
</div>

<?php $unpaidCnt = fee_reminder_count(); ?>
<?php if ($unpaidCnt > 0): ?>
  <div class="callout" style="margin-bottom:1.3rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap">
    <div>
      <strong><?= (int) $unpaidCnt ?> registered donor<?= $unpaidCnt === 1 ? '' : 's' ?></strong>
      ha<?= $unpaidCnt === 1 ? 's' : 've' ?> not yet completed registration payment.
      Send SMS &amp; email reminders stating their KES benefit at the live exchange rate.
    </div>
    <a class="btn btn--sm" href="<?= e(url('admin/fee-reminders.php')) ?>">Send reminders at once</a>
  </div>
<?php endif; ?>

<div class="tabs">
  <a href="<?= e(url('admin/payments.php')) ?>"<?= $status === '' ? ' class="is-active"' : '' ?>>All</a>
  <a href="<?= e(url('admin/payments.php?status=open')) ?>"<?= $status === 'open' ? ' class="is-active"' : '' ?>>Awaiting payment</a>
  <a href="<?= e(url('admin/payments.php?status=paid')) ?>"<?= $status === 'paid' ? ' class="is-active"' : '' ?>>Paid</a>
  <a href="<?= e(url('admin/payments.php?status=problem')) ?>"<?= $status === 'problem' ? ' class="is-active"' : '' ?>>Failed</a>
</div>

<div class="panel">
  <form class="filters" method="get" action="<?= e(url('admin/payments.php')) ?>">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="field">
      <label class="label" for="q">Search</label>
      <input class="input" type="search" id="q" name="q" value="<?= e($search) ?>"
             placeholder="Name, reference, M-Pesa receipt or phone">
    </div>
    <button class="btn btn--sm" type="submit">Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/payments.php?status=' . urlencode($status))) ?>">Clear</a>
    <?php endif; ?>
  </form>

  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Applicant</th><th>Programme</th><th>Phone</th>
            <th class="num">Amount</th><th>M-Pesa receipt</th><th>Status</th><th class="num">Action</th>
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
                    <div class="person__meta"><code><?= e($r['reference']) ?></code>
                      &middot; <?= e(fmt_date($r['created_at'], 'j M Y')) ?></div>
                  </div>
                </div>
              </td>
              <td><?= e($r['category_name'] ? $r['category_name'] : '--') ?></td>
              <td class="mono-sm"><?= e(msisdn_display($r['msisdn'])) ?></td>
              <td class="num"><strong>KES <?= number_format((int) $r['amount_kes']) ?></strong></td>
              <td>
                <?php if ($r['mpesa_receipt']): ?>
                  <code class="mono-sm"><?= e($r['mpesa_receipt']) ?></code>
                <?php else: ?>
                  <span class="muted">&mdash;</span>
                <?php endif; ?>
                <?php if ($r['result_desc'] && $r['status'] !== 'paid'): ?>
                  <span class="table__sub"><?= e(excerpt($r['result_desc'], 54)) ?></span>
                <?php endif; ?>
              </td>
              <td><?= badge($r['status']) ?>
                <?php if ((int) $r['attempts'] > 1): ?>
                  <span class="table__sub"><?= (int) $r['attempts'] ?> attempts</span>
                <?php endif; ?>
              </td>
              <td class="num">
                <div class="table__actions">
                  <?php if ($r['status'] !== 'paid'): ?>
                    <?php if (!empty($r['checkout_request_id'])): ?>
                      <form method="post" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="recheck">
                        <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                        <button class="btn btn--sm btn--outline" type="submit">Ask Safaricom</button>
                      </form>
                    <?php endif; ?>
                    <?php if (is_super_admin()): ?>
                      <button class="btn btn--sm btn--ghost" type="button"
                              onclick="document.getElementById('settle-<?= (int) $r['id'] ?>').classList.toggle('hidden')">
                        Settle
                      </button>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="mono-sm"><?= e(fmt_date($r['paid_at'], 'j M, g:i A')) ?></span>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
            <?php if ($r['status'] !== 'paid' && is_super_admin()): ?>
              <tr id="settle-<?= (int) $r['id'] ?>" class="hidden">
                <td colspan="7" style="background-color:var(--bg-tint)">
                  <div style="display:flex;gap:1.4rem;flex-wrap:wrap;align-items:flex-end">
                    <form method="post" style="display:flex;gap:.5rem;align-items:flex-end">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="confirm">
                      <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                      <div class="field" style="margin:0">
                        <label class="label" style="font-size:.72rem">Confirm against M-Pesa receipt</label>
                        <input class="input" type="text" name="receipt" placeholder="e.g. SJK3XY9Z1Q" required
                               style="padding-block:.4rem;font-size:.85rem">
                      </div>
                      <button class="btn btn--sm btn--ok" type="submit"
                              data-confirm="Only do this after you have seen the money in your M-Pesa statement. Confirm?">
                        Mark received
                      </button>
                    </form>

                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="waive">
                      <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                      <button class="btn btn--sm btn--ghost" type="submit"
                              data-confirm="Waive this fee and let the application through without payment?">
                        Waive the fee
                      </button>
                    </form>

                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="cancel">
                      <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                      <button class="btn btn--sm btn--ghost" type="submit"
                              data-confirm="Mark this payment attempt as cancelled?">Cancel</button>
                    </form>
                  </div>
                  <p class="hint" style="margin-top:.6rem">
                    <strong>Ask Safaricom</strong> queries the live transaction status and settles the
                    record automatically &mdash; always try that first. Only confirm by hand when you
                    have verified the money against your own M-Pesa statement.
                  </p>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php render_pagination($pg, 'payments.php'); ?>
    <div class="panel__foot muted">
      Showing <?= (int) $pg['from'] ?>&ndash;<?= (int) $pg['to'] ?> of <?= (int) $pg['total'] ?> payments.
      Every callback Safaricom sends is written to <code>storage/logs/mpesa-callback.log</code>.
    </div>
  <?php else: ?>
    <div class="empty">
      <h3>No payments here</h3>
      <p>Registration fees appear once applicants start submitting applications to packages
         that carry a fee.</p>
      <p class="mt-2"><a class="btn btn--sm" href="<?= e(url('admin/categories.php')) ?>">Set the fees</a></p>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
