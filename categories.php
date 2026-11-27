<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Donor Categories and Rates';
$pageDescription = 'Full requirements, screening levels and compensation rates for every Vexil '
                 . 'sperm donor category, from Standard through to Directed.';

$categories = categories_active();
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-head">
  <div class="wrap">
    <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span>Donor categories</div>
    <h1>Donor categories and rates</h1>
    <p>Every category below is open for applications. Read the requirements carefully, then apply
       for the one that matches your circumstances. If you are unsure, apply for Standard &mdash;
       donors move up tiers regularly.</p>
  </div>
</section>

<!-- Comparison table -->
<section class="section section--tight">
  <div class="wrap">
    <div class="panel">
      <div class="panel__head">
        <h2>At a glance</h2>
        <span class="muted" style="font-size:.86rem">All amounts in <?= e(CURRENCY) ?>, per approved collection</span>
      </div>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Category</th>
              <th>Screening</th>
              <th class="num">Rate per collection</th>
              <th class="num">Registration fee</th>
              <th class="num">Sessions / month</th>
              <th class="num">Potential per month</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($categories as $cat): ?>
              <tr>
                <td>
                  <span class="table__primary"><?= e($cat['name']) ?></span>
                  <?php if ((int) $cat['is_featured']): ?> <?= badge('approved', 'Popular') ?><?php endif; ?>
                  <span class="table__sub"><?= e(excerpt($cat['tagline'], 64)) ?></span>
                </td>
                <td><?= e($cat['screening_level']) ?></td>
                <td class="num"><span class="table__primary"><?= e(money_short($cat['price_cents'])) ?></span></td>
                <td class="num">
                  <?php $tFee = category_fee_kes($cat); ?>
                  <?= (setting('fee_required', '1') === '1' && $tFee > 0)
                      ? e(kes($tFee))
                      : '<span class="muted">none</span>' ?>
                </td>
                <td class="num">up to <?= (int) $cat['monthly_cap'] ?></td>
                <td class="num"><?= e(money_short($cat['price_cents'] * $cat['monthly_cap'])) ?></td>
                <td class="num">
                  <a class="btn btn--sm" href="<?= e(url('register.php?category=' . urlencode($cat['slug']))) ?>">Apply</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="panel__foot muted">
        Monthly potential assumes every scheduled session is attended and every sample is approved.
        It is an upper bound, not a guarantee of earnings.
        <?php if (setting('fee_required', '1') === '1'): ?>
          The registration fee is a one-off charge in Kenyan shillings, paid by M-Pesa after you
          submit your application. It covers processing, verification and your initial screening
          appointment, and it does not guarantee acceptance &mdash; applications are assessed on
          clinical criteria alone.
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- Full detail per category -->
<?php foreach ($categories as $i => $cat):
    $reqs = lines_to_array($cat['requirements']);
    $bens = lines_to_array($cat['benefits']);
    $alt  = $i % 2 === 1;
?>
<section class="section<?= $alt ? ' section--alt' : '' ?>" id="<?= e($cat['slug']) ?>">
  <div class="wrap">
    <div class="split">
      <div<?= $alt ? ' style="order:2"' : '' ?>>
        <span class="eyebrow">Category <?= $i + 1 ?> of <?= count($categories) ?></span>
        <h2><?= e($cat['name']) ?></h2>

        <div class="card card--alt mb-2" style="display:flex;align-items:baseline;gap:.6rem;flex-wrap:wrap">
          <span style="font-size:2.3rem;font-weight:750;color:var(--navy);letter-spacing:-.025em;line-height:1">
            <?= e(money_short($cat['price_cents'])) ?>
          </span>
          <span class="muted">per approved collection</span>
          <span class="chip" style="margin-left:auto"><?= e($cat['screening_level']) ?></span>
        </div>

        <p><?= e($cat['description']) ?></p>

        <div class="btn-row mt-2">
          <a class="btn" href="<?= e(url('register.php?category=' . urlencode($cat['slug']))) ?>">
            Apply for <?= e($cat['name']) ?>
          </a>
          <a class="btn btn--ghost" href="<?= e(url('eligibility.php')) ?>">Check eligibility</a>
        </div>
      </div>

      <div<?= $alt ? ' style="order:1"' : '' ?>>
        <?= photo($cat['photo_key'] ? $cat['photo_key'] : 'cat-standard',
                  array('class' => 'hero__img', 'alt' => $cat['name'] . ' programme')) ?>
      </div>
    </div>

    <div class="grid grid--2 mt-3" style="margin-top:2.4rem">
      <div class="panel">
        <div class="panel__head"><h3>What you need to qualify</h3></div>
        <div class="panel__body">
          <ul class="cat__list" style="margin:0">
            <?php foreach ($reqs as $r): ?><li><?= e($r) ?></li><?php endforeach; ?>
          </ul>
        </div>
      </div>
      <div class="panel">
        <div class="panel__head"><h3>What you receive</h3></div>
        <div class="panel__body">
          <ul class="cat__list" style="margin:0">
            <?php foreach ($bens as $b): ?><li><?= e($b) ?></li><?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</section>
<?php endforeach; ?>

<section class="cta-band">
  <div class="wrap">
    <div>
      <h2>Not sure which category fits?</h2>
      <p>Apply for Standard. If your screening results qualify you for a higher tier, your
         coordinator will offer you the upgrade before your first session.</p>
    </div>
    <div class="btn-row">
      <a class="btn btn--light btn--lg" href="<?= e(url('register.php')) ?>">Register and apply</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
