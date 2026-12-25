<?php
/**
 * VEXIL - admin layout header.
 * Set $pageTitle and optionally $pageSubtitle before including.
 */
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/includes/bootstrap.php';
}
require_admin();

$me           = current_user();
$pageTitle    = isset($pageTitle) ? $pageTitle : 'Administration';
$pageSubtitle = isset($pageSubtitle) ? $pageSubtitle : '';
$siteName     = setting('site_name', APP_NAME);

$pendingApps  = (int) scalar('SELECT COUNT(*) FROM applications WHERE status IN ("pending","under_review")', array(), 0);
$openUpgrades = function_exists('upgrades_open_count') ? upgrades_open_count() : 0;
$pendingPays  = (int) scalar('SELECT COUNT(*) FROM payouts WHERE status IN ("requested","approved")', array(), 0);
$unreadMsgs   = (int) scalar('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0', array(), 0);
$todaySessions= (int) scalar('SELECT COUNT(*) FROM appointments WHERE status = "scheduled" AND session_date = CURDATE()', array(), 0);
$openFees     = (int) scalar(
    'SELECT COUNT(*) FROM payments WHERE status IN ("pending","processing")'
    . (manual_pay_installed() ? ' OR (manual_status = "submitted" AND status <> "paid")' : ''),
    array(), 0);
$failedSms    = (int) scalar('SELECT COUNT(*) FROM sms_log WHERE status = "failed" AND created_at > (UTC_TIMESTAMP() - INTERVAL 1 DAY)', array(), 0);

$navGroups = array(
    'Overview' => array(
        array('index.php',        'Dashboard',     0),
    ),
    'Donor management' => array(
        array('applications.php', 'Applications',  $pendingApps),
        array('donors.php',       'Donors',        0),
        array('upgrades.php',     'Category Upgrades', $openUpgrades),
        array('marketers.php',    'Marketers',     0),
        array('sessions.php',     'Collection Sessions', $todaySessions),
    ),
    'Money' => array(
        array('payments.php',     'Registration Fees', $openFees),
        array('fee-reminders.php','Unpaid Registrations', fee_reminder_count()),
        array('transactions.php', 'Ledger',        0),
        array('payouts.php',      'Payouts',       $pendingPays),
    ),
    'Site' => array(
        array('categories.php',   'Categories & Prices', 0),
        array('messages.php',     'Enquiries',     $unreadMsgs),
        array('emails.php',       'Email Log',     0),
        array('sms.php',          'SMS',           $failedSms),
    ),
    'System' => array(
        array('staff.php',        'Staff Accounts', 0),
        array('integrations.php', 'Integrations',   0),
        array('settings.php',     'Settings',       0),
        array('audit.php',        'Audit Log',      0),
    ),
);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | <?= e($siteName) ?> Admin</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0C2B3E">
<link rel="icon" href="<?= e(asset('img/logo.svg')) ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;750&display=swap">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin">
<a class="skip-link" href="#admin-main">Skip to main content</a>

<div class="admin-shell">

  <aside class="admin-side">
    <a class="admin-side__brand" href="<?= e(url('admin/index.php')) ?>">
      <img class="brand__mark" src="<?= e(asset('img/logo.svg')) ?>" alt="" width="34" height="34">
      <span class="brand__text">
        <span class="brand__name"><?= e($siteName) ?></span>
        <span class="brand__sub">Administration</span>
      </span>
    </a>

    <div class="admin-side__flags">
      <img class="flag" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="24" height="16">
      <img class="flag" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="24" height="16">
      <span>USA &middot; Kenya</span>
    </div>

    <nav class="admin-side__nav" aria-label="Administration">
      <?php foreach ($navGroups as $group => $items): ?>
        <div class="admin-side__group"><?= e($group) ?></div>
        <?php foreach ($items as $it): ?>
          <a href="<?= e(url('admin/' . $it[0])) ?>"<?= current_page() === $it[0] ? ' class="is-active"' : '' ?>>
            <span><?= e($it[1]) ?></span>
            <?php if ($it[2] > 0): ?><span class="count"><?= (int) $it[2] ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>

    <div class="admin-side__foot">
      <div><?= e($me['full_name']) ?></div>
      <div style="font-size:.76rem"><?= e(ucfirst($me['role'])) ?> &middot;
        <a href="<?= e(url('logout.php')) ?>">Sign out</a></div>
      <div style="margin-top:.6rem"><a href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener">View public site</a></div>
    </div>
  </aside>

  <div class="admin-main">
    <header class="admin-top">
      <div style="display:flex;align-items:center;gap:.8rem">
        <button class="admin-burger" type="button" data-admin-toggle aria-expanded="false"
                aria-label="Open the admin menu"><span></span></button>
        <div>
          <h1 class="admin-top__title"><?= e($pageTitle) ?></h1>
          <?php if ($pageSubtitle !== ''): ?>
            <div class="admin-top__sub"><?= e($pageSubtitle) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="admin-top__right">
        <?php if ($pendingApps > 0): ?>
          <a class="btn btn--sm btn--outline" href="<?= e(url('admin/applications.php?status=pending')) ?>">
            <?= $pendingApps ?> awaiting review
          </a>
        <?php endif; ?>
        <div class="admin-top__who">
          <strong><?= e($me['full_name']) ?></strong>
          <span><?= e(date('j M Y')) ?> &middot; <?= e(date('g:i A')) ?> ET</span>
        </div>
      </div>
    </header>

    <main class="admin-body" id="admin-main">
      <div class="alert-stack"><?php render_flashes(); ?></div>
