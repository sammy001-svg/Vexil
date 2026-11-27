<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'About Vexil';
$pageDescription = 'Vexil is a United States company running compensated sperm donor programmes, '
                 . 'with its donor collection suite in Nairobi, Kenya.';

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-head">
  <div class="wrap">
    <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span>About</div>
    <h1>About Vexil</h1>
    <p>A United States company built around one idea: men who donate sperm deserve to be told
       exactly what they will be paid, and exactly when.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="split">
      <div>
        <span class="eyebrow">Who we are</span>
        <h2>Two countries, one standard of care</h2>
        <p>
          <?= e(APP_LEGAL_NAME) ?> is incorporated in the United States. Our head office holds the
          company's clinical governance, its laboratory contracts and every donor agreement we sign.
        </p>
        <p>
          Our donor collection work happens at our own andrology suite in Nairobi, Kenya, staffed by
          Kenyan clinicians and laboratory scientists. Running a single suite rather than a network
          of partner clinics means the protocol, the equipment and the people are the same for
          every donor, every session.
        </p>
        <p>
          We pay published rates. A donor in our Standard programme knows what a collection is worth
          before registering, and so does a donor in our Directed programme. There is no negotiation
          and no variable pricing.
        </p>
      </div>
      <div><?= photo('team', array('class' => 'hero__img')) ?></div>
    </div>
  </div>
</section>

<section class="section section--alt">
  <div class="wrap">
    <div class="section-head section-head--center">
      <span class="eyebrow">What we hold ourselves to</span>
      <h2>Four commitments</h2>
    </div>

    <div class="grid grid--4">
      <div class="feature">
        <h3>Published rates</h3>
        <p>Every rate appears on the public site. If it changes, it changes for everyone and is
           announced before it takes effect.</p>
      </div>
      <div class="feature">
        <h3>Informed consent</h3>
        <p>Nothing proceeds without your signature on a document you have had time to read and
           question. You may withdraw at any point.</p>
      </div>
      <div class="feature">
        <h3>Your results are yours</h3>
        <p>Screening results belong to you, including the genetic panels, whether or not you remain
           in the programme.</p>
      </div>
      <div class="feature">
        <h3>Separation of records</h3>
        <p>Identifying details are stored apart from clinical profiles, and no donor is listed in a
           public catalogue.</p>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="split">
      <div style="order:2">
        <span class="eyebrow">The team</span>
        <h2>Clinicians, not salespeople</h2>
        <p>
          Donor applications are reviewed by qualified clinical staff, not by an automated score.
          Every approval carries a named reviewer, and every decline carries a reason you can read
          in your own account.
        </p>
        <p>
          Our coordinators are the people who set your collection dates and answer your questions.
          Approved donors in the Premium tier and above are assigned a single named coordinator
          for the duration of their programme.
        </p>
      </div>
      <div style="order:1">
        <div class="grid grid--3">
          <div class="card" style="padding:1rem;text-align:center">
            <?= photo('staff-1', array('class' => 'quote__who', 'alt' => 'Clinical director')) ?>
            <div style="font-weight:650;color:var(--ink);font-size:.92rem;margin-top:.7rem">Clinical Director</div>
            <div class="muted" style="font-size:.8rem">Nairobi suite</div>
          </div>
          <div class="card" style="padding:1rem;text-align:center">
            <?= photo('staff-2', array('class' => 'quote__who', 'alt' => 'Laboratory lead')) ?>
            <div style="font-weight:650;color:var(--ink);font-size:.92rem;margin-top:.7rem">Laboratory Lead</div>
            <div class="muted" style="font-size:.8rem">Andrology</div>
          </div>
          <div class="card" style="padding:1rem;text-align:center">
            <?= photo('staff-3', array('class' => 'quote__who', 'alt' => 'Donor coordinator')) ?>
            <div style="font-weight:650;color:var(--ink);font-size:.92rem;margin-top:.7rem">Donor Coordinator</div>
            <div class="muted" style="font-size:.8rem">Scheduling and payments</div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section section--alt">
  <div class="wrap">
    <div class="grid grid--2">
      <div class="card card--pad-lg">
        <div class="flagpair mb-2">
          <img class="flag flag--lg" src="<?= e(asset('img/flags/us.svg')) ?>" alt="Flag of the United States" width="36" height="24">
        </div>
        <h3>United States head office</h3>
        <p class="muted" style="font-size:.93rem"><?= e(setting('address_us', '')) ?></p>
        <dl class="definition mt-2">
          <dt>Telephone</dt><dd><?= e(setting('contact_phone_us', '')) ?></dd>
          <dt>Email</dt><dd><?= e(setting('contact_email', '')) ?></dd>
          <dt>Function</dt><dd>Governance, contracts, recipient services</dd>
        </dl>
      </div>
      <div class="card card--pad-lg">
        <div class="flagpair mb-2">
          <img class="flag flag--lg" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Flag of Kenya" width="36" height="24">
        </div>
        <h3>Kenya collection suite</h3>
        <p class="muted" style="font-size:.93rem"><?= e(setting('address_ke', '')) ?></p>
        <dl class="definition mt-2">
          <dt>Telephone</dt><dd><?= e(setting('contact_phone_ke', '')) ?></dd>
          <dt>Hours</dt><dd>Monday to Saturday, 08:00 to 17:00 EAT</dd>
          <dt>Function</dt><dd>Screening, collection sessions, donor payments</dd>
        </dl>
      </div>
    </div>
  </div>
</section>

<section class="cta-band">
  <div class="wrap">
    <div>
      <h2>Join the programme</h2>
      <p>Register today and see what you qualify for.</p>
    </div>
    <div class="btn-row">
      <a class="btn btn--light btn--lg" href="<?= e(url('register.php')) ?>">Become a donor</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
