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
    // Fall back to an open payment first, then most recent settled payment, then anything else.
    $payment = one(
        'SELECT * FROM payments
          WHERE user_id = ?
          ORDER BY (status IN ("pending","processing")) DESC, (status = "paid") DESC, id DESC
          LIMIT 1',
        array((int) $me['id'])
    );
}

if (!$payment || (int) $payment['user_id'] !== (int) $me['id']) {
    flash('info', 'There is no registration fee outstanding on your account.');
    redirect('account/');
}

$category   = $payment['category_id'] ? category_find($payment['category_id']) : null;
$app        = $payment['application_id']
            ? one('SELECT * FROM applications WHERE id = ?', array((int) $payment['application_id']))
            : null;
$accountRef = payment_account_ref($payment);
$isUpgrade  = ($payment && $payment['purpose'] === 'upgrade');
$upgrade    = $isUpgrade ? upgrade_find_by_payment($payment['id']) : null;
if ($isUpgrade) {
    $pageTitle = 'Category Upgrade Top-up';
}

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

    // For a submitted Paybill code, check whether Safaricom's C2B notice has landed since.
    if ($fresh['status'] !== 'paid' && manual_pay_installed()
        && isset($fresh['manual_status']) && $fresh['manual_status'] === 'submitted') {
        if (manual_payment_recheck($fresh['id'])) {
            $fresh = payment_find($fresh['id']);
        }
    }

    echo json_encode(array(
        'status'        => $fresh['status'],
        'manual_status' => isset($fresh['manual_status']) ? $fresh['manual_status'] : null,
        'text'          => $fresh['result_desc'],
        'done'          => in_array($fresh['status'], array('paid', 'failed', 'cancelled', 'expired'), true)
                           || (isset($fresh['manual_status']) && $fresh['manual_status'] === 'rejected'),
        'paid'          => $fresh['status'] === 'paid',
    ));
    exit;
}

// --- Actions ----------------------------------------------------------------
$error       = null;
$manualError = null;
$forceTab    = '';

if (is_post()) {
    csrf_verify();
    $action = input('action');

    if ($action === 'pay') {
        $forceTab = 'stk';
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

    } elseif ($action === 'recheck') {
        $forceTab = 'stk';
        payment_reconcile($payment['id'], $note);
        flash('info', e($note));
        redirect('account/payment.php?ref=' . urlencode($payment['reference']));

    } elseif ($action === 'manual_submit') {
        $forceTab = 'manual';
        $rawCode  = input('mpesa_code');
        $phone    = input('manual_phone');
        $outcome  = manual_payment_submit($payment['id'], $rawCode, $phone, $manualError);

        if ($outcome === 'verified') {
            flash('success', $isUpgrade
                ? '<strong>Payment verified.</strong> Your category upgrade top-up has been confirmed '
                  . 'with Safaricom and your higher tier is now active.'
                : '<strong>Payment verified.</strong> Your Paybill payment has been confirmed '
                  . 'with Safaricom and your application is now with our clinical team.');
            redirect('account/payment.php?ref=' . urlencode($payment['reference']));
        } elseif ($outcome === 'submitted') {
            $fresh = payment_find($payment['id']);
            flash('info', '<strong>M-Pesa code received (<code>' . e($fresh['manual_code']) . '</code>).</strong> '
                . ($isUpgrade
                    ? 'We are verifying your Paybill top-up. Your category upgrade activates as soon as it confirms.'
                    : 'We are verifying your Paybill payment. Your application is released for review as soon as it confirms.'));
            redirect('account/payment.php?ref=' . urlencode($payment['reference']) . '&method=manual');
        }

    } elseif ($action === 'manual_recheck') {
        $forceTab = 'manual';
        if (manual_payment_recheck($payment['id'])) {
            flash('success', $isUpgrade
                ? '<strong>Payment verified.</strong> Safaricom confirmed your Paybill payment '
                  . 'and your category upgrade is now active.'
                : '<strong>Payment verified.</strong> Safaricom confirmed your Paybill payment '
                  . 'and your application is now in review.');
        } else {
            flash('info', 'Safaricom has not delivered a confirmation for this code yet. If you paid '
                . 'moments ago, wait a minute or let our team confirm it against the statement.');
        }
        redirect('account/payment.php?ref=' . urlencode($payment['reference']) . '&method=manual');
    }
}

$payment         = payment_find($payment['id']);
$waiting         = $payment['status'] === 'processing';
$settled         = $payment['status'] === 'paid';
$mpesaOff        = mpesa_unavailable_reason();
$stkAvailable    = ($mpesaOff === null);
$manualAvailable = manual_pay_enabled();
$paybill         = manual_paybill_number();
$paybillName     = manual_paybill_name();
$manualStatus    = isset($payment['manual_status']) ? $payment['manual_status'] : null;
$manualCode      = isset($payment['manual_code']) ? $payment['manual_code'] : null;
$manualNote      = isset($payment['manual_note']) ? $payment['manual_note'] : null;
$manualSubmitted = ($manualStatus === 'submitted' && !$settled);
$manualRejected  = ($manualStatus === 'rejected' && !$settled);
$manualAttempts  = isset($payment['manual_attempts']) ? (int) $payment['manual_attempts'] : 0;

if ($forceTab !== '') {
    $activeTab = $forceTab;
} elseif (query('method', '') === 'manual') {
    $activeTab = $manualAvailable ? 'manual' : 'stk';
} elseif (query('method', '') === 'stk') {
    $activeTab = 'stk';
} elseif ($waiting) {
    $activeTab = 'stk';
} elseif ($manualSubmitted || $manualRejected || (!$stkAvailable && $manualAvailable)
          || (isset($payment['method']) && $payment['method'] === 'manual' && $payment['status'] === 'pending')) {
    $activeTab = 'manual';
} else {
    $activeTab = 'stk';
}

$shouldPoll = ($waiting || $manualSubmitted) && !$settled;

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => $isUpgrade ? 'Category upgrade top-up' : 'Registration fee',
            'sub'   => $isUpgrade && $upgrade
                ? 'Fee difference to upgrade from ' . e($upgrade['from_name']) . ' to ' . e($upgrade['to_name']) . '.'
                : ($category
                    ? 'One-off fee for the ' . e($category['name']) . ' programme.'
                    : 'One-off Vexil registration fee.'),
            'crumb' => $isUpgrade ? 'Category upgrade' : 'Registration fee',
            'meta'  => array(
                '<span class="chip">' . icon('card', 14) . ' ' . e($accountRef) . '</span>',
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
        <?php if ($manualError): ?>
          <div class="alert alert--error"><?= e($manualError) ?></div>
        <?php endif; ?>

        <?php /* ------------------------------------------------- settled -- */ ?>
        <?php if ($settled): ?>

          <div class="alert alert--success">
            <?php if ($isUpgrade && $upgrade): ?>
              <strong>Upgrade payment received.</strong> Thank you &mdash; you are now upgraded to the
              <strong><?= e($upgrade['to_name']) ?></strong> category
              (<strong><?= e(money($upgrade['to_price_cents'])) ?></strong> per approved collection).
              A confirmation receipt has been emailed to <?= e($me['email']) ?>.
            <?php else: ?>
              <strong>Payment received.</strong> Thank you &mdash; your application is now with our
              clinical team. A receipt has been emailed to <?= e($me['email']) ?>.
            <?php endif; ?>
          </div>

          <div class="panel">
            <div class="panel__head"><h2>Receipt</h2><?= badge('paid', 'Paid') ?></div>
            <div class="panel__body">
              <dl class="definition">
                <dt>Amount</dt><dd><?= e(kes($payment['amount_kes'])) ?></dd>
                <dt>Method</dt>
                <dd><?= (isset($payment['method']) && $payment['method'] === 'manual') ? 'M-Pesa Paybill (manual)' : 'M-Pesa Express' ?></dd>
                <dt>M-Pesa receipt</dt>
                <dd><code class="mono"><?= e($payment['mpesa_receipt'] ? $payment['mpesa_receipt'] : ($manualCode ? $manualCode : 'pending')) ?></code></dd>
                <dt>Account reference</dt><dd><code class="mono"><?= e($accountRef) ?></code></dd>
                <dt>Payment reference</dt><dd><code class="mono"><?= e($payment['reference']) ?></code></dd>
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
              <?php if ($isUpgrade && $upgrade): ?>
                Upgrade top-up: <?= e($upgrade['from_name']) ?> &rarr; <?= e($upgrade['to_name']) ?>
                (<?= e(kes($upgrade['target_fee_kes'])) ?> &minus; <?= e(kes($upgrade['paid_so_far_kes'])) ?> paid)
              <?php else: ?>
                <?= $category ? e($category['name']) . ' registration fee' : 'Registration fee' ?>
              <?php endif; ?>
              &middot; Account reference <code class="mono"><?= e($accountRef) ?></code>
            </div>
          </div>

          <?php if (!$stkAvailable && !$manualAvailable): ?>
            <div class="alert alert--warning">
              <strong>M-Pesa is not available right now.</strong> <?= e($mpesaOff) ?>
              <div class="mt-1">Please <a href="<?= e(url('contact.php')) ?>">contact donor services</a>
                and we will take your payment another way.</div>
            </div>
          <?php elseif (!$stkAvailable && $manualAvailable): ?>
            <div class="callout" style="margin-bottom:1.1rem">
              <strong>Direct phone prompts are offline right now.</strong> Use the M-Pesa Paybill option
              below with account number <code><?= e($accountRef) ?></code> and enter your M-Pesa transaction
              code to confirm payment.
            </div>
          <?php endif; ?>

          <div class="grid grid--split" style="--split:1.35fr 1fr;gap:1.4rem;align-items:start;">

            <div class="panel">
              <div class="panel__head">
                <h2>Complete registration payment</h2>
                <?= badge($manualSubmitted ? 'submitted' : $payment['status'],
                          $manualSubmitted ? 'Verifying code' : null) ?>
              </div>
              <div class="panel__body">

                <?php if ($stkAvailable && $manualAvailable): ?>
                  <div class="pay-tabs" role="tablist" aria-label="Payment method">
                    <button class="pay-tab<?= $activeTab === 'stk' ? ' is-active' : '' ?>"
                            type="button" role="tab"
                            aria-selected="<?= $activeTab === 'stk' ? 'true' : 'false' ?>"
                            data-pay-tab="stk">
                      <span class="pay-tab__title">M-Pesa Express</span>
                      <span class="pay-tab__sub">Instant PIN prompt to your phone</span>
                    </button>
                    <button class="pay-tab<?= $activeTab === 'manual' ? ' is-active' : '' ?>"
                            type="button" role="tab"
                            aria-selected="<?= $activeTab === 'manual' ? 'true' : 'false' ?>"
                            data-pay-tab="manual">
                      <span class="pay-tab__title">M-Pesa Paybill</span>
                      <span class="pay-tab__sub">Paybill + code verification</span>
                    </button>
                  </div>
                <?php endif; ?>

                <?php /* ===================================== OPTION 1: STK = */ ?>
                <div data-pay-pane="stk"<?= $activeTab === 'stk' ? '' : ' hidden' ?>>
                  <?php if ($waiting): ?>
                    <div class="callout" id="pay-waiting">
                      <strong>Waiting for your PIN&hellip;</strong>
                      <p style="margin:.4rem 0 0">
                        An M-Pesa prompt was sent to <strong><?= e(msisdn_display($payment['msisdn'])) ?></strong>.
                        Unlock your phone, enter your M-Pesa PIN, and this page will update by itself.
                      </p>
                      <p class="muted" style="font-size:.85rem;margin:.6rem 0 0">
                        No prompt? It can take up to 30 seconds. If nothing arrives, you can pay using
                        <strong>M-Pesa Paybill</strong> instead.
                      </p>
                    </div>

                    <form method="post" class="mt-2">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="recheck">
                      <button class="btn btn--ghost btn--sm" type="submit">Check prompt status now</button>
                    </form>

                  <?php elseif ($stkAvailable): ?>

                    <?php if (in_array($payment['status'], array('failed', 'cancelled', 'expired'), true)): ?>
                      <div class="alert alert--error">
                        <strong>That prompt did not go through.</strong>
                        <?= e($payment['result_desc'] ? $payment['result_desc'] : 'Please try again, or switch to M-Pesa Paybill above.') ?>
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
                               placeholder="0712 345 678" required>
                        <span class="hint">Safaricom numbers only. Keep the phone unlocked beside you.</span>
                      </div>

                      <button class="btn btn--lg btn--block" type="submit"
                              data-busy="Sending the prompt...">
                        Send M-Pesa prompt for <?= e(kes($payment['amount_kes'])) ?>
                      </button>
                    </form>

                  <?php else: ?>
                    <p class="muted">Instant phone prompts are currently unavailable (<?= e($mpesaOff) ?>).
                       Use the M-Pesa Paybill tab to pay directly.</p>
                  <?php endif; ?>
                </div>

                <?php /* ============================== OPTION 2: PAYBILL ==== */ ?>
                <?php if ($manualAvailable): ?>
                  <div data-pay-pane="manual"<?= $activeTab === 'manual' ? '' : ' hidden' ?>>

                    <div class="paybill-slip">
                      <div class="paybill-slip__head">
                        <span>Lipa na M-Pesa &middot; Paybill Details</span>
                        <span><?= e($paybillName) ?></span>
                      </div>

                      <div class="paybill-slip__row">
                        <div>
                          <span class="paybill-slip__label">Business Number (Paybill)</span>
                          <span class="paybill-slip__sub">Enter under Pay Bill</span>
                        </div>
                        <div class="paybill-slip__right">
                          <span class="paybill-slip__val"><?= e($paybill) ?></span>
                          <button class="copy-btn" type="button" data-copy="<?= e($paybill) ?>">
                            <span data-copy-label>Copy</span>
                          </button>
                        </div>
                      </div>

                      <div class="paybill-slip__row">
                        <div>
                          <span class="paybill-slip__label">Account Number</span>
                          <span class="paybill-slip__sub">Your unique application reference</span>
                        </div>
                        <div class="paybill-slip__right">
                          <span class="paybill-slip__val"><?= e($accountRef) ?></span>
                          <button class="copy-btn" type="button" data-copy="<?= e($accountRef) ?>">
                            <span data-copy-label>Copy</span>
                          </button>
                        </div>
                      </div>

                      <div class="paybill-slip__row">
                        <div>
                          <span class="paybill-slip__label">Exact Amount</span>
                          <span class="paybill-slip__sub">Must match in full</span>
                        </div>
                        <div class="paybill-slip__right">
                          <span class="paybill-slip__val">KES <?= number_format((int) $payment['amount_kes']) ?></span>
                          <button class="copy-btn" type="button" data-copy="<?= (int) $payment['amount_kes'] ?>">
                            <span data-copy-label>Copy</span>
                          </button>
                        </div>
                      </div>
                    </div>

                    <?php if ($manualSubmitted): ?>
                      <div class="callout" style="margin-bottom:1.1rem">
                        <strong>Verifying M-Pesa code <code><?= e($manualCode) ?></code></strong>
                        <p style="margin:.35rem 0 0">
                          Submitted <?= e(fmt_date($payment['manual_submitted_at'], 'j M Y, g:i A')) ?> UTC.
                          <?php if ($manualNote): ?>
                            <br><?= e($manualNote) ?>
                          <?php else: ?>
                            We match codes automatically as Safaricom confirms them, or our team verifies
                            against the M-Pesa statement. This page updates automatically once verified.
                          <?php endif; ?>
                        </p>
                      </div>

                      <form method="post" class="mb-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="manual_recheck">
                        <button class="btn btn--outline btn--sm" type="submit" data-busy="Checking...">
                          Check Safaricom confirmation now
                        </button>
                      </form>

                      <?php if ($manualAttempts < MANUAL_PAY_MAX_ATTEMPTS): ?>
                        <details class="mt-2">
                          <summary style="cursor:pointer;font-size:.86rem;color:var(--primary);font-weight:600">
                            Entered the wrong transaction code? Submit a corrected code
                          </summary>
                          <div style="margin-top:.85rem">
                      <?php endif; ?>
                    <?php elseif ($manualRejected): ?>
                      <div class="alert alert--error" style="margin-bottom:1rem">
                        <strong>Previous code was not confirmed.</strong>
                        <?= e($manualNote ? $manualNote : 'Check your M-Pesa confirmation SMS and try again.') ?>
                      </div>
                    <?php endif; ?>

                    <?php if ((!$manualSubmitted && $manualAttempts < MANUAL_PAY_MAX_ATTEMPTS)
                              || ($manualSubmitted && $manualAttempts < MANUAL_PAY_MAX_ATTEMPTS)): ?>
                      <?php if (!$manualSubmitted): ?>
                        <ol class="cflow" style="margin-bottom:1.1rem">
                          <li class="cflow__step">
                            <span class="cflow__num">1</span>
                            <span class="cflow__body">
                              <strong>Open M-Pesa &rarr; Lipa na M-Pesa &rarr; Pay Bill</strong>
                              <span class="cflow__note">Enter Business no. <code><?= e($paybill) ?></code> and Account no. <code><?= e($accountRef) ?></code>.</span>
                            </span>
                          </li>
                          <li class="cflow__step">
                            <span class="cflow__num">2</span>
                            <span class="cflow__body">
                              <strong>Pay KES <?= number_format((int) $payment['amount_kes']) ?></strong>
                              <span class="cflow__note">Confirm the Paybill name (<strong><?= e($paybillName) ?></strong>) and enter your M-Pesa PIN.</span>
                            </span>
                          </li>
                          <li class="cflow__step">
                            <span class="cflow__num">3</span>
                            <span class="cflow__body">
                              <strong>Verify your payment below</strong>
                              <span class="cflow__note">Type the 10-character M-Pesa code (e.g. <code>SLK4H7XQ2P</code>) or paste the confirmation SMS.</span>
                            </span>
                          </li>
                        </ol>
                      <?php endif; ?>

                      <form method="post" data-guard novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="manual_submit">

                        <div class="field">
                          <label class="label" for="mpesa_code">M-Pesa payment code (or full SMS) <span class="req">*</span></label>
                          <input class="input input--code" type="text" id="mpesa_code" name="mpesa_code"
                                 value="<?= e(is_post() && input('action') === 'manual_submit' ? input('mpesa_code') : '') ?>"
                                 placeholder="e.g. SLK4H7XQ2P" autocomplete="off" required>
                          <span class="hint">10 letters and numbers from your M-Pesa SMS, or paste the whole message and we will extract the code.</span>
                        </div>

                        <div class="field">
                          <label class="label" for="manual_phone">Phone number you paid from <span class="muted">(optional)</span></label>
                          <input class="input" type="tel" id="manual_phone" name="manual_phone"
                                 value="<?= e(msisdn_display(
                                     is_post() && input('action') === 'manual_submit'
                                         ? input('manual_phone')
                                         : (!empty($payment['manual_phone']) ? $payment['manual_phone'] : ($payment['msisdn'] ? $payment['msisdn'] : $me['phone']))
                                 )) ?>"
                                 placeholder="0712 345 678">
                          <span class="hint">Helpful if you paid using someone else&rsquo;s Safaricom line.</span>
                        </div>

                        <button class="btn btn--lg btn--block" type="submit" data-busy="Verifying payment code...">
                          <?= $manualSubmitted ? 'Update &amp; verify M-Pesa code' : 'Verify &amp; complete payment' ?>
                        </button>
                      </form>

                      <?php if ($manualSubmitted): ?>
                          </div>
                        </details>
                      <?php endif; ?>
                    <?php elseif ($manualAttempts >= MANUAL_PAY_MAX_ATTEMPTS): ?>
                      <div class="alert alert--error">
                        Maximum code attempts reached for this payment. Please
                        <a href="<?= e(url('contact.php')) ?>">contact donor services</a> with your M-Pesa
                        message and we will verify it by hand.
                      </div>
                    <?php endif; ?>

                  </div>
                <?php endif; ?>

                <div class="callout callout--warn mt-2">
                  <strong>Vexil will never phone or text you asking for your M-Pesa PIN.</strong>
                  Enter your PIN only into your own handset&rsquo;s official M-Pesa prompt or menu.
                </div>
              </div>
            </div>

            <div>
              <div class="panel mb-2">
                <?php if ($isUpgrade && $upgrade): ?>
                  <div class="panel__head"><h2>Upgrade breakdown</h2></div>
                  <div class="panel__body">
                    <p style="font-size:.93rem">
                      You have been approved to upgrade from <strong><?= e($upgrade['from_name']) ?></strong>
                      to <strong><?= e($upgrade['to_name']) ?></strong>. You pay only the fee difference between
                      your new category and what you have already paid.
                    </p>
                    <dl class="definition" style="margin:.6rem 0 .8rem">
                      <dt>Current category</dt><dd><?= e($upgrade['from_name']) ?></dd>
                      <dt>Approved category</dt><dd><strong><?= e($upgrade['to_name']) ?></strong></dd>
                      <dt>Full <?= e($upgrade['to_name']) ?> fee</dt><dd><?= e(kes($upgrade['target_fee_kes'])) ?></dd>
                      <dt>Already paid</dt><dd>&minus; <?= e(kes($upgrade['paid_so_far_kes'])) ?></dd>
                      <dt>Top-up due now</dt><dd><strong><?= e(kes($upgrade['difference_kes'])) ?></strong></dd>
                      <dt>New rate</dt><dd><strong><?= e(money($upgrade['to_price_cents'])) ?></strong> per collection</dd>
                    </dl>
                    <div class="callout callout--ok" style="font-size:.88rem">
                      Once this top-up is received, your category upgrades immediately without a new application.
                    </div>
                  </div>
                <?php else: ?>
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
                        collection, in <?= e(CURRENCY) ?>.
                      <?php else: ?>
                        per approved collection, in <?= e(CURRENCY) ?>.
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
                <?php endif; ?>
              </div>

              <div class="panel">
                <div class="panel__head"><h2>Payment details</h2></div>
                <div class="panel__body">
                  <dl class="definition">
                    <dt>Account ref</dt><dd><code class="mono"><?= e($accountRef) ?></code></dd>
                    <dt>Payment ref</dt><dd><code class="mono"><?= e($payment['reference']) ?></code></dd>
                    <dt>Status</dt><dd><?= badge($payment['status']) ?></dd>
                    <dt>STK attempts</dt><dd><?= (int) $payment['attempts'] ?> of 6</dd>
                    <?php if ($manualAvailable): ?>
                      <dt>Code submissions</dt><dd><?= (int) $manualAttempts ?> of <?= (int) MANUAL_PAY_MAX_ATTEMPTS ?></dd>
                    <?php endif; ?>
                    <dt>Created</dt><dd><?= e(fmt_date($payment['created_at'], 'j M Y, g:i A')) ?></dd>
                  </dl>
                  <p class="hint mt-2">
                    Charged via prompt or Paybill and still showing unpaid? Enter your M-Pesa code
                    under <em>M-Pesa Paybill</em>, or
                    <a href="<?= e(url('contact.php')) ?>">contact us</a> with your receipt code.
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

<?php if ($stkAvailable && $manualAvailable): ?>
<script>
(function () {
  'use strict';
  var tabs = document.querySelectorAll('[data-pay-tab]');
  var panes = document.querySelectorAll('[data-pay-pane]');
  function showTab(name) {
    Array.prototype.forEach.call(tabs, function (t) {
      var on = t.getAttribute('data-pay-tab') === name;
      t.classList.toggle('is-active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    Array.prototype.forEach.call(panes, function (p) {
      p.hidden = p.getAttribute('data-pay-pane') !== name;
    });
  }
  Array.prototype.forEach.call(tabs, function (t) {
    t.addEventListener('click', function () { showTab(t.getAttribute('data-pay-tab')); });
  });
}());
</script>
<?php endif; ?>

<?php if ($shouldPoll): ?>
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
