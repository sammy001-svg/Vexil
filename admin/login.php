<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle = 'Staff Sign In';

if (is_logged_in()) {
    redirect(is_admin() ? 'admin/index.php' : 'account/');
}

$identifier = '';
$error      = null;
$ip         = client_ip();

if (is_post()) {
    csrf_verify();
    $identifier = input('identifier');
    $password   = (string) input('password');

    if (login_is_locked($ip)) {
        $error = 'Too many attempts from this connection. Wait ' . (int) LOGIN_LOCKOUT_MINUTES
               . ' minutes and try again.';
    } else {
        $user = auth_attempt($identifier, $password);

        if ($user && in_array($user['role'], array('admin', 'staff'), true)) {
            login_attempts_clear($ip);
            auth_login_user($user['id']);
            audit('admin.login', 'user', $user['id']);
            flash('success', 'Signed in as ' . e($user['full_name']) . '.');
            redirect('admin/index.php');
        }

        login_attempt_record($ip, $identifier);
        $error = $user
            ? 'That account does not have administration access.'
            : 'Those credentials were not recognised.';
    }
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Staff Sign In | <?= e(setting('site_name', APP_NAME)) ?></title>
<meta name="robots" content="noindex, nofollow">
<link rel="icon" href="<?= e(asset('img/logo.svg')) ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;750&display=swap">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>
<section class="auth" style="min-height:100vh;display:flex;align-items:center">
  <div class="wrap">
    <div class="auth__card">

      <div class="auth__head">
        <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="52" height="52" style="margin:0 auto .9rem">
        <h1>Staff sign in</h1>
        <p><?= e(setting('site_name', APP_NAME)) ?> administration</p>
        <div class="flagpair" style="justify-content:center;margin-top:.8rem">
          <img class="flag" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="26" height="17">
          <img class="flag" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="26" height="17">
        </div>
      </div>

      <div class="alert-stack"><?php render_flashes(); ?></div>

      <?php if ($error): ?>
        <div class="alert alert--error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" data-guard novalidate>
        <?= csrf_field() ?>

        <div class="field">
          <label class="label" for="identifier">Username or email</label>
          <input class="input" type="text" id="identifier" name="identifier"
                 value="<?= e($identifier) ?>" required autofocus autocomplete="username">
        </div>

        <div class="field">
          <label class="label" for="password">Password</label>
          <div class="input-group">
            <input class="input" type="password" id="password" name="password"
                   required autocomplete="current-password">
            <button class="input-group__addon" type="button" data-toggle-password="password"
                    style="cursor:pointer;border-radius:0 var(--radius) var(--radius) 0">Show</button>
          </div>
        </div>

        <button class="btn btn--navy btn--lg btn--block" type="submit" data-busy="Signing in...">
          Sign in
        </button>
      </form>

      <div class="auth__foot">
        <a href="<?= e(url('index.php')) ?>">Back to the public site</a>
      </div>
      <p class="auth__aside">Access to this area is logged.</p>

    </div>
  </div>
</section>
<script src="<?= e(asset('js/main.js')) ?>" defer></script>
</body>
</html>
