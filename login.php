<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Donor Sign In';
$pageDescription = 'Sign in to your Vexil donor account with the username we emailed you, or with '
                 . 'your email address.';

if (is_logged_in()) {
    redirect(portal_home_url());
}

$identifier = query('u', '');
$errors     = array();
$ip         = client_ip();

if (is_post()) {
    csrf_verify();

    $identifier = input('identifier');
    $password   = (string) input('password');
    $remember   = input('remember') !== '';

    if (login_is_locked($ip)) {
        $errors['form'] = 'Too many sign-in attempts from this connection. Please wait '
                        . (int) LOGIN_LOCKOUT_MINUTES . ' minutes and try again, or '
                        . '<a href="' . e(url('forgot-password.php')) . '">reset your password</a>.';
    } elseif ($identifier === '' || $password === '') {
        $errors['form'] = 'Enter your username (or email address) and your password.';
    } else {
        $user = auth_attempt($identifier, $password);

        if ($user) {
            login_attempts_clear($ip);
            $isFirst = auth_login_user($user['id'], $remember);

            audit('user.login', 'user', $user['id']);

            if (in_array($user['role'], array('admin', 'staff'), true)) {
                redirect('admin/');
            }

            $intended = isset($_SESSION['intended']) ? $_SESSION['intended'] : null;
            unset($_SESSION['intended']);

            if ($user['role'] === 'marketer') {
                flash('success', 'Signed in. Welcome, ' . e($user['full_name']) . '.');
                if ($intended && strpos($intended, '/marketer/') === 0) {
                    redirect($intended);
                }
                redirect('marketer/');
            }

            if ($isFirst) {
                flash('info', '<strong>Welcome, ' . e($user['full_name']) . '.</strong> '
                    . 'Before anything else, complete your donor application and choose the '
                    . 'category you would like to join.');
            } else {
                flash('success', 'Signed in. Welcome back, ' . e($user['full_name']) . '.');
            }

            if ($intended && strpos($intended, '/') === 0) {
                redirect($intended);
            }
            redirect('account/');
        }

        login_attempt_record($ip, $identifier);
        $left = max(0, LOGIN_MAX_ATTEMPTS - login_attempts_recent($ip));
        $errors['form'] = 'That username or password was not recognised.'
                        . ($left > 0 && $left <= 3 ? ' ' . $left . ' attempt' . ($left === 1 ? '' : 's')
                            . ' remaining before a temporary lock.' : '');
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="auth">
  <div class="wrap">
    <div class="auth__card">

      <div class="auth__head">
        <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="48" height="48"
             style="margin:0 auto .9rem">
        <h1>Sign in</h1>
        <p>Use the username we emailed you, or your email address.</p>
      </div>

      <div class="alert-stack"><?php render_flashes(); ?></div>

      <?php if (isset($errors['form'])): ?>
        <div class="alert alert--error"><?= $errors['form'] ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('login.php')) ?>" data-guard novalidate>
        <?= csrf_field() ?>

        <div class="field">
          <label class="label" for="identifier">Username or email address</label>
          <input class="input" type="text" id="identifier" name="identifier"
                 value="<?= e($identifier) ?>" required autocomplete="username" autofocus
                 placeholder="e.g. jodoe4821">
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

        <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:1.3rem">
          <label class="check" style="margin:0">
            <input type="checkbox" name="remember" value="1">
            <span>Keep me signed in</span>
          </label>
          <a href="<?= e(url('forgot-password.php')) ?>" style="font-size:.88rem">Forgot your password?</a>
        </div>

        <button class="btn btn--lg btn--block" type="submit" data-busy="Signing in...">Sign in</button>
      </form>

      <div class="auth__foot">
        No account yet? <a href="<?= e(url('register.php')) ?>">Register as a donor</a>
      </div>

      <p class="auth__aside">
        Lost the email with your username? Sign in with your email address instead, or
        <a href="<?= e(url('contact.php')) ?>">contact donor services</a>.
      </p>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
