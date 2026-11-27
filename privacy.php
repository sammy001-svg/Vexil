<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Privacy Notice';
$pageDescription = 'How Vexil collects, uses, stores and protects donor information in the '
                 . 'United States and Kenya.';

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-head">
  <div class="wrap">
    <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span>Privacy</div>
    <h1>Privacy notice</h1>
    <p>Last reviewed <?= e(date('j F Y')) ?>. This notice explains what we collect, why, and what
       you can ask us to do about it.</p>
  </div>
</section>

<section class="section">
  <div class="wrap wrap--narrow">

    <div class="callout mb-2">
      <strong>This is a template.</strong> Before you take payments or enrol real donors, have this
      notice reviewed by counsel qualified in both United States and Kenyan data protection law,
      and replace this box with your own reviewed text.
    </div>

    <h2>1. Who we are</h2>
    <p><?= e(APP_LEGAL_NAME) ?> is the data controller for the information described here. Our
       United States head office is at <?= e(setting('address_us', '')) ?>. Our collection suite is
       at <?= e(setting('address_ke', '')) ?>.</p>

    <h2>2. What we collect</h2>
    <ul>
      <li><strong>Account details</strong> &mdash; your name, email address, telephone number, date
          of birth, country and city, and the username we generate for you.</li>
      <li><strong>Application details</strong> &mdash; physical characteristics, education and
          occupation, marital status, tobacco and alcohol use, current medications, personal medical
          history and family medical history.</li>
      <li><strong>Clinical records</strong> &mdash; semen analyses, infectious disease panels,
          genetic screening results and any other assessment carried out under the programme.</li>
      <li><strong>Programme records</strong> &mdash; your category, application status, collection
          sessions, account balances, transactions and payout requests.</li>
      <li><strong>Technical data</strong> &mdash; IP address and sign-in timestamps, which we keep
          to protect accounts against unauthorised access.</li>
    </ul>

    <h2>3. Why we use it</h2>
    <ul>
      <li>To assess whether you are eligible for the category you applied for.</li>
      <li>To arrange, confirm and record your collection sessions.</li>
      <li>To calculate and pay the compensation you have earned.</li>
      <li>To meet clinical, laboratory and regulatory record-keeping obligations.</li>
      <li>To protect your account and detect misuse of the platform.</li>
    </ul>

    <h2>4. Separation of identity and clinical profile</h2>
    <p>Your identifying details are held separately from your clinical profile and linked by an
       internal reference. Staff are granted access only to the records their role requires, and
       administrative access is recorded in an audit log.</p>

    <h2>5. Who we share it with</h2>
    <p>We share information with the laboratories that carry out your screening, the clinicians who
       review your application, and the payment providers that transfer your compensation. We share
       information with regulators or courts only where the law requires it. We do not sell donor
       data, and we do not publish donor identities.</p>

    <h2>6. How long we keep it</h2>
    <p>Clinical records are retained for the period required by applicable law and by the
       laboratories involved. Account and payment records are kept for the period required for
       financial and tax purposes. Everything outside those periods is deleted.</p>

    <h2>7. Your rights</h2>
    <ul>
      <li>Ask for a copy of the information we hold about you.</li>
      <li>Ask us to correct anything inaccurate.</li>
      <li>Ask us to delete information we are not required to retain.</li>
      <li>Withdraw from the programme at any time.</li>
      <li>Complain to the relevant supervisory authority.</li>
    </ul>
    <p>To exercise any of these, write to
       <a href="mailto:<?= e(setting('contact_email', '')) ?>"><?= e(setting('contact_email', '')) ?></a>.</p>

    <h2>8. Security</h2>
    <p>Passwords are stored only as salted hashes and are never readable by staff. The site is
       served over HTTPS, sessions are protected against fixation and forgery, and repeated failed
       sign-in attempts are throttled. No system is perfect; if we ever become aware of a breach
       affecting you, we will tell you.</p>

    <h2>9. Cookies</h2>
    <p>We set one cookie, which holds your sign-in session. It is removed when you sign out. We do
       not use advertising or cross-site tracking cookies.</p>

    <h2>10. Changes</h2>
    <p>If this notice changes materially we will email enrolled donors before the change takes
       effect.</p>

    <div class="card card--alt mt-3">
      <h3>Questions about your data</h3>
      <p>Write to <a href="mailto:<?= e(setting('contact_email', '')) ?>"><?= e(setting('contact_email', '')) ?></a>
         or call <?= e(setting('contact_phone_us', '')) ?>.</p>
      <a class="btn btn--outline btn--sm" href="<?= e(url('contact.php')) ?>">Contact us</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
