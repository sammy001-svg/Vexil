<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Password and Security';
$errors    = array();

if (is_post()) {
    csrf_verify();

    $current = (string) input('current_password');
    $new     = (string) input('password');
    $confirm = (string) input('password_confirm');

    if (!password_verify($current, $me['password_hash'])) {
        $errors['current_password'] = 'That is not your current password.';
    }
    $problem = password_problem($new);
    if ($problem) {
        $errors['password'] = $problem;
    } elseif ($new !== $confirm) {
        $errors['password_confirm'] = 'The two passwords do not match.';
    } elseif ($new === $current) {
        $errors['password'] = 'Choose a password you have not used before.';
    }

    if (!$errors) {
        update_row('users', array(
            'password_hash' => password_hash($new, PASSWORD_DEFAULT),
            'updated_at'    => gmdate('Y-m-d H:i:s'),
        ), 'id = ?', array((int) $me['id']));

        notify($me['id'], 'Password changed',
            'Your password was changed from ' . client_ip() . '. If this was not you, contact us now.',
            'security.php', 'alert');
        mail_custom($me, 'Your Vexil password was changed',
            "Your account password was changed on " . date('j F Y \a\t g:i A') . ". "
          . "If you did not make this change, contact donor services immediately.");
        audit('user.password_change', 'user', $me['id']);

        flash('success', 'Your password has been changed.');
        redirect('account/security.php');
    }
}

$recentLogins = all('SELECT created_at, ip FROM audit_log WHERE actor_id = ? AND action = "user.login"
                      ORDER BY id DESC LIMIT 8', array($me['id']));

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => 'Security',
            'sub'   => 'Change your password and review recent access to your account.',
            'crumb' => 'Security',
            'meta'  => array(
                '<span class="chip">' . icon('lock', 14) . ' ' . e($me['username']) . '</span>',
                $me['last_login_at']
                    ? '<span class="chip">Last sign-in ' . e(fmt_date($me['last_login_at'], 'j M, g:i A')) . '</span>'
                    : '',
            ),
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <?php if ($errors): ?>
          <div class="alert alert--error"><strong>Please check the highlighted fields.</strong></div>
        <?php endif; ?>

        <div class="grid" style="grid-template-columns:1.3fr 1fr;gap:1.4rem;align-items:start">

          <div class="panel">
            <div class="panel__head"><h2>Change your password</h2></div>
            <div class="panel__body">
              <form method="post" data-guard novalidate>
                <?= csrf_field() ?>

                <div class="field">
                  <label class="label" for="current_password">Current password</label>
                  <input class="input<?= isset($errors['current_password']) ? ' is-invalid' : '' ?>"
                         type="password" id="current_password" name="current_password"
                         required autocomplete="current-password">
                  <?php if (isset($errors['current_password'])): ?>
                    <span class="error-text"><?= e($errors['current_password']) ?></span>
                  <?php endif; ?>
                </div>

                <div class="field">
                  <label class="label" for="password">New password</label>
                  <div class="input-group">
                    <input class="input<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                           type="password" id="password" name="password" required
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

                <button class="btn" type="submit" data-busy="Saving...">Change password</button>
              </form>
            </div>
          </div>

          <div>
            <div class="panel mb-2">
              <div class="panel__head"><h2>Recent sign-ins</h2></div>
              <?php if ($recentLogins): ?>
                <div class="table-wrap">
                  <table class="table">
                    <thead><tr><th>When</th><th>From</th></tr></thead>
                    <tbody>
                      <?php foreach ($recentLogins as $l): ?>
                        <tr>
                          <td><?= e(fmt_date($l['created_at'], 'j M Y, g:i A')) ?></td>
                          <td><code class="mono"><?= e($l['ip']) ?></code></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php else: ?>
                <div class="empty"><p>No sign-in history recorded yet.</p></div>
              <?php endif; ?>
            </div>

            <div class="callout callout--warn">
              <strong>Vexil will never ask for your password or your M-Pesa PIN</strong> by email,
              telephone or SMS. The only payment we ask for is your registration fee, and it is
              always paid through the M-Pesa prompt on your own handset after you press the pay
              button in your own dashboard &mdash; never by sending money to a personal number.
              If anyone asks you to do otherwise, report it to
              <a href="mailto:<?= e(setting('contact_email', '')) ?>"><?= e(setting('contact_email', '')) ?></a>.
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
