<?php
/**
 * VEXIL - public page header.
 * Set $pageTitle, $pageDescription and optionally $bodyClass before including.
 */
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/bootstrap.php';
}

$pageTitle       = isset($pageTitle) ? $pageTitle : setting('site_name', APP_NAME);
$pageDescription = isset($pageDescription) ? $pageDescription
    : 'Vexil runs compensated sperm donor programmes for men in the United States and Kenya. '
    . 'Compare donor categories, see what each pays, and apply online.';
$bodyClass       = isset($bodyClass) ? $bodyClass : '';
$siteName        = setting('site_name', APP_NAME);
$me              = current_user();
$portal          = in_portal();

if ($portal) {
    $bodyClass = trim($bodyClass . ' is-portal page-' . preg_replace('/[^a-z0-9]+/', '-',
        strtolower(pathinfo(current_page(), PATHINFO_FILENAME))));
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | <?= e($siteName) ?></title>
<meta name="description" content="<?= e($pageDescription) ?>">
<meta name="theme-color" content="#0C2B3E">
<meta name="robots" content="<?= $portal ? 'noindex, nofollow' : 'index, follow' ?>">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:title" content="<?= e($pageTitle) ?>">
<meta property="og:description" content="<?= e($pageDescription) ?>">
<meta property="og:type" content="website">
<meta property="og:url" content="<?= e(url(current_page())) ?>">
<link rel="icon" href="<?= e(asset('img/logo.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(asset('img/logo.svg')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;750&display=swap">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>
<a class="skip-link" href="#main">Skip to main content</a>

<?php if ($portal):
    $ptUnread     = notifications_unread_count($me['id']);
    $ptFirst      = explode(' ', trim($me['full_name']))[0];
    $ptIsMarketer = ($me['role'] === 'marketer');
    $ptBase       = $ptIsMarketer ? 'marketer/' : 'account/';
?>
<!-- ======================================================= portal chrome ==
     A signed-in donor or marketer gets an application bar, not the brochure site's
     header: their account, their alerts, and a way out. -->
<header class="ptop">
  <div class="ptop__inner">
    <a class="ptop__brand" href="<?= e(url($ptBase)) ?>" aria-label="<?= e($siteName) ?> portal home">
      <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="30" height="30">
      <span class="ptop__name"><?= e($siteName) ?></span>
      <span class="ptop__tag"><?= $ptIsMarketer ? 'Marketer portal' : 'Donor portal' ?></span>
    </a>

    <div class="ptop__actions">
      <a class="ptop__site" href="<?= e(url('index.php')) ?>">Main website</a>

      <a class="ptop__icon<?= current_page() === 'notifications.php' ? ' is-active' : '' ?>"
         href="<?= e(url($ptBase . 'notifications.php')) ?>"
         aria-label="Notifications<?= $ptUnread ? ', ' . (int) $ptUnread . ' unread' : '' ?>">
        <?= icon('bell', 19) ?>
        <?php if ($ptUnread > 0): ?>
          <span class="ptop__count"><?= $ptUnread > 9 ? '9+' : (int) $ptUnread ?></span>
        <?php endif; ?>
      </a>

      <details class="ptop__menu" data-dismiss-outside>
        <summary aria-label="Account menu">
          <span class="ptop__avatar">
            <?php if (has_avatar($me)): ?>
              <img src="<?= e(avatar_url($me)) ?>" alt="" width="32" height="32">
            <?php else: ?>
              <?= e(initials($me['full_name'])) ?>
            <?php endif; ?>
          </span>
          <span class="ptop__who"><?= e($ptFirst) ?></span>
          <svg class="ptop__chev" width="12" height="12" viewBox="0 0 24 24" fill="none"
               stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div class="ptop__drop" role="menu">
          <div class="ptop__drop-head">
            <strong><?= e($me['full_name']) ?></strong>
            <span><?= e($me['email']) ?></span>
            <code><?= e($ptIsMarketer ? referral_code($me) : donor_ref($me)) ?></code>
          </div>
          <?php if ($ptIsMarketer): ?>
            <a role="menuitem" href="<?= e(url('marketer/')) ?>"><?= icon('grid', 16) ?> Overview</a>
            <a role="menuitem" href="<?= e(url('marketer/donors.php')) ?>"><?= icon('users', 16) ?> Registered donors</a>
            <a role="menuitem" href="<?= e(url('marketer/wallet.php')) ?>"><?= icon('money', 16) ?> Earnings &amp; withdrawals</a>
            <a role="menuitem" href="<?= e(url('marketer/security.php')) ?>"><?= icon('lock', 16) ?> Security</a>
          <?php else: ?>
            <a role="menuitem" href="<?= e(url('account/profile.php')) ?>"><?= icon('user', 16) ?> My details</a>
            <a role="menuitem" href="<?= e(url('account/security.php')) ?>"><?= icon('lock', 16) ?> Security</a>
            <a role="menuitem" href="<?= e(url('account/referrals.php')) ?>"><?= icon('users', 16) ?> Refer a friend</a>
            <a role="menuitem" href="<?= e(url('contact.php')) ?>"><?= icon('info', 16) ?> Contact your coordinator</a>
          <?php endif; ?>
          <a role="menuitem" class="ptop__drop-out" href="<?= e(url('logout.php')) ?>"><?= icon('login', 16) ?> Sign out</a>
        </div>
      </details>
    </div>
  </div>
</header>
<?php else: ?>

<!-- Utility strip: both national presences -->
<div class="topbar">
  <div class="wrap">
    <div class="topbar__set">
      <span class="topbar__item flagpair" title="United States and Kenya">
        <img class="flag" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="26" height="17">
        <span class="flagpair__sep">&middot;</span>
        <img class="flag" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="26" height="17">
        <span class="flagpair__label">USA &amp; Kenya</span>
      </span>
      <span class="topbar__item">Collection suite: <?= e(setting('collection_city', 'Nairobi')) ?>, <?= e(setting('collection_country', 'Kenya')) ?></span>
    </div>
    <div class="topbar__set">
      <a class="topbar__item" href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone_us', ''))) ?>">
        <?= e(setting('contact_phone_us', '')) ?>
      </a>
      <a class="topbar__item" href="mailto:<?= e(setting('contact_email', 'donors@vexil.com')) ?>">
        <?= e(setting('contact_email', 'donors@vexil.com')) ?>
      </a>
    </div>
  </div>
</div>

<header class="site-header">
  <div class="wrap">
    <a class="brand" href="<?= e(url('index.php')) ?>">
      <img class="brand__mark" src="<?= e(asset('img/logo.svg')) ?>" alt="" width="38" height="38">
      <span class="brand__text">
        <span class="brand__name"><?= e($siteName) ?></span>
        <span class="brand__sub">Donor Programmes</span>
      </span>
    </a>

    <?php /* On phones the utility strip is dropped, so the two flags ride in
             the header instead and the page keeps a single bar. */ ?>
    <span class="header-flags" title="United States and Kenya">
      <img src="<?= e(asset('img/flags/us.svg')) ?>" alt="United States" width="22" height="15">
      <img src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Kenya" width="22" height="15">
    </span>

    <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false"
            aria-controls="primary-nav" aria-label="Open the main menu"><span></span></button>

    <nav class="nav" id="primary-nav" aria-label="Main">
      <a href="<?= e(url('index.php')) ?>"<?= nav_active('index.php') ?>>Home</a>
      <a href="<?= e(url('categories.php')) ?>"<?= nav_active('categories.php') ?>>Donor Categories</a>
      <a href="<?= e(url('how-it-works.php')) ?>"<?= nav_active('how-it-works.php') ?>>How It Works</a>
      <a href="<?= e(url('eligibility.php')) ?>"<?= nav_active('eligibility.php') ?>>Eligibility</a>
      <a href="<?= e(url('about.php')) ?>"<?= nav_active('about.php') ?>>About</a>
      <a href="<?= e(url('faq.php')) ?>"<?= nav_active('faq.php') ?>>FAQ</a>
      <a href="<?= e(url('contact.php')) ?>"<?= nav_active('contact.php') ?>>Contact</a>

      <?php /* Account actions live in the header bar on desktop, which is
               hidden on phones. Repeat them inside the menu so a signed-in
               donor can always reach their account and sign out. */ ?>
      <?php if ($me): ?>
        <span class="nav__sep" aria-hidden="true"></span>
        <a class="nav__only-mobile" href="<?= e(url(portal_home_url($me))) ?>">My dashboard</a>
        <?php if (is_admin()): ?>
          <a class="nav__only-mobile" href="<?= e(url('admin/')) ?>">Administration</a>
        <?php endif; ?>
        <a class="nav__only-mobile" href="<?= e(url('logout.php')) ?>">Sign out</a>
      <?php else: ?>
        <span class="nav__sep" aria-hidden="true"></span>
        <a class="nav__only-mobile" href="<?= e(url('login.php')) ?>">Sign in</a>
        <a class="nav__only-mobile" href="<?= e(url('register.php')) ?>">Become a donor</a>
      <?php endif; ?>
    </nav>

    <div class="header-actions">
      <?php if ($me): ?>
        <a class="btn btn--ghost btn--sm" href="<?= e(url(portal_home_url($me))) ?>">My Dashboard</a>
        <?php if (is_admin()): ?>
          <a class="btn btn--navy btn--sm" href="<?= e(url('admin/')) ?>">Admin</a>
        <?php else: ?>
          <a class="btn btn--outline btn--sm" href="<?= e(url('logout.php')) ?>">Sign out</a>
        <?php endif; ?>
      <?php else: ?>
        <a class="btn btn--ghost btn--sm" href="<?= e(url('login.php')) ?>">Sign in</a>
        <a class="btn btn--sm" href="<?= e(url('register.php')) ?>">Become a Donor</a>
      <?php endif; ?>
    </div>
  </div>
</header>
<?php endif; ?>

<main id="main">
