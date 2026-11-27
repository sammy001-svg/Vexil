<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Reset Your Password';
$pageDescription = 'Request a password reset link for your Vexil donor account.';

if (is_logged_in()) {
    redirect('account/');
}

$sent  = false;
$error = null;
$value = '';

if (is_post()) {
    csrf_verify();
    $value = input('identifier');

    if ($value === '') {
        $error = 'Enter the username or email address on your account.';
    } else {
        $user = one('SELECT * FROM users WHERE (username = ? OR email = ?) AND status = "active" LIMIT 1',
            array($value, $value));

        if ($user) {
            // Invalidate any outstanding tokens first.
            q('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL',
                array($user['id']));

            $token = random_hex(32);
            insert('password_resets', array(
                'user_id'    => (int) $user['id'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + (RESET_TOKEN_HOURS * 3600)),
            ));

            mail_password_reset($user, $token);
            audit('user.reset_request', 'user', $user['id']);
        }

        // Identical response whether or not the account exists.
        $sent = true;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="auth">
  <div class="wrap">
    <div class="auth__card">

      <div class="auth__head">
        <h1>Reset your password</h1>
        <p>We will email a link that lets you choose a new one.</p>
      </div>

      <?php if ($sent): ?>
        <div class="alert alert--success">
          <strong>Check your inbox.</strong> If an active account matches
          <code class="mono"><?= e($value) ?></code>, a reset link is on its way. It is valid for
          <?= (int) RESET_TOKEN_HOURS ?> hours and can be used once.
        </div>
        <p class="muted" style="font-size:.9rem">
          Nothing after a few minutes? Check your spam folder, then
          <a href="<?= e(url('contact.php')) ?>">contact donor services</a>.
        </p>
        <div class="btn-row mt-2">
          <a class="btn btn--block" href="<?= e(url('login.php')) ?>">Back to sign in</a>
        </div>

      <?php else: ?>

        <?php if ($error): ?>
          <div class="alert alert--error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('forgot-password.php')) ?>" data-guard novalidate>
          <?= csrf_field() ?>
          <div class="field">
            <label class="label" for="identifier">Username or email address</label>
            <input class="input" type="text" id="identifier" name="identifier"
                   value="<?= e($value) ?>" required autofocus autocomplete="username">
            <span class="hint">We never reveal whether an account exists for a given address.</span>
          </div>
          <button class="btn btn--lg btn--block" type="submit" data-busy="Sending...">
            Email me a reset link
          </button>
        </form>

        <div class="auth__foot">
          Remembered it? <a href="<?= e(url('login.php')) ?>">Back to sign in</a>
        </div>
      <?php endif; ?>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
