<?php
/**
 * VEXIL - forced password change.
 * ---------------------------------------------------------------------------
 * Shown when users.must_change_password is set: after an account is seeded
 * from sql/seed_admin.sql, or after a staff member resets someone's password.
 * Until a new password is chosen, every other protected page redirects here.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (!is_logged_in()) {
    flash('warning', 'Please sign in first.');
    redirect('login.php');
}

$me        = current_user();
$pageTitle = 'Choose a New Password';
$forced    = password_change_required();
$errors    = array();

// Nothing to do: send them where they were going.
if (!$forced) {
    flash('info', 'Your password does not need changing. You can change it any time from your account.');
    redirect(is_admin() ? 'admin/index.php' : (is_marketer() ? 'marketer/security.php' : 'account/security.php'));
}

if (is_post()) {
    csrf_verify();

    $new     = (string) input('password');
    $confirm = (string) input('password_confirm');
    $problem = password_problem($new);

    if ($problem) {
        $errors['password'] = $problem;
    } elseif ($new !== $confirm) {
        $errors['password_confirm'] = 'The two passwords do not match.';
    } elseif (password_verify($new, $me['password_hash'])) {
        $errors['password'] = 'That is the password you are being asked to replace. Choose a different one.';
    }

    if (!$errors) {
        update_row('users', array(
            'password_hash'        => password_hash($new, PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'updated_at'           => gmdate('Y-m-d H:i:s'),
        ), 'id = ?', array((int) $me['id']));

        notify($me['id'], 'Password set',
            'You chose a new password for your account from ' . client_ip() . '.',
            'security.php', 'lock');
        audit('user.forced_password_change', 'user', $me['id']);

        current_user(true);

        flash('success', '<strong>Password set.</strong> Keep it somewhere safe &mdash; '
            . 'nobody at Vexil can see it or recover it for you.');
        redirect(portal_home_url());
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="auth">
  <div class="wrap">
    <div class="auth__card">

      <div class="auth__head">
        <div style="width:48px;height:48px;margin:0 auto .9rem;border-radius:50%;
                    background-color:var(--warn-bg);border:1px solid #EBD9B0;color:var(--warn);
                    display:flex;align-items:center;justify-content:center">
          <?= icon('lock', 24) ?>
        </div>
        <h1>Set your own password</h1>
        <p>This account is still using a password that was issued to it. Choose your own before
           you continue.</p>
      </div>

      <div class="alert-stack"><?php render_flashes(); ?></div>

      <div class="callout callout--warn mb-2">
        <strong>Why you are seeing this.</strong>
        The password on <code class="mono"><?= e($me['username']) ?></code> was set by an
        installer or by a member of staff, which means more than one person could know it.
        Until you replace it, this account cannot reach the rest of the site.
      </div>

      <?php if ($errors): ?>
        <div class="alert alert--error"><strong>Please check the fields below.</strong></div>
      <?php endif; ?>

      <form method="post" data-guard novalidate>
        <?= csrf_field() ?>

        <div class="field">
          <label class="label" for="password">New password</label>
          <div class="input-group">
            <input class="input<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                   type="password" id="password" name="password" required autofocus
                   autocomplete="new-password" data-password-meter="pw-meter"
                   minlength="<?= (int) PASSWORD_MIN_LENGTH ?>">
            <button class="input-group__addon" type="button" data-toggle-password="password"
                    style="cursor:pointer;border-radius:0 var(--radius) var(--radius) 0">Show</button>
          </div>
          <div class="pw-meter" id="pw-meter" data-score="0" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
          <?php if (isset($errors['password'])): ?>
            <span class="error-text"><?= e($errors['password']) ?></span>
          <?php else: ?>
            <span class="hint">At least <?= (int) PASSWORD_MIN_LENGTH ?> characters, with a letter and a number.</span>
          <?php endif; ?>
        </div>

        <div class="field">
          <label class="label" for="password_confirm">Confirm new password</label>
          <input class="input<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>"
                 type="password" id="password_confirm" name="password_confirm"
                 required autocomplete="new-password">
          <?php if (isset($errors['password_confirm'])): ?>
            <span class="error-text"><?= e($errors['password_confirm']) ?></span>
          <?php endif; ?>
        </div>

        <button class="btn btn--lg btn--block" type="submit" data-busy="Saving...">
          Save and continue
        </button>
      </form>

      <div class="auth__foot">
        Not you? <a href="<?= e(url('logout.php')) ?>">Sign out</a>
      </div>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
