<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Unpaid Registrations';
$pageSubtitle = 'Remind donors to pay their registration fee and unlock their benefit';

if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');

    try {
        if ($action === 'fx_refresh') {
            $fx = fx_rate_info('KES', true);
            if ($fx['mode'] === 'manual') {
                flash('info', 'A manual rate is pinned, so it is still the one in use. Clear it to use the live rate.');
            } elseif ($fx['mode'] === 'live') {
                flash('success', 'Live rate refreshed: 1 ' . e($fx['from']) . ' = KES '
                    . number_format($fx['rate'], 2) . ' (' . e($fx['source']) . ').');
            } else {
                flash('error', 'Could not refresh the live rate. ' . e($fx['error']));
            }

        } elseif ($action === 'fx_manual') {
            require_super_admin();
            $rate = (float) str_replace(',', '', input('manual_rate'));
            if (!fx_rate_plausible(fx_base(), 'KES', $rate)) {
                throw new RuntimeException('That rate does not look right for ' . fx_base()
                    . ' to KES. Enter the number of shillings in one ' . fx_base() . ', e.g. 129.25.');
            }
            setting_set('fx_manual_rate', sprintf('%.4F', $rate));
            setting_set('fx_manual_rate_at', gmdate('Y-m-d H:i:s'));
            audit('fx.manual_set', null, null, array('rate' => $rate));
            flash('success', 'Manual rate pinned at 1 ' . e(fx_base()) . ' = KES ' . number_format($rate, 2) . '.');

        } elseif ($action === 'fx_clear') {
            require_super_admin();
            setting_set('fx_manual_rate', '0');
            audit('fx.manual_cleared');
            flash('success', 'Manual rate cleared. The live market rate is used again.');

        } elseif ($action === 'send') {
            $bySms   = input('by_sms') !== '';
            $byEmail = input('by_email') !== '';
            $skip    = input('skip_recent') !== '' ? 24 : 0;

            if (input('scope') === 'all') {
                $ids = null;
            } else {
                $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : array();
                if (!$ids) {
                    throw new RuntimeException('Tick at least one donor, or use "Notify everyone".');
                }
            }

            $s = fee_reminders_send($ids, $bySms, $byEmail, $skip);

            $parts = array();
            if ($bySms) {
                $parts[] = $s['sms_sent'] . ' SMS sent'
                    . ($s['sms_failed'] ? ', ' . $s['sms_failed'] . ' failed' : '')
                    . ($s['sms_skipped'] ? ', ' . $s['sms_skipped'] . ' without a valid phone' : '');
            }
            if ($byEmail) {
                $parts[] = $s['mail_sent'] . ' emails sent' . ($s['mail_failed'] ? ', ' . $s['mail_failed'] . ' failed' : '');
            }
            if ($s['skipped_recent']) {
                $parts[] = $s['skipped_recent'] . ' skipped (reminded in the last 24 hours)';
            }
            $failed = $s['sms_failed'] + $s['mail_failed'];
            flash($failed ? 'warning' : 'success', '<strong>Reminders processed for ' . (int) $s['targets']
                . ' donor(s)</strong> at 1 ' . e(fx_base()) . ' = KES ' . number_format($s['rate'], 2) . '. '
                . e(implode('; ', $parts)) . '.'
                . ($failed ? ' See the SMS and Email logs for the reasons.' : ''));
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/fee-reminders.php' . (query('q', '') !== '' ? '?q=' . urlencode(query('q', '')) : ''));
}

require_once __DIR__ . '/_header.php';

$search  = query('q', '');
$fx      = fx_rate_info('KES');
$rows    = fee_reminder_targets(null, $search);
$allRows = $search === '' ? $rows : fee_reminder_targets();
$tracked = fee_reminders_tracked();
$rate    = $fx['rate'];

$withPhone = 0;
foreach ($allRows as $r) {
    if (msisdn((string) $r['phone']) !== null) { $withPhone++; }
}
$preview = ($rate !== null && $rows) ? sms_text_registration_incomplete($rows[0], fee_reminder_context($rows[0], $rate)) : '';
?>

<?php if (!$tracked): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    <strong>Database update needed.</strong> Import <code>sql/migrations/006_fee_reminders.sql</code>
    (or re-open <code>install.php</code>) so the date of each donor's last reminder can be recorded.
    Reminders still send without it.
  </div>
<?php endif; ?>

<div class="kpis">
  <div class="kpi kpi--warn">
    <span class="kpi__label">Unpaid registrations</span>
    <span class="kpi__value"><?= count($allRows) ?></span>
    <span class="kpi__note">Active donors with no registration fee paid</span>
  </div>
  <div class="kpi kpi--navy">
    <span class="kpi__label">Reachable by SMS</span>
    <span class="kpi__value"><?= (int) $withPhone ?></span>
    <span class="kpi__note">Valid phone number on file</span>
  </div>
  <div class="kpi <?= $rate === null ? 'kpi--bad' : ($fx['mode'] === 'stale' ? 'kpi--warn' : 'kpi--ok') ?>">
    <span class="kpi__label">Exchange rate</span>
    <span class="kpi__value"><?= $rate === null ? 'Unavailable' : 'KES ' . number_format($rate, 2) ?></span>
    <span class="kpi__note">
      <?php if ($rate === null): ?>
        Sending is blocked until a rate is available
      <?php else: ?>
        per 1 <?= e($fx['from']) ?> &middot; <?= e($fx['mode'] === 'manual' ? 'manual' : ($fx['mode'] === 'stale' ? 'stale' : 'live')) ?>
      <?php endif; ?>
    </span>
  </div>
</div>

<div class="panel" style="margin-bottom:1.4rem">
  <div style="padding:1.1rem 1.3rem">
    <h2 style="margin:0 0 .4rem;font-size:1.05rem">Exchange rate used in the messages</h2>
    <?php if ($rate !== null): ?>
      <p style="margin:0 0 .6rem">
        <strong>1 <?= e($fx['from']) ?> = KES <?= number_format($rate, 4) ?></strong>
        &middot; source: <?= e($fx['source']) ?>
        <?php if ($fx['fetched_at']): ?>
          &middot; <?= $fx['mode'] === 'manual' ? 'set' : 'fetched' ?> <?= e(fmt_date($fx['fetched_at'], 'j M Y, g:i A')) ?> UTC
        <?php endif; ?>
      </p>
      <?php if ($fx['mode'] === 'stale'): ?>
        <p class="hint" style="color:#7A5200">The live feed could not be reached just now, so the last good rate
          (<?= number_format((float) $fx['age_hours'], 1) ?> hours old) is used. Refresh before a large send.</p>
      <?php endif; ?>
    <?php else: ?>
      <div class="callout callout--warn" style="margin-bottom:.8rem">
        No trustworthy exchange rate is available, so no reminder can be sent.
        <?= $fx['error'] !== '' ? '<br><span style="font-size:.85rem">' . e($fx['error']) . '</span>' : '' ?>
      </div>
    <?php endif; ?>

    <div style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-end">
      <form method="post" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="fx_refresh">
        <button class="btn btn--sm btn--outline" type="submit">Refresh live rate</button>
      </form>
      <?php if (is_super_admin()): ?>
        <form method="post" style="display:flex;gap:.5rem;align-items:flex-end">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="fx_manual">
          <div class="field" style="margin:0">
            <label class="label" for="manual_rate" style="font-size:.72rem">Pin a manual rate (KES per 1 <?= e(fx_base()) ?>)</label>
            <input class="input" type="number" step="0.0001" min="1" id="manual_rate" name="manual_rate"
                   value="<?= $fx['mode'] === 'manual' ? e(number_format($rate, 4, '.', '')) : '' ?>"
                   placeholder="e.g. 129.25" style="padding-block:.4rem;font-size:.85rem;max-width:11rem">
          </div>
          <button class="btn btn--sm btn--ghost" type="submit">Pin rate</button>
        </form>
        <?php if ($fx['mode'] === 'manual'): ?>
          <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="fx_clear">
            <button class="btn btn--sm btn--ghost" type="submit">Use live rate again</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="panel">
  <form class="filters" method="get" action="<?= e(url('admin/fee-reminders.php')) ?>">
    <div class="field">
      <label class="label" for="q">Search</label>
      <input class="input" type="search" id="q" name="q" value="<?= e($search) ?>"
             placeholder="Name, email, phone or username">
    </div>
    <button class="btn btn--sm" type="submit">Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/fee-reminders.php')) ?>">Clear</a>
    <?php endif; ?>
  </form>

  <?php if ($rows): ?>
    <form method="post" id="reminder-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="send">

      <div style="padding:1rem 1.3rem;border-bottom:1px solid var(--line, #EDF1F4);display:flex;gap:1.4rem;flex-wrap:wrap;align-items:center">
        <strong>Send by:</strong>
        <label style="display:flex;gap:.4rem;align-items:center;margin:0">
          <input type="checkbox" name="by_sms" value="1" checked> SMS
        </label>
        <label style="display:flex;gap:.4rem;align-items:center;margin:0">
          <input type="checkbox" name="by_email" value="1" checked> Email
        </label>
        <label style="display:flex;gap:.4rem;align-items:center;margin:0">
          <input type="checkbox" name="skip_recent" value="1" checked> Skip anyone reminded in the last 24 hours
        </label>
        <span style="flex:1"></span>
        <button class="btn btn--sm btn--outline" type="submit" name="scope" value="selected"
                <?= $rate === null ? 'disabled' : '' ?>
                data-confirm="Send the reminder to the ticked donors?">Notify selected</button>
        <button class="btn btn--sm" type="submit" name="scope" value="all"
                <?= $rate === null ? 'disabled' : '' ?>
                data-confirm="Send the reminder to all <?= count($allRows) ?> donors with an unpaid registration now?">
          Notify everyone (<?= count($allRows) ?>)
        </button>
      </div>

      <?php if ($preview !== ''): ?>
        <div style="padding:.8rem 1.3rem;background-color:var(--bg-tint, #F4F7F9);font-size:.85rem">
          <strong>SMS preview</strong> (<?= sms_parts($preview) ?> part<?= sms_parts($preview) > 1 ? 's' : '' ?>):
          <span class="mono-sm"><?= e($preview) ?></span>
          <div class="hint" style="margin-top:.3rem">Each donor gets their own name, programme, fee, benefit and
            sign-in link. The email carries the same figures plus the exchange rate used.</div>
        </div>
      <?php endif; ?>

      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th style="width:2rem"><input type="checkbox" aria-label="Select all"
                  onclick="document.querySelectorAll('#reminder-form input[name=&quot;ids[]&quot;]').forEach(function(c){c.checked=this.checked}.bind(this))"></th>
              <th>Donor</th><th>Contact</th><th>Stage</th><th>Programme</th>
              <th class="num">Fee</th><th class="num">Benefit (KES)</th><th>Last reminded</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r):
              $ctx = $rate !== null ? fee_reminder_context($r, $rate) : null; ?>
              <tr>
                <td><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>"></td>
                <td>
                  <div class="person__name">
                    <a href="<?= e(url('admin/donor.php?id=' . (int) $r['id'])) ?>"><?= e($r['full_name']) ?></a>
                  </div>
                  <div class="person__meta"><code><?= e($r['username']) ?></code> &middot; joined <?= e(fmt_date($r['created_at'], 'j M Y')) ?></div>
                </td>
                <td class="mono-sm">
                  <?= msisdn((string) $r['phone']) !== null ? e(msisdn_display(msisdn($r['phone']))) : '<span class="muted">no phone</span>' ?>
                  <span class="table__sub"><?= e($r['email']) ?></span>
                </td>
                <td>
                  <?= $r['app_id'] ? badge('awaiting_payment', 'Awaiting payment') : badge('pending', 'Not applied') ?>
                </td>
                <td><?= $ctx && $ctx['category'] ? e($ctx['category']['name']) : '<span class="muted">Not chosen</span>' ?></td>
                <td class="num"><?= $ctx ? ($ctx['approx'] ? 'from ' : '') . 'KES ' . number_format($ctx['fee_kes']) : '--' ?></td>
                <td class="num"><strong><?= $ctx ? ($ctx['approx'] ? 'up to ' : '') . number_format($ctx['benefit_kes']) : '--' ?></strong></td>
                <td>
                  <?php if (!empty($r['fee_reminder_at'])): ?>
                    <?= e(fmt_date($r['fee_reminder_at'], 'j M, g:i A')) ?>
                    <span class="table__sub"><?= (int) $r['fee_reminder_count'] ?> time<?= (int) $r['fee_reminder_count'] === 1 ? '' : 's' ?></span>
                  <?php else: ?>
                    <span class="muted">Never</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </form>
    <div class="panel__foot muted">
      Benefit is the programme's compensation per approved collection, converted at the rate above.
      Donors with no programme chosen are quoted the lowest fee and the highest compensation on offer.
    </div>
  <?php else: ?>
    <div class="empty">
      <h3>Everyone has paid</h3>
      <p>No active donor is waiting on their registration fee<?= $search !== '' ? ' matching that search' : '' ?>.</p>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>

