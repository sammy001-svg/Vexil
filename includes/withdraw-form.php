<?php
/**
 * VEXIL - the withdrawal form. One form, used by the dialog and by the wallet
 * page, so the two can never drift apart again: when they were separate, the
 * dialog gained bank fields the page lacked, and a mistake made in the dialog
 * landed on a page with nowhere to show the error.
 *
 * Set $wf before including:
 *   'prefix' => 'wm-'            keeps ids unique when both copies are on a page
 *   'user'   => array            the signed-in donor
 *   'errors' => array            field => message, from a failed submission
 *   'values' => array            what was submitted, to put back
 *
 * Saved payout details are shown back as a summary to choose, never as
 * fields. Fields appear only for a method that has nothing on file yet.
 */
$wfP      = $wf['prefix'];
$wfUser   = $wf['user'];
$wfErr    = isset($wf['errors']) ? $wf['errors'] : array();
$wfVal    = isset($wf['values']) ? $wf['values'] : array();
$wfBal    = balances($wfUser['id']);
$wfMin    = (int) setting('min_payout_cents', 5000);
$wfReady  = $wfBal['available'] > 0 && $wfBal['available'] >= $wfMin;
$wfOpts   = payout_options($wfUser);
$wfIcons  = array('bank' => 'bank', 'paypal' => 'at');

// Preselect what was submitted, else the first method that is set up.
$wfMethod = isset($wfVal['method']) && isset($wfOpts[$wfVal['method']]) ? $wfVal['method'] : null;
if ($wfMethod === null) {
    foreach ($wfOpts as $m => $o) {
        if ($o['ready']) { $wfMethod = $m; break; }
    }
}
if ($wfMethod === null) {
    $wfMethod = 'bank';
}

$wfv = function ($k, $default = '') use ($wfVal) {
    return isset($wfVal[$k]) ? $wfVal[$k] : $default;
};
$wfe = function ($k) use ($wfErr) {
    return isset($wfErr[$k]) ? '<span class="error-text">' . e($wfErr[$k]) . '</span>' : '';
};
?>
<form class="wform" method="post" action="<?= e(url('account/wallet.php')) ?>" data-guard novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="payout">

  <div class="wform__avail">
    <span>Available</span>
    <strong><?= e(money($wfBal['available'])) ?></strong>
  </div>

  <?php if (!$wfReady): ?>
    <p class="wform__note">
      <?= $wfBal['available'] <= 0
          ? 'Nothing to withdraw yet.'
          : 'The minimum withdrawal is ' . e(money($wfMin)) . '.' ?>
    </p>
  <?php endif; ?>

  <div class="field">
    <label class="label" for="<?= $wfP ?>amount">Amount</label>
    <div class="input-group input-group--prefix wform__amount">
      <span class="input-group__addon"><?= currency_symbol() ?></span>
      <input class="input<?= isset($wfErr['amount']) ? ' is-invalid' : '' ?>" type="text"
             id="<?= $wfP ?>amount" name="amount" inputmode="decimal" autocomplete="off"
             value="<?= e($wfv('amount', number_format($wfBal['available'] / 100, 2, '.', ''))) ?>"
             <?= $wfReady ? '' : 'disabled' ?>>
      <button class="wform__max" type="button" tabindex="-1"
              data-fill="<?= e(number_format($wfBal['available'] / 100, 2, '.', '')) ?>"
              data-fill-target="<?= $wfP ?>amount" <?= $wfReady ? '' : 'disabled' ?>>Max</button>
    </div>
    <?= $wfe('amount') ?>
  </div>

  <fieldset class="wform__to">
    <legend class="label">Pay to</legend>
    <?php foreach ($wfOpts as $m => $o): ?>
      <label class="wopt">
        <input type="radio" name="method" value="<?= e($m) ?>" data-withdraw-method
               <?= $wfMethod === $m ? 'checked' : '' ?> <?= $wfReady ? '' : 'disabled' ?>>
        <span class="wopt__icon"><?= icon($wfIcons[$m], 17) ?></span>
        <span class="wopt__text">
          <span class="wopt__name"><?= e(payout_method_label($m)) ?></span>
          <span class="wopt__sub<?= $o['ready'] ? '' : ' is-empty' ?>">
            <?= $o['ready'] ? e($o['summary']) : 'Add details' ?>
          </span>
        </span>
      </label>
      <?php // Its fields, when there is nothing on file, open right under it. ?>
      <?php if ($m === 'bank'): ?>
      <?php if (!$wfOpts['bank']['ready']): ?>
        <div class="wform__pane" data-withdraw-pane="bank"<?= $wfMethod === 'bank' ? '' : ' hidden' ?>>
          <div class="field">
            <label class="label" for="<?= $wfP ?>account_name">Account name</label>
            <input class="input<?= isset($wfErr['account_name']) ? ' is-invalid' : '' ?>" type="text"
                   id="<?= $wfP ?>account_name" name="account_name" autocomplete="name"
                   value="<?= e($wfv('account_name', $wfUser['full_name'])) ?>">
            <?= $wfe('account_name') ?>
          </div>
          <div class="wform__two">
            <div class="field">
              <label class="label" for="<?= $wfP ?>bank_name">Bank</label>
              <input class="input<?= isset($wfErr['bank_name']) ? ' is-invalid' : '' ?>" type="text"
                     id="<?= $wfP ?>bank_name" name="bank_name" value="<?= e($wfv('bank_name')) ?>"
                     placeholder="e.g. Equity Bank">
              <?= $wfe('bank_name') ?>
            </div>
            <div class="field">
              <label class="label" for="<?= $wfP ?>account">Account number</label>
              <input class="input<?= isset($wfErr['account']) ? ' is-invalid' : '' ?>" type="text"
                     id="<?= $wfP ?>account" name="account" inputmode="numeric" autocomplete="off"
                     value="<?= e($wfv('account')) ?>">
              <?= $wfe('account') ?>
            </div>
          </div>
        </div>
      <?php endif; ?>
      <?php elseif ($m === 'paypal'): ?>
      <?php if (!$wfOpts['paypal']['ready']): ?>
        <div class="wform__pane" data-withdraw-pane="paypal"<?= $wfMethod === 'paypal' ? '' : ' hidden' ?>>
          <div class="field">
            <label class="label" for="<?= $wfP ?>paypal_email">PayPal email</label>
            <input class="input<?= isset($wfErr['paypal_email']) ? ' is-invalid' : '' ?>" type="email"
                   id="<?= $wfP ?>paypal_email" name="paypal_email" autocomplete="email"
                   value="<?= e($wfv('paypal_email', $wfUser['email'])) ?>">
            <?= $wfe('paypal_email') ?>
          </div>
        </div>
      <?php endif; ?>
      <?php endif; ?>
    <?php endforeach; ?>
    <?= $wfe('method') ?>
  </fieldset>


  <button class="btn btn--block wform__go" type="submit" data-busy="Requesting..."
          <?= $wfReady ? '' : 'disabled' ?>>
    Request withdrawal
  </button>

  <a class="wform__edit" href="<?= e(url('account/wallet.php#payout-details')) ?>">Manage payout details</a>
</form>
<?php unset($wf, $wfP, $wfUser, $wfErr, $wfVal, $wfBal, $wfMin, $wfReady, $wfOpts, $wfIcons, $wfMethod, $wfv, $wfe); ?>
