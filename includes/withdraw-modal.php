<?php
/**
 * VEXIL - withdrawal dialog.
 *
 * Included once per portal page by account-nav.php. The sidebar button opens
 * it; without JavaScript that button is an ordinary link to the wallet, where
 * the same fields exist inline, so nothing here is required to request money.
 *
 * It posts to wallet.php, which is the only place a payout is created. The
 * dialog collects the details, it does not decide anything.
 *
 * Expects $me (the signed-in donor) to be in scope.
 */
$wmBal   = balances($me['id']);
$wmMin   = (int) setting('min_payout_cents', 5000);
$wmBank  = bank_details($me);
$wmReady = $wmBal['available'] >= $wmMin && $wmBal['available'] > 0;
?>
<div class="modal" id="withdraw-modal" hidden aria-hidden="true">
  <div class="modal__scrim" data-modal-close></div>

  <div class="modal__panel" role="dialog" aria-modal="true" aria-labelledby="withdraw-title">
    <div class="modal__head">
      <h2 class="modal__title" id="withdraw-title">Request a withdrawal</h2>
      <button class="modal__x" type="button" data-modal-close aria-label="Close">&times;</button>
    </div>

    <form method="post" action="<?= e(url('account/wallet.php')) ?>" data-guard novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="payout">

      <div class="modal__body">

        <div class="modal__figure">
          <span class="modal__figure-label">Available to withdraw</span>
          <span class="modal__figure-value"><?= e(money($wmBal['available'])) ?></span>
          <?php if ($wmBal['pending'] > 0): ?>
            <span class="modal__figure-note">
              <?= e(money($wmBal['pending'])) ?> still pending &mdash; that clears once the
              collection it belongs to has passed laboratory assessment.
            </span>
          <?php endif; ?>
        </div>

        <?php if (!$wmReady): ?>
          <div class="callout callout--warn">
            <?php if ($wmBal['available'] <= 0): ?>
              <strong>There is nothing to withdraw yet.</strong>
              Compensation becomes available after a collection is completed and assessed.
            <?php else: ?>
              <strong>The minimum withdrawal is <?= e(money($wmMin)) ?>.</strong>
              You have <?= e(money($wmBal['available'])) ?> available, so a little more is
              needed before this can go through.
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="field">
          <label class="label" for="wm-amount">Amount</label>
          <div class="input-group input-group--prefix">
            <span class="input-group__addon"><?= currency_symbol() ?></span>
            <input class="input" type="text" id="wm-amount" name="amount" inputmode="decimal"
                   value="<?= e(number_format($wmBal['available'] / 100, 2, '.', '')) ?>"
                   <?= $wmReady ? '' : 'disabled' ?>>
          </div>
          <span class="hint">
            Minimum <?= e(money($wmMin)) ?>. You can take any amount up to
            <?= e(money($wmBal['available'])) ?>.
          </span>
        </div>

        <div class="field">
          <label class="label" for="wm-method">Pay me by</label>
          <select class="select" id="wm-method" name="method" data-withdraw-method
                  <?= $wmReady ? '' : 'disabled' ?>>
            <option value="bank"<?= $wmBank ? ' selected' : '' ?>>Bank transfer (direct debit)</option>
            <option value="mpesa"<?= $wmBank ? '' : ' selected' ?>>M-Pesa</option>
            <option value="wire">International wire</option>
          </select>
        </div>

        <!-- M-Pesa -->
        <div data-withdraw-pane="mpesa" hidden>
          <div class="field">
            <label class="label" for="wm-destination">M-Pesa number</label>
            <input class="input" type="tel" id="wm-destination" name="destination"
                   value="<?= e($me['phone']) ?>" placeholder="0712 345 678">
            <span class="hint">The number the money is sent to. It need not be the one on your account.</span>
          </div>
        </div>

        <!-- Bank / wire -->
        <div data-withdraw-pane="bank">
          <?php if ($wmBank): ?>
            <div class="callout callout--ok mb-2" style="font-size:.86rem">
              Using the details you saved
              <?= $wmBank['updated_at'] ? 'on ' . e(fmt_date($wmBank['updated_at'], 'j M Y')) : '' ?>.
              Change anything below and the new details are kept for next time.
            </div>
          <?php endif; ?>

          <div class="field">
            <label class="label" for="wm-account-name">Account holder's name</label>
            <input class="input" type="text" id="wm-account-name" name="account_name"
                   value="<?= e($wmBank ? $wmBank['account_name'] : $me['full_name']) ?>"
                   placeholder="As the bank holds it">
            <span class="hint">
              This must match the name on the account. A mismatch is the commonest reason a
              transfer is sent back.
            </span>
          </div>

          <div class="field">
            <label class="label" for="wm-bank-name">Bank</label>
            <input class="input" type="text" id="wm-bank-name" name="bank_name"
                   value="<?= e($wmBank ? $wmBank['bank_name'] : '') ?>"
                   placeholder="Equity Bank, KCB, Co-operative Bank...">
          </div>

          <div class="grid--split" style="--split:1fr 1fr;display:grid;gap:.9rem">
            <div class="field">
              <label class="label" for="wm-account">Account number</label>
              <input class="input" type="text" id="wm-account" name="account" autocomplete="off"
                     value="<?= e($wmBank ? $wmBank['account'] : '') ?>" placeholder="0123456789">
            </div>
            <div class="field">
              <label class="label" for="wm-branch">Branch <span class="muted">(optional)</span></label>
              <input class="input" type="text" id="wm-branch" name="branch"
                     value="<?= e($wmBank ? $wmBank['branch'] : '') ?>" placeholder="Westlands">
            </div>
          </div>

          <div class="field">
            <label class="label" for="wm-swift">
              SWIFT / BIC <span class="muted">(needed for an international wire)</span>
            </label>
            <input class="input" type="text" id="wm-swift" name="swift" maxlength="11"
                   value="<?= e($wmBank ? $wmBank['swift'] : '') ?>" placeholder="EQBLKENA">
          </div>

          <p class="hint" style="margin-top:.2rem">
            <?= icon('lock', 13) ?>
            Your account number is stored encrypted and is never shown in full again &mdash;
            not on this page, and not to staff processing the payment.
          </p>
        </div>

      </div>

      <div class="modal__foot">
        <button class="btn btn--ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn" type="submit" data-busy="Requesting..." <?= $wmReady ? '' : 'disabled' ?>>
          Request withdrawal
        </button>
      </div>
    </form>
  </div>
</div>
