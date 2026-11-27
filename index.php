<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Compensated Sperm Donor Programmes';
$pageDescription = 'Vexil is a United States company that compensates healthy men for sperm donation. '
                 . 'Compare our donor categories and rates, then apply online. Collections take place at '
                 . 'our Nairobi andrology suite in Kenya.';

$categories = categories_active();
$topRate    = 0;
foreach ($categories as $c) {
    $topRate = max($topRate, (int) $c['price_cents']);
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- ============================================================= hero -- -->
<section class="hero">
  <div class="wrap">
    <div>
      <span class="eyebrow">United States &middot; Kenya</span>
      <h1 class="hero__title">Get paid for sperm donation, on terms you can see up front.</h1>
      <p class="hero__lede">
        Vexil compensates healthy men for screened sperm donation. Every category below lists exactly
        what it pays per approved collection &mdash; no auctions, no hidden deductions, no waiting to
        find out what you have earned.
      </p>

      <ul class="hero__points">
        <li>Published rates from <?= e(money_short($categories ? $categories[0]['price_cents'] : 20000)) ?>
            to <?= e(money_short($topRate)) ?> per approved collection</li>
        <li>Free clinical screening worth over <?= e(money_short(120000)) ?>, yours to keep</li>
        <li>Collection dates set by our coordinators and confirmed by email</li>
        <li>Paid by bank transfer or M-Pesa, normally within three business days</li>
      </ul>

      <div class="btn-row">
        <a class="btn btn--lg" href="<?= e(url('register.php')) ?>">Apply to become a donor</a>
        <a class="btn btn--outline btn--lg" href="<?= e(url('categories.php')) ?>">See all rates</a>
      </div>
    </div>

    <div class="hero__media">
      <?= photo('hero', array('class' => 'hero__img', 'eager' => true)) ?>
      <div class="hero__badge">
        <strong>Collections in Nairobi</strong>
        <span>Our andrology suite in Westlands handles every collection session.</span>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================ stats -- -->
<section class="section section--tight">
  <div class="wrap">
    <div class="stats">
      <div class="stats__item">
        <span class="stats__value"><?= e(money_short($topRate)) ?></span>
        <span class="stats__label">Top rate per approved collection</span>
      </div>
      <div class="stats__item">
        <span class="stats__value"><?= count($categories) ?></span>
        <span class="stats__label">Donor categories to choose from</span>
      </div>
      <div class="stats__item">
        <span class="stats__value">280+</span>
        <span class="stats__label">Inherited conditions screened</span>
      </div>
      <div class="stats__item">
        <span class="stats__value">3 days</span>
        <span class="stats__label">Typical time from session to payment</span>
      </div>
    </div>
  </div>
</section>

<!-- ======================================================= categories -- -->
<section class="section section--alt" id="categories">
  <div class="wrap">
    <div class="section-head section-head--center">
      <span class="eyebrow">What we pay</span>
      <h2>Donor categories and rates</h2>
      <p class="lede">
        Each category has its own screening requirements and its own compensation rate. You choose
        which one to apply for when you register; our clinical team confirms whether you qualify.
      </p>
    </div>

    <div class="cats">
      <?php foreach ($categories as $cat):
        $reqs = array_slice(lines_to_array($cat['requirements']), 0, 4); ?>
        <article class="cat<?= (int) $cat['is_featured'] ? ' cat--featured' : '' ?>">
          <?php if ((int) $cat['is_featured']): ?>
            <div class="cat__ribbon">Most applied for</div>
          <?php endif; ?>

          <div class="cat__media">
            <?= photo($cat['photo_key'] ? $cat['photo_key'] : 'cat-standard',
                      array('alt' => $cat['name'] . ' programme')) ?>
          </div>

          <div class="cat__body">
            <h3 class="cat__name"><?= e($cat['name']) ?></h3>
            <p class="cat__tagline"><?= e($cat['tagline']) ?></p>

            <div class="cat__price">
              <span class="cat__amount"><?= e(money_short($cat['price_cents'])) ?></span>
              <span class="cat__per">per approved collection</span>
            </div>

            <div class="cat__meta">
              <span class="chip"><?= e($cat['screening_level']) ?></span>
              <span class="chip">Up to <?= (int) $cat['monthly_cap'] ?> sessions / month</span>
              <?php $catFee = category_fee_kes($cat); ?>
              <?php if (setting('fee_required', '1') === '1' && $catFee > 0): ?>
                <span class="chip" style="border-color:#EFDFBC;background-color:var(--warn-bg);color:var(--warn)">
                  <?= e(kes($catFee)) ?> one-off registration fee
                </span>
              <?php endif; ?>
            </div>

            <ul class="cat__list">
              <?php foreach ($reqs as $r): ?>
                <li><?= e($r) ?></li>
              <?php endforeach; ?>
            </ul>

            <div class="cat__cta">
              <a class="btn btn--block<?= (int) $cat['is_featured'] ? '' : ' btn--outline' ?>"
                 href="<?= e(url('register.php?category=' . urlencode($cat['slug']))) ?>">
                Apply for <?= e($cat['name']) ?>
              </a>
              <p class="mt-1 text-center" style="font-size:.83rem">
                <a href="<?= e(url('categories.php#' . $cat['slug'])) ?>">Full requirements</a>
              </p>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <p class="text-center mt-3" style="font-size:.9rem;color:var(--muted)">
      Rates are per approved collection and are paid after the sample passes laboratory assessment.
      Consultations and transport within Nairobi are provided at no cost to you.
      <?php if (setting('fee_required', '1') === '1'): ?>
        <br>Each package carries a one-off registration fee, shown above, payable by M-Pesa in
        Kenyan shillings. It covers processing and verification of your application and your
        initial screening appointment, and it does not guarantee acceptance.
      <?php endif; ?>
    </p>
  </div>
</section>

<!-- ===================================================== how it works -- -->
<section class="section">
  <div class="wrap">
    <div class="section-head section-head--center">
      <span class="eyebrow">The process</span>
      <h2>From registration to payment in five steps</h2>
    </div>

    <div class="steps">
      <div class="step">
        <h3>Register online</h3>
        <p>Create an account and set your password. We email you a username straight away &mdash;
           you will need it to sign in.</p>
      </div>
      <div class="step">
        <h3>Apply and pick a category</h3>
        <p>The first time you sign in you are invited to apply. Choose the category whose rate
           and requirements suit you.</p>
      </div>
      <div class="step">
        <h3>Clinical review</h3>
        <p>Our team reviews your health history and screening results, usually within three to
           five business days.</p>
      </div>
      <div class="step">
        <h3>Your date is set</h3>
        <p>On approval, a coordinator books your collection date in Nairobi. You get an email and
           it appears on your dashboard.</p>
      </div>
      <div class="step">
        <h3>Attend and get paid</h3>
        <p>Attend your session. Once the sample clears the laboratory, your balance becomes
           available to withdraw.</p>
      </div>
    </div>

    <div class="btn-row mt-3" style="justify-content:center">
      <a class="btn btn--outline" href="<?= e(url('how-it-works.php')) ?>">Read the full process</a>
    </div>
  </div>
</section>

<!-- ========================================================= why vexil -- -->
<section class="section section--alt">
  <div class="wrap">
    <div class="split">
      <div>
        <span class="eyebrow">Why donors choose Vexil</span>
        <h2>Clear money, clear dates, clear medicine</h2>
        <p>
          Most donor programmes leave men guessing about what they will actually be paid and when.
          We publish every rate on this page, credit your account the moment your session is booked,
          and show you the exact date and address of your appointment.
        </p>
        <p>
          Screening is not a formality here. You receive your own semen analysis, hormone panel and,
          on the higher tiers, full genetic carrier results &mdash; information that is yours to keep
          whether or not you continue with the programme.
        </p>
        <div class="btn-row mt-2">
          <a class="btn" href="<?= e(url('register.php')) ?>">Start your application</a>
          <a class="btn btn--ghost" href="<?= e(url('eligibility.php')) ?>">Check if you qualify</a>
        </div>
      </div>
      <div>
        <?= photo('consult', array('class' => 'hero__img')) ?>
      </div>
    </div>

    <div class="grid grid--3 mt-3" style="margin-top:3rem">
      <div class="feature">
        <div class="feature__icon" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 2 4 6v6c0 5 3.4 9.2 8 10 4.6-.8 8-5 8-10V6l-8-4z"/><path d="m9 12 2 2 4-4"/>
          </svg>
        </div>
        <h3>Written consent, always</h3>
        <p>Nothing happens without your signed, informed consent. You can withdraw from the programme
           at any time without penalty.</p>
      </div>
      <div class="feature">
        <div class="feature__icon" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/>
          </svg>
        </div>
        <h3>Dates you can plan around</h3>
        <p>Coordinators set collection dates well in advance. Need to move one? Tell us 48 hours
           ahead and we reschedule.</p>
      </div>
      <div class="feature">
        <div class="feature__icon" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
          </svg>
        </div>
        <h3>Money you can track</h3>
        <p>Your dashboard shows pending, available and lifetime earnings, and every single entry
           that produced them.</p>
      </div>
      <div class="feature">
        <div class="feature__icon" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
          </svg>
        </div>
        <h3>Fast decisions</h3>
        <p>Applications are reviewed in the order received, usually within three to five business
           days of submission.</p>
      </div>
      <div class="feature">
        <div class="feature__icon" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 21V9l9-6 9 6v12"/><path d="M9 21v-7h6v7"/>
          </svg>
        </div>
        <h3>One suite, one standard</h3>
        <p>Every collection happens at our Nairobi andrology suite, so the environment and the
           protocol never vary.</p>
      </div>
      <div class="feature">
        <div class="feature__icon" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
          </svg>
        </div>
        <h3>Private by design</h3>
        <p>Your identity is held separately from your clinical profile and is never published on
           any donor catalogue.</p>
      </div>
    </div>
  </div>
</section>

<!-- ====================================================== two offices -- -->
<section class="section">
  <div class="wrap">
    <div class="split">
      <div>
        <?= photo('lab-wide', array('class' => 'hero__img')) ?>
      </div>
      <div>
        <span class="eyebrow">Where we operate</span>
        <h2>A United States company, a Kenyan collection suite</h2>
        <p>
          Vexil is incorporated in the United States, where our clinical governance, laboratory
          contracts and donor contracts are held. All donor collections take place at our own
          andrology suite in Nairobi, Kenya.
        </p>

        <div class="grid grid--2 mt-2">
          <div class="card card--alt">
            <div class="flagpair mb-2">
              <img class="flag flag--lg" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="36" height="24">
            </div>
            <h3 style="font-size:1rem">United States</h3>
            <p style="font-size:.9rem;margin-bottom:.4rem"><?= e(setting('address_us', '')) ?></p>
            <p style="font-size:.9rem;margin:0" class="muted">Head office, contracts and clinical governance</p>
          </div>
          <div class="card card--alt">
            <div class="flagpair mb-2">
              <img class="flag flag--lg" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="36" height="24">
            </div>
            <h3 style="font-size:1rem">Kenya</h3>
            <p style="font-size:.9rem;margin-bottom:.4rem"><?= e(setting('address_ke', '')) ?></p>
            <p style="font-size:.9rem;margin:0" class="muted">Donor screening, collection sessions and payments</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ====================================================== testimonials -- -->
<section class="section section--alt">
  <div class="wrap">
    <div class="section-head section-head--center">
      <span class="eyebrow">From our donors</span>
      <h2>What enrolled donors say</h2>
    </div>

    <div class="grid grid--3">
      <?php
      $quotes = array(
        array('donor-1', 'Brian M.', 'Verified Donor, 14 sessions',
              'The part I did not expect was the paperwork being this simple. I picked a category, '
            . 'got my date by email, turned up, and the money was in my account that week.'),
        array('donor-2', 'Kelvin O.', 'Premium Donor, 9 sessions',
              'The genetic screening alone would have cost me more than a month of salary. '
            . 'They ran it, explained the results properly, and gave me a copy to keep.'),
        array('donor-3', 'Dennis W.', 'Elite Donor, 21 sessions',
              'I have been with the programme two years. Dates are always set well ahead, and if '
            . 'I need to move one the coordinator sorts it the same day.'),
      );
      foreach ($quotes as $qt): ?>
        <blockquote class="quote">
          <div class="quote__stars" aria-label="Five out of five">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
          <p class="quote__text">&ldquo;<?= e($qt[3]) ?>&rdquo;</p>
          <footer class="quote__who">
            <?= photo($qt[0], array('alt' => 'Portrait of ' . $qt[1])) ?>
            <div>
              <div class="quote__name"><?= e($qt[1]) ?></div>
              <div class="quote__meta"><?= e($qt[2]) ?></div>
            </div>
          </footer>
        </blockquote>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ============================================================== cta -- -->
<section class="cta-band">
  <div class="wrap">
    <div>
      <h2>Ready to find out what you qualify for?</h2>
      <p>Registration takes about two minutes. We email your username immediately, and you choose
         your category the first time you sign in.</p>
    </div>
    <div class="btn-row">
      <a class="btn btn--light btn--lg" href="<?= e(url('register.php')) ?>">Register now</a>
      <a class="btn btn--outline btn--lg" style="color:#fff;border-color:rgba(255,255,255,.4)"
         href="<?= e(url('contact.php')) ?>">Talk to us first</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
