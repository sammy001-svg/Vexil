<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Wallet and Payouts';

$bal    = balances($me['id']);
$cat    = $me['category_id'] ? category_find($me['category_id']) : null;
$minOut = (int) setting('min_payout_cents', 5000);

$errors       = array();   // the withdrawal form
$detailErrors = array();   // the payout-details form
$form         = array();   // what was submitted, to put back

/**
 * Save whichever payout details were filled in. A bank form left entirely
 * blank, or an empty PayPal box, leaves what is on file alone.
 */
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
};

// --- request a withdrawal ----------------------------------------------------
if (is_post() && input('action') === 'payout') {
    csrf_verify();

    foreach (array('amount', 'method', 'account_name', 'bank_name', 'account', 'paypal_email') as $k) {
        $form[$k] = input($k);
    }
    $method = $form['method'];
    $cents  = (int) round(((float) str_replace(array(',', ' '), '', $form['amount'])) * 100);

    if (!isset(payout_methods()[$method])) {
        $errors['method'] = 'Choose bank transfer or PayPal.';
    }
    if ($cents <= 0) {
        $errors['amount'] = 'Enter the amount you want to withdraw.';
    }

    // Details typed into the form are for a method with nothing on file yet.
    // Only the chosen method's fields are sent - the others are disabled.
    if (!$errors) {
        $in = $method === 'bank'
            ? array('account_name' => $form['account_name'], 'bank_name' => $form['bank_name'],
                    'account' => $form['account'])
            : array('paypal_email' => $form['paypal_email']);
        $saveDetails($in, $errors);
        $me = current_user(true);
    }

    $payee = $errors ? null : payout_payee($me, $method);
    if (!$errors && $payee === null) {
        $errors[$method === 'bank' ? 'account' : 'paypal_email'] = $method === 'bank'
            ? 'Add the bank account to pay.'
            : 'Add the PayPal email to pay.';
    }

    if (!$errors) {
        try {
            payout_request($me['id'], $cents, $method, $payee[0], $payee[1]);
            flash('success', '<strong>Withdrawal requested.</strong> ' . e(money($cents))
                . ' to ' . e(payout_method_label($method)) . '. It is normally sent within three '
                . 'business days, and you will get a receipt by email.');
            redirect('account/wallet.php');
        } catch (Exception $ex) {
            $errors['amount'] = $ex->getMessage();
        }
    }
}

// --- manage saved payout details --------------------------------------------
if (is_post() && input('action') === 'payout_details') {
    csrf_verify();
    $saveDetails(array(
        'account_name' => input('account_name'),
        'bank_name'    => input('bank_name'),
        'branch'       => input('branch'),
        'account'      => input('account'),
        'swift'        => input('swift'),
        'paypal_email' => input('paypal_email'),
    ), $detailErrors);

    if (!$detailErrors) {
        flash('success', 'Payout details saved.');
        redirect('account/wallet.php#payout-details');
    }
    $me = current_user(true);
}

$bank = bank_details($me);

$page = max(1, (int) query('page', 1));
$total = (int) scalar('SELECT COUNT(*) FROM transactions WHERE user_id = ?', array($me['id']), 0);
$p     = paginate($total, 20, $page);
$txs   = transactions_for_user($me['id'], $p['per'], $p['offset']);

$payouts = all('SELECT * FROM payouts WHERE user_id = ? ORDER BY id DESC LIMIT 20', array($me['id']));

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => 'Wallet',
            'sub'   => $cat
                ? 'Earning <strong>' . e(money($cat['price_cents'])) . '</strong> per approved '
                  . 'collection on the ' . e($cat['name']) . ' programme.'
                : 'Your balances appear here once you are enrolled in a programme.',
            'crumb' => 'Wallet',
            'meta'  => array(
                '<span class="chip">' . icon('money', 14) . ' Paid in ' . e(CURRENCY) . '</span>',
                '<span class="chip">Minimum withdrawal ' . e(money($minOut)) . '</span>',
            ),
            'actions' => '<a class="btn btn--sm btn--ghost" href="' . e(url('account/statement.php')) . '">'
                       . icon('print', 15) . ' Statement</a>',
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <div class="balances">
          <div class="balance balance--pending">
            <span class="balance__label">Pending</span>
            <span class="balance__value"><?= e(money($bal['pending'])) ?></span>
            <span class="balance__note">Booked, awaiting collection</span>
          </div>
          <div class="balance balance--available">
            <span class="balance__label">Available</span>
            <span class="balance__value"><?= e(money($bal['available'])) ?></span>
            <span class="balance__note">Ready to withdraw</span>
          </div>
          <div class="balance balance--paid">
            <span class="balance__label">Paid out</span>
            <span class="balance__value"><?= e(money($bal['paid'])) ?></span>
            <span class="balance__note">Already sent to you</span>
          </div>
          <div class="balance balance--lifetime">
            <span class="balance__label">Lifetime</span>
            <span class="balance__value"><?= e(money($bal['lifetime'])) ?></span>
            <span class="balance__note">Total earned with Vexil</span>
          </div>
        </div>

        <div class="grid grid--split" style="--split:1.8fr 1fr;gap:1.4rem;align-items:start;">

          <!-- ------------------------------------------------- ledger -- -->
          <div class="panel">
            <div class="panel__head">
              <h2>Transaction history</h2>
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
                <div class="empty__icon"><?= icon('money', 24) ?></div>
                <h3>No transactions yet</h3>
                <p>Your first credit appears here as soon as a collection session is booked for you.</p>
              </div>
            <?php endif; ?>
          </div>

          <!-- ------------------------------------------- payout request -- -->
          <div>
            <div class="panel mb-2" id="withdraw-panel">
              <div class="panel__head"><h2>Withdraw</h2></div>
              <div class="panel__body">
                <?php
                $wf = array('prefix' => 'wp-', 'user' => $me, 'errors' => $errors, 'values' => $form);
                require __DIR__ . '/../includes/withdraw-form.php';
                ?>
              </div>
            </div>

            <?php
            $pdBank = bank_details($me);
            $pdPP   = paypal_email($me);
            $pdErr  = function ($k) use ($detailErrors) {
                return isset($detailErrors[$k]) ? '<span class="error-text">' . e($detailErrors[$k]) . '</span>' : '';
            };
            ?>
            <div class="panel mb-2" id="payout-details">
              <div class="panel__head"><h2>Payout details</h2></div>
              <div class="panel__body">
                <form class="pdform" method="post" data-guard novalidate>
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="payout_details">

                  <fieldset class="pdform__set">
                    <legend><?= icon('bank', 15) ?> Bank account</legend>
                    <div class="field">
                      <label class="label" for="pd-account_name">Account name</label>
                      <input class="input<?= isset($detailErrors['account_name']) ? ' is-invalid' : '' ?>" type="text"
                             id="pd-account_name" name="account_name" autocomplete="name"
                             value="<?= e($pdBank ? $pdBank['account_name'] : $me['full_name']) ?>">
                      <?= $pdErr('account_name') ?>
                    </div>
                    <div class="pdform__two">
                      <div class="field">
                        <label class="label" for="pd-bank_name">Bank</label>
                        <input class="input<?= isset($detailErrors['bank_name']) ? ' is-invalid' : '' ?>" type="text"
                               id="pd-bank_name" name="bank_name" placeholder="e.g. Equity Bank"
                               value="<?= e($pdBank ? $pdBank['bank_name'] : '') ?>">
                        <?= $pdErr('bank_name') ?>
                      </div>
                      <div class="field">
                        <label class="label" for="pd-branch">Branch <span class="muted">(optional)</span></label>
                        <input class="input" type="text" id="pd-branch" name="branch"
                               value="<?= e($pdBank ? $pdBank['branch'] : '') ?>">
                      </div>
                    </div>
                    <div class="pdform__two">
                      <div class="field">
                        <label class="label" for="pd-account">Account number</label>
                        <?php /* Never sent back in full: an empty box keeps the number on file. */ ?>
                        <input class="input<?= isset($detailErrors['account']) ? ' is-invalid' : '' ?>" type="text"
                               id="pd-account" name="account" inputmode="numeric" autocomplete="off"
                               placeholder="<?= $pdBank && $pdBank['account'] !== ''
                                   ? e('On file: ' . str_repeat(chr(0xE2) . chr(0x80) . chr(0xA2), 4) . substr($pdBank['account'], -4))
                                   : '' ?>">
                        <?= $pdErr('account') ?>
                      </div>
                      <div class="field">
                        <label class="label" for="pd-swift">SWIFT <span class="muted">(optional)</span></label>
                        <input class="input<?= isset($detailErrors['swift']) ? ' is-invalid' : '' ?>" type="text"
                               id="pd-swift" name="swift" maxlength="11"
                               value="<?= e($pdBank ? $pdBank['swift'] : '') ?>">
                        <?= $pdErr('swift') ?>
                      </div>
                    </div>
                  </fieldset>

                  <fieldset class="pdform__set">
                    <legend><?= icon('at', 15) ?> PayPal</legend>
                    <div class="field">
                      <label class="label" for="pd-paypal_email">PayPal email</label>
                      <input class="input<?= isset($detailErrors['paypal_email']) ? ' is-invalid' : '' ?>" type="email"
                             id="pd-paypal_email" name="paypal_email" autocomplete="email"
                             value="<?= e($pdPP) ?>" placeholder="name@example.com">
                      <?= $pdErr('paypal_email') ?>
                    </div>
                  </fieldset>

                  <button class="btn btn--block" type="submit" data-busy="Saving...">Save payout details</button>
                  <p class="pdform__lock"><?= icon('lock', 13) ?> Your account number is stored encrypted.</p>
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

        <div class="callout mt-2">
          <strong>How the three balances work.</strong>
          <em>Pending</em> is money reserved for a session that has been booked but not yet collected.
          <em>Available</em> is money from a completed session that cleared the laboratory, which you
          can withdraw now. <em>Paid out</em> is money already sent to you.
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
