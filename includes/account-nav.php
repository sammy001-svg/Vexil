<?php
/** VEXIL - donor portal sidebar. Expects a signed-in user. */
$me     = current_user();
$unread = notifications_unread_count($me['id']);
$app    = application_latest($me['id']);
$tier   = $me['category_id'] ? category_find($me['category_id']) : null;

$owedFee = (int) scalar_safe(
    'SELECT COUNT(*) FROM payments WHERE user_id = ? AND status IN ("pending","processing","failed","cancelled","expired")',
    array((int) $me['id']), 0);

$statusLabels = array(
    'none'     => 'Not yet applied',
    'pending'  => 'Under review',
    'approved' => 'Enrolled donor',
    'rejected' => 'Not approved',
    'retired'  => 'Retired donor',
);

$navGroups = array(
    'My programme' => array(
        array('index.php',       'Overview',         'shield',   0),
        array('application.php', 'Application',      'doc',      0),
        array('sessions.php',    'Collection dates', 'calendar', 0),
    ),
    'Money' => array(
        array('wallet.php',      'Wallet',           'money',    0),
        array('payment.php',     'Registration fee', 'card',     $owedFee),
        array('statement.php',   'Statement',        'print',    0),
    ),
    'Account' => array(
        array('notifications.php', 'Notifications',  'bell',     $unread),
        array('profile.php',       'My details',     'user',     0),
        array('security.php',      'Security',       'lock',     0),
    ),
);
?>
<aside class="side">

  <div class="donor-card">
    <div class="donor-card__top">
      <div class="donor-card__avatar" aria-hidden="true"><?= e(initials($me['full_name'])) ?></div>
      <div class="donor-card__who">
        <div class="donor-card__name"><?= e($me['full_name']) ?></div>
        <div class="donor-card__handle"><?= e($me['username']) ?></div>
      </div>
    </div>

    <div class="donor-card__id">
      <span>
        <span class="donor-card__id-label">Donor reference</span>
        <span class="donor-card__id-value"><?= e(donor_ref($me)) ?></span>
      </span>
      <span class="donor-card__flags" title="United States company, Kenyan collection suite">
        <img class="flag" src="<?= e(asset('img/flags/us.svg')) ?>" alt="United States" width="22" height="15">
        <img class="flag" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Kenya" width="22" height="15">
      </span>
    </div>

    <div>
      <?= badge($me['donor_status'], isset($statusLabels[$me['donor_status']])
            ? $statusLabels[$me['donor_status']] : $me['donor_status']) ?>
      <?php if ($app && $app['status'] === 'awaiting_payment'): ?>
        <?= badge('awaiting_payment', 'Fee due') ?>
      <?php endif; ?>
    </div>

    <?php if ($tier): ?>
      <div class="donor-card__tier">
        <span class="donor-card__tier-name"><?= e($tier['name']) ?></span>
        <span class="donor-card__tier-rate"><?= e(money_short($tier['price_cents'])) ?> / collection</span>
      </div>
    <?php endif; ?>
  </div>

  <nav class="side__nav" aria-label="Donor portal">
    <?php foreach ($navGroups as $groupName => $links): ?>
      <div class="side__group"><?= e($groupName) ?></div>
      <?php foreach ($links as $link): ?>
        <a href="<?= e(url('account/' . $link[0])) ?>"<?= current_page() === $link[0] ? ' class="is-active"' : '' ?>>
          <span style="display:inline-flex;align-items:center;gap:.6rem">
            <?= icon($link[2], 17) ?><?= e($link[1]) ?>
          </span>
          <?php if ($link[3] > 0): ?><span class="count"><?= (int) $link[3] ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>

  <div class="side__foot">
    <?php if (can_apply($me)): ?>
      <a class="btn btn--block btn--sm" href="<?= e(url('account/apply.php')) ?>">
        <?= $app ? 'Apply again' : 'Apply to be a donor' ?>
      </a>
      <div style="height:.5rem"></div>
    <?php endif; ?>
    <a class="btn btn--ghost btn--block btn--sm" href="<?= e(url('logout.php')) ?>">Sign out</a>
    <p class="muted" style="font-size:.76rem;margin:.8rem 0 0;text-align:center">
      Need help? <a href="<?= e(url('contact.php')) ?>">Contact your coordinator</a>
    </p>
  </div>
</aside>
