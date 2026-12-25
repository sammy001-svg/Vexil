<?php
/**
 * VEXIL - donor portal sidebar. Expects a signed-in user.
 *
 * Built as a column of separate cards - identity, balance, referral, then
 * navigation - so each reads as its own thing. On a phone the same markup
 * collapses to compact rows and a scrolling tab strip, so the page's own
 * content starts on the first screen instead of under 800px of sidebar.
 *
 * It runs inside its own function so none of its variables reach the page
 * that includes it. It used to share the page's scope, and its nav loop's
 * $link overwrote the referrals page's own $link - which is why that page
 * showed "Array" where the referral link should have been.
 */
(function () {
$me     = current_user();
$unread = notifications_unread_count($me['id']);
$app    = application_latest($me['id']);
$tier   = $me['category_id'] ? category_find($me['category_id']) : null;

// A fee is owed only while the application is waiting on it. Counting failed
// or expired payment attempts instead kept a donor who retried and paid
// looking at "fee due" for ever, because the failed first attempt never goes
// away.
$feeDue = $app && $app['status'] === 'awaiting_payment';
$upgradeDue = (!$feeDue && function_exists('upgrade_open_for_user'))
    ? upgrade_open_for_user($me['id'])
    : null;

$sideBal = balances($me['id']);
$sideRef = referrals_open() ? referral_stats($me['id']) : null;
$sideMin = (int) setting('min_payout_cents', 5000);
$canDraw = $sideBal['available'] > 0 && $sideBal['available'] >= $sideMin;

$statusLabels = array(
    'none'     => 'Not yet applied',
    'pending'  => 'Under review',
    'approved' => 'Enrolled donor',
    'rejected' => 'Not approved',
    'retired'  => 'Retired donor',
);

// The registration-fee page only has something to show while a fee is owed;
// once paid it redirects with "nothing outstanding". So it appears only then.
$navGroups = array(
    'Programme' => array(
        array('index.php',       'Overview',         'grid',     0),
        array('application.php', 'Application',      'doc',      0),
        array('sessions.php',    'Collection dates', 'calendar', 0),
    ),
    'Money' => array_values(array_filter(array(
        array('wallet.php',      'Wallet',           'money',    0),
        $feeDue ? array('payment.php', 'Registration fee', 'card', 1) : null,
        (!$feeDue && $upgradeDue) ? array('payment.php', 'Category upgrade', 'card', 1) : null,
        array('statement.php',   'Statement',        'print',    0),
        $sideRef !== null ? array('referrals.php', 'Refer a friend', 'users', 0) : null,
    ))),
    'Account' => array(
        array('notifications.php', 'Notifications',  'bell',     $unread),
        array('profile.php',       'My details',     'user',     0),
        array('security.php',      'Security',       'lock',     0),
    ),
);

$here = current_page();
?>
<aside class="side" aria-label="Your account">

  <?php /* ======================================================= identity */ ?>
  <section class="pid">
    <div class="pid__top">
      <a class="pid__avatar<?= has_avatar($me) ? ' has-photo' : '' ?>"
         href="<?= e(url('account/profile.php#photo')) ?>"
         title="<?= has_avatar($me) ? 'Change your photo' : 'Add your photo' ?>">
        <?php if (has_avatar($me)): ?>
          <img src="<?= e(avatar_url($me)) ?>" alt="" width="52" height="52">
        <?php else: ?>
          <span aria-hidden="true"><?= e(initials($me['full_name'])) ?></span>
        <?php endif; ?>
        <span class="pid__cam" aria-hidden="true"><?= icon('camera', 11) ?></span>
      </a>
      <div class="pid__who">
        <div class="pid__name"><?= e($me['full_name']) ?></div>
        <div class="pid__handle">@<?= e($me['username']) ?></div>
      </div>
    </div>

    <div class="pid__meta">
      <div class="pid__ref">
        <span class="pid__label">Donor ref</span>
        <code><?= e(donor_ref($me)) ?></code>
      </div>
      <span class="pid__flags" title="United States company, Kenyan collection suite">
        <img src="<?= e(asset('img/flags/us.svg')) ?>" alt="United States" width="20" height="13">
        <img src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Kenya" width="20" height="13">
      </span>
    </div>

    <div class="pid__status">
      <span class="pid__dot pid__dot--<?= e($me['donor_status']) ?>" aria-hidden="true"></span>
      <?= e(isset($statusLabels[$me['donor_status']]) ? $statusLabels[$me['donor_status']] : $me['donor_status']) ?>
      <?php if ($tier): ?>
        <span class="pid__tier">
          <?= e($tier['name']) ?><span class="pid__rate"> &middot; <?= e(money_short($tier['price_cents'])) ?>/collection</span>
        </span>
      <?php endif; ?>
    </div>
  </section>

  <?php if (!has_avatar($me)): ?>
    <a class="pprompt" href="<?= e(url('account/profile.php#photo')) ?>">
      <span class="pprompt__icon"><?= icon('camera', 16) ?></span>
      <span class="pprompt__text">
        <strong>Add a profile photo</strong>
        <span>So your coordinator can recognise you at the suite.</span>
      </span>
      <span class="pprompt__go" aria-hidden="true">&rsaquo;</span>
    </a>
  <?php endif; ?>

  <?php if ($feeDue): ?>
    <a class="pprompt pprompt--due" href="<?= e(url('account/payment.php')) ?>">
      <span class="pprompt__icon"><?= icon('card', 16) ?></span>
      <span class="pprompt__text">
        <strong>Registration fee due</strong>
        <span>Your application reaches review once it is paid.</span>
      </span>
      <span class="pprompt__go" aria-hidden="true">&rsaquo;</span>
    </a>
  <?php elseif ($upgradeDue): ?>
    <a class="pprompt pprompt--due" href="<?= e(url('account/payment.php?ref=' . urlencode($upgradeDue['payment_reference']))) ?>">
      <span class="pprompt__icon"><?= icon('card', 16) ?></span>
      <span class="pprompt__text">
        <strong>Upgrade to <?= e($upgradeDue['to_name']) ?> approved</strong>
        <span>Pay <?= e(kes($upgradeDue['difference_kes'])) ?> top-up to activate.</span>
      </span>
      <span class="pprompt__go" aria-hidden="true">&rsaquo;</span>
    </a>
  <?php endif; ?>

  <?php /* ======================================================== balance */ ?>
  <section class="pmoney" aria-label="Your balance">
    <div class="pmoney__head">
      <span class="plabel">Balance</span>
      <a href="<?= e(url('account/wallet.php')) ?>">Wallet</a>
    </div>

    <div class="pmoney__rows">
      <div class="pmoney__row pmoney__row--ok">
        <span class="pmoney__k">Available</span>
        <span class="pmoney__v"><?= e(money($sideBal['available'])) ?></span>
      </div>
      <div class="pmoney__row pmoney__row--wait">
        <span class="pmoney__k">Pending</span>
        <span class="pmoney__v"><?= e(money($sideBal['pending'])) ?></span>
      </div>
    </div>

    <a class="btn btn--block btn--sm pmoney__btn<?= $canDraw ? '' : ' btn--outline' ?>"
       href="<?= e(url('account/wallet.php#withdraw')) ?>" data-withdraw-open>
      <?= icon('money', 15) ?>
      <span class="pmoney__btn-long">Request withdrawal</span><span class="pmoney__btn-short">Withdraw</span>
    </a>

    <?php if ($sideBal['available'] > 0 && $sideBal['available'] < $sideMin): ?>
      <p class="pmoney__hint">
        <?= e(money($sideMin)) ?> minimum &middot; <?= e(money($sideMin - $sideBal['available'])) ?> to go
      </p>
    <?php endif; ?>
  </section>

  <?php /* ======================================================= referral */ ?>
  <?php if ($sideRef !== null): ?>
    <section class="pref" aria-label="Refer a friend">
      <div class="pref__head">
        <span class="pref__title"><?= icon('users', 15) ?> Refer a friend</span>
        <span class="pref__pct">+<?= (int) referral_percent() ?>%</span>
      </div>

      <p class="pref__pitch">
        Earn <?= (int) referral_percent() ?>% of everything they are paid. It costs them nothing.
      </p>

      <div class="pref__code">
        <code><?= e(referral_code($me)) ?></code>
        <button class="pref__copy" type="button" data-copy="<?= e(referral_link($me)) ?>"
                aria-label="Copy your referral link">
          <?= icon('doc', 13) ?><span data-copy-label>Copy link</span>
        </button>
      </div>

      <?php if ($sideRef['total'] > 0): ?>
        <div class="pref__stats">
          <span><b><?= (int) $sideRef['qualified'] ?></b> earning</span>
          <?php if ($sideRef['pending'] > 0): ?>
            <span><b><?= (int) $sideRef['pending'] ?></b> pending</span>
          <?php endif; ?>
          <span><b><?= e(money($sideRef['earned'])) ?></b> earned</span>
        </div>
      <?php endif; ?>

      <a class="pref__more" href="<?= e(url('account/referrals.php')) ?>">
        <?= $sideRef['total'] > 0 ? 'Your referrals' : 'How it works' ?> &rarr;
      </a>
    </section>
  <?php endif; ?>

  <?php /* ===================================================== navigation */ ?>
  <nav class="pnav" aria-label="Donor portal">
    <?php foreach ($navGroups as $groupName => $links): ?>
      <div class="pnav__group"><?= e($groupName) ?></div>
      <?php foreach ($links as $link): ?>
        <a class="pnav__link<?= $here === $link[0] ? ' is-active' : '' ?>"
           href="<?= e(url('account/' . $link[0])) ?>"<?= $here === $link[0] ? ' aria-current="page"' : '' ?>>
          <?= icon($link[2], 17) ?>
          <span class="pnav__label"><?= e($link[1]) ?></span>
          <?php if ($link[3] > 0): ?><span class="pnav__count"><?= (int) $link[3] ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>

  <?php if (can_apply($me)): ?>
    <a class="btn btn--block pside-apply" href="<?= e(url('account/apply.php')) ?>">
      <?= icon('doc', 16) ?> <?= $app ? 'Apply again' : 'Apply to be a donor' ?>
    </a>
  <?php endif; ?>

  <p class="pside-help">
    Need help? <a href="<?= e(url('contact.php')) ?>">Contact your coordinator</a>
  </p>
</aside>

<?php require __DIR__ . '/withdraw-modal.php'; ?>
<?php
})();
