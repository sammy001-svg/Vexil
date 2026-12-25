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

<?php if ($waUrl = whatsapp_url()):
  $waNum       = whatsapp_number();
  $waBase      = 'https://wa.me/' . rawurlencode($waNum);
  $waGreeting  = trim((string) setting('whatsapp_message', ''));
  $waFallback  = $waGreeting !== '' ? $waGreeting : 'Hello, I would like to ask a question.';
  $waQuestions = whatsapp_questions();
?>
  <div class="wa-widget" data-wa-widget data-wa-base="<?= e($waBase) ?>" data-wa-fallback="<?= e($waFallback) ?>">
    <div class="wa-dialog" id="wa-chat-dialog" role="dialog" aria-labelledby="wa-dialog-title" aria-modal="false" hidden>
      <div class="wa-dialog__head">
        <div class="wa-dialog__brand">
          <span class="wa-dialog__avatar" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 32 32" fill="currentColor" focusable="false">
              <path d="M16.04 2.67c-7.36 0-13.33 5.97-13.33 13.33 0 2.35.61 4.64 1.78 6.66L2.6 29.5l7.01-1.84a13.28 13.28 0 0 0 6.43 1.66h.01c7.36 0 13.33-5.97 13.33-13.33 0-3.56-1.39-6.91-3.91-9.42a13.23 13.23 0 0 0-9.43-3.9Zm0 24.4h-.01a11.05 11.05 0 0 1-5.64-1.54l-.4-.24-4.16 1.09 1.11-4.05-.26-.42a11.02 11.02 0 0 1-1.7-5.91c0-6.11 4.97-11.08 11.08-11.08 2.96 0 5.74 1.15 7.83 3.25a11.02 11.02 0 0 1 3.24 7.83c0 6.11-4.97 11.08-11.08 11.08Zm6.08-8.3c-.33-.17-1.97-.97-2.27-1.08-.31-.11-.53-.17-.75.17-.22.33-.86 1.08-1.06 1.3-.19.22-.39.25-.72.08-.33-.17-1.4-.52-2.67-1.65-.99-.88-1.66-1.97-1.85-2.3-.19-.33-.02-.51.15-.68.15-.15.33-.39.5-.58.17-.19.22-.33.33-.56.11-.22.06-.42-.03-.58-.08-.17-.75-1.81-1.03-2.48-.27-.65-.55-.56-.75-.57h-.64c-.22 0-.58.08-.89.42-.31.33-1.17 1.14-1.17 2.78 0 1.64 1.19 3.22 1.36 3.44.17.22 2.34 3.57 5.67 5.01.79.34 1.41.55 1.89.7.8.25 1.52.22 2.09.13.64-.1 1.97-.81 2.25-1.58.28-.78.28-1.44.19-1.58-.08-.14-.3-.22-.64-.39Z"/>
            </svg>
          </span>
          <div>
            <strong class="wa-dialog__title" id="wa-dialog-title">Chat with <?= e($siteName) ?></strong>
            <span class="wa-dialog__sub">Donor support on WhatsApp</span>
          </div>
        </div>
        <button class="wa-dialog__close" type="button" data-wa-close aria-label="Close WhatsApp dialog">&times;</button>
      </div>

      <div class="wa-dialog__body">
        <div class="wa-dialog__bubble">
          Hi! Pick a question below or type your own message to start chatting with us on WhatsApp.
        </div>

        <div class="wa-dialog__questions" role="group" aria-label="Quick questions">
          <?php foreach ($waQuestions as $qText): ?>
            <button class="wa-dialog__q" type="button" data-wa-question="<?= e($qText) ?>">
              <?= e($qText) ?>
            </button>
          <?php endforeach; ?>
        </div>

        <div class="wa-dialog__compose">
          <label class="wa-dialog__label" for="wa-custom-msg">Your question or message</label>
          <textarea class="wa-dialog__input" id="wa-custom-msg" rows="2" maxlength="500" data-wa-input
                    placeholder="<?= e($waFallback) ?>"><?= e($waGreeting) ?></textarea>
          <a class="wa-dialog__send"
             href="<?= e($waUrl) ?>"
             target="_blank"
             rel="noopener noreferrer"
             data-wa-send>
            <span>Start chat on WhatsApp</span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
          </a>
        </div>
      </div>
    </div>

    <a class="wa-float"
       href="<?= e($waUrl) ?>"
       target="_blank"
       rel="noopener noreferrer"
       data-wa-toggle
       aria-expanded="false"
       aria-controls="wa-chat-dialog"
       aria-label="Chat with us on WhatsApp"
       title="Chat with us on WhatsApp">
      <span class="wa-float__icon" aria-hidden="true">
        <svg width="24" height="24" viewBox="0 0 32 32" fill="currentColor" focusable="false">
          <path d="M16.04 2.67c-7.36 0-13.33 5.97-13.33 13.33 0 2.35.61 4.64 1.78 6.66L2.6 29.5l7.01-1.84a13.28 13.28 0 0 0 6.43 1.66h.01c7.36 0 13.33-5.97 13.33-13.33 0-3.56-1.39-6.91-3.91-9.42a13.23 13.23 0 0 0-9.43-3.9Zm0 24.4h-.01a11.05 11.05 0 0 1-5.64-1.54l-.4-.24-4.16 1.09 1.11-4.05-.26-.42a11.02 11.02 0 0 1-1.7-5.91c0-6.11 4.97-11.08 11.08-11.08 2.96 0 5.74 1.15 7.83 3.25a11 11 0 0 1 3.24 7.83c0 6.11-4.97 11.08-11.08 11.08Zm6.08-8.3c-.33-.17-1.97-.97-2.27-1.08-.31-.11-.53-.17-.75.17-.22.33-.86 1.08-1.06 1.3-.19.22-.39.25-.72.08-.33-.17-1.4-.52-2.67-1.65-.99-.88-1.66-1.97-1.85-2.3-.19-.33-.02-.51.15-.68.15-.15.33-.39.5-.58.17-.19.22-.33.33-.56.11-.22.06-.42-.03-.58-.08-.17-.75-1.81-1.03-2.48-.27-.65-.55-.56-.75-.57h-.64c-.22 0-.58.08-.89.42-.31.33-1.17 1.14-1.17 2.78 0 1.64 1.19 3.22 1.36 3.44.17.22 2.34 3.57 5.67 5.01.79.34 1.41.55 1.89.7.8.25 1.52.22 2.09.13.64-.1 1.97-.81 2.25-1.58.28-.78.28-1.44.19-1.58-.08-.14-.3-.22-.64-.39Z"/>
        </svg>
      </span>
      <span class="wa-float__label">Chat on WhatsApp</span>
    </a>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/appbar.php'; ?>

<script src="<?= e(asset('js/main.js')) ?>" defer></script>
</body>
</html>
