<?php
/**
 * VEXIL - marketer portal sidebar. Expects a signed-in marketer.
 */
(function () {
$me      = current_user();
$unread  = notifications_unread_count($me['id']);
$st      = marketer_stats($me['id']);
$code    = referral_code($me);
$link    = referral_link($me);
$pct     = marketer_commission_percent();
$minC    = marketer_min_payout_cents();
$canDraw = $st['available_cents'] > 0 && $st['available_cents'] >= $minC;

$navGroups = array(
    'Marketing' => array(
        array('index.php',         'Overview',          'grid',  0),
        array('donors.php',        'Registered donors', 'users', 0),
    ),
    'Money' => array(
        array('wallet.php',        'Earnings & wallet', 'money', 0),
    ),
    'Account' => array(
        array('notifications.php', 'Notifications',     'bell',  $unread),
        array('security.php',      'Security',          'lock',  0),
    ),
);

$here = current_page();
?>
<aside class="side" aria-label="Marketer account">

  <section class="pid">
    <div class="pid__top">
      <div class="pid__avatar">
        <span aria-hidden="true"><?= e(initials($me['full_name'])) ?></span>
      </div>
      <div class="pid__who">
        <div class="pid__name"><?= e($me['full_name']) ?></div>
        <div class="pid__handle">@<?= e($me['username']) ?></div>
      </div>
    </div>

    <div class="pid__meta">
      <div class="pid__ref">
        <span class="pid__label">Promo code</span>
        <code><?= e($code) ?></code>
      </div>
      <span class="pid__flags" title="United States and Kenya">
        <img src="<?= e(asset('img/flags/us.svg')) ?>" alt="United States" width="20" height="13">
        <img src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Kenya" width="20" height="13">
      </span>
    </div>

    <div class="pid__status">
      <span class="pid__dot pid__dot--approved" aria-hidden="true"></span>
      Active marketer
      <span class="pid__tier"><?= (int) $pct ?>% per registration fee</span>
    </div>
  </section>

  <section class="pmoney" aria-label="Your earnings balance">
    <div class="pmoney__head">
      <span class="plabel">Available</span>
      <a href="<?= e(url('marketer/wallet.php')) ?>">Wallet</a>
    </div>

    <div class="pmoney__rows">
      <div class="pmoney__row pmoney__row--ok">
        <span class="pmoney__k">KES equiv</span>
        <span class="pmoney__v">KES <?= number_format($st['available_kes']) ?></span>
      </div>
      <div class="pmoney__row">
        <span class="pmoney__k"><?= e(CURRENCY) ?></span>
        <span class="pmoney__v"><?= e(money($st['available_cents'])) ?></span>
      </div>
    </div>

    <a class="btn btn--block btn--sm pmoney__btn<?= $canDraw ? '' : ' btn--outline' ?>"
       href="<?= e(url('marketer/wallet.php#withdraw-panel')) ?>">
      <?= icon('money', 15) ?>
      <span>Request withdrawal</span>
    </a>

    <?php if ($st['available_cents'] > 0 && $st['available_cents'] < $minC): ?>
      <p class="pmoney__hint">
        <?= e(money($minC)) ?> minimum &middot; <?= e(money($minC - $st['available_cents'])) ?> to go
      </p>
    <?php endif; ?>
  </section>

  <section class="pref" aria-label="Your promo code">
    <div class="pref__head">
      <span class="pref__title"><?= icon('users', 15) ?> Promo link</span>
      <span class="pref__pct"><?= (int) $pct ?>%</span>
    </div>

    <p class="pref__pitch">
      Share your link or promo code to earn <?= (int) $pct ?>% of every registration fee paid.
    </p>

    <div class="pref__code">
      <code><?= e($code) ?></code>
      <button class="pref__copy" type="button" data-copy="<?= e($link) ?>"
              aria-label="Copy your referral link">
        <?= icon('doc', 13) ?><span data-copy-label>Copy link</span>
      </button>
    </div>

    <div class="pref__stats">
      <span><b><?= (int) $st['donors_total'] ?></b> signed up</span>
      <span><b><?= (int) $st['donors_paid'] ?></b> paid</span>
      <span><b>KES <?= number_format($st['earned_kes']) ?></b></span>
    </div>
  </section>

  <nav class="pnav" aria-label="Marketer portal">
    <?php foreach ($navGroups as $groupName => $links): ?>
      <div class="pnav__group"><?= e($groupName) ?></div>
      <?php foreach ($links as $l): ?>
        <a class="pnav__link<?= $here === $l[0] ? ' is-active' : '' ?>"
           href="<?= e(url('marketer/' . $l[0])) ?>"<?= $here === $l[0] ? ' aria-current="page"' : '' ?>>
          <?= icon($l[2], 17) ?>
          <span class="pnav__label"><?= e($l[1]) ?></span>
          <?php if ($l[3] > 0): ?><span class="pnav__count"><?= (int) $l[3] ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>

  <p class="pside-help">
    Need help? <a href="<?= e(url('contact.php')) ?>">Contact donor services</a>
  </p>
</aside>
<?php
})();

