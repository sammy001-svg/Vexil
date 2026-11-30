<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Compensated Sperm Donor Programmes';
$pageDescription = 'Vexil is a United States company that compensates healthy men for screened '
                 . 'sperm donation. Published rates per package. Collections take place at our '
                 . 'Nairobi andrology suite in Kenya.';

$categories = categories_active();
$topRate    = 0;
$lowRate    = PHP_INT_MAX;
foreach ($categories as $c) {
    $topRate = max($topRate, (int) $c['price_cents']);
    $lowRate = min($lowRate, (int) $c['price_cents']);
}
if ($lowRate === PHP_INT_MAX) { $lowRate = 0; }

// Carousel slides. Images are free Pexels stock, held in assets/img/photos.
$slides = array(
    array(
        'key'    => 'slide-lab',
        'kicker' => 'United States / Kenya',
        'title'  => 'Get paid for sperm donation, on published terms.',
        'text'   => 'Every package lists exactly what it pays per approved collection. '
                  . 'No auctions, no hidden deductions, no waiting to find out what you earned.',
        'cta'    => array('Apply to become a donor', 'register.php'),
        'alt'    => array('See all rates', 'categories.php'),
    ),
    array(
        'key'    => 'slide-clinic',
        'kicker' => 'Screening included',
        'title'  => 'Clinical screening worth thousands, paid for by us.',
        'text'   => 'Semen analysis, infectious disease panel and, on the higher tiers, expanded '
                  . 'genetic carrier screening. Every result is yours to keep.',
        'cta'    => array('Check if you qualify', 'eligibility.php'),
        'alt'    => array('What we screen for', 'eligibility.php#screening'),
    ),
    array(
        'key'    => 'slide-city',
        'kicker' => 'Nairobi collection suite',
        'title'  => 'One suite. One protocol. Dates set in advance.',
        'text'   => 'Every collection happens at our own andrology suite in Westlands, so the '
                  . 'environment and the people never vary. Your date is confirmed by email and SMS.',
        'cta'    => array('How it works', 'how-it-works.php'),
        'alt'    => array('Where we are', 'about.php'),
    ),
    array(
        'key'    => 'slide-science',
        'kicker' => 'Paid in US dollars',
        'title'  => 'Cleared in days, not months.',
        'text'   => 'Your balance is credited when a session is booked and clears once the sample '
                  . 'passes the laboratory. Withdraw by bank transfer or M-Pesa.',
        'cta'    => array('Start your application', 'register.php'),
        'alt'    => array('Read the FAQ', 'faq.php'),
    ),
);

require_once __DIR__ . '/includes/header.php';
?>

<!-- ======================================================== carousel === -->
<section class="carousel" data-carousel data-duration="6500" tabindex="0"
         role="region" aria-roledescription="carousel" aria-label="What Vexil offers donors">

  <div class="carousel__meta" aria-live="polite" data-carousel-count>1 / <?= count($slides) ?></div>

  <div class="carousel__track">
    <?php foreach ($slides as $i => $s): ?>
      <div class="carousel__slide<?= $i === 0 ? ' is-active' : '' ?>"
           role="group" aria-roledescription="slide"
           aria-label="<?= ($i + 1) . ' of ' . count($slides) ?>"
           aria-hidden="<?= $i === 0 ? 'false' : 'true' ?>">

        <img class="carousel__img" src="<?= e(photo_src($s['key'])) ?>"
             alt="<?= e(photo_alt($s['key'])) ?>"
             <?= $i === 0 ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"' ?>
             decoding="async" data-fallback="<?= e(asset('img/placeholder.svg')) ?>">
        <div class="carousel__scrim"></div>

        <div class="carousel__inner">
          <div class="carousel__content">
            <span class="kicker kicker--light"><?= e($s['kicker']) ?></span>
            <h1 class="carousel__title"><?= e($s['title']) ?></h1>
            <p class="carousel__text"><?= e($s['text']) ?></p>
            <div class="carousel__cta">
              <a class="btn btn--lg" href="<?= e(url($s['cta'][1])) ?>"><?= e($s['cta'][0]) ?></a>
              <a class="btn btn--lg btn--outline" style="color:#fff;border-color:rgba(255,255,255,.45)"
                 href="<?= e(url($s['alt'][1])) ?>"><?= e($s['alt'][0]) ?></a>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="carousel__nav">
    <div class="carousel__dots" role="tablist" aria-label="Choose a slide">
      <?php foreach ($slides as $i => $s): ?>
        <button class="carousel__dot<?= $i === 0 ? ' is-active' : '' ?>" type="button"
                role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"
                aria-label="Slide <?= $i + 1 ?>: <?= e($s['kicker']) ?>"></button>
      <?php endforeach; ?>
    </div>
    <div class="carousel__arrows">
      <button class="carousel__arrow" type="button" data-carousel-prev aria-label="Previous slide">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
      </button>
      <button class="carousel__arrow" type="button" data-carousel-next aria-label="Next slide">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
      </button>
    </div>
  </div>
</section>

<!-- =========================================================== stats === -->
<section class="section section--tight">
  <div class="wrap">
    <div class="stats">
      <div class="stats__item">
        <span class="stats__value"><?= e(money_short($lowRate)) ?>&ndash;<?= e(money_short($topRate)) ?></span>
        <span class="stats__label">Per approved collection</span>
      </div>
      <div class="stats__item">
        <span class="stats__value"><?= count($categories) ?></span>
        <span class="stats__label">Donor packages</span>
      </div>
      <div class="stats__item">
        <span class="stats__value">280+</span>
        <span class="stats__label">Conditions screened</span>
      </div>
      <div class="stats__item">
        <span class="stats__value">3 days</span>
        <span class="stats__label">Session to payment</span>
      </div>
    </div>
  </div>
</section>

<!-- ========================================================= packages === -->
<section class="section section--alt" id="packages">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <span class="kicker">What we pay</span>
        <h2>Donor packages</h2>
        <p>Each package has its own screening requirements and its own rate. You pick one when
           you apply; our clinical team confirms whether you qualify.</p>
      </div>
      <a class="btn btn--outline btn--sm" href="<?= e(url('categories.php')) ?>">Full requirements</a>
    </div>

    <div class="tiers">
      <?php foreach ($categories as $cat):
        $cFee = category_fee_kes($cat); ?>
        <div class="tier<?= (int) $cat['is_featured'] ? ' tier--featured' : '' ?>">
          <div>
            <div class="tier__name">
              <?= e($cat['name']) ?>
              <?php if ((int) $cat['is_featured']): ?>
                <span class="badge badge--info">Most applied for</span>
              <?php endif; ?>
            </div>
            <div class="tier__desc"><?= e(excerpt($cat['tagline'], 78)) ?></div>
          </div>

          <div class="tier__screen"><?= e($cat['screening_level']) ?></div>

          <div class="tier__price">
            <span class="tier__amount"><?= e(money_short($cat['price_cents'])) ?></span>
            <span class="tier__per">per collection</span>
            <?php if (setting('fee_required', '1') === '1' && $cFee > 0): ?>
              <span class="tier__fee"><?= e(kes($cFee)) ?> registration fee</span>
            <?php endif; ?>
          </div>

          <a class="btn btn--sm<?= (int) $cat['is_featured'] ? '' : ' btn--outline' ?>"
             href="<?= e(url('register.php?category=' . urlencode($cat['slug']))) ?>">Apply</a>
        </div>
      <?php endforeach; ?>
    </div>

    <p class="muted mt-2" style="font-size:.86rem">
      Rates are per approved collection, paid in <?= e(CURRENCY) ?> after the sample passes
      laboratory assessment.
      <?php if (setting('fee_required', '1') === '1'): ?>
        Each package carries a one-off registration fee, charged in Kenyan shillings by M-Pesa.
        It covers processing and your initial screening appointment, and does not guarantee
        acceptance.
      <?php endif; ?>
    </p>
  </div>
</section>

<!-- ===================================================== how it works === -->
<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <span class="kicker">The process</span>
        <h2>Three steps to your first payment</h2>
      </div>
      <a class="btn btn--outline btn--sm" href="<?= e(url('how-it-works.php')) ?>">See all six stages</a>
    </div>

    <div class="grid grid--3">
      <div class="feature">
        <div class="feature__icon" aria-hidden="true"><?= icon('user', 22) ?></div>
        <h3>Register and apply</h3>
        <p>Create an account, pick a package, and complete the health questionnaire. We email
           your username straight away.</p>
      </div>
      <div class="feature">
        <div class="feature__icon" aria-hidden="true"><?= icon('flask', 22) ?></div>
        <h3>Clinical review</h3>
        <p>Our team reviews your history and screening, usually within three to five business
           days. You are emailed either way.</p>
      </div>
      <div class="feature">
        <div class="feature__icon" aria-hidden="true"><?= icon('money', 22) ?></div>
        <h3>Attend and get paid</h3>
        <p>Your coordinator books a date in Nairobi. Once the sample clears, your balance is
           ready to withdraw.</p>
      </div>
    </div>
  </div>
</section>

<!-- ========================================================= two flags === -->
<section class="section section--alt">
  <div class="wrap">
    <div class="grid grid--2">
      <div class="card card--pad-lg">
        <div class="flagpair mb-2">
          <img class="flag flag--lg" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="36" height="24">
        </div>
        <span class="kicker">Head office</span>
        <h3 style="margin-top:.5rem">United States</h3>
        <p style="font-size:.93rem"><?= e(setting('address_us', '')) ?></p>
        <p class="muted" style="font-size:.88rem;margin:0">
          Governance, donor contracts and recipient services.
        </p>
      </div>
      <div class="card card--pad-lg">
        <div class="flagpair mb-2">
          <img class="flag flag--lg" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="36" height="24">
        </div>
        <span class="kicker">Collection suite</span>
        <h3 style="margin-top:.5rem">Kenya</h3>
        <p style="font-size:.93rem"><?= e(setting('address_ke', '')) ?></p>
        <p class="muted" style="font-size:.88rem;margin:0">
          Screening, collection sessions and donor payments.
        </p>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================= cta === -->
<section class="cta-band">
  <div class="wrap">
    <div>
      <span class="kicker kicker--light">Two minutes</span>
      <h2 style="margin-top:.6rem">Find out what you qualify for</h2>
      <p>We email your username immediately, and you choose your package the first time you
         sign in. Registering commits you to nothing.</p>
    </div>
    <div class="btn-row">
      <a class="btn btn--light btn--lg" href="<?= e(url('register.php')) ?>">Become a donor</a>
      <a class="btn btn--outline btn--lg" style="color:#fff;border-color:rgba(255,255,255,.4)"
         href="<?= e(url('faq.php')) ?>">Read the FAQ</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
