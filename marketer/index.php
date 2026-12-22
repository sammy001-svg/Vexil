<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_marketer();

$me        = current_user();
$pageTitle = 'Marketer Dashboard';

$code   = referral_code($me);
$link   = referral_link($me);
$pct    = marketer_commission_percent();
$stats  = marketer_stats($me['id']);
$notes  = notifications_recent($me['id'], 5);
$cats   = categories_active();
$recent = array_slice($stats['donors'], 0, 6);

$phead = array(
    'title' => 'Welcome, ' . explode(' ', trim($me['full_name']))[0],
    'sub'   => 'Promo code <code class="mono">' . e($code) . '</code> &middot; earning <strong>'
             . (int) $pct . '%</strong> on every donor registration fee paid.',
    'meta'  => array(
        '<span class="chip">' . icon('users', 14) . ' ' . (int) $stats['donors_total'] . ' donors registered</span>',
        '<span class="chip">' . icon('money', 14) . ' KES ' . number_format($stats['earned_kes']) . ' total earned</span>',
    ),
    'actions' => '<a class="btn btn--sm" href="' . e(url('marketer/wallet.php#withdraw-panel')) . '">Request withdrawal</a>',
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

        <div class="balances">
          <div class="balance balance--available">
            <span class="balance__label">Available to withdraw</span>
            <span class="balance__value">KES <?= number_format($stats['available_kes']) ?></span>
            <span class="balance__note"><?= e(money($stats['available_cents'])) ?> in ledger</span>
          </div>
          <div class="balance balance--lifetime">
            <span class="balance__label">Total earned</span>
            <span class="balance__value">KES <?= number_format($stats['earned_kes']) ?></span>
            <span class="balance__note"><?= e(money($stats['earned_cents'])) ?> lifetime</span>
          </div>
          <div class="balance balance--paid">
            <span class="balance__label">Paid out</span>
            <span class="balance__value"><?= e(money($stats['paid_out_cents'])) ?></span>
            <span class="balance__note">Completed withdrawals</span>
          </div>
          <div class="balance balance--pending">
            <span class="balance__label">Registered donors</span>
            <span class="balance__value"><?= (int) $stats['donors_total'] ?></span>
            <span class="balance__note"><?= (int) $stats['donors_paid'] ?> paid &middot; <?= (int) $stats['donors_unpaid'] ?> pending</span>
          </div>
        </div>

        <div class="panel lift mb-2">
          <div class="panel__head">
            <h2>Your referral link &amp; promo code</h2>
            <span class="chip chip--sm"><?= (int) $pct ?>% per registration</span>
          </div>
          <div class="panel__body">
            <div class="ref-link">
              <input class="input mono-sm" type="text" value="<?= e($link) ?>" readonly
                     onfocus="this.select()" aria-label="Your referral link">
              <button class="btn btn--sm" type="button" data-copy="<?= e($link) ?>">
                <?= icon('doc', 15) ?><span data-copy-label>Copy link</span>
              </button>
            </div>

            <p class="muted" style="font-size:.88rem;margin:.9rem 0 .3rem">
              Or give prospects this promo code to type in when registering:
            </p>
            <div class="ref-code">
              <code><?= e($code) ?></code>
              <button class="copy-btn" type="button" data-copy="<?= e($code) ?>"
                      aria-label="Copy your promo code">
                <?= icon('doc', 14) ?><span data-copy-label>Copy code</span>
              </button>
            </div>

            <?php if ($cats): ?>
              <div style="margin-top:1rem;padding-top:.9rem;border-top:1px solid var(--line-soft)">
                <div style="font-size:.82rem;font-weight:650;color:var(--navy);margin-bottom:.45rem">
                  Your <?= (int) $pct ?>% commission per donor package:
                </div>
                <div style="display:flex;gap:.45rem;flex-wrap:wrap">
                  <?php foreach ($cats as $c):
                    $feeKes = (int) $c['registration_fee_kes'];
                    if ($feeKes <= 0) { continue; }
                    $earnKes = round(($feeKes * $pct) / 100, 2);
                  ?>
                    <span class="chip">
                      <?= e($c['name']) ?> (fee KES <?= number_format($feeKes) ?>):
                      <strong>earn KES <?= number_format($earnKes, $earnKes == floor($earnKes) ? 0 : 2) ?></strong>
                    </span>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="grid grid--split" style="--split:1.45fr 1fr;gap:1.4rem;align-items:start;">

          <div class="panel lift">
            <div class="panel__head">
              <h2>Recent registered donors</h2>
              <a href="<?= e(url('marketer/donors.php')) ?>" style="font-size:.85rem">See all (<?= (int) $stats['donors_total'] ?>)</a>
            </div>
            <?php if ($recent): ?>
              <div class="table-wrap">
                <table class="table table--stack">
                  <thead>
                    <tr><th>Donor</th><th>Joined</th><th>Fee status</th><th class="num">Earned</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($recent as $d): ?>
                      <tr>
                        <td>
                          <span class="table__primary"><?= e($d['full_name']) ?></span>
                          <span class="table__sub"><?= e($d['category_name'] ? $d['category_name'] : 'Programme not chosen yet') ?></span>
                        </td>
                        <td><?= e(fmt_date($d['created_at'], 'j M Y')) ?></td>
                        <td>
                          <?php if ($d['payment_status'] === 'paid'): ?>
                            <?= badge('paid', 'Paid') ?>
                          <?php elseif ($d['payment_id']): ?>
                            <?= badge('awaiting_payment', 'Awaiting fee') ?>
                          <?php else: ?>
                            <?= badge('pending', 'Registered') ?>
                          <?php endif; ?>
                        </td>
                        <td class="num">
                          <?php if ((int) $d['commission_cents'] > 0): ?>
                            <strong>+KES <?= number_format((float) $d['commission_kes']) ?></strong>
                          <?php else: ?>
                            <span class="muted">&mdash;</span>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php else: ?>
              <div class="empty">
                <h3>No donors yet</h3>
                <p>Share your referral link or promo code above to register your first donor.</p>
              </div>
            <?php endif; ?>
          </div>

          <div class="panel lift">
            <div class="panel__head">
              <h2>Notifications</h2>
              <a href="<?= e(url('marketer/notifications.php')) ?>" style="font-size:.85rem">All</a>
            </div>
            <?php if ($notes): ?>
              <ul class="notes">
                <?php foreach ($notes as $n): ?>
                  <li class="<?= (int) $n['is_read'] ? '' : 'is-unread' ?>">
                    <span class="notes__dot" aria-hidden="true"></span>
                    <div>
                      <div class="notes__title"><?= e($n['title']) ?></div>
                      <?php if ($n['body']): ?><div class="notes__body"><?= e($n['body']) ?></div><?php endif; ?>
                      <div class="notes__time"><?= e(fmt_date($n['created_at'], 'j M, g:i A')) ?></div>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php else: ?>
              <div class="empty"><p>Signups and income alerts appear here.</p></div>
            <?php endif; ?>
          </div>

        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

