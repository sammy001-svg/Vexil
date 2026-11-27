<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Choose a New Password';
$pageDescription = 'Set a new password for your Vexil donor account.';

$token = is_post() ? (string) input('token') : (string) query('token', '');
$error = null;
$row   = null;

if ($token !== '') {
    $row = one(
        'SELECT pr.*, u.full_name, u.username, u.email
           FROM password_resets pr
           JOIN users u ON u.id = pr.user_id
          WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > UTC_TIMESTAMP()
          LIMIT 1',
        array(hash('sha256', $token))
    );
}

if (!$row) {
    $error = 'That reset link is invalid, already used, or has expired.';
}

if (is_post() && $row) {
    csrf_verify();

    $password = (string) input('password');
    $confirm  = (string) input('password_confirm');
    $problem  = password_problem($password);

    if ($problem) {
        $error = $problem;
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        update_row('users', array(
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'updated_at'    => gmdate('Y-m-d H:i:s'),
        ), 'id = ?', array((int) $row['user_id']));

        update_row('password_resets', array('used_at' => gmdate('Y-m-d H:i:s')),
            'id = ?', array((int) $row['id']));

        // Any other outstanding tokens are now void.
        q('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL',
            array((int) $row['user_id']));

        notify($row['user_id'], 'Password changed',
            'Your account password was changed. If this was not you, contact us immediately.',
            'security.php', 'alert');
        audit('user.reset_complete', 'user', $row['user_id']);

        flash('success', '<strong>Your password has been changed.</strong> Sign in with your '
            . 'username <code class="mono">' . e($row['username']) . '</code> and your new password.');
        redirect('login.php?u=' . urlencode($row['username']));
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="auth">
  <div class="wrap">
    <div class="auth__card">

      <div class="auth__head">
        <h1>Choose a new password</h1>
        <?php if ($row): ?>
          <p>For the account <code class="mono"><?= e($row['username']) ?></code></p>
        <?php endif; ?>
      </div>

      <?php if ($error): ?>
        <div class="alert alert--error"><?= e($error) ?></div>
      <?php endif; ?>

      <?php if ($row): ?>
        <form method="post" action="<?= e(url('reset-password.php')) ?>" data-guard novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="token" value="<?= e($token) ?>">

          <div class="field">
            <label class="label" for="password">New password</label>
            <div class="input-group">
              <input class="input" type="password" id="password" name="password" required autofocus
                     autocomplete="new-password" data-password-meter="pw-meter"
                     minlength="<?= (int) PASSWORD_MIN_LENGTH ?>">
              <button class="input-group__addon" type="button" data-toggle-password="password"
                      style="cursor:pointer;border-radius:0 var(--radius) var(--radius) 0">Show</button>
            </div>
            <div class="pw-meter" id="pw-meter" data-score="0" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
            <span class="hint">At least <?= (int) PASSWORD_MIN_LENGTH ?> characters, with a letter and a number.</span>
          </div>

          <div class="field">
            <label class="label" for="password_confirm">Confirm new password</label>
            <input class="input" type="password" id="password_confirm" name="password_confirm"
                   required autocomplete="new-password">
          </div>

          <button class="btn btn--lg btn--block" type="submit" data-busy="Saving...">
            Save new password
          </button>
        </form>
      <?php else: ?>
        <div class="btn-row">
          <a class="btn btn--block" href="<?= e(url('forgot-password.php')) ?>">Request a new link</a>
        </div>
      <?php endif; ?>

      <div class="auth__foot">
        <a href="<?= e(url('login.php')) ?>">Back to sign in</a>
      </div>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
