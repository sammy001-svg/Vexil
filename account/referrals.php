<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Refer a Friend';

if (!referrals_open()) {
    flash('info', 'The referral programme is not running at the moment.');
    redirect('account/');
}

$pct   = referral_percent();
$stats = referral_stats($me['id']);
$code  = referral_code($me);
$link  = referral_link($me);
$tier  = $me['category_id'] ? category_find($me['category_id']) : null;

// A worked example beats a percentage. Use a real package rate so the figure
// is one the donor can check against the categories page.
$exampleRate = $tier ? (int) $tier['price_cents']
    : (int) scalar('SELECT price_cents FROM categories WHERE is_active = 1 ORDER BY sort_order LIMIT 1', array(), 20000);
$exampleBonus = (int) floor(($exampleRate * $pct) / 100);

$bonusRows = all(
    'SELECT * FROM transactions WHERE user_id = ? AND kind = "referral" ORDER BY id DESC LIMIT 20',
    array($me['id'])
);

$phead = array(
    'title' => 'Refer a friend',
    'sub'   => 'Earn <strong>' . $pct . '%</strong> of everything the people you bring in are paid.',
    'crumb' => 'Refer a friend',
    'meta'  => array(
        '<span class="chip">' . e($stats['qualified']) . ' earning</span>',
        '<span class="chip">' . e(money($stats['earned'])) . ' earned so far</span>',
    ),
);

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php require __DIR__ . '/../includes/account-head.php'; ?>
        <div class="alert-stack"><?php render_flashes(); ?></div>

        <?php /* ============================================== the link === */ ?>
        <div class="panel lift mb-2">
          <div class="panel__head">
            <h2>Your referral link</h2>
            <span class="chip chip--sm"><?= (int) $pct ?>% for life</span>
          </div>
          <div class="panel__body">
            <div class="ref-link">
              <input class="input mono-sm" type="text" value="<?= e($link) ?>" readonly
                     onfocus="this.select()" aria-label="Your referral link">
              <button class="btn btn--sm" type="button" data-copy="<?= e($link) ?>">
                <?= icon('doc', 15) ?><span data-copy-label>Copy</span>
              </button>
            </div>

            <p class="muted" style="font-size:.88rem;margin:.9rem 0 .3rem">
              Or give them your code to type in when they register:
            </p>
            <div class="ref-code">
              <code><?= e($code) ?></code>
              <button class="copy-btn" type="button" data-copy="<?= e($code) ?>"
                      aria-label="Copy your referral code">
                <?= icon('doc', 14) ?><span data-copy-label>Copy code</span>
              </button>
            </div>
          </div>
        </div>

        <?php /* ============================================ how it works === */ ?>
        <div class="panel lift mb-2">
          <div class="panel__head"><h2>How the bonus works</h2></div>
          <div class="panel__body">
            <ol class="cflow">
              <li class="cflow__step">
                <span class="cflow__num">1</span>
                <span class="cflow__body">
                  <strong>They register using your link</strong>
                  <span class="cflow__note">
                    Nothing is owed yet. You will see them listed below as pending.
                  </span>
                </span>
              </li>
              <li class="cflow__step">
                <span class="cflow__num">2</span>
                <span class="cflow__body">
                  <strong>They complete their application and pay the registration fee</strong>
                  <span class="cflow__note">
                    This is the point the referral becomes active. We email and text you when
                    it happens.
                  </span>
                </span>
              </li>
              <li class="cflow__step">
                <span class="cflow__num">3</span>
                <span class="cflow__body">
                  <strong>You earn <?= (int) $pct ?>% of every payment they receive</strong>
                  <span class="cflow__note">
                    On a <?= e(money($exampleRate)) ?> collection you receive
                    <strong><?= e(money($exampleBonus)) ?></strong>, credited as soon as their
                    sample clears. Every collection, with no cap and no end date.
                  </span>
                </span>
              </li>
            </ol>

            <div class="callout callout--ok" style="font-size:.9rem">
              <strong>They lose nothing.</strong> The bonus is paid by Vexil on top of their
              compensation. Someone you refer is paid exactly what they would have been paid
              had they found us on their own &mdash; please tell them so, because the first
              thing most people assume is that it comes out of their money.
            </div>

            <p class="muted" style="font-size:.84rem;margin-bottom:0">
              Referring yourself with a second account does not work and will close both.
              Bonuses are paid on genuine, completed collections only.
            </p>
          </div>
        </div>

        <?php /* ============================================== the people === */ ?>
        <div class="panel lift mb-2">
          <div class="panel__head">
            <h2>People you have referred</h2>
            <span class="muted" style="font-size:.85rem"><?= (int) $stats['total'] ?> in total</span>
          </div>

          <?php if (!$stats['people']): ?>
            <div class="panel__body">
              <p class="muted" style="margin:0">
                Nobody yet. Share the link above &mdash; it works anywhere you can paste a
                link, and the person who opens it sees your name on the registration page.
              </p>
            </div>
          <?php else: ?>
            <div class="table-wrap">
              <table class="table table--stack">
                <thead>
                  <tr><th>Who</th><th>Joined</th><th>Status</th></tr>
                </thead>
                <tbody>
                  <?php foreach ($stats['people'] as $p): ?>
                    <tr>
                      <td>
                        <span class="table__primary"><?= e(explode(' ', $p['full_name'])[0]) ?></span>
                        <span class="table__sub">
                          <?= e(substr($p['full_name'], strlen(explode(' ', $p['full_name'])[0]) + 1)) !== ''
                              ? e(strtoupper(substr(trim(substr($p['full_name'], strlen(explode(' ', $p['full_name'])[0]))), 0, 1)) . '.')
                              : '' ?>
                        </span>
                      </td>
                      <td><?= e(fmt_date($p['created_at'], 'j M Y')) ?></td>
                      <td>
                        <?php if (!empty($p['referral_qualified_at'])): ?>
                          <?= badge('approved', 'Earning you ' . $pct . '%') ?>
                        <?php else: ?>
                          <?= badge('pending', 'Not yet enrolled') ?>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="panel__foot muted" style="font-size:.84rem">
              Only first names and an initial are shown. Someone you referred is a donor in
              their own right, and their details are theirs.
            </div>
          <?php endif; ?>
        </div>

        <?php /* ============================================== the money === */ ?>
        <?php if ($bonusRows): ?>
          <div class="panel lift">
            <div class="panel__head">
              <h2>Bonuses paid to you</h2>
              <a href="<?= e(url('account/wallet.php')) ?>" style="font-size:.85rem">Full ledger</a>
            </div>
            <div class="table-wrap">
              <table class="table table--stack">
                <tbody>
                  <?php foreach ($bonusRows as $b): ?>
                    <tr>
                      <td>
                        <span class="table__primary"><?= e($b['description']) ?></span>
                        <span class="table__sub"><?= e(fmt_date($b['created_at'], 'j M Y')) ?></span>
                      </td>
                      <td><?= badge($b['status']) ?></td>
                      <td class="num"><strong>+<?= e(money($b['amount_cents'])) ?></strong></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
