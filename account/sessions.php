<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Collection Dates';

$sessions = appointments_for_user($me['id'], 100);
$next     = appointment_next($me['id']);
$cat      = $me['category_id'] ? category_find($me['category_id']) : null;

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => 'Collection dates',
            'sub'   => 'Dates are set by your Vexil coordinator. Every change is emailed and texted to you.',
            'crumb' => 'Collection dates',
            'meta'  => array_filter(array(
                '<span class="chip">' . icon('pin', 14) . ' '
                . e(setting('collection_city', 'Nairobi')) . ', '
                . e(setting('collection_country', 'Kenya')) . '</span>',
                $cat ? '<span class="chip">' . e($cat['name']) . ' &middot; '
                     . e(money($cat['price_cents'])) . ' per collection</span>' : '',
            )),
            'actions' => $next
                ? '<a class="btn btn--sm btn--ghost" href="'
                  . e(url('account/calendar.php?id=' . (int) $next['id'])) . '">'
                  . icon('download', 15) . ' Add to calendar</a>'
                : '',
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <?php if ($next):
          $days = days_until($next['session_date']); ?>
          <div class="session-card">
            <span class="session-card__label">Next session</span>
            <div class="session-card__date"><?= e(fmt_date_long($next['session_date'])) ?></div>
            <div class="session-card__where">
              <?= e(fmt_time($next['session_time'])) ?> East Africa Time<br>
              <?= e($next['facility']) ?><br>
              <?= e($next['city']) ?>, <?= e($next['country']) ?>
            </div>
            <span class="session-card__countdown">
              <?php if ($days > 1): ?>In <?= (int) $days ?> days
              <?php elseif ($days === 1): ?>Tomorrow
              <?php else: ?>Today<?php endif; ?>
            </span>
            <div class="btn-row mt-2">
              <a class="btn btn--sm" href="<?= e(url('account/calendar.php?id=' . (int) $next['id'])) ?>">
                <?= icon('download', 15) ?> Add to my calendar
              </a>
              <a class="btn btn--ghost btn--sm" href="<?= e(url('contact.php')) ?>">Need to reschedule?</a>
            </div>
          </div>

          <div class="callout callout--warn mb-2">
            <strong>How to prepare:</strong> <?= e(setting('session_instructions', '')) ?>
            <?php if (!empty($next['instructions'])): ?>
              <div class="mt-1"><strong>From your coordinator:</strong> <?= e($next['instructions']) ?></div>
            <?php endif; ?>
          </div>
        <?php elseif ($me['donor_status'] !== 'approved'): ?>
          <div class="alert alert--info">
            Collection dates are assigned once your donor application has been approved.
            <?php if (can_apply($me)): ?>
              <a href="<?= e(url('account/apply.php')) ?>">Apply now</a>.
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="panel">
          <div class="panel__head">
            <h2>All sessions</h2>
            <?php if ($cat): ?>
              <span class="muted" style="font-size:.86rem">
                <?= e($cat['name']) ?> &middot; <?= e(money($cat['price_cents'])) ?> per approved collection
              </span>
            <?php endif; ?>
          </div>

          <?php if ($sessions): ?>
            <div class="table-wrap">
              <table class="table table--stack">
                <thead>
                  <tr>
                    <th>Date</th><th>Time</th><th>Location</th>
                    <th>Status</th><th class="num">Compensation</th><th>Funds</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($sessions as $s): ?>
                    <tr>
                      <td>
                        <span class="table__primary"><?= e(fmt_date($s['session_date'], 'j M Y')) ?></span>
                        <span class="table__sub"><?= e(fmt_date($s['session_date'], 'l')) ?></span>
                        <?php if ($s['status'] === 'scheduled'): ?>
                          <a class="table__sub" style="color:var(--primary)"
                             href="<?= e(url('account/calendar.php?id=' . (int) $s['id'])) ?>">Add to calendar</a>
                        <?php endif; ?>
                      </td>
                      <td><?= e(fmt_time($s['session_time'])) ?> EAT</td>
                      <td>
                        <span class="table__primary"><?= e($s['facility']) ?></span>
                        <span class="table__sub"><?= e($s['city']) ?>, <?= e($s['country']) ?></span>
                      </td>
                      <td><?= badge($s['status']) ?></td>
                      <td class="num"><?= $s['amount_cents'] !== null ? e(money($s['amount_cents'])) : '&mdash;' ?></td>
                      <td><?= $s['tx_status'] ? badge($s['tx_status']) : '&mdash;' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="panel__foot muted">
              Need to move a session? Contact your coordinator at least 48 hours beforehand and we
              will reschedule it. <a href="<?= e(url('contact.php')) ?>">Contact donor services</a>.
            </div>
          <?php else: ?>
            <div class="empty">
              <div class="empty__icon"><?= icon('calendar', 24) ?></div>
              <h3>No sessions scheduled yet</h3>
              <p>Once your application is approved, your coordinator assigns your first collection
                 date. You will get an email and an SMS the moment it is set, and it will appear
                 here with an add-to-calendar link.</p>
            </div>
          <?php endif; ?>
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
