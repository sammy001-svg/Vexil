<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Contact Us';
$pageDescription = 'Contact Vexil donor services in the United States or our collection suite in '
                 . 'Nairobi, Kenya.';

$errors = array();
$form   = array('name' => '', 'email' => '', 'phone' => '', 'subject' => '', 'message' => '');

if ($me = current_user()) {
    $form['name']  = $me['full_name'];
    $form['email'] = $me['email'];
    $form['phone'] = $me['phone'];
}

if (is_post()) {
    csrf_verify();

    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }
    // Honeypot: a real person never fills this in.
    $trap = input('website');

    if ($form['name'] === '')                { $errors['name']    = 'Please tell us your name.'; }
    if (!valid_email($form['email']))        { $errors['email']   = 'Enter a valid email address.'; }
    if ($form['subject'] === '')             { $errors['subject'] = 'Choose a subject.'; }
    if (strlen($form['message']) < 15)       { $errors['message'] = 'Please write at least a sentence or two.'; }

    if (!$errors && $trap === '') {
        insert('contact_messages', array(
            'name'    => $form['name'],
            'email'   => $form['email'],
            'phone'   => $form['phone'],
            'subject' => $form['subject'],
            'message' => $form['message'],
            'ip'      => client_ip(),
        ));

        // Notify the office, best effort.
        $to = setting('contact_email', MAIL_REPLY_TO);
        if ($to) {
            send_mail($to, 'Website enquiry: ' . $form['subject'], mail_layout(
                'New website enquiry',
                mail_detail_rows(array(
                    'Name'    => $form['name'],
                    'Email'   => $form['email'],
                    'Phone'   => $form['phone'] !== '' ? $form['phone'] : 'not given',
                    'Subject' => $form['subject'],
                )) . '<p>' . nl2br(e($form['message'])) . '</p>'
            ), array('template' => 'contact', 'reply_to' => $form['email']));
        }

        flash('success', '<strong>Thank you.</strong> Your message has reached our donor services '
            . 'team and we will reply to ' . e($form['email']) . ', usually within one business day.');
        redirect('contact.php');
    }

    if ($trap !== '') {
        // Silently pretend it worked.
        redirect('contact.php');
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-head">
  <div class="wrap">
    <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span>Contact</div>
    <h1>Contact Vexil</h1>
    <p>Donor services answers every message, usually within one business day.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="portal-grid portal-grid--split" style="--split:1.4fr 1fr;">

      <div>
        <div class="alert-stack"><?php render_flashes(); ?></div>

        <?php if ($errors): ?>
          <div class="alert alert--error">
            <strong>Please check the form.</strong> <?= count($errors) ?>
            field<?= count($errors) === 1 ? '' : 's' ?> need<?= count($errors) === 1 ? 's' : '' ?> attention.
          </div>
        <?php endif; ?>

        <div class="panel">
          <div class="panel__head"><h2>Send us a message</h2></div>
          <div class="panel__body">
            <form method="post" action="<?= e(url('contact.php')) ?>" data-guard novalidate>
              <?= csrf_field() ?>

              <!-- honeypot -->
              <div style="position:absolute;left:-9999px" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
              </div>

              <div class="form-grid">
                <div class="field">
                  <label class="label" for="name">Your name <span class="req">*</span></label>
                  <input class="input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" type="text"
                         id="name" name="name" value="<?= e($form['name']) ?>" required autocomplete="name">
                  <?php if (isset($errors['name'])): ?><span class="error-text"><?= e($errors['name']) ?></span><?php endif; ?>
                </div>

                <div class="field">
                  <label class="label" for="email">Email address <span class="req">*</span></label>
                  <input class="input<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email"
                         id="email" name="email" value="<?= e($form['email']) ?>" required autocomplete="email">
                  <?php if (isset($errors['email'])): ?><span class="error-text"><?= e($errors['email']) ?></span><?php endif; ?>
                </div>

                <div class="field">
                  <label class="label" for="phone">Telephone</label>
                  <input class="input" type="tel" id="phone" name="phone" value="<?= e($form['phone']) ?>"
                         autocomplete="tel" placeholder="+254 ...">
                </div>

                <div class="field">
                  <label class="label" for="subject">Subject <span class="req">*</span></label>
                  <select class="select<?= isset($errors['subject']) ? ' is-invalid' : '' ?>" id="subject" name="subject" required>
                    <option value="">Choose one...</option>
                    <?php foreach (array(
                        'Becoming a donor', 'My application', 'My collection date',
                        'Payments and withdrawals', 'Screening results', 'Privacy and data',
                        'Something else') as $s): ?>
                      <option value="<?= e($s) ?>"<?= $form['subject'] === $s ? ' selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?php if (isset($errors['subject'])): ?><span class="error-text"><?= e($errors['subject']) ?></span><?php endif; ?>
                </div>

                <div class="field field--full">
                  <label class="label" for="message">Message <span class="req">*</span></label>
                  <textarea class="textarea<?= isset($errors['message']) ? ' is-invalid' : '' ?>"
                            id="message" name="message" required rows="7"
                            placeholder="Tell us what you need help with."><?= e($form['message']) ?></textarea>
                  <?php if (isset($errors['message'])): ?>
                    <span class="error-text"><?= e($errors['message']) ?></span>
                  <?php else: ?>
                    <span class="hint">Please do not include clinical results or identification numbers in this form.</span>
                  <?php endif; ?>
                </div>
              </div>

              <div class="btn-row mt-2">
                <button class="btn btn--lg" type="submit" data-busy="Sending...">Send message</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <aside>
        <div class="card mb-2">
          <div class="flagpair mb-2">
            <img class="flag flag--lg" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="36" height="24">
          </div>
          <h3 style="font-size:1.02rem">United States head office</h3>
          <p class="muted" style="font-size:.9rem"><?= e(setting('address_us', '')) ?></p>
          <dl class="definition">
            <dt>Telephone</dt>
            <dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone_us', ''))) ?>"><?= e(setting('contact_phone_us', '')) ?></a></dd>
            <dt>Email</dt>
            <dd><a href="mailto:<?= e(setting('contact_email', '')) ?>"><?= e(setting('contact_email', '')) ?></a></dd>
            <dt>Hours</dt><dd>Mon&ndash;Fri, 09:00&ndash;17:00 ET</dd>
          </dl>
        </div>

        <div class="card mb-2">
          <div class="flagpair mb-2">
            <img class="flag flag--lg" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="36" height="24">
          </div>
          <h3 style="font-size:1.02rem">Kenya collection suite</h3>
          <p class="muted" style="font-size:.9rem"><?= e(setting('address_ke', '')) ?></p>
          <dl class="definition">
            <dt>Telephone</dt>
            <dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone_ke', ''))) ?>"><?= e(setting('contact_phone_ke', '')) ?></a></dd>
            <dt>Hours</dt><dd>Mon&ndash;Sat, 08:00&ndash;17:00 EAT</dd>
            <dt>Walk-ins</dt><dd>By appointment only</dd>
          </dl>
        </div>

        <div class="callout callout--warn">
          <strong>Already a donor?</strong> Sign in and message your coordinator from your
          dashboard &mdash; it reaches the right person faster.
          <div class="mt-1"><a href="<?= e(url('login.php')) ?>">Sign in to your account</a></div>
        </div>

        <div class="mt-2"><?= photo('support', array('class' => 'hero__img')) ?></div>
      </aside>

    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
