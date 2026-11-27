<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'How It Works';
$pageDescription = 'Every stage of the Vexil donor programme explained: registration, application, '
                 . 'clinical review, scheduling in Nairobi, collection and payment.';

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-head">
  <div class="wrap">
    <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span>How it works</div>
    <h1>How the programme works</h1>
    <p>Six stages, from the moment you register to the moment you are paid. Nothing here is
       hidden behind a phone call.</p>
  </div>
</section>

<section class="section">
  <div class="wrap wrap--narrow">

    <!-- 1 -->
    <div class="split" style="margin-bottom:3.4rem">
      <div>
        <span class="eyebrow">Stage one</span>
        <h2>Register and set your password</h2>
        <p>You give us your name, email address, telephone number and date of birth, and you choose
           your own password. That is the whole registration form.</p>
        <p>As soon as you submit it, we email you a <strong>username</strong> generated for your
           account. Keep that message &mdash; the username is how you sign in, although your email
           address works too.</p>
        <div class="callout">
          We will never ask for your password by email or telephone. If a message claiming to be
          from Vexil asks for it, it did not come from us.
        </div>
      </div>
      <div><?= photo('paperwork', array('class' => 'hero__img')) ?></div>
    </div>

    <!-- 2 -->
    <div class="split" style="margin-bottom:3.4rem">
      <div style="order:2">
        <span class="eyebrow">Stage two</span>
        <h2>Apply and choose your category</h2>
        <p>The first time you sign in, your dashboard invites you to apply to become a donor.
           You pick one of the published categories &mdash; the rate for each is shown right there
           on the form &mdash; and complete a health and lifestyle questionnaire.</p>
        <p>The questionnaire covers your physical details, education and occupation, tobacco and
           alcohol use, current medications, personal medical history and family medical history.
           Answer it honestly: everything is verified during screening.</p>
      </div>
      <div style="order:1"><?= photo('office', array('class' => 'hero__img')) ?></div>
    </div>

    <!-- 3 -->
    <div class="split" style="margin-bottom:3.4rem">
      <div>
        <span class="eyebrow">Stage three</span>
        <h2>Clinical review</h2>
        <p>Our clinical team reads every application in the order it was received. Most decisions
           are made within three to five business days.</p>
        <p>You can watch the status change on your dashboard: <em>Pending</em> while it waits,
           <em>Under review</em> once a clinician has opened it, then <em>Approved</em> or
           <em>Not approved</em>. An email is sent either way.</p>
      </div>
      <div><?= photo('microscope', array('class' => 'hero__img')) ?></div>
    </div>

    <!-- 4 -->
    <div class="split" style="margin-bottom:3.4rem">
      <div style="order:2">
        <span class="eyebrow">Stage four</span>
        <h2>Your collection date is set</h2>
        <p>Dates are set by Vexil coordinators, not chosen from an open calendar. That is how we
           keep the laboratory schedule and the collection suite running properly.</p>
        <p>When your application is approved, your coordinator assigns your first collection date
           at the same moment. You receive:</p>
        <ul>
          <li>An approval email containing the exact date, time and address</li>
          <li>The same date shown prominently on your dashboard, with a countdown</li>
          <li>Your compensation credited to your account as a <strong>pending</strong> balance</li>
        </ul>
        <p>If the date does not work for you, contact your coordinator at least 48 hours ahead and
           it will be moved. A rescheduling email confirms the new date.</p>
      </div>
      <div style="order:1"><?= photo('nairobi', array('class' => 'hero__img')) ?></div>
    </div>

    <!-- 5 -->
    <div class="split" style="margin-bottom:3.4rem">
      <div>
        <span class="eyebrow">Stage five</span>
        <h2>Attend your session in Nairobi</h2>
        <p>All collections take place at <strong><?= e(setting('collection_facility', 'our andrology suite')) ?></strong>,
           <?= e(setting('address_ke', 'Nairobi, Kenya')) ?>.</p>
        <div class="callout callout--warn">
          <strong>Before your session:</strong> <?= e(setting('session_instructions', '')) ?>
        </div>
        <p class="mt-2">Bring your photo identification. A session takes under an hour from arrival
           to leaving, and you are shown to a private collection room.</p>
      </div>
      <div><?= photo('screening', array('class' => 'hero__img')) ?></div>
    </div>

    <!-- 6 -->
    <div class="split">
      <div style="order:2">
        <span class="eyebrow">Stage six</span>
        <h2>Laboratory clearance and payment</h2>
        <p>The sample is assessed in the laboratory. When it passes, your coordinator marks the
           session complete and your pending balance converts to an
           <strong>available</strong> balance &mdash; and you get an email confirming it.</p>
        <p>You can request a withdrawal from your available balance at any time from your dashboard.
           Choose bank transfer or M-Pesa, enter the destination, and we process it. Payments
           normally land within three business days, and a receipt email is sent when the money
           leaves us.</p>
        <div class="callout callout--ok">
          <strong>Three balances, always visible:</strong> pending (booked but not yet collected),
          available (cleared, ready to withdraw) and lifetime (everything you have ever earned).
        </div>
      </div>
      <div style="order:1"><?= photo('payment', array('class' => 'hero__img')) ?></div>
    </div>

  </div>
</section>

<section class="section section--alt">
  <div class="wrap wrap--narrow">
    <div class="section-head section-head--center">
      <h2>What it looks like on your side</h2>
      <p class="lede">The donor dashboard tracks the whole journey for you.</p>
    </div>

    <div class="panel">
      <div class="panel__body">
        <ul class="timeline">
          <li class="is-done">
            <div class="timeline__title">Account created</div>
            <div class="timeline__meta">Username emailed to you immediately</div>
          </li>
          <li class="is-done">
            <div class="timeline__title">Application submitted</div>
            <div class="timeline__meta">Category chosen, reference number issued</div>
          </li>
          <li class="is-current">
            <div class="timeline__title">Under clinical review</div>
            <div class="timeline__meta">Three to five business days</div>
          </li>
          <li>
            <div class="timeline__title">Approved and scheduled</div>
            <div class="timeline__meta">Collection date set by your coordinator, balance credited as pending</div>
          </li>
          <li>
            <div class="timeline__title">Session completed</div>
            <div class="timeline__meta">Balance becomes available to withdraw</div>
          </li>
          <li>
            <div class="timeline__title">Paid</div>
            <div class="timeline__meta">Bank transfer or M-Pesa, with a receipt by email</div>
          </li>
        </ul>
      </div>
    </div>
  </div>
</section>

<section class="cta-band">
  <div class="wrap">
    <div>
      <h2>Start at stage one</h2>
      <p>Registration takes about two minutes and commits you to nothing.</p>
    </div>
    <div class="btn-row">
      <a class="btn btn--light btn--lg" href="<?= e(url('register.php')) ?>">Register now</a>
      <a class="btn btn--outline btn--lg" style="color:#fff;border-color:rgba(255,255,255,.4)"
         href="<?= e(url('faq.php')) ?>">Read the FAQ</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
