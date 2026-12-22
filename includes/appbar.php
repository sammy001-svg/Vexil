<?php
/**
 * VEXIL - mobile bottom navigation.
 * ---------------------------------------------------------------------------
 * Shown only below 860px, where it turns the site into something that behaves
 * like an app: the handful of things people actually need are always one tap
 * away, instead of behind the hamburger menu.
 *
 * The items change with who is signed in.
 */

$abUser    = current_user();
$abCurrent = current_page();

// Which directory are we in? The account pages share file names with the
// public site (index.php), so the path matters.
$abScript    = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
$abInAccount = strpos($abScript, '/account/') !== false;
$abInMarketer= strpos($abScript, '/marketer/') !== false;

if ($abUser && $abUser['role'] === 'user') {
    // --- Signed-in donor ---------------------------------------------------
    $abUnread = notifications_unread_count($abUser['id']);
    $abItems  = array(
        array('account/',                 'index.php',         'home',     'Overview', 0, $abInAccount),
        array('account/sessions.php',     'sessions.php',      'calendar', 'Sessions', 0, $abInAccount),
        array('account/wallet.php',       'wallet.php',        'money',    'Wallet',   0, $abInAccount),
        array('account/notifications.php','notifications.php', 'bell',     'Alerts',   $abUnread, $abInAccount),
        array('account/profile.php',      'profile.php',       'user',     'Account',  0, $abInAccount),
    );
} elseif ($abUser && $abUser['role'] === 'marketer') {
    // --- Signed-in marketer ------------------------------------------------
    $abUnread = notifications_unread_count($abUser['id']);
    $abItems  = array(
        array('marketer/',                 'index.php',         'home',  'Overview', 0, $abInMarketer),
        array('marketer/donors.php',       'donors.php',        'users', 'Donors',   0, $abInMarketer),
        array('marketer/wallet.php',       'wallet.php',        'money', 'Wallet',   0, $abInMarketer),
        array('marketer/notifications.php','notifications.php', 'bell',  'Alerts',   $abUnread, $abInMarketer),
        array('marketer/security.php',     'security.php',      'lock',  'Security', 0, $abInMarketer),
    );
} elseif ($abUser) {
    // --- Signed-in staff or administrator ----------------------------------
    $abItems = array(
        array('index.php',            'index.php',   'home',  'Home',  0, !$abInAccount),
        array('categories.php',       'categories.php', 'grid', 'Packages', 0, true),
        array('admin/',               '',            'chart', 'Admin', 0, false),
        array('account/',             '',            'user',  'Account', 0, false),
    );
} else {
    // --- Visitor -----------------------------------------------------------
    $abItems = array(
        array('index.php',        'index.php',        'home',  'Home',    0, true),
        array('categories.php',   'categories.php',   'grid',  'Packages',0, true),
        array('how-it-works.php', 'how-it-works.php', 'route', 'How',     0, true),
        array('login.php',        'login.php',        'login', 'Sign in', 0, true),
        array('register.php',     'register.php',     'plus',  'Join',    0, true),
    );
}
?>
<nav class="appbar" aria-label="Quick navigation">
  <?php foreach ($abItems as $ab):
      list($abHref, $abFile, $abIcon, $abLabel, $abCount, $abMatchable) = $ab;
      $abActive = $abMatchable && $abFile !== '' && $abCurrent === $abFile;
      $abIsCta  = ($abLabel === 'Join');
  ?>
    <a class="appbar__item<?= $abActive ? ' is-active' : '' ?><?= $abIsCta ? ' appbar__item--cta' : '' ?>"
       href="<?= e(url($abHref)) ?>"<?= $abActive ? ' aria-current="page"' : '' ?>>
      <span style="position:relative;display:inline-flex">
        <?= icon($abIcon, 21) ?>
        <?php if ($abCount > 0): ?>
          <span class="appbar__count"><?= $abCount > 9 ? '9+' : (int) $abCount ?></span>
        <?php endif; ?>
      </span>
      <span class="appbar__label"><?= e($abLabel) ?></span>
    </a>
  <?php endforeach; ?>
</nav>
