<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'My Account';

$app        = application_latest($me['id']);
$cat        = $me['category_id'] ? category_find($me['category_id']) : null;
$bal        = balances($me['id']);
$next       = appointment_next($me['id']);
$sessions   = appointments_for_user($me['id'], 4);
$notes      = notifications_recent($me['id'], 5);
$isFirst    = !empty($_SESSION['is_first_login']);
$showPrompt = can_apply($me) && (!$app || in_array($app['status'], array('rejected', 'withdrawn'), true));
$categories = categories_active();

$completed = (int) scalar('SELECT COUNT(*) FROM appointments WHERE user_id = ? AND status = "completed"',
    array($me['id']), 0);

// --- Where this donor stands -----------------------------------------------
$appStatus  = $app ? $app['status'] : null;
$feePayment = $app ? payment_for_application($app['id']) : null;
$feeDue     = $appStatus === 'awaiting_payment';
// An application that has moved past awaiting_payment had its fee settled -
// or waived by staff - because it cannot reach review any other way. Reading
// only the payment row left a waived donor looking at "Due" for ever.
$feePaid    = ($feePayment && $feePayment['status'] === 'paid')
           || in_array($appStatus, array('pending', 'under_review', 'approved', 'rejected'), true);
$hasFee     = $feePayment !== null || ($app && (int) $app['fee_kes'] > 0);
$inReview   = in_array($appStatus, array('pending', 'under_review'), true);
$approved   = $appStatus === 'approved';

// The prompt is shown once per sign-in; clear the flag after rendering.
unset($_SESSION['is_first_login']);

// --- Progress stepper -------------------------------------------------------
$steps = array();
$steps[] = array('label' => 'Account created', 'meta' => fmt_date($me['created_at']), 'state' => 'done');

$steps[] = array(
    'label' => 'Application sent',
    'meta'  => $app ? $app['reference'] : 'Not started',
    'state' => $app ? 'done' : ($showPrompt ? 'current' : 'todo'),
);

if ($hasFee) {
    $steps[] = array(
        'label' => 'Registration fee',
        'meta'  => $feePaid ? 'Settled' : ($feePayment ? kes($feePayment['amount_kes']) . ' due' : 'Due'),
        'state' => $feePaid ? 'done' : ($feeDue ? 'current' : 'todo'),
    );
}

$steps[] = array(
    'label' => 'Clinical review',
    'meta'  => $approved ? 'Approved'
             : ($appStatus === 'rejected' ? 'Not approved'
             : ($inReview ? '3-5 business days' : 'Waiting')),
    'state' => ($approved || $appStatus === 'rejected') ? 'done' : ($inReview ? 'current' : 'todo'),
);

$steps[] = array(
    'label' => 'Collection booked',
    'meta'  => $next ? fmt_date($next['session_date']) : ($approved ? 'Being scheduled' : 'Not yet'),
    'state' => $next ? 'done' : ($approved ? 'current' : 'todo'),
);

$steps[] = array(
    'label' => 'Paid',
    'meta'  => $bal['paid'] > 0 ? money($bal['paid']) : ($completed > 0 ? 'Ready to withdraw' : 'Not yet'),
    'state' => $bal['paid'] > 0 ? 'done' : ($completed > 0 ? 'current' : 'todo'),
);

$phead = array(
    'title' => 'Welcome back, ' . explode(' ', $me['full_name'])[0],
    'sub'   => 'Your donor reference is <code class="mono">' . e(donor_ref($me)) . '</code>'
             . ' &middot; member since ' . e(fmt_date($me['created_at'], 'F Y')),
    'meta'  => array_filter(array(
        $cat ? '<span class="chip">' . e($cat['name']) . ' &middot; '
             . e(money($cat['price_cents'])) . ' per collection</span>' : '',
        $me['last_login_at'] ? '<span class="chip">Last signed in '
             . e(fmt_date($me['last_login_at'], 'j M, g:i A')) . '</span>' : '',
    )),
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

        <?php /* ============================================ next action === */ ?>
        <?php $upgradeDue = (!$feeDue && function_exists('upgrade_open_for_user')) ? upgrade_open_for_user($me['id']) : null; ?>
        <?php if ($upgradeDue): ?>
          <div class="next-action next-action--ok">
            <div class="next-action__icon"><?= icon('card', 22) ?></div>
            <div class="next-action__body">
              <div class="next-action__title">
                Congratulations! You are approved to upgrade to <?= e($upgradeDue['to_name']) ?>
              </div>
              <p class="next-action__text">
                You have been approved to move from <strong><?= e($upgradeDue['from_name']) ?></strong>
                to <strong><?= e($upgradeDue['to_name']) ?></strong>
                (<strong><?= e(money($upgradeDue['to_price_cents'])) ?></strong> per approved collection).
                Top up the difference of <strong><?= e(kes($upgradeDue['difference_kes'])) ?></strong>
                by M-Pesa Express or Paybill to unlock the higher tier immediately.
              </p>
            </div>
            <a class="btn" href="<?= e(url('account/payment.php?ref=' . urlencode($upgradeDue['payment_reference']))) ?>">
              Pay <?= e(kes($upgradeDue['difference_kes'])) ?> top-up
            </a>
          </div>
        <?php endif; ?>

        <?php if ($feeDue): ?>
          <div class="next-action next-action--warn">
            <div class="next-action__icon"><?= icon('card', 22) ?></div>
            <div class="next-action__body">
              <div class="next-action__title">Your registration fee is outstanding</div>
              <p class="next-action__text">
                Your <?= e($app['category_name']) ?> application is saved but has not reached our
                clinical team. It is released for review the moment your one-off fee of
                <strong><?= e(kes($feePayment ? $feePayment['amount_kes'] : $app['fee_kes'])) ?></strong>
                is received.
              </p>
            </div>
            <a class="btn" href="<?= e(url('account/payment.php'
                . ($feePayment ? '?ref=' . urlencode($feePayment['reference']) : ''))) ?>">
              Pay by M-Pesa
            </a>
          </div>

        <?php elseif ($showPrompt): ?>
          <div class="next-action">
            <div class="next-action__icon"><?= icon('doc', 22) ?></div>
            <div class="next-action__body">
              <div class="next-action__title">
                <?= $app && $app['status'] === 'rejected'
                      ? 'You can apply again'
                      : ($isFirst ? 'One step to go: apply to become a donor'
                                  : 'Apply to become a Vexil donor') ?>
              </div>
              <p class="next-action__text">
                Your account is active but you are not enrolled in a programme yet. Choose a
                package and complete the health questionnaire &mdash; it takes about five minutes.
              </p>
            </div>
            <a class="btn" href="<?= e(url('account/apply.php')) ?>">Start my application</a>
          </div>

        <?php elseif ($inReview): ?>
          <div class="next-action">
            <div class="next-action__icon"><?= icon('clock', 22) ?></div>
            <div class="next-action__body">
              <div class="next-action__title">Your application is with our clinical team</div>
              <p class="next-action__text">
                Reference <code class="mono"><?= e($app['reference']) ?></code> for the
                <?= e($app['category_name']) ?> programme, submitted
                <?= e(fmt_date($app['created_at'])) ?>. Decisions normally take three to five
                business days and we will email you either way.
              </p>
            </div>
            <a class="btn btn--outline" href="<?= e(url('account/application.php')) ?>">View application</a>
          </div>

        <?php elseif ($next): ?>
          <?php $days = days_until($next['session_date']); ?>
          <div class="next-action next-action--ok">
            <div class="next-action__icon"><?= icon('calendar', 22) ?></div>
            <div class="next-action__body">
              <div class="next-action__title">
                <?php if ($days > 1): ?>Your next collection is in <?= (int) $days ?> days
                <?php elseif ($days === 1): ?>Your next collection is tomorrow
                <?php else: ?>Your collection is today<?php endif; ?>
              </div>
              <p class="next-action__text">
                <?= e(fmt_date_long($next['session_date'])) ?> at
                <?= e(fmt_time($next['session_time'])) ?> EAT &middot;
                <?= e($next['facility']) ?>, <?= e($next['city']) ?>
              </p>
            </div>
            <a class="btn btn--sm btn--ghost" href="<?= e(url('account/calendar.php?id=' . (int) $next['id'])) ?>">
              <?= icon('download', 15) ?> Add to calendar
            </a>
            <a class="btn btn--sm" href="<?= e(url('account/sessions.php')) ?>">Session details</a>
          </div>

        <?php elseif ($approved): ?>
          <div class="next-action">
            <div class="next-action__icon"><?= icon('clock', 22) ?></div>
            <div class="next-action__body">
              <div class="next-action__title">Waiting on your next collection date</div>
              <p class="next-action__text">
                You are enrolled in the <?= e($cat ? $cat['name'] : 'donor') ?> programme. Your
                coordinator assigns dates in advance and you will get an email and an SMS as soon
                as yours is set.
              </p>
            </div>
          </div>

        <?php elseif ($appStatus === 'rejected'): ?>
          <div class="next-action next-action--warn">
            <div class="next-action__icon"><?= icon('alert', 22) ?></div>
            <div class="next-action__body">
              <div class="next-action__title">Your application was not approved</div>
              <p class="next-action__text">
                The reason is on your application page. Many declines are specific to one
                package rather than the whole programme &mdash; you may apply to a different
                one straight away.
              </p>
            </div>
            <a class="btn btn--outline" href="<?= e(url('account/application.php')) ?>">See the reason</a>
          </div>
        <?php endif; ?>

        <?php /* ================================================ stepper === */ ?>
        <div class="panel mb-2">
          <div class="panel__head">
            <h2>Your progress</h2>
            <span class="muted" style="font-size:.85rem">
              <?php
              $doneCount = 0;
              foreach ($steps as $s) { if ($s['state'] === 'done') { $doneCount++; } }
              echo $doneCount . ' of ' . count($steps) . ' complete';
              ?>
            </span>
          </div>
          <div class="panel__body">
            <div class="stepper">
              <?php foreach ($steps as $i => $s): ?>
                <div class="stepper__step<?= $s['state'] === 'done' ? ' is-done' : ($s['state'] === 'current' ? ' is-current' : '') ?>">
                  <div class="stepper__dot">
                    <?= $s['state'] === 'done' ? icon('check', 14) : ($i + 1) ?>
                  </div>
                  <div class="stepper__label"><?= e($s['label']) ?></div>
                  <div class="stepper__meta"><?= e($s['meta']) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
            <?php
            // On a phone six steps do not fit across, and a clipped strip reads
            // as broken. This says the same thing in one line and a bar.
            $stDone = 0; $stNext = null;
            foreach ($steps as $st) {
                if ($st['state'] === 'done') { $stDone++; } elseif ($stNext === null) { $stNext = $st; }
            }
            ?>
            <div class="stepsum">
              <div class="stepsum__bar" role="img"
                   aria-label="<?= (int) $stDone ?> of <?= count($steps) ?> steps complete">
                <?php foreach ($steps as $st): ?><i class="is-<?= e($st['state']) ?>"></i><?php endforeach; ?>
              </div>
              <p class="stepsum__text">
                <?php if ($stNext): ?>
                  <strong>Next: <?= e($stNext['label']) ?></strong>
                  <span><?= e($stNext['meta']) ?></span>
                <?php else: ?>
                  <strong>Every step complete</strong>
                <?php endif; ?>
              </p>
            </div>
          </div>
        </div>

        <?php /* ========================================== wallet brief === */ ?>
        <?php if ($approved || $bal['entries'] > 0):
          $recentTx = transactions_for_user($me['id'], 3); ?>

          <div class="wallet-brief">

            <div class="wallet-brief__card">
            <!-- Card sits in a perspective stage and tilts toward the pointer. -->
            <div class="wcard-stage">
              <div class="wcard" data-tilt="8" role="img"
                   aria-label="Available balance <?= e(money($bal['available'])) ?>, donor reference <?= e(donor_ref($me)) ?>">
                <div class="wcard__face">
                  <div class="wcard__top">
                    <div>
                      <div class="wcard__brand"><?= e(setting('site_name', APP_NAME)) ?> Donor</div>
                      <div class="wcard__flags" style="margin-top:.5rem">
                        <img class="flag" src="<?= e(asset('img/flags/us.svg')) ?>" alt="" width="24" height="16">
                        <img class="flag" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="" width="24" height="16">
                      </div>
                    </div>
                    <div class="wcard__chip" aria-hidden="true"></div>
                  </div>

                  <div class="wcard__label">Available to withdraw</div>
                  <div class="wcard__amount"
                       data-countup="<?= e(number_format($bal['available'] / 100, 2, '.', '')) ?>"
                       data-prefix="<?= e(currency_symbol()) ?>"><?= e(money($bal['available'])) ?></div>

                  <div class="wcard__foot">
                    <div>
                      <div class="wcard__ref"><?= e(donor_ref($me)) ?></div>
                      <div class="wcard__tier"><?= e($cat ? $cat['name'] : 'Donor') ?></div>
                    </div>
                    <button class="copy-btn" type="button" data-copy="<?= e(donor_ref($me)) ?>"
                            aria-label="Copy your donor reference">
                      <?= icon('doc', 14) ?><span data-copy-label>Copy</span>
                    </button>
                  </div>
                </div>
                <div class="wcard__stripe" aria-hidden="true"><i></i><i></i></div>
              </div>
            </div>

              <div class="btn-row wallet-brief__actions">
                <?php if ($bal['available'] > 0): ?>
                  <a class="btn btn--sm" href="<?= e(url('account/wallet.php#withdraw')) ?>" data-withdraw-open>
                    <?= icon('money', 15) ?> Withdraw <?= e(money($bal['available'])) ?>
                  </a>
                <?php else: ?>
                  <a class="btn btn--outline btn--sm" href="<?= e(url('account/wallet.php')) ?>">
                    <?= icon('money', 15) ?> Open wallet
                  </a>
                <?php endif; ?>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('account/statement.php')) ?>">
                  <?= icon('print', 15) ?> Statement
                </a>
              </div>

            </div>

            <!-- Breakdown -->
            <div>
              <?php
              // Four tiles all reading zero tell a new donor nothing, and read
              // as though money is owed that is missing. Until something has
              // actually been earned, explain how it gets earned instead.
              $hasMoney = $bal['lifetime'] > 0 || $bal['pending'] > 0 || $bal['available'] > 0;
              $rate     = $cat ? (int) $cat['price_cents'] : 0;
              ?>

              <?php if (!$hasMoney): ?>
                <div class="panel lift mb-2">
                  <div class="panel__head">
                    <h2>How your compensation works</h2>
                    <?php if ($rate > 0): ?>
                      <span class="chip chip--sm"><?= e(money($rate)) ?> per collection</span>
                    <?php endif; ?>
                  </div>
                  <div class="panel__body">
                    <p class="muted" style="font-size:.9rem;margin-top:0">
                      Your balance is <strong><?= e(money(0)) ?></strong> because no collection has
                      been completed and assessed yet. Nothing is credited in advance. Here is each
                      stage your money passes through.
                    </p>

                    <ol class="cflow">
                      <li class="cflow__step<?= $next ? ' is-current' : '' ?>">
                        <span class="cflow__num">1</span>
                        <span class="cflow__body">
                          <strong>You attend your collection</strong>
                          <span class="cflow__note">
                            <?php if ($next): ?>
                              Booked for <?= e(fmt_date($next['session_date'], 'j M Y')) ?>. On the day,
                              <?= $rate > 0 ? e(money($rate)) : 'your package rate' ?> is reserved and
                              shows as <em>Pending</em>.
                            <?php else: ?>
                              Your coordinator sets the date. Once it is booked,
                              <?= $rate > 0 ? e(money($rate)) : 'your package rate' ?> is reserved
                              against it and shows as <em>Pending</em>.
                            <?php endif; ?>
                          </span>
                        </span>
                      </li>
                      <li class="cflow__step">
                        <span class="cflow__num">2</span>
                        <span class="cflow__body">
                          <strong>The sample passes laboratory assessment</strong>
                          <span class="cflow__note">
                            Usually within five working days. The reserved amount then moves from
                            <em>Pending</em> to <em>Available</em> and is yours. We email and text you
                            when it clears.
                          </span>
                        </span>
                      </li>
                      <li class="cflow__step">
                        <span class="cflow__num">3</span>
                        <span class="cflow__body">
                          <strong>You request a withdrawal</strong>
                          <span class="cflow__note">
                            Any time your available balance reaches
                            <strong><?= e(money((int) setting('min_payout_cents', 5000))) ?></strong>.
                            Choose M-Pesa or bank transfer; we send it within three business days and
                            email you a receipt.
                          </span>
                        </span>
                      </li>
                    </ol>

                    <p class="muted" style="font-size:.84rem;margin-bottom:0">
                      A session that is missed or cancelled releases its reserved amount again,
                      because compensation is only payable for a collection that took place. Money
                      already earned is never affected.
                    </p>
                  </div>
                </div>
              <?php else: ?>
              <div class="wbits mb-2">
                <div class="wbit wbit--pending">
                  <span class="wbit__label">Pending</span>
                  <span class="wbit__value"
                        data-countup="<?= e(number_format($bal['pending'] / 100, 2, '.', '')) ?>"
                        data-prefix="<?= e(currency_symbol()) ?>"><?= e(money($bal['pending'])) ?></span>
                  <span class="wbit__note">Booked, not collected</span>
                </div>
                <?php
                // The card beside this already shows what is available, and so
                // does the sidebar, so a third "Available" tile said nothing new.
                // Referral earnings are the figure that appears nowhere else here.
                $refEarned = referrals_open() ? (int) scalar(
                    'SELECT COALESCE(SUM(amount_cents),0) FROM transactions
                      WHERE user_id = ? AND kind = "referral" AND direction = "credit"',
                    array($me['id']), 0) : 0;
                ?>
                <?php if (referrals_open()): ?>
                  <a class="wbit wbit--referral" href="<?= e(url('account/referrals.php')) ?>">
                    <span class="wbit__label">Referral bonuses</span>
                    <span class="wbit__value"
                          data-countup="<?= e(number_format($refEarned / 100, 2, '.', '')) ?>"
                          data-prefix="<?= e(currency_symbol()) ?>"><?= e(money($refEarned)) ?></span>
                    <span class="wbit__note"><?= $refEarned > 0 ? 'Earned from friends' : 'Refer a friend &rarr;' ?></span>
                  </a>
                <?php else: ?>
                  <div class="wbit wbit--available">
                    <span class="wbit__label">Available</span>
                    <span class="wbit__value"
                          data-countup="<?= e(number_format($bal['available'] / 100, 2, '.', '')) ?>"
                          data-prefix="<?= e(currency_symbol()) ?>"><?= e(money($bal['available'])) ?></span>
                    <span class="wbit__note">Ready to withdraw</span>
                  </div>
                <?php endif; ?>
                <div class="wbit wbit--paid">
                  <span class="wbit__label">Paid out</span>
                  <span class="wbit__value"
                        data-countup="<?= e(number_format($bal['paid'] / 100, 2, '.', '')) ?>"
                        data-prefix="<?= e(currency_symbol()) ?>"><?= e(money($bal['paid'])) ?></span>
                  <span class="wbit__note"><?= $completed ?> session<?= $completed === 1 ? '' : 's' ?> done</span>
                </div>
                <div class="wbit wbit--lifetime">
                  <span class="wbit__label">Lifetime</span>
                  <span class="wbit__value"
                        data-countup="<?= e(number_format($bal['lifetime'] / 100, 2, '.', '')) ?>"
                        data-prefix="<?= e(currency_symbol()) ?>"><?= e(money($bal['lifetime'])) ?></span>
                  <span class="wbit__note">Earned to date</span>
                </div>
              </div>
              <?php endif; ?>

            </div>
          </div>

          <?php if ($recentTx): ?>
            <div class="panel lift mb-2">
              <div class="panel__head">
                <h2>Latest entries</h2>
                <a href="<?= e(url('account/wallet.php')) ?>" style="font-size:.85rem">Full ledger</a>
              </div>
              <div class="table-wrap">
                <table class="table table--stack">
                  <tbody>
                    <?php foreach ($recentTx as $t): ?>
                      <tr>
                        <td>
                          <span class="table__primary"><?= e(excerpt($t['description'], 42)) ?></span>
                          <span class="table__sub"><?= e(fmt_date($t['created_at'], 'j M Y')) ?></span>
                        </td>
                        <td><?= badge($t['status']) ?></td>
                        <td class="num" style="font-weight:650;color:<?= $t['direction'] === 'credit' ? 'var(--ok)' : 'var(--bad)' ?>">
                          <?= $t['direction'] === 'credit' ? '+' : '&minus;' ?><?= e(money($t['amount_cents'])) ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          <?php endif; ?>
        <?php endif; ?>

        <?php /* ========================================== apply options === */ ?>
        <?php if ($showPrompt): ?>
          <div class="panel mb-2">
            <div class="panel__head">
              <h2>Choose a package</h2>
              <a href="<?= e(url('categories.php')) ?>" style="font-size:.85rem">Compare all <?= count($categories) ?></a>
            </div>
            <div class="panel__body">
              <div class="grid grid--3">
                <?php foreach (array_slice($categories, 0, 3) as $c): ?>
                  <div class="card card--alt" style="padding:1.1rem">
                    <div style="font-weight:650;color:var(--ink);font-size:.95rem"><?= e($c['name']) ?></div>
                    <div style="font-size:1.5rem;font-weight:750;color:var(--navy);line-height:1.3">
                      <?= e(money_short($c['price_cents'])) ?>
                    </div>
                    <div class="muted" style="font-size:.78rem">per approved collection</div>
                    <?php $cFee = category_fee_kes($c); ?>
                    <?php if (setting('fee_required', '1') === '1' && $cFee > 0): ?>
                      <div class="muted" style="font-size:.78rem;margin-top:.4rem">
                        <?= e(kes($cFee)) ?> one-off registration fee
                      </div>
                    <?php endif; ?>
                    <a class="btn btn--outline btn--sm btn--block mt-1"
                       href="<?= e(url('account/apply.php')) ?>">Apply</a>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <?php /* ================================== activity and sessions === */ ?>
        <div class="grid grid--split" style="--split:1fr 1fr;gap:1.4rem;align-items:start;">

          <div class="panel">
            <div class="panel__head">
              <h2>Recent activity</h2>
              <a href="<?= e(url('account/notifications.php')) ?>" style="font-size:.85rem">See all</a>
            </div>
            <?php if ($notes): ?>
              <ul class="notes">
                <?php foreach ($notes as $n): ?>
                  <li class="<?= (int) $n['is_read'] ? '' : 'is-unread' ?>">
                    <span class="notes__dot" aria-hidden="true"></span>
                    <div>
                      <div class="notes__title"><?= e($n['title']) ?></div>
                      <?php if ($n['body']): ?><div class="notes__body"><?= e($n['body']) ?></div><?php endif; ?>
                      <div class="notes__time"><?= e(fmt_date($n['created_at'], 'j M Y, g:i A')) ?></div>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php else: ?>
              <div class="empty">
                <div class="empty__icon"><?= icon('bell', 22) ?></div>
                <h3>Nothing yet</h3>
                <p>Updates about your application, dates and payments appear here.</p>
              </div>
            <?php endif; ?>
          </div>

          <div class="panel">
            <div class="panel__head">
              <h2>Collection sessions</h2>
              <a href="<?= e(url('account/sessions.php')) ?>" style="font-size:.85rem">See all</a>
            </div>
            <?php if ($sessions): ?>
              <div class="table-wrap">
                <table class="table table--stack">
                  <thead><tr><th>Date</th><th>Status</th><th class="num">Amount</th></tr></thead>
                  <tbody>
                    <?php foreach ($sessions as $s): ?>
                      <tr>
                        <td><span class="table__primary"><?= e(fmt_date($s['session_date'])) ?></span>
                            <span class="table__sub"><?= e($s['city']) ?></span></td>
                        <td><?= badge($s['status']) ?></td>
                        <td class="num"><?= $s['amount_cents'] !== null ? e(money($s['amount_cents'])) : '&mdash;' ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php else: ?>
              <div class="empty">
                <div class="empty__icon"><?= icon('calendar', 22) ?></div>
                <h3>No sessions yet</h3>
                <p>Your coordinator books your first collection once your application is approved.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
