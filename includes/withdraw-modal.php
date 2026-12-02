<?php
/**
 * VEXIL - withdrawal dialog.
 *
 * Opened by the "Request withdrawal" button in the sidebar. Without
 * JavaScript that button is a link to the wallet page, which carries the same
 * form, so nothing here is required to ask for money.
 *
 * Kept deliberately small: the amount, where it goes, one button. Saved payout
 * details are chosen, not retyped, and are managed on the wallet page.
 *
 * Expects $me (the signed-in donor) in scope.
 */
?>
<div class="modal" id="withdraw-modal" hidden aria-hidden="true">
  <div class="modal__scrim" data-modal-close></div>

  <div class="modal__panel modal__panel--sm" role="dialog" aria-modal="true" aria-labelledby="withdraw-title">
    <div class="modal__head">
      <h2 class="modal__title" id="withdraw-title">Withdraw</h2>
      <button class="modal__x" type="button" data-modal-close aria-label="Close">&times;</button>
    </div>
    <div class="modal__body">
      <?php
      $wf = array('prefix' => 'wm-', 'user' => $me, 'errors' => array(), 'values' => array());
      require __DIR__ . '/withdraw-form.php';
      ?>
    </div>
  </div>
</div>
