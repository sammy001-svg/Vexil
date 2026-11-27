<?php
require_once __DIR__ . '/includes/bootstrap.php';
http_response_code(404);

$pageTitle       = 'Page Not Found';
$pageDescription = 'The page you were looking for is not here.';

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap wrap--narrow text-center">
    <span class="eyebrow">Error 404</span>
    <h1>We cannot find that page</h1>
    <p class="lede">
      The link may be out of date, or the page may have moved. Here is where most people are going.
    </p>

    <div class="btn-row mt-3" style="justify-content:center">
      <a class="btn btn--lg" href="<?= e(url('categories.php')) ?>">Donor categories and rates</a>
      <a class="btn btn--outline btn--lg" href="<?= e(url('register.php')) ?>">Register as a donor</a>
    </div>

    <div class="grid grid--3 mt-3" style="margin-top:3rem;text-align:left">
      <div class="card">
        <h3 style="font-size:1rem">Already registered?</h3>
        <p style="font-size:.92rem">Sign in with the username we emailed you, or with your email address.</p>
        <a href="<?= e(url('login.php')) ?>">Sign in</a>
      </div>
      <div class="card">
        <h3 style="font-size:1rem">Checking eligibility?</h3>
        <p style="font-size:.92rem">See the requirements for each tier before you apply.</p>
        <a href="<?= e(url('eligibility.php')) ?>">Eligibility</a>
      </div>
      <div class="card">
        <h3 style="font-size:1rem">Need a person?</h3>
        <p style="font-size:.92rem">Our donor services team answers within one business day.</p>
        <a href="<?= e(url('contact.php')) ?>">Contact us</a>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
