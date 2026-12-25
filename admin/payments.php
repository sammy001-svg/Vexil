<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Registration Fees';
$pageSubtitle = 'M-Pesa STK Push and manual Paybill payments from applicants';

if (is_post()) {
    require_admin();
    csrf_verify();
    $pid = (int) input('payment_id');

    try {
        $action = input('action');

        if ($action === 'recheck') {
            payment_reconcile($pid, $note);
            flash('info', e($note));

        } elseif ($action === 'manual_recheck') {
            if (!manual_pay_installed()) {
                throw new RuntimeException('Manual payment migration is not installed yet.');
            }
            if (manual_payment_recheck($pid)) {
                flash('success', 'Safaricom confirmed this Paybill payment. The applicant has been notified and released for review.');
            } else {
                flash('info', 'No matching Safaricom C2B confirmation found yet for that code.');
            }

        } elseif ($action === 'manual_verify') {
            require_super_admin();
            manual_payment_verify($pid, current_user()['id']);
            flash('success', 'Paybill code verified against statement. Applicant notified and application released for review.');

        } elseif ($action === 'manual_reject') {
            require_super_admin();
            manual_payment_reject($pid, input('reason'));
            flash('success', 'Paybill code rejected and the applicant has been asked to check and try again.');

        } elseif ($action === 'c2b_attach') {
            require_super_admin();
            $matched = c2b_attach((int) input('c2b_id'), input('reference'), current_user()['id']);
            flash('success', 'Paybill confirmation matched to payment ' . e($matched['reference'])
                . ' and settled.');

        } elseif ($action === 'confirm') {
            require_super_admin();
            $receipt = strtoupper(trim(input('receipt')));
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

$status    = query('status', '');
$search    = query('q', '');
$page      = max(1, (int) query('page', 1));
$hasManual = manual_pay_installed();

$where  = array('1=1');
$params = array();

if ($status === 'verify' && $hasManual) {
    $where[] = 'p.manual_status = "submitted" AND p.status <> "paid"';
} elseif ($status === 'open') {
    $where[] = 'p.status IN ("pending","processing")';
} elseif ($status === 'problem') {
    $where[] = 'p.status IN ("failed","cancelled","expired")';
} elseif (in_array($status, array('paid', 'pending', 'processing', 'failed', 'cancelled', 'expired'), true)) {
    $where[]  = 'p.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $like = '%' . $search . '%';
    if ($hasManual) {
        $where[] = '(u.full_name LIKE ? OR u.username LIKE ? OR p.reference LIKE ? OR a.reference LIKE ? OR p.mpesa_receipt LIKE ? OR p.manual_code LIKE ? OR p.msisdn LIKE ?)';
        $params  = array_merge($params, array($like, $like, $like, $like, $like, $like, $like));
    } else {
        $where[] = '(u.full_name LIKE ? OR u.username LIKE ? OR p.reference LIKE ? OR a.reference LIKE ? OR p.mpesa_receipt LIKE ? OR p.msisdn LIKE ?)';
        $params  = array_merge($params, array($like, $like, $like, $like, $like, $like));
    }
}
$whereSql = implode(' AND ', $where);

$total = 0;
$rows  = array();
$pg    = paginate(0, 25, 1);

if ($status !== 'unmatched') {
    $total = (int) scalar(
        'SELECT COUNT(*) FROM payments p
           JOIN users u ON u.id = p.user_id
           LEFT JOIN applications a ON a.id = p.application_id
          WHERE ' . $whereSql,
        $params, 0
    );
    $pg   = paginate($total, 25, $page);
    $order = ($hasManual ? 'FIELD(COALESCE(p.manual_status,""), "submitted"), ' : '')
           . 'FIELD(p.status, "processing","pending","failed","expired","cancelled","paid"), p.id DESC';
    $rows = all(
        'SELECT p.*, u.full_name, u.username, u.email, c.name AS category_name,
                a.reference AS app_reference
           FROM payments p
           JOIN users u ON u.id = p.user_id
           LEFT JOIN categories c   ON c.id = p.category_id
           LEFT JOIN applications a ON a.id = p.application_id
          WHERE ' . $whereSql . '
          ORDER BY ' . $order . '
          LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'],
        $params
    );
}

$stats     = payment_stats();
$mStats    = manual_pay_stats();
$reason    = mpesa_unavailable_reason();
$manReason = manual_pay_unavailable_reason();
$unmatched = $hasManual ? c2b_unmatched(50) : array();
?>

<?php if ($reason && $manReason): ?>
  <div class="callout callout--warn" style="margin-bottom:1.1rem">
    <strong>Neither STK Push nor Paybill is configured yet.</strong> <?= e($reason) ?>
    Paybill notice: <?= e($manReason) ?>
  </div>
<?php else: ?>
  <?php if ($reason): ?>
    <div class="callout callout--warn" style="margin-bottom:.8rem">
      <strong>STK Push is offline:</strong> <?= e($reason) ?>
      Donors can still use <strong>Manual Paybill</strong> below.
    </div>
  <?php else: ?>
    <div class="callout callout--ok" style="margin-bottom:.8rem">
      <strong>STK Push is live</strong> on <?= e(MPESA_ENV) ?> (shortcode
      <code><?= e(MPESA_SHORTCODE) ?></code>). Callback: <code><?= e(mpesa_callback_url()) ?></code>
    </div>
  <?php endif; ?>

  <?php if ($manReason): ?>
    <div class="callout callout--warn" style="margin-bottom:1.1rem">
      <strong>Manual Paybill is off:</strong> <?= e($manReason) ?>
    </div>
  <?php else: ?>
    <div class="callout callout--ok" style="margin-bottom:1.1rem">
      <strong>Manual Paybill active:</strong> Paybill <code><?= e(manual_paybill_number()) ?></code>
      (<?= e(manual_paybill_name()) ?>) &middot; Account format <code>VX-APP-...</code> &middot;
      C2B auto-verification:
      <?= setting('c2b_registered_at', '') !== ''
          ? '<strong>registered</strong>'
          : '<a href="' . e(url('admin/integrations.php')) . '">not registered yet (verify manually or register URL)</a>' ?>
    </div>
  <?php endif; ?>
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
    <span class="kpi__label">Codes to verify</span>
    <span class="kpi__value"><?= (int) $mStats['to_verify'] ?></span>
    <a href="<?= e(url('admin/payments.php?status=verify')) ?>">Review submissions</a>
  </div>
  <div class="kpi kpi--navy">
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
  <?php if ($hasManual): ?>
    <a href="<?= e(url('admin/payments.php?status=verify')) ?>"<?= $status === 'verify' ? ' class="is-active"' : '' ?>>
      To verify<?= $mStats['to_verify'] > 0 ? ' (' . (int) $mStats['to_verify'] . ')' : '' ?>
    </a>
  <?php endif; ?>
  <a href="<?= e(url('admin/payments.php?status=open')) ?>"<?= $status === 'open' ? ' class="is-active"' : '' ?>>Awaiting payment</a>
  <a href="<?= e(url('admin/payments.php?status=paid')) ?>"<?= $status === 'paid' ? ' class="is-active"' : '' ?>>Paid</a>
  <a href="<?= e(url('admin/payments.php?status=problem')) ?>"<?= $status === 'problem' ? ' class="is-active"' : '' ?>>Failed</a>
  <?php if ($hasManual): ?>
    <a href="<?= e(url('admin/payments.php?status=unmatched')) ?>"<?= $status === 'unmatched' ? ' class="is-active"' : '' ?>>
      Unmatched Paybill<?= $mStats['unmatched'] > 0 ? ' (' . (int) $mStats['unmatched'] . ')' : '' ?>
    </a>
  <?php endif; ?>
</div>

<?php if ($status === 'unmatched'): ?>

  <div class="panel">
    <div class="panel__head">
      <h2>Unmatched Paybill payments from Safaricom</h2>
      <span class="muted" style="font-size:.84rem"><?= count($unmatched) ?> record<?= count($unmatched) === 1 ? '' : 's' ?></span>
    </div>
    <?php if ($unmatched): ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Trans ID</th><th>Payer</th><th>Account typed</th>
              <th class="num">Amount</th><th>Received (UTC)</th><th class="num">Match to reference</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($unmatched as $c): ?>
              <tr>
                <td><code class="mono-sm"><?= e($c['trans_id']) ?></code></td>
                <td>
                  <span class="table__primary"><?= e($c['payer_name'] ? $c['payer_name'] : 'Unknown') ?></span>
                  <?php if ($c['msisdn']): ?><span class="table__sub mono-sm"><?= e($c['msisdn']) ?></span><?php endif; ?>
                </td>
                <td>
                  <code class="mono-sm"><?= e($c['bill_ref'] ? $c['bill_ref'] : '--') ?></code>
                  <?php if ($c['note']): ?><span class="table__sub" style="color:var(--bad)"><?= e($c['note']) ?></span><?php endif; ?>
                </td>
                <td class="num"><strong>KES <?= number_format((int) $c['amount_kes']) ?></strong></td>
                <td class="mono-sm"><?= e(fmt_date($c['trans_time'] ? $c['trans_time'] : $c['created_at'], 'j M, g:i A')) ?></td>
                <td class="num">
                  <?php if (is_super_admin()): ?>
                    <form method="post" style="display:flex;gap:.4rem;justify-content:flex-end;align-items:center">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="c2b_attach">
                      <input type="hidden" name="c2b_id" value="<?= (int) $c['id'] ?>">
                      <input class="input" type="text" name="reference" placeholder="VX-APP-..." required
                             value="<?= e($c['bill_ref']) ?>" style="padding-block:.35rem;font-size:.82rem;max-width:140px">
                      <button class="btn btn--sm btn--ok" type="submit"
                              data-confirm="Match Paybill transaction <?= e($c['trans_id']) ?> to this reference and mark it paid?">
                        Attach
                      </button>
                    </form>
                  <?php else: ?>
                    <span class="muted">Admin only</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="empty">
        <h3>No unmatched Paybill receipts</h3>
        <p>Paybill payments confirmed by Safaricom via C2B appear here if their account reference did not automatically match an applicant.</p>
      </div>
    <?php endif; ?>
  </div>

<?php else: ?>

  <div class="panel">
    <form class="filters" method="get" action="<?= e(url('admin/payments.php')) ?>">
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <div class="field">
        <label class="label" for="q">Search</label>
        <input class="input" type="search" id="q" name="q" value="<?= e($search) ?>"
               placeholder="Name, VX-APP ref, M-Pesa code or phone">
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
              <th>Applicant &amp; Account ref</th><th>Programme</th><th>Method &amp; Phone</th>
              <th class="num">Amount</th><th>M-Pesa receipt / code</th><th>Status</th><th class="num">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r):
              $acctRef    = !empty($r['app_reference']) ? $r['app_reference'] : $r['reference'];
              $mStatus    = isset($r['manual_status']) ? $r['manual_status'] : null;
              $mCode      = isset($r['manual_code']) ? $r['manual_code'] : null;
              $mPhone     = isset($r['manual_phone']) ? $r['manual_phone'] : null;
              $mNote      = isset($r['manual_note']) ? $r['manual_note'] : null;
              $isManual   = (isset($r['method']) && $r['method'] === 'manual') || $mStatus !== null;
              $isSubmitted = ($mStatus === 'submitted' && $r['status'] !== 'paid');
            ?>
              <tr>
                <td>
                  <div class="person">
                    <span class="avatar-sm"><?= e(strtoupper(substr($r['full_name'], 0, 1))) ?></span>
                    <div>
                      <div class="person__name">
                        <a href="<?= e(url('admin/donor.php?id=' . (int) $r['user_id'])) ?>"><?= e($r['full_name']) ?></a>
                      </div>
                      <div class="person__meta">
                        <code><?= e($acctRef) ?></code>
                        <?php if ($acctRef !== $r['reference']): ?>
                          &middot; <span class="muted"><?= e($r['reference']) ?></span>
                        <?php endif; ?>
                        &middot; <?= e(fmt_date($r['created_at'], 'j M Y')) ?>
                      </div>
                    </div>
                  </div>
                </td>
                <td>
                  <?= e($r['category_name'] ? $r['category_name'] : '--') ?>
                  <?php if ($r['purpose'] === 'upgrade'): ?>
                    <span class="chip" style="margin-left:.3rem">Upgrade</span>
                  <?php elseif ($r['purpose'] === 'rebooking'): ?>
                    <span class="chip" style="margin-left:.3rem">Rebooking</span>
                  <?php endif; ?>
                </td>
                <td class="mono-sm">
                  <span class="chip"><?= $isManual ? 'Paybill' : 'STK Push' ?></span>
                  <span class="table__sub"><?= e(msisdn_display($mPhone ? $mPhone : $r['msisdn'])) ?></span>
                </td>
                <td class="num"><strong>KES <?= number_format((int) $r['amount_kes']) ?></strong></td>
                <td>
                  <?php if ($r['mpesa_receipt']): ?>
                    <code class="mono-sm"><?= e($r['mpesa_receipt']) ?></code>
                  <?php elseif ($mCode): ?>
                    <code class="mono-sm"><?= e($mCode) ?></code> <?= badge('submitted', 'To verify') ?>
                  <?php else: ?>
                    <span class="muted">&mdash;</span>
                  <?php endif; ?>
                  <?php if ($mNote && $r['status'] !== 'paid'): ?>
                    <span class="table__sub"><?= e(excerpt($mNote, 60)) ?></span>
                  <?php elseif ($r['result_desc'] && $r['status'] !== 'paid'): ?>
                    <span class="table__sub"><?= e(excerpt($r['result_desc'], 54)) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <?= $isSubmitted ? badge('submitted', 'Verify code') : badge($r['status']) ?>
                  <?php if ((int) $r['attempts'] > 1): ?>
                    <span class="table__sub"><?= (int) $r['attempts'] ?> STK tries</span>
                  <?php endif; ?>
                </td>
                <td class="num">
                  <div class="table__actions">
                    <?php if ($r['status'] !== 'paid'): ?>
                      <?php if ($isSubmitted): ?>
                        <form method="post" class="inline-form">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="manual_recheck">
                          <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                          <button class="btn btn--sm btn--outline" type="submit">Check C2B</button>
                        </form>
                      <?php endif; ?>
                      <?php if (!empty($r['checkout_request_id'])): ?>
                        <form method="post" class="inline-form">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="recheck">
                          <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                          <button class="btn btn--sm btn--outline" type="submit">Ask Safaricom</button>
                        </form>
                      <?php endif; ?>
                      <?php if (is_super_admin()): ?>
                        <button class="btn btn--sm <?= $isSubmitted ? '' : 'btn--ghost' ?>" type="button"
                                onclick="document.getElementById('settle-<?= (int) $r['id'] ?>').classList.toggle('hidden')">
                          <?= $isSubmitted ? 'Verify' : 'Settle' ?>
                        </button>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="mono-sm"><?= e(fmt_date($r['paid_at'], 'j M, g:i A')) ?></span>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php if ($r['status'] !== 'paid' && is_super_admin()): ?>
                <tr id="settle-<?= (int) $r['id'] ?>" class="<?= $isSubmitted && $status === 'verify' ? '' : 'hidden' ?>">
                  <td colspan="7" style="background-color:var(--bg-tint)">
                    <div style="display:flex;gap:1.2rem;flex-wrap:wrap;align-items:flex-end">
                      <?php if ($isSubmitted): ?>
                        <form method="post" class="inline-form">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="manual_verify">
                          <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                          <button class="btn btn--sm btn--ok" type="submit"
                                  data-confirm="Confirm you see M-Pesa transaction <?= e($mCode) ?> for KES <?= number_format((int) $r['amount_kes']) ?> on your Paybill statement?">
                            Verify &amp; approve code <?= e($mCode) ?>
                          </button>
                        </form>

                        <form method="post" style="display:flex;gap:.5rem;align-items:flex-end">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="manual_reject">
                          <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                          <div class="field" style="margin:0">
                            <label class="label" style="font-size:.72rem">Reject with reason shown to donor</label>
                            <input class="input" type="text" name="reason"
                                   placeholder="e.g. Code not found / wrong amount"
                                   style="padding-block:.4rem;font-size:.85rem;min-width:220px">
                          </div>
                          <button class="btn btn--sm btn--danger" type="submit"
                                  data-confirm="Reject code <?= e($mCode) ?> and email/SMS the donor to re-enter?">
                            Reject code
                          </button>
                        </form>
                      <?php endif; ?>

                      <form method="post" style="display:flex;gap:.5rem;align-items:flex-end">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm">
                        <input type="hidden" name="payment_id" value="<?= (int) $r['id'] ?>">
                        <div class="field" style="margin:0">
                          <label class="label" style="font-size:.72rem">Confirm against any M-Pesa receipt</label>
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
                      <strong>Check C2B / Ask Safaricom</strong> queries Safaricom confirmations automatically.
                      Verify by hand only after checking code <code><?= e($mCode ? $mCode : 'receipt') ?></code>
                      for <strong>KES <?= number_format((int) $r['amount_kes']) ?></strong> against account
                      <code><?= e($acctRef) ?></code> on your M-Pesa Paybill statement.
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
        STK callbacks log to <code>storage/logs/mpesa-callback.log</code>; Paybill C2B logs to <code>storage/logs/c2b.log</code>.
      </div>
    <?php else: ?>
      <div class="empty">
        <h3>No payments here</h3>
        <p><?= $status === 'verify'
            ? 'No Paybill payment codes are waiting for verification right now.'
            : 'Registration fees appear once applicants start submitting applications to packages that carry a fee.' ?></p>
        <?php if ($status === ''): ?>
          <p class="mt-2"><a class="btn btn--sm" href="<?= e(url('admin/categories.php')) ?>">Set the fees</a></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

<?php endif; ?>

<?php require_once __DIR__ . '/_footer.php'; ?>
