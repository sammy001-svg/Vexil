<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_marketer();

$me        = current_user();
$pageTitle = 'Earnings and Withdrawals';

$bal    = balances($me['id']);
$minOut = marketer_min_payout_cents();
$pct    = marketer_commission_percent();

$errors       = array();
$detailErrors = array();
$form         = array();

$saveDetails = function (array $in, array &$errs) use ($me) {
    $bankTouched = trim(implode('', array(
        isset($in['bank_name']) ? $in['bank_name'] : '',
        isset($in['account']) ? $in['account'] : '',
        isset($in['branch']) ? $in['branch'] : '',
        isset($in['swift']) ? $in['swift'] : '',
    ))) !== '';

    if ($bankTouched) {
        $bankErrs = array();
        if (!bank_details_save($me['id'], array(
                'account_name' => isset($in['account_name']) ? $in['account_name'] : '',
                'bank_name'    => isset($in['bank_name']) ? $in['bank_name'] : '',
                'branch'       => isset($in['branch']) ? $in['branch'] : '',
                'account'      => isset($in['account']) ? $in['account'] : '',
                'swift'        => isset($in['swift']) ? $in['swift'] : '',
            ), $bankErrs)) {
            $errs += $bankErrs;
        }
    }

    $ppErr = null;
    if (isset($in['paypal_email']) && !paypal_save($me['id'], $in['paypal_email'], $ppErr)) {
        $errs['paypal_email'] = $ppErr;
    }

    if (isset($in['mpesa_phone']) && trim((string) $in['mpesa_phone']) !== '') {
        $norm = msisdn($in['mpesa_phone']);
        if ($norm === null) {
            $errs['mpesa_phone'] = 'Enter a valid Safaricom/Airtel mobile number (e.g. 0712 345 678).';
        } else {
            update_row('users', array('phone' => '+' . $norm, 'updated_at' => gmdate('Y-m-d H:i:s')),
                'id = ?', array((int) $me['id']));
        }
    }
};

// --- request a withdrawal ---------------------------------------------------
if (is_post() && input('action') === 'payout') {
    csrf_verify();

    foreach (array('amount', 'method', 'mpesa_phone', 'account_name', 'bank_name', 'account', 'paypal_email') as $k) {
        $form[$k] = input($k);
    }
    $method = $form['method'];
    $cents  = (int) round(((float) str_replace(array(',', ' '), '', $form['amount'])) * 100);

    if (!isset(marketer_payout_methods()[$method])) {
        $errors['method'] = 'Choose M-Pesa, bank transfer, or PayPal.';
    }
    if ($cents <= 0) {
        $errors['amount'] = 'Enter the amount you want to withdraw.';
    }

    if (!$errors) {
        if ($method === 'mpesa') {
            $phoneIn = trim((string) $form['mpesa_phone']) !== '' ? $form['mpesa_phone'] : (string) $me['phone'];
            $norm    = msisdn($phoneIn);
            if ($norm === null) {
                $errors['mpesa_phone'] = 'Enter a valid mobile number for M-Pesa payout.';
            } elseif (trim((string) $form['mpesa_phone']) !== '') {
                update_row('users', array('phone' => '+' . $norm, 'updated_at' => gmdate('Y-m-d H:i:s')),
                    'id = ?', array((int) $me['id']));
            }
        } else {
            $in = $method === 'bank'
                ? array('account_name' => $form['account_name'], 'bank_name' => $form['bank_name'],
                        'account' => $form['account'])
                : array('paypal_email' => $form['paypal_email']);
            $saveDetails($in, $errors);
        }
        $me = current_user(true);
    }

    $payee = $errors ? null : marketer_payout_payee($me, $method, isset($form['mpesa_phone']) ? $form['mpesa_phone'] : '');
    if (!$errors && $payee === null) {
        $errors[$method === 'bank' ? 'account' : ($method === 'paypal' ? 'paypal_email' : 'mpesa_phone')]
            = 'Complete the payout destination details.';
    }

    if (!$errors) {
        try {
            payout_request($me['id'], $cents, $method, $payee[0], $payee[1]);
            flash('success', '<strong>Withdrawal requested.</strong> ' . e(money($cents))
                . ' (~KES ' . number_format(marketer_cents_to_kes($cents)) . ') via '
                . e(payout_method_label($method)) . '.');
            redirect('marketer/wallet.php');
        } catch (Exception $ex) {
            $errors['amount'] = $ex->getMessage();
        }
    }
}

// --- manage saved payout details --------------------------------------------
if (is_post() && input('action') === 'payout_details') {
    csrf_verify();
    $saveDetails(array(
        'mpesa_phone'  => input('mpesa_phone'),
        'account_name' => input('account_name'),
        'bank_name'    => input('bank_name'),
        'branch'       => input('branch'),
        'account'      => input('account'),
        'swift'        => input('swift'),
        'paypal_email' => input('paypal_email'),
    ), $detailErrors);

    if (!$detailErrors) {
        flash('success', 'Payout details saved.');
        redirect('marketer/wallet.php#payout-details');
    }
    $me = current_user(true);
}

$page  = max(1, (int) query('page', 1));
$total = (int) scalar('SELECT COUNT(*) FROM transactions WHERE user_id = ?', array($me['id']), 0);
$p     = paginate($total, 20, $page);
$txs   = transactions_for_user($me['id'], $p['per'], $p['offset']);

$payouts = all('SELECT * FROM payouts WHERE user_id = ? ORDER BY id DESC LIMIT 20', array($me['id']));
$ready   = $bal['available'] > 0 && $bal['available'] >= $minOut;
$opts    = marketer_payout_options($me);
$pickedMethod = isset($form['method']) && isset($opts[$form['method']]) ? $form['method'] : 'mpesa';
$pdBank  = bank_details($me);
$pdPP    = paypal_email($me);

$phead = array(
    'title' => 'Earnings & Wallet',
    'sub'   => 'You earn <strong>' . (int) $pct . '%</strong> of each registration fee paid by donors using <code class="mono">' . e(referral_code($me)) . '</code>.',
    'crumb' => 'Wallet',
    'meta'  => array(
        '<span class="chip">' . icon('money', 14) . ' Available: KES ' . number_format(marketer_cents_to_kes($bal['available'])) . '</span>',
        '<span class="chip">Min withdrawal ' . e(money($minOut)) . '</span>',
    ),
);

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/_nav.php'; ?>

      <div>
        <?php require __DIR__ . '/../includes/account-head.php'; ?>
        <div class="alert-stack"><?php render_flashes(); ?></div>

        <div class="balances">
          <div class="balance balance--available">
            <span class="balance__label">Available</span>
            <span class="balance__value">KES <?= number_format(marketer_cents_to_kes($bal['available'])) ?></span>
            <span class="balance__note"><?= e(money($bal['available'])) ?> ready to withdraw</span>
          </div>
          <div class="balance balance--paid">
            <span class="balance__label">Paid out</span>
            <span class="balance__value"><?= e(money($bal['paid'])) ?></span>
            <span class="balance__note">Completed payouts</span>
          </div>
          <div class="balance balance--lifetime">
            <span class="balance__label">Lifetime earned</span>
            <span class="balance__value"><?= e(money($bal['lifetime'])) ?></span>
            <span class="balance__note">Total commissions</span>
          </div>
        </div>

        <div class="grid grid--split" style="--split:1.65fr 1fr;gap:1.4rem;align-items:start;">

          <div class="panel">
            <div class="panel__head">
              <h2>Commission &amp; payout ledger</h2>
              <span class="muted" style="font-size:.85rem"><?= (int) $total ?> entries</span>
            </div>
            <?php if ($txs): ?>
              <div class="table-wrap">
                <table class="table table--stack">
                  <thead>
                    <tr><th>Date</th><th>Description</th><th>Status</th><th class="num">Amount</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($txs as $t): ?>
                      <tr>
                        <td class="td-date"><?= e(fmt_date($t['created_at'], 'j M Y')) ?></td>
                        <td class="td-main">
                          <span class="table__primary"><?= e($t['description']) ?></span>
                          <?php if ($t['reference']): ?>
                            <span class="table__sub"><?= e($t['reference']) ?></span>
                          <?php endif; ?>
                        </td>
                        <td><?= badge($t['status']) ?></td>
                        <td class="num" style="color:<?= $t['direction'] === 'credit' ? 'var(--ok)' : 'var(--bad)' ?>;font-weight:650">
                          <?= $t['direction'] === 'credit' ? '+' : '&minus;' ?><?= e(money($t['amount_cents'])) ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <?php render_pagination($p, 'wallet.php'); ?>
            <?php else: ?>
              <div class="empty">
                <h3>No commissions yet</h3>
                <p>Commissions credit automatically the moment a referred donor completes their registration payment.</p>
              </div>
            <?php endif; ?>
          </div>

          <div>
            <div class="panel mb-2" id="withdraw-panel">
              <div class="panel__head"><h2>Withdraw earnings</h2></div>
              <div class="panel__body">
                <form class="wform" method="post" data-guard novalidate>
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="payout">

                  <div class="wform__avail">
                    <span>Available</span>
                    <strong><?= e(money($bal['available'])) ?> (KES <?= number_format(marketer_cents_to_kes($bal['available'])) ?>)</strong>
                  </div>

                  <?php if (!$ready): ?>
                    <p class="wform__note">
                      <?= $bal['available'] <= 0
                          ? 'No earnings available to withdraw yet.'
                          : 'Minimum withdrawal is ' . e(money($minOut)) . '.' ?>
                    </p>
                  <?php endif; ?>

                  <div class="field">
                    <label class="label" for="mw-amount">Amount (<?= e(CURRENCY) ?>)</label>
                    <div class="input-group input-group--prefix wform__amount">
                      <span class="input-group__addon"><?= currency_symbol() ?></span>
                      <input class="input<?= isset($errors['amount']) ? ' is-invalid' : '' ?>" type="text"
                             id="mw-amount" name="amount" inputmode="decimal" autocomplete="off"
                             value="<?= e(isset($form['amount']) ? $form['amount'] : number_format($bal['available'] / 100, 2, '.', '')) ?>"
                             <?= $ready ? '' : 'disabled' ?>>
                      <button class="wform__max" type="button" tabindex="-1"
                              data-fill="<?= e(number_format($bal['available'] / 100, 2, '.', '')) ?>"
                              data-fill-target="mw-amount" <?= $ready ? '' : 'disabled' ?>>Max</button>
                    </div>
                    <?php if (isset($errors['amount'])): ?>
                      <span class="error-text"><?= e($errors['amount']) ?></span>
                    <?php endif; ?>
                  </div>

                  <fieldset class="wform__to">
                    <legend class="label">Receive via</legend>
                    <label class="wopt">
                      <input type="radio" name="method" value="mpesa" data-withdraw-method
                             <?= $pickedMethod === 'mpesa' ? 'checked' : '' ?> <?= $ready ? '' : 'disabled' ?>>
                      <span class="wopt__icon"><?= icon('card', 17) ?></span>
                      <span class="wopt__text">
                        <span class="wopt__name">M-Pesa mobile money</span>
                        <span class="wopt__sub<?= $opts['mpesa']['ready'] ? '' : ' is-empty' ?>">
                          <?= $opts['mpesa']['ready'] ? e($opts['mpesa']['summary']) : 'Add number' ?>
                        </span>
                      </span>
                    </label>
                    <div class="wform__pane" data-withdraw-pane="mpesa"<?= $pickedMethod === 'mpesa' ? '' : ' hidden' ?>>
                      <div class="field">
                        <label class="label" for="mw-mpesa_phone">M-Pesa number</label>
                        <input class="input<?= isset($errors['mpesa_phone']) ? ' is-invalid' : '' ?>" type="tel"
                               id="mw-mpesa_phone" name="mpesa_phone"
                               value="<?= e(isset($form['mpesa_phone']) ? $form['mpesa_phone'] : msisdn_display($me['phone'])) ?>"
                               placeholder="0712 345 678">
                        <?php if (isset($errors['mpesa_phone'])): ?>
                          <span class="error-text"><?= e($errors['mpesa_phone']) ?></span>
                        <?php endif; ?>
                      </div>
                    </div>

                    <label class="wopt">
                      <input type="radio" name="method" value="bank" data-withdraw-method
                             <?= $pickedMethod === 'bank' ? 'checked' : '' ?> <?= $ready ? '' : 'disabled' ?>>
                      <span class="wopt__icon"><?= icon('bank', 17) ?></span>
                      <span class="wopt__text">
                        <span class="wopt__name">Bank transfer</span>
                        <span class="wopt__sub<?= $opts['bank']['ready'] ? '' : ' is-empty' ?>">
                          <?= $opts['bank']['ready'] ? e($opts['bank']['summary']) : 'Add details' ?>
                        </span>
                      </span>
                    </label>
                    <?php if (!$opts['bank']['ready']): ?>
                      <div class="wform__pane" data-withdraw-pane="bank"<?= $pickedMethod === 'bank' ? '' : ' hidden' ?>>
                        <div class="field">
                          <label class="label" for="mw-account_name">Account name</label>
                          <input class="input" type="text" id="mw-account_name" name="account_name"
                                 value="<?= e(isset($form['account_name']) ? $form['account_name'] : $me['full_name']) ?>">
                        </div>
                        <div class="wform__two">
                          <div class="field">
                            <label class="label" for="mw-bank_name">Bank</label>
                            <input class="input" type="text" id="mw-bank_name" name="bank_name"
                                   value="<?= e(isset($form['bank_name']) ? $form['bank_name'] : '') ?>" placeholder="Equity Bank">
                          </div>
                          <div class="field">
                            <label class="label" for="mw-account">Account no.</label>
                            <input class="input" type="text" id="mw-account" name="account" inputmode="numeric"
                                   value="<?= e(isset($form['account']) ? $form['account'] : '') ?>">
                          </div>
                        </div>
                      </div>
                    <?php endif; ?>

                    <label class="wopt">
                      <input type="radio" name="method" value="paypal" data-withdraw-method
                             <?= $pickedMethod === 'paypal' ? 'checked' : '' ?> <?= $ready ? '' : 'disabled' ?>>
                      <span class="wopt__icon"><?= icon('at', 17) ?></span>
                      <span class="wopt__text">
                        <span class="wopt__name">PayPal</span>
                        <span class="wopt__sub<?= $opts['paypal']['ready'] ? '' : ' is-empty' ?>">
                          <?= $opts['paypal']['ready'] ? e($opts['paypal']['summary']) : 'Add email' ?>
                        </span>
                      </span>
                    </label>
                    <?php if (!$opts['paypal']['ready']): ?>
                      <div class="wform__pane" data-withdraw-pane="paypal"<?= $pickedMethod === 'paypal' ? '' : ' hidden' ?>>
                        <div class="field">
                          <label class="label" for="mw-paypal_email">PayPal email</label>
                          <input class="input" type="email" id="mw-paypal_email" name="paypal_email"
                                 value="<?= e(isset($form['paypal_email']) ? $form['paypal_email'] : $me['email']) ?>">
                        </div>
                      </div>
                    <?php endif; ?>
                  </fieldset>

                  <button class="btn btn--block wform__go" type="submit" data-busy="Requesting..."
                          <?= $ready ? '' : 'disabled' ?>>
                    Request withdrawal
                  </button>
                </form>
              </div>
            </div>

            <div class="panel mb-2" id="payout-details">
              <div class="panel__head"><h2>Saved payout details</h2></div>
              <div class="panel__body">
                <form class="pdform" method="post" data-guard novalidate>
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="payout_details">
                  <div class="field">
                    <label class="label" for="pd-mpesa">M-Pesa number</label>
                    <input class="input" type="tel" id="pd-mpesa" name="mpesa_phone" value="<?= e(msisdn_display($me['phone'])) ?>">
                  </div>
                  <div class="field">
                    <label class="label" for="pd-account_name">Bank account name</label>
                    <input class="input" type="text" id="pd-account_name" name="account_name"
                           value="<?= e($pdBank ? $pdBank['account_name'] : $me['full_name']) ?>">
                  </div>
                  <div class="pdform__two">
                    <div class="field">
                      <label class="label" for="pd-bank_name">Bank</label>
                      <input class="input" type="text" id="pd-bank_name" name="bank_name"
                             value="<?= e($pdBank ? $pdBank['bank_name'] : '') ?>">
                    </div>
                    <div class="field">
                      <label class="label" for="pd-account">Account no.</label>
                      <input class="input" type="text" id="pd-account" name="account" inputmode="numeric"
                             placeholder="<?= $pdBank && $pdBank['account'] !== '' ? e('****' . substr($pdBank['account'], -4)) : '' ?>">
                    </div>
                  </div>
                  <div class="field">
                    <label class="label" for="pd-paypal">PayPal email</label>
                    <input class="input" type="email" id="pd-paypal" name="paypal_email" value="<?= e($pdPP) ?>">
                  </div>
                  <button class="btn btn--ghost btn--block" type="submit" data-busy="Saving...">Save payout details</button>
                </form>
              </div>
            </div>

            <div class="panel">
              <div class="panel__head"><h2>Withdrawal requests</h2></div>
              <?php if ($payouts): ?>
                <div class="table-wrap">
                  <table class="table table--stack">
                    <thead><tr><th>Reference</th><th class="num">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                      <?php foreach ($payouts as $po): ?>
                        <tr>
                          <td>
                            <span class="table__primary"><code class="mono"><?= e($po['reference']) ?></code></span>
                            <span class="table__sub"><?= e(fmt_date($po['created_at'])) ?> &middot; <?= e(payout_method_label($po['method'])) ?></span>
                          </td>
                          <td class="num"><?= e(money($po['amount_cents'])) ?></td>
                          <td><?= badge($po['status']) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php else: ?>
                <div class="empty"><p>No withdrawal requests yet.</p></div>
              <?php endif; ?>
            </div>
          </div>

        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

