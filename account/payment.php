<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Registration Fee';

payments_expire_stale();

// --- Resolve which payment we are dealing with ------------------------------
$ref     = query('ref', '');
$payment = $ref !== '' ? payment_by_reference($ref) : null;

if (!$payment) {
    // Fall back to the newest unsettled payment on this account.
    $payment = one('SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 1',
        array((int) $me['id']));
}

if (!$payment || (int) $payment['user_id'] !== (int) $me['id']) {
    flash('info', 'There is no registration fee outstanding on your account.');
    redirect('account/');
}

$category = $payment['category_id'] ? category_find($payment['category_id']) : null;
$app      = $payment['application_id']
          ? one('SELECT * FROM applications WHERE id = ?', array((int) $payment['application_id']))
          : null;

// --- AJAX status poll -------------------------------------------------------
if (query('poll', '') === '1') {
    header('Content-Type: application/json');
    $fresh = payment_find($payment['id']);

    // If the callback has not landed yet, ask Safaricom directly after a while.
    if ($fresh['status'] === 'processing' && !empty($fresh['checkout_request_id'])) {
        $age = time() - strtotime($fresh['updated_at'] . ' UTC');
        if ($age > 25) {
            payment_reconcile($fresh['id'], $note);
            $fresh = payment_find($fresh['id']);
        }
    }

    echo json_encode(array(
        'status' => $fresh['status'],
        'text'   => $fresh['result_desc'],
        'done'   => in_array($fresh['status'], array('paid', 'failed', 'cancelled', 'expired'), true),
        'paid'   => $fresh['status'] === 'paid',
    ));
    exit;
}

// --- Actions ----------------------------------------------------------------
$error = null;

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'pay') {
        $phone = input('phone') !== '' ? input('phone') : $me['phone'];
        $norm  = msisdn($phone);

        if ($norm === null) {
            $error = 'Enter a valid Safaricom number, for example 0712 345 678.';
        } elseif ($payment['status'] === 'paid') {
            flash('success', 'This fee has already been paid.');
            redirect('account/payment.php?ref=' . urlencode($payment['reference']));
        } else {
            // Keep the number we are about to charge on the record.
            update_row('payments', array(
                'msisdn'     => $norm,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ), 'id = ?', array((int) $payment['id']));

            if (payment_send_push($payment['id'], $pushError)) {
                flash('info', '<strong>Check your phone.</strong> An M-Pesa prompt has been sent to '
                    . e(msisdn_display($norm)) . '. Enter your PIN to complete the payment. '
                    . 'This page updates by itself.');
                redirect('account/payment.php?ref=' . urlencode($payment['reference']) . '&sent=1');
            }
            $error = $pushError;
        }
    }

    if ($action === 'recheck') {
        payment_reconcile($payment['id'], $note);
        flash('info', e($note));
        redirect('account/payment.php?ref=' . urlencode($payment['reference']));
    }
}

$payment  = payment_find($payment['id']);
$waiting  = $payment['status'] === 'processing';
$settled  = $payment['status'] === 'paid';
$mpesaOff = mpesa_unavailable_reason();

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => 'Registration fee',
            'sub'   => $category
                ? 'One-off fee for the ' . e($category['name']) . ' programme.'
                : 'One-off Vexil registration fee.',
            'crumb' => 'Registration fee',
            'meta'  => array(
                '<span class="chip">' . icon('card', 14) . ' '
                . e($payment['reference']) . '</span>',
                '<span class="chip">Paid in KES by M-Pesa</span>',
                badge($payment['status']),
            ),
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <?php if ($error): ?>
          <div class="alert alert--error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php /* ------------------------------------------------- settled -- */ ?>
        <?php if ($settled): ?>

          <div class="alert alert--success">
            <strong>Payment received.</strong> Thank you &mdash; your application is now with our
            clinical team. A receipt has been emailed to <?= e($me['email']) ?>.
          </div>

          <div class="panel">
            <div class="panel__head"><h2>Receipt</h2><?= badge('paid', 'Paid') ?></div>
            <div class="panel__body">
              <dl class="definition">
                <dt>Amount</dt><dd><?= e(kes($payment['amount_kes'])) ?></dd>
                <dt>M-Pesa receipt</dt>
                <dd><code class="mono"><?= e($payment['mpesa_receipt'] ? $payment['mpesa_receipt'] : 'pending') ?></code></dd>
                <dt>Our reference</dt><dd><code class="mono"><?= e($payment['reference']) ?></code></dd>
                <dt>Paid from</dt><dd><?= e(msisdn_display($payment['msisdn'])) ?></dd>
                <dt>Paid on</dt><dd><?= e(fmt_date($payment['paid_at'], 'j F Y, g:i A')) ?></dd>
                <?php if ($category): ?>
                  <dt>Programme</dt><dd><?= e($category['name']) ?></dd>
                <?php endif; ?>
              </dl>
              <div class="btn-row mt-2">
                <a class="btn" href="<?= e(url('account/application.php')) ?>">View my application</a>
                <a class="btn btn--ghost" href="<?= e(url('account/')) ?>">Back to dashboard</a>
              </div>
            </div>
          </div>

        <?php else: ?>

          <?php /* --------------------------------------------- unsettled -- */ ?>
          <div class="session-card" style="background-color:var(--bg-alt);border-color:var(--line);border-left-color:var(--ke-green)">
            <span class="session-card__label">Amount due</span>
            <div class="session-card__date"><?= e(kes($payment['amount_kes'])) ?></div>
            <div class="session-card__where">
              <?= $category ? e($category['name']) . ' registration fee' : 'Registration fee' ?>
              &middot; one-off, payable by M-Pesa
            </div>
          </div>

          <?php if ($mpesaOff): ?>
            <div class="alert alert--warning">
              <strong>M-Pesa is not available right now.</strong> <?= e($mpesaOff) ?>
              <div class="mt-1">Please <a href="<?= e(url('contact.php')) ?>">contact donor services</a>
                and we will take your payment another way.</div>
            </div>
          <?php endif; ?>

          <div class="grid" style="grid-template-columns:1.3fr 1fr;gap:1.4rem;align-items:start">

            <div class="panel">
              <div class="panel__head">
                <h2>Pay by M-Pesa</h2>
                <?= badge($payment['status']) ?>
              </div>
              <div class="panel__body">

                <?php if ($waiting): ?>
                  <div class="callout" id="pay-waiting">
                    <strong>Waiting for your PIN&hellip;</strong>
                    <p style="margin:.4rem 0 0">
                      An M-Pesa prompt was sent to <strong><?= e(msisdn_display($payment['msisdn'])) ?></strong>.
                      Unlock your phone, enter your M-Pesa PIN, and this page will update by itself.
                    </p>
                    <p class="muted" style="font-size:.85rem;margin:.6rem 0 0">
                      No prompt? It can take up to 30 seconds. If nothing arrives, wait for this to
                      time out and try again.
                    </p>
                  </div>

                  <form method="post" class="mt-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="recheck">
                    <button class="btn btn--ghost btn--sm" type="submit">Check the status now</button>
                  </form>

                <?php else: ?>

                  <?php if (in_array($payment['status'], array('failed', 'cancelled', 'expired'), true)): ?>
                    <div class="alert alert--error">
                      <strong>That attempt did not go through.</strong>
                      <?= e($payment['result_desc'] ? $payment['result_desc'] : 'Please try again.') ?>
                    </div>
                  <?php endif; ?>

                  <p>Enter the Safaricom number you want to pay from. We will send an M-Pesa
                     prompt to that handset; you confirm it by entering your PIN.</p>

                  <form method="post" data-guard novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="pay">

                    <div class="field">
                      <label class="label" for="phone">M-Pesa number</label>
                      <input class="input" type="tel" id="phone" name="phone"
                             value="<?= e(msisdn_display($payment['msisdn'] ? $payment['msisdn'] : $me['phone'])) ?>"
                             placeholder="0712 345 678" required<?= $mpesaOff ? ' disabled' : '' ?>>
                      <span class="hint">Safaricom numbers only. The phone must be with you now.</span>
                    </div>

                    <button class="btn btn--lg btn--block" type="submit"
                            data-busy="Sending the prompt..."<?= $mpesaOff ? ' disabled' : '' ?>>
                      Send M-Pesa prompt for <?= e(kes($payment['amount_kes'])) ?>
                    </button>
                  </form>

                <?php endif; ?>

                <div class="callout callout--warn mt-2">
                  <strong>Vexil will never phone or text you asking for your M-Pesa PIN.</strong>
                  You enter your PIN only into the prompt that appears on your own handset,
                  never by reading it out to anyone.
                </div>
              </div>
            </div>

            <div>
              <div class="panel mb-2">
                <div class="panel__head"><h2>What this fee is</h2></div>
                <div class="panel__body">
                  <p style="font-size:.93rem">
                    A one-off registration fee covering processing and verification of your
                    application and your initial screening appointment. Each programme has its
                    own fee.
                  </p>
                  <p style="font-size:.93rem">
                    It is <strong>separate from your compensation</strong>. If approved, you are
                    paid
                    <?php if ($category): ?>
                      <strong><?= e(money($category['price_cents'])) ?></strong> per approved
                      collection, in US dollars.
                    <?php else: ?>
                      per approved collection, in US dollars.
                    <?php endif; ?>
                  </p>
                  <?php if ($category && (int) $category['price_cents'] > 0): ?>
                    <div class="callout callout--ok" style="font-size:.88rem">
                      One approved collection pays <?= e(money($category['price_cents'])) ?>,
                      which is more than this fee.
                    </div>
                  <?php endif; ?>
                  <p class="hint mt-2">
                    <?= e(setting('fee_currency_note', '')) ?>
                  </p>
                </div>
              </div>

              <div class="panel">
                <div class="panel__head"><h2>Attempts</h2></div>
                <div class="panel__body">
                  <dl class="definition">
                    <dt>Reference</dt><dd><code class="mono"><?= e($payment['reference']) ?></code></dd>
                    <dt>Status</dt><dd><?= badge($payment['status']) ?></dd>
                    <dt>Attempts</dt><dd><?= (int) $payment['attempts'] ?> of 6</dd>
                    <dt>Created</dt><dd><?= e(fmt_date($payment['created_at'], 'j M Y, g:i A')) ?></dd>
                  </dl>
                  <p class="hint mt-2">
                    Charged but still showing unpaid? Use <em>Check the status now</em>, or
                    <a href="<?= e(url('contact.php')) ?>">contact us</a> with your M-Pesa
                    receipt number and we will reconcile it by hand.
                  </p>
                </div>
              </div>
            </div>
          </div>

        <?php endif; ?>

      </div>
    </div>
  </div>
</section>

<?php if ($waiting): ?>
<script>
(function () {
  'use strict';
  var url = <?= json_encode(url('account/payment.php?poll=1&ref=' . urlencode($payment['reference']))) ?>;
  var tries = 0;

  function poll() {
    tries++;
    if (tries > 40) { return; }            // give up after about 2 minutes
    fetch(url, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.done) { window.location.reload(); return; }
        window.setTimeout(poll, 3000);
      })
      .catch(function () { window.setTimeout(poll, 5000); });
  }
  window.setTimeout(poll, 4000);
}());
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
