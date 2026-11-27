<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'My Profile';

$errors = array();
$form   = array(
    'full_name' => $me['full_name'],
    'email'     => $me['email'],
    'phone'     => $me['phone'],
    'country'   => $me['country'],
    'city'      => $me['city'],
);

if (is_post()) {
    csrf_verify();
    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }

    if (strlen($form['full_name']) < 3) {
        $errors['full_name'] = 'Enter your full legal name.';
    }
    if (!valid_email($form['email'])) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (scalar('SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1',
            array($form['email'], $me['id']))) {
        $errors['email'] = 'Another account already uses that email address.';
    }
    if (strlen(preg_replace('/\D/', '', $form['phone'])) < 7) {
        $errors['phone'] = 'Enter a telephone number we can reach you on.';
    }

    if (!$errors) {
        $emailChanged = strcasecmp($form['email'], $me['email']) !== 0;

        update_row('users', array(
            'full_name'  => $form['full_name'],
            'email'      => $form['email'],
            'phone'      => $form['phone'],
            'country'    => $form['country'],
            'city'       => $form['city'],
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ), 'id = ?', array((int) $me['id']));

        audit('user.profile_update', 'user', $me['id']);

        if ($emailChanged) {
            $fresh = one('SELECT * FROM users WHERE id = ?', array($me['id']));
            mail_custom($fresh, 'Your Vexil contact details were updated',
                "Your account email address has been changed to {$form['email']}. "
              . "Your username is still {$me['username']}. "
              . "If you did not make this change, contact us immediately.");
        }

        flash('success', 'Your profile has been updated.');
        redirect('account/profile.php');
    }
}

$cat = $me['category_id'] ? category_find($me['category_id']) : null;
$app = application_latest($me['id']);

// --- How complete is this profile? -----------------------------------------
$checks = array(
    'Full name'        => trim((string) $me['full_name']) !== '',
    'Email address'    => trim((string) $me['email']) !== '',
    'Telephone number' => trim((string) $me['phone']) !== '',
    'Date of birth'    => !empty($me['dob']) && $me['dob'] !== '0000-00-00',
    'Country'          => trim((string) $me['country']) !== '',
    'City or town'     => trim((string) $me['city']) !== '',
    'Donor application'=> $app !== null,
);
$done     = count(array_filter($checks));
$pct      = (int) round(($done / max(1, count($checks))) * 100);
$meterMod = $pct >= 100 ? '' : ($pct >= 60 ? ' meter__fill--mid' : ' meter__fill--low');

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => 'My details',
            'sub'   => 'Keep these current &mdash; this is how your coordinator reaches you about '
                     . 'collection dates, and where your SMS alerts are sent.',
            'crumb' => 'My details',
            'meta'  => array(
                '<span class="chip">' . icon('user', 14) . ' ' . e(donor_ref($me)) . '</span>',
                '<span class="chip">Profile ' . $pct . '% complete</span>',
            ),
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <?php if ($errors): ?>
          <div class="alert alert--error"><strong>Please check the highlighted fields.</strong></div>
        <?php endif; ?>

        <div class="grid" style="grid-template-columns:1.4fr 1fr;gap:1.4rem;align-items:start">

          <div class="panel">
            <div class="panel__head"><h2>Contact details</h2></div>
            <div class="panel__body">
              <form method="post" data-guard novalidate>
                <?= csrf_field() ?>

                <div class="form-grid">
                  <div class="field field--full">
                    <label class="label" for="full_name">Full legal name</label>
                    <input class="input<?= isset($errors['full_name']) ? ' is-invalid' : '' ?>" type="text"
                           id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" required>
                    <?php if (isset($errors['full_name'])): ?><span class="error-text"><?= e($errors['full_name']) ?></span><?php endif; ?>
                  </div>

                  <div class="field">
                    <label class="label" for="email">Email address</label>
                    <input class="input<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email"
                           id="email" name="email" value="<?= e($form['email']) ?>" required>
                    <?php if (isset($errors['email'])): ?><span class="error-text"><?= e($errors['email']) ?></span><?php endif; ?>
                  </div>

                  <div class="field">
                    <label class="label" for="phone">Telephone</label>
                    <input class="input<?= isset($errors['phone']) ? ' is-invalid' : '' ?>" type="tel"
                           id="phone" name="phone" value="<?= e($form['phone']) ?>" required>
                    <?php if (isset($errors['phone'])): ?><span class="error-text"><?= e($errors['phone']) ?></span><?php endif; ?>
                  </div>

                  <div class="field">
                    <label class="label" for="country">Country of residence</label>
                    <select class="select" id="country" name="country">
                      <?php foreach (array('Kenya', 'United States', 'Uganda', 'Tanzania', 'Rwanda',
                                           'Ethiopia', 'Nigeria', 'South Africa', 'Other') as $c): ?>
                        <option value="<?= e($c) ?>"<?= $form['country'] === $c ? ' selected' : '' ?>><?= e($c) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <div class="field">
                    <label class="label" for="city">City or town</label>
                    <input class="input" type="text" id="city" name="city" value="<?= e($form['city']) ?>">
                  </div>
                </div>

                <div class="btn-row mt-2">
                  <button class="btn" type="submit" data-busy="Saving...">Save changes</button>
                </div>
              </form>
            </div>
          </div>

          <div>
            <div class="panel mb-2">
              <div class="panel__head"><h2>Account</h2></div>
              <div class="panel__body">
                <dl class="definition">
                  <dt>Username</dt><dd><code class="mono"><?= e($me['username']) ?></code></dd>
                  <dt>Date of birth</dt><dd><?= e(fmt_date($me['dob'], 'j F Y')) ?></dd>
                  <dt>Age</dt><dd><?= e(age_from_dob($me['dob'])) ?></dd>
                  <dt>Registered</dt><dd><?= e(fmt_date($me['created_at'], 'j F Y')) ?></dd>
                  <dt>Donor status</dt><dd><?= badge($me['donor_status']) ?></dd>
                  <?php if ($cat): ?>
                    <dt>Programme</dt><dd><?= e($cat['name']) ?></dd>
                    <dt>Rate</dt><dd><?= e(money($cat['price_cents'])) ?> per collection</dd>
                  <?php endif; ?>
                  <?php if ($app): ?>
                    <dt>Application</dt><dd><code class="mono"><?= e($app['reference']) ?></code></dd>
                  <?php endif; ?>
                </dl>
                <p class="hint mt-2">
                  Your username and date of birth cannot be changed here. If either is wrong,
                  <a href="<?= e(url('contact.php')) ?>">contact donor services</a>.
                </p>
              </div>
            </div>

            <div class="panel mb-2">
              <div class="panel__head"><h2>Profile completeness</h2></div>
              <div class="panel__body">
                <div class="meter">
                  <div class="meter__track">
                    <div class="meter__fill<?= $meterMod ?>" style="width:<?= (int) $pct ?>%"></div>
                  </div>
                  <div class="meter__label">
                    <span><?= (int) $done ?> of <?= count($checks) ?> complete</span>
                    <span><strong><?= (int) $pct ?>%</strong></span>
                  </div>
                </div>

                <ul class="cat__list" style="margin:1rem 0 0">
                  <?php foreach ($checks as $label => $ok): ?>
                    <li style="list-style:none;padding-left:1.6rem;position:relative;font-size:.88rem">
                      <span style="position:absolute;left:0;top:.05rem;color:<?= $ok ? 'var(--ok)' : 'var(--muted)' ?>">
                        <?= $ok ? icon('check', 15) : icon('info', 15) ?>
                      </span>
                      <span style="color:<?= $ok ? 'var(--body)' : 'var(--muted)' ?>"><?= e($label) ?></span>
                    </li>
                  <?php endforeach; ?>
                </ul>

                <?php if ($pct < 100): ?>
                  <p class="hint mt-2">
                    A complete profile means your coordinator can always reach you about a date
                    change, and nothing holds up your screening.
                  </p>
                <?php endif; ?>
              </div>
            </div>

            <div class="callout">
              <strong>Changing your email?</strong> Your username stays the same. We will send a
              confirmation to the new address.
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
