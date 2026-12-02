<?php
/** VEXIL - public page footer. */
$siteName = setting('site_name', APP_NAME);
?>
</main>

<?php if (function_exists('in_portal') && in_portal()): ?>
<!-- A one-line footer. The full brochure footer, with its offices and its
     programme links, is 400 pixels of nothing a donor in their account
     needs; on a phone it was longer than the page above it. -->
<footer class="pfoot">
  <div class="pfoot__inner">
    <span>&copy; <?= date('Y') ?> <?= e(APP_LEGAL_NAME) ?></span>
    <nav aria-label="Legal">
      <a href="<?= e(url('privacy.php')) ?>">Privacy</a>
      <a href="<?= e(url('terms.php')) ?>">Donor terms</a>
      <a href="<?= e(url('contact.php')) ?>">Help</a>
    </nav>
    <span class="pfoot__flags" title="United States company, Kenyan collection suite">
      <img src="<?= e(asset('img/flags/us.svg')) ?>" alt="United States" width="20" height="13">
      <img src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Kenya" width="20" height="13">
    </span>
  </div>
</footer>
<?php else: ?>
<footer class="site-footer">
  <div class="wrap">
    <div class="footer-grid">

      <div>
        <div class="footer__brand">
          <img class="brand__mark" src="<?= e(asset('img/logo.svg')) ?>" alt="" width="38" height="38">
          <span class="brand__text">
            <span class="brand__name"><?= e($siteName) ?></span>
            <span class="brand__sub">Donor Programmes</span>
          </span>
        </div>
        <p style="max-width:28rem">
          <?= e(APP_LEGAL_NAME) ?> operates compensated donor programmes under written consent,
          with clinical screening carried out to international andrology standards.
        </p>
        <div class="flagpair" style="margin-top:1rem">
          <img class="flag flag--lg" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="36" height="24">
          <img class="flag flag--lg" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="36" height="24">
        </div>
      </div>

      <div>
        <h4>Programme</h4>
        <ul class="footer-list">
          <li><a href="<?= e(url('categories.php')) ?>">Donor categories</a></li>
          <li><a href="<?= e(url('how-it-works.php')) ?>">How it works</a></li>
          <li><a href="<?= e(url('eligibility.php')) ?>">Eligibility</a></li>
          <li><a href="<?= e(url('register.php')) ?>">Register</a></li>
          <li><a href="<?= e(url('login.php')) ?>">Donor sign in</a></li>
        </ul>
      </div>

      <div>
        <h4>Company</h4>
        <ul class="footer-list">
          <li><a href="<?= e(url('about.php')) ?>">About Vexil</a></li>
          <li><a href="<?= e(url('faq.php')) ?>">Questions</a></li>
          <li><a href="<?= e(url('contact.php')) ?>">Contact us</a></li>
          <li><a href="<?= e(url('privacy.php')) ?>">Privacy notice</a></li>
          <li><a href="<?= e(url('terms.php')) ?>">Donor terms</a></li>
        </ul>
      </div>

      <div>
        <h4>Our Offices</h4>

        <div class="footer__office">
          <strong>
            <img class="flag" src="<?= e(asset('img/flags/us.svg')) ?>" alt="" width="20" height="13">
            United States
          </strong>
          <span><?= e(setting('address_us', '')) ?></span>
          <span><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone_us', ''))) ?>"><?= e(setting('contact_phone_us', '')) ?></a></span>
        </div>

        <div class="footer__office" style="border-left-color:var(--ke-green)">
          <strong>
            <img class="flag" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="" width="20" height="13">
            Kenya &mdash; Collection Suite
          </strong>
          <span><?= e(setting('address_ke', '')) ?></span>
          <span><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone_ke', ''))) ?>"><?= e(setting('contact_phone_ke', '')) ?></a></span>
        </div>
      </div>

    </div>

    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> <?= e(APP_LEGAL_NAME) ?>. All rights reserved.</span>
      <nav aria-label="Legal">
        <a href="<?= e(url('privacy.php')) ?>">Privacy</a>
        <a href="<?= e(url('terms.php')) ?>">Terms</a>
        <a href="<?= e(url('contact.php')) ?>">Contact</a>
      </nav>
    </div>
  </div>
</footer>
<?php endif; ?>

<?php require __DIR__ . '/appbar.php'; ?>

<script src="<?= e(asset('js/main.js')) ?>" defer></script>
</body>
</html>
