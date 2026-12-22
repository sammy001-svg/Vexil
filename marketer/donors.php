<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_marketer();

$me        = current_user();
$pageTitle = 'Registered Donors';

$filter = query('filter', '');
if (!in_array($filter, array('', 'paid', 'unpaid'), true)) {
    $filter = '';
}
$search = query('q', '');
$pct    = marketer_commission_percent();

$allStats = marketer_stats($me['id']);
$rows     = ($filter === '' && $search === '')
          ? $allStats['donors']
          : marketer_donors($me['id'], $filter, $search);

$phead = array(
    'title' => 'Registered donors',
    'sub'   => 'Every donor who registered using your referral link or promo code <code class="mono">'
             . e(referral_code($me)) . '</code>.',
    'crumb' => 'Registered donors',
    'meta'  => array(
        '<span class="chip">' . (int) $allStats['donors_total'] . ' total</span>',
        '<span class="chip">' . (int) $allStats['donors_paid'] . ' paid</span>',
        '<span class="chip">KES ' . number_format($allStats['earned_kes']) . ' earned</span>',
    ),
);

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/_nav.php'; ?>

      <div>
        <?php require __DIR__ . '/../includes/account-head.php'; ?>
        <div class="alert-stack"><?php render_flashes(); ?></div>

        <div class="tabs">
          <a href="<?= e(url('marketer/donors.php' . ($search !== '' ? '?q=' . urlencode($search) : ''))) ?>"<?= $filter === '' ? ' class="is-active"' : '' ?>>
            All (<?= (int) $allStats['donors_total'] ?>)
          </a>
          <a href="<?= e(url('marketer/donors.php?filter=paid' . ($search !== '' ? '&q=' . urlencode($search) : ''))) ?>"<?= $filter === 'paid' ? ' class="is-active"' : '' ?>>
            Paid (<?= (int) $allStats['donors_paid'] ?>)
          </a>
          <a href="<?= e(url('marketer/donors.php?filter=unpaid' . ($search !== '' ? '&q=' . urlencode($search) : ''))) ?>"<?= $filter === 'unpaid' ? ' class="is-active"' : '' ?>>
            Unpaid / pending (<?= (int) $allStats['donors_unpaid'] ?>)
          </a>
        </div>

        <div class="panel">
          <form class="filters" method="get" action="<?= e(url('marketer/donors.php')) ?>"
                style="display:flex;gap:.6rem;flex-wrap:wrap;padding:.9rem 1.2rem;border-bottom:1px solid var(--line);background:var(--bg-tint)">
            <?php if ($filter !== ''): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
            <input class="input" type="search" name="q" value="<?= e($search) ?>"
                   placeholder="Search donor name or username" style="max-width:260px">
            <button class="btn btn--sm" type="submit">Search</button>
            <?php if ($search !== ''): ?>
              <a class="btn btn--sm btn--ghost" href="<?= e(url('marketer/donors.php' . ($filter !== '' ? '?filter=' . urlencode($filter) : ''))) ?>">Clear</a>
            <?php endif; ?>
          </form>

          <?php if ($rows): ?>
            <div class="table-wrap">
              <table class="table table--stack">
                <thead>
                  <tr>
                    <th>Donor</th><th>Joined</th><th>Programme</th>
                    <th>Registration payment</th><th class="num">Your <?= (int) $pct ?>% commission</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($rows as $d): ?>
                    <tr>
                      <td>
                        <span class="table__primary"><?= e($d['full_name']) ?></span>
                        <span class="table__sub">@<?= e($d['username']) ?></span>
                      </td>
                      <td><?= e(fmt_date($d['created_at'], 'j M Y')) ?></td>
                      <td>
                        <?php if ($d['category_name']): ?>
                          <span class="table__primary"><?= e($d['category_name']) ?></span>
                          <?php if ((int) $d['registration_fee_kes'] > 0): ?>
                            <span class="table__sub">Fee KES <?= number_format((int) $d['registration_fee_kes']) ?></span>
                          <?php endif; ?>
                        <?php else: ?>
                          <span class="muted">Not chosen yet</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($d['payment_status'] === 'paid'): ?>
                          <?= badge('paid', 'Paid KES ' . number_format((int) $d['payment_kes'])) ?>
                          <?php if (!empty($d['paid_at'])): ?>
                            <span class="table__sub"><?= e(fmt_date($d['paid_at'], 'j M Y')) ?></span>
                          <?php endif; ?>
                        <?php elseif ($d['payment_id']): ?>
                          <?= badge('awaiting_payment', 'Awaiting KES ' . number_format((int) $d['payment_kes'])) ?>
                        <?php else: ?>
                          <?= badge('pending', 'Registered (not applied)') ?>
                        <?php endif; ?>
                      </td>
                      <td class="num">
                        <?php if ((int) $d['commission_cents'] > 0): ?>
                          <strong style="color:var(--ok)">+KES <?= number_format((float) $d['commission_kes']) ?></strong>
                          <span class="table__sub"><?= e(money($d['commission_cents'])) ?></span>
                        <?php elseif ($d['payment_status'] === 'paid'): ?>
                          <span class="muted">Waived / none</span>
                        <?php else: ?>
                          <span class="muted">Pending payment</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="empty">
              <h3>No registered donors<?= $filter !== '' || $search !== '' ? ' matching this filter' : ' yet' ?></h3>
              <p>Share your promo code <code class="mono"><?= e(referral_code($me)) ?></code> or referral link from your Overview.</p>
            </div>
          <?php endif; ?>
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

