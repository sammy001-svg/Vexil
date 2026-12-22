<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Register as a Donor';
$pageDescription = 'Create your Vexil donor account. We email your username straight away, and you '
                 . 'choose your donor category the first time you sign in.';

if (is_logged_in()) {
    redirect(portal_home_url());
}
if (setting('registrations_open', '1') !== '1') {
    flash('warning', 'Registration is closed at the moment. Please check back shortly.');
}

$categories = categories_active();

// A category can be pre-selected from the homepage or categories page.
$preselect = query('category', '');
if ($preselect !== '') {
    $cat = category_by_slug($preselect);
    if ($cat) {
        $_SESSION['intended_category'] = (int) $cat['id'];
    }
}
$chosen = isset($_SESSION['intended_category']) ? category_find($_SESSION['intended_category']) : null;

// A referral or promo code arrives on the link (?ref= or ?promo=) or can
// be typed directly into the form.
$refCode = query('ref', query('promo', ''));
if ($refCode !== '') {
    $refBy = referral_find($refCode);
    if ($refBy) {
        $_SESSION['referred_by_code'] = referral_code($refBy);
    }
}
$referrer = isset($_SESSION['referred_by_code']) ? referral_find($_SESSION['referred_by_code']) : null;

$errors = array();
$form   = array(
    'full_name' => '', 'email' => '', 'phone' => '', 'dob' => '',
    'country'   => 'Kenya', 'city' => '',
    'promo_code'=> isset($_SESSION['referred_by_code']) ? $_SESSION['referred_by_code'] : '',
);

if (is_post()) {
    csrf_verify();

    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }
    $form['promo_code'] = strtoupper(preg_replace('/\s+/', '', (string) $form['promo_code']));
    $password = (string) input('password');
    $confirm  = (string) input('password_confirm');
    $agree    = input('agree') !== '';
    $trap     = input('website');

    if ($form['promo_code'] !== '') {
        $matchedRef = referral_find($form['promo_code']);
        if (!$matchedRef) {
            $errors['promo_code'] = 'That promo / referral code was not recognised. Check it or leave blank.';
            $referrer = null;
        } else {
            $referrer = $matchedRef;
        }
    } else {
        $referrer = null;
        unset($_SESSION['referred_by_code']);
    }

    if ($trap !== '') {
        redirect('login.php');
    }

    if (strlen($form['full_name']) < 3) {
        $errors['full_name'] = 'Please enter your full legal name.';
    }
    if (!valid_email($form['email'])) {
        $errors['email'] = 'Enter a valid email address. Your username is sent here.';
    } elseif (scalar('SELECT 1 FROM users WHERE email = ? LIMIT 1', array($form['email']))) {
        $errors['email'] = 'An account already exists for that email address. '
                         . 'You can <a href="' . e(url('login.php')) . '">sign in</a> or '
                         . '<a href="' . e(url('forgot-password.php')) . '">reset your password</a>.';
    }
    if (strlen(preg_replace('/\D/', '', $form['phone'])) < 7) {
        $errors['phone'] = 'Enter a telephone number we can reach you on.';
    }

    $age = age_from_dob($form['dob']);
    if ($form['dob'] === '' || $age === null) {
        $errors['dob'] = 'Enter your date of birth.';
    } elseif ($age < MIN_DONOR_AGE) {
        $errors['dob'] = 'You must be at least ' . MIN_DONOR_AGE . ' years old to register.';
    } elseif ($age > MAX_DONOR_AGE) {
        $errors['dob'] = 'Our programmes are open to men up to age ' . MAX_DONOR_AGE . '.';
    }

    if ($form['country'] === '') {
        $errors['country'] = 'Select your country of residence.';
    }

    $pwProblem = password_problem($password);
    if ($pwProblem) {
        $errors['password'] = $pwProblem;
    } elseif ($password !== $confirm) {
        $errors['password_confirm'] = 'The two passwords do not match.';
    }

    if (!$agree) {
        $errors['agree'] = 'Please confirm you have read the donor terms and privacy notice.';
    }
    if (setting('registrations_open', '1') !== '1') {
        $errors['agree'] = 'Registration is temporarily closed.';
    }

    if (!$errors) {
        $username = generate_username($form['full_name']);

        try {
            $userId = insert('users', array(
                'username'      => $username,
                'email'         => $form['email'],
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'full_name'     => $form['full_name'],
                'phone'         => $form['phone'],
                'dob'           => $form['dob'],
                'country'       => $form['country'],
                'city'          => $form['city'],
                'role'          => 'user',
                'status'        => 'active',
                'donor_status'  => 'none',
                'must_apply'    => 1,
                'has_logged_in' => 0,
            ));

            if ($referrer) {
                referral_attach($userId, referral_code($referrer));
                unset($_SESSION['referred_by_code']);
            }

            $user = one('SELECT * FROM users WHERE id = ?', array($userId));

            notify($userId, 'Welcome to Vexil',
                'Your account is ready. Sign in to apply and choose your donor category.',
                'index.php', 'info');

            $sent = mail_welcome($user, $username);

            if (sms_wants('register')) {
                sms_user($user, sms_text_welcome($user['full_name'], $username), 'welcome');
            }

            audit('user.register', 'user', $userId, array('username' => $username));

            $msg = '<strong>Your account is ready.</strong> Your username is '
                 . '<code class="mono"><strong>' . e($username) . '</strong></code>. ';
            $msg .= $sent
                ? 'We have also emailed it to ' . e($form['email']) . '. Sign in below to apply '
                . 'and choose your donor category.'
                : 'Please write it down &mdash; we could not confirm delivery of the email to '
                . e($form['email']) . '. You can also sign in with your email address.';

            flash('success', $msg);
            redirect('login.php?u=' . urlencode($username));

        } catch (PDOException $ex) {
            error_log('Vexil registration failed: ' . $ex->getMessage());
            $errors['email'] = 'We could not create the account. Please try again, or contact us '
                             . 'if the problem continues.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="auth">
  <div class="wrap">
    <div class="auth__card auth__card--wide">

      <div class="auth__head">
        <div class="flagpair" style="justify-content:center;margin-bottom:1rem">
          <img class="flag flag--lg" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="36" height="24">
          <img class="flag flag--lg" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="36" height="24">
        </div>
        <h1>Register as a donor</h1>
        <p>Two minutes. We email your username as soon as you submit, and you choose your
           category the first time you sign in.</p>
      </div>

      <div class="alert-stack"><?php render_flashes(); ?></div>

      <?php if ($chosen): ?>
        <div class="callout mb-2">
          You came here from the <strong><?= e($chosen['name']) ?></strong> category
          (<?= e(money_short($chosen['price_cents'])) ?> per approved collection). We will
          pre-select it on your application form after you sign in.
        </div>
      <?php endif; ?>

      <?php if ($errors): ?>
        <div class="alert alert--error">
          <strong>Please check the highlighted fields.</strong>
        </div>
      <?php endif; ?>

      <?php if ($referrer): ?>
        <div class="callout callout--ok mb-2">
          <?php if ($referrer['role'] === 'marketer'): ?>
            Promo code <strong><?= e(referral_code($referrer)) ?></strong> applied (referred by <?= e($referrer['full_name']) ?>).
            Nothing changes for your donor compensation.
          <?php else: ?>
            <strong><?= e(explode(' ', $referrer['full_name'])[0]) ?> referred you.</strong>
            Nothing changes for you &mdash; your compensation is exactly the same either way.
            They earn a bonus from Vexil once you are enrolled.
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('register.php')) ?>" data-guard novalidate>
        <?= csrf_field() ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true">
          <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>

        <fieldset>
          <legend>Your details</legend>
          <div class="form-grid">
            <div class="field field--full">
              <label class="label" for="full_name">Full legal name <span class="req">*</span></label>
              <input class="input<?= isset($errors['full_name']) ? ' is-invalid' : '' ?>" type="text"
                     id="full_name" name="full_name" value="<?= e($form['full_name']) ?>"
                     required autocomplete="name" placeholder="As shown on your identification">
              <?php if (isset($errors['full_name'])): ?>
                <span class="error-text"><?= $errors['full_name'] ?></span>
              <?php else: ?>
                <span class="hint">Your username is generated from this name.</span>
              <?php endif; ?>
            </div>

            <div class="field">
              <label class="label" for="email">Email address <span class="req">*</span></label>
              <input class="input<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email"
                     id="email" name="email" value="<?= e($form['email']) ?>" required autocomplete="email">
              <?php if (isset($errors['email'])): ?>
                <span class="error-text"><?= $errors['email'] ?></span>
              <?php else: ?>
                <span class="hint">We send your username here.</span>
              <?php endif; ?>
            </div>

            <div class="field">
              <label class="label" for="phone">Telephone <span class="req">*</span></label>
              <input class="input<?= isset($errors['phone']) ? ' is-invalid' : '' ?>" type="tel"
                     id="phone" name="phone" value="<?= e($form['phone']) ?>" required
                     autocomplete="tel" placeholder="+254 7xx xxx xxx">
              <?php if (isset($errors['phone'])): ?><span class="error-text"><?= $errors['phone'] ?></span><?php endif; ?>
            </div>

            <div class="field">
              <label class="label" for="dob">Date of birth <span class="req">*</span></label>
              <input class="input<?= isset($errors['dob']) ? ' is-invalid' : '' ?>" type="date"
                     id="dob" name="dob" value="<?= e($form['dob']) ?>" required
                     max="<?= e(date('Y-m-d', strtotime('-' . MIN_DONOR_AGE . ' years'))) ?>">
              <?php if (isset($errors['dob'])): ?>
                <span class="error-text"><?= $errors['dob'] ?></span>
              <?php else: ?>
                <span class="hint">Donors must be <?= (int) MIN_DONOR_AGE ?> to <?= (int) MAX_DONOR_AGE ?>.</span>
              <?php endif; ?>
            </div>

            <div class="field">
              <label class="label" for="country">Country of residence <span class="req">*</span></label>
              <select class="select<?= isset($errors['country']) ? ' is-invalid' : '' ?>" id="country" name="country" required>
                <?php foreach (array('Kenya', 'United States', 'Uganda', 'Tanzania', 'Rwanda',
                                     'Ethiopia', 'Nigeria', 'South Africa', 'Other') as $c): ?>
                  <option value="<?= e($c) ?>"<?= $form['country'] === $c ? ' selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($errors['country'])): ?><span class="error-text"><?= $errors['country'] ?></span><?php endif; ?>
            </div>

            <div class="field">
              <label class="label" for="city">City or town</label>
              <input class="input" type="text" id="city" name="city" value="<?= e($form['city']) ?>"
                     autocomplete="address-level2" placeholder="Nairobi">
            </div>

            <div class="field field--full">
              <label class="label" for="promo_code">Promo / referral code <span class="muted">(optional)</span></label>
              <input class="input<?= isset($errors['promo_code']) ? ' is-invalid' : '' ?>" type="text"
                     id="promo_code" name="promo_code" value="<?= e($form['promo_code']) ?>"
                     placeholder="Enter promo code if referred by a marketer or donor"
                     style="text-transform:uppercase;letter-spacing:.04em">
              <?php if (isset($errors['promo_code'])): ?>
                <span class="error-text"><?= e($errors['promo_code']) ?></span>
              <?php else: ?>
                <span class="hint">Pre-filled automatically when you open a referral link. Leave blank if none.</span>
              <?php endif; ?>
            </div>
          </div>
        </fieldset>

        <fieldset>
          <legend>Choose a password</legend>
          <div class="form-grid">
            <div class="field">
              <label class="label" for="password">Password <span class="req">*</span></label>
              <div class="input-group">
                <input class="input<?= isset($errors['password']) ? ' is-invalid' : '' ?>" type="password"
                       id="password" name="password" required autocomplete="new-password"
                       data-password-meter="pw-meter" minlength="<?= (int) PASSWORD_MIN_LENGTH ?>">
                <button class="input-group__addon" type="button" data-toggle-password="password"
                        style="cursor:pointer;border-radius:0 var(--radius) var(--radius) 0">Show</button>
              </div>
              <div class="pw-meter" id="pw-meter" data-score="0" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
              <?php if (isset($errors['password'])): ?>
                <span class="error-text"><?= $errors['password'] ?></span>
              <?php else: ?>
                <span class="hint">At least <?= (int) PASSWORD_MIN_LENGTH ?> characters, with a letter and a number.</span>
              <?php endif; ?>
            </div>

            <div class="field">
              <label class="label" for="password_confirm">Confirm password <span class="req">*</span></label>
              <input class="input<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>" type="password"
                     id="password_confirm" name="password_confirm" required autocomplete="new-password">
              <?php if (isset($errors['password_confirm'])): ?>
                <span class="error-text"><?= $errors['password_confirm'] ?></span>
              <?php endif; ?>
            </div>
          </div>

          <div class="callout mt-2">
            <strong>Your username is generated for you.</strong> It is emailed to you the moment you
            submit this form, and it is also shown on the next screen. You can sign in with either
            your username or your email address.
          </div>
        </fieldset>

        <fieldset>
          <legend>Consent</legend>
          <label class="check">
            <input type="checkbox" name="agree" value="1"<?= is_post() && input('agree') !== '' ? ' checked' : '' ?>>
            <span>
              I confirm I am male, at least <?= (int) MIN_DONOR_AGE ?> years old, and I have read the
              <a href="<?= e(url('terms.php')) ?>" target="_blank" rel="noopener">donor terms</a> and the
              <a href="<?= e(url('privacy.php')) ?>" target="_blank" rel="noopener">privacy notice</a>.
              <span class="req">*</span>
            </span>
          </label>
          <?php if (isset($errors['agree'])): ?><span class="error-text"><?= $errors['agree'] ?></span><?php endif; ?>
        </fieldset>

        <button class="btn btn--lg btn--block" type="submit" data-busy="Creating your account...">
          Create my account
        </button>
      </form>

      <div class="auth__foot">
        Already registered? <a href="<?= e(url('login.php')) ?>">Sign in to your dashboard</a>
      </div>
      <p class="auth__aside">
        Registering is free. Donor packages carry a one-off registration fee; you see the
        amount for the package you choose when you apply, and it is paid only through the M-Pesa
        prompt on your own phone. Vexil never asks for your password or your M-Pesa PIN.
      </p>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
