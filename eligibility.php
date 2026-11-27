<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Eligibility';
$pageDescription = 'Who can become a Vexil sperm donor: age, health, lifestyle and documentation '
                 . 'requirements, plus the reasons applications are most often declined.';

$categories = categories_active();
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-head">
  <div class="wrap">
    <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span>Eligibility</div>
    <h1>Who can apply</h1>
    <p>Read this before you register. It will save you time, and it tells you honestly why most
       declined applications are declined.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="grid grid--2">

      <div class="panel">
        <div class="panel__head"><h2>Baseline requirements</h2></div>
        <div class="panel__body">
          <p>These apply to every category without exception.</p>
          <ul class="cat__list">
            <li>Male, aged between <?= (int) MIN_DONOR_AGE ?> and <?= (int) MAX_DONOR_AGE ?></li>
            <li>Valid government-issued photo identification</li>
            <li>Able to attend collection sessions in Nairobi, Kenya</li>
            <li>In general good health, with no untreated chronic illness</li>
            <li>Body mass index between 18 and 32</li>
            <li>No tobacco use within the last six months</li>
            <li>Willing to complete infectious-disease and genetic screening</li>
            <li>Willing to disclose a three-generation family medical history</li>
            <li>Able to give written, informed consent in English or Kiswahili</li>
          </ul>
        </div>
      </div>

      <div class="panel">
        <div class="panel__head"><h2>What will disqualify an application</h2></div>
        <div class="panel__body">
          <p>These are absolute, and apply at every tier.</p>
          <ul class="cat__list" style="--tick:var(--us-red)">
            <li>A positive result on the infectious-disease panel</li>
            <li>A known heritable condition in you or a first-degree relative</li>
            <li>Current use of anabolic steroids or testosterone replacement</li>
            <li>Semen parameters below the programme threshold on two assessments</li>
            <li>Previous vasectomy without documented successful reversal</li>
            <li>Inability or unwillingness to verify your identity</li>
            <li>Material inaccuracy anywhere in your application</li>
          </ul>
          <div class="callout callout--warn mt-2">
            A decline for one category does not necessarily decline you for all of them.
            Where the reason is tier-specific, your decision email says so.
          </div>
        </div>
      </div>

    </div>
  </div>
</section>

<section class="section section--alt">
  <div class="wrap">
    <div class="section-head">
      <span class="eyebrow">Tier by tier</span>
      <h2>Additional requirements by category</h2>
      <p class="lede">Each tier layers extra requirements on top of the baseline above.</p>
    </div>

    <div class="grid grid--2">
      <?php foreach ($categories as $cat): ?>
        <div class="card">
          <div style="display:flex;align-items:baseline;justify-content:space-between;gap:1rem;flex-wrap:wrap">
            <h3 style="margin-bottom:.3rem"><?= e($cat['name']) ?></h3>
            <span style="font-size:1.25rem;font-weight:750;color:var(--navy)"><?= e(money_short($cat['price_cents'])) ?></span>
          </div>
          <p class="muted" style="font-size:.88rem"><?= e($cat['screening_level']) ?></p>
          <ul class="cat__list" style="margin-bottom:1rem">
            <?php foreach (lines_to_array($cat['requirements']) as $r): ?>
              <li><?= e($r) ?></li>
            <?php endforeach; ?>
          </ul>
          <a class="btn btn--outline btn--sm" href="<?= e(url('register.php?category=' . urlencode($cat['slug']))) ?>">
            Apply for this tier
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap wrap--narrow">
    <div class="section-head section-head--center">
      <h2>The screening you will go through</h2>
      <p class="lede">All of it is paid for by Vexil, and the results are yours.</p>
    </div>

    <div class="panel">
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr><th>Assessment</th><th>What it covers</th><th>Tiers</th></tr>
          </thead>
          <tbody>
            <tr>
              <td class="table__primary">Semen analysis</td>
              <td>Volume, concentration, motility, morphology and post-thaw survival</td>
              <td>All</td>
            </tr>
            <tr>
              <td class="table__primary">Infectious disease panel</td>
              <td>HIV 1 and 2, hepatitis B and C, syphilis, HTLV, CMV, chlamydia and gonorrhoea</td>
              <td>All</td>
            </tr>
            <tr>
              <td class="table__primary">General health review</td>
              <td>Physical examination, blood pressure, BMI and a full-blood-count panel</td>
              <td>All</td>
            </tr>
            <tr>
              <td class="table__primary">Identity verification</td>
              <td>National identity document or passport, checked against your application</td>
              <td>Verified and above</td>
            </tr>
            <tr>
              <td class="table__primary">Family history review</td>
              <td>Documented three-generation medical history with a genetic counsellor</td>
              <td>Verified and above</td>
            </tr>
            <tr>
              <td class="table__primary">Genetic carrier screening</td>
              <td>Expanded panel covering more than 280 inherited conditions</td>
              <td>Premium and above</td>
            </tr>
            <tr>
              <td class="table__primary">Karyotype analysis</td>
              <td>Chromosomal structure and number</td>
              <td>Premium and above</td>
            </tr>
            <tr>
              <td class="table__primary">Whole-exome sequencing</td>
              <td>Protein-coding regions of the genome, reviewed by a clinical geneticist</td>
              <td>Elite and Directed</td>
            </tr>
            <tr>
              <td class="table__primary">Psychosocial assessment</td>
              <td>Structured interview with a licensed counsellor</td>
              <td>Elite and Directed</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="callout mt-3">
      <strong>Screening takes time.</strong> Expect two to four weeks between your first appointment
      and your first paid collection, depending on your tier. Your dashboard shows where you are at
      every point, and you are never charged for any part of it.
    </div>
  </div>
</section>

<section class="cta-band">
  <div class="wrap">
    <div>
      <h2>Think you qualify?</h2>
      <p>Register, apply, and let the clinical team confirm it. There is no cost and no obligation.</p>
    </div>
    <div class="btn-row">
      <a class="btn btn--light btn--lg" href="<?= e(url('register.php')) ?>">Start your application</a>
      <a class="btn btn--outline btn--lg" style="color:#fff;border-color:rgba(255,255,255,.4)"
         href="<?= e(url('contact.php')) ?>">Ask a question first</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
