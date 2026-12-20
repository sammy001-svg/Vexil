<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Unpaid Registrations';
$pageSubtitle = 'Remind registered donors to complete payment and unlock their KES benefit';

if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');

    try {
        if ($action === 'fx_refresh') {
            $fx = fx_rate_info('KES', true);
            if ($fx['mode'] === 'manual') {
                flash('info', 'A manual rate is pinned, so it is still in use. Clear it to use the live rate.');
            } elseif ($fx['mode'] === 'live') {
                $note = 'Live rate refreshed: 1 ' . e($fx['from']) . ' = KES '
                    . number_format($fx['rate'], 2) . ' (' . e($fx['source']) . ').';
                if ($fx['verified'] && $fx['cross_rate'] !== null) {
                    $note .= ' Cross-checked against ' . e($fx['cross_source'])
                        . ' (KES ' . number_format($fx['cross_rate'], 2) . ').';
                }
                flash('success', $note);
            } else {
                flash('error', 'Could not refresh the live rate. ' . e($fx['error']));
            }

        } elseif ($action === 'fx_manual') {
            require_super_admin();
            $rate = (float) str_replace(',', '', input('manual_rate'));
            if (!fx_rate_plausible(fx_base(), 'KES', $rate)) {
                throw new RuntimeException('That rate does not look right for ' . fx_base()
                    . ' to KES. Enter the number of shillings per 1 ' . fx_base() . ', e.g. 129.25.');
            }
            setting_set('fx_manual_rate', sprintf('%.4F', $rate));
            setting_set('fx_manual_pair', fx_base() . '_KES');
            setting_set('fx_manual_rate_at', gmdate('Y-m-d H:i:s'));
            audit('fx.manual_set', null, null, array('pair' => fx_base() . '_KES', 'rate' => $rate));
            flash('success', 'Manual rate pinned at 1 ' . e(fx_base()) . ' = KES ' . number_format($rate, 2) . '.');

        } elseif ($action === 'fx_clear') {
            require_super_admin();
            setting_set('fx_manual_rate', '0');
            setting_set('fx_manual_pair', '');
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
                    throw new RuntimeException('Tick at least one donor, or click "Notify everyone".');
                }
            }

            $s = fee_reminders_send($ids, $bySms, $byEmail, $skip);

            $parts = array();
            if ($bySms) {
                $parts[] = $s['sms_sent'] . ' SMS sent'
                    . ($s['sms_failed'] ? ', ' . $s['sms_failed'] . ' failed' : '')
                    . ($s['sms_skipped'] ? ', ' . $s['sms_skipped'] . ' skipped (no valid phone)' : '');
            }
            if ($byEmail) {
                $parts[] = $s['mail_sent'] . ' email(s) sent'
                    . ($s['mail_failed'] ? ', ' . $s['mail_failed'] . ' failed' : '');
            }
            if ($s['skipped_recent']) {
                $parts[] = $s['skipped_recent'] . ' skipped (reminded within 24h)';
            }
            $failed = $s['sms_failed'] + $s['mail_failed'];
            flash($failed ? 'warning' : 'success', '<strong>Notifications processed for ' . (int) $s['targets']
                . ' donor(s)</strong> at 1 ' . e(fx_base()) . ' = KES ' . number_format($s['rate'], 2) . '. '
                . e(implode('; ', $parts)) . '.'
                . ($failed ? ' See the SMS and Email logs for details.' : ''));
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }

    $qs = array();
    if (query('stage', '') !== '') { $qs[] = 'stage=' . urlencode(query('stage', '')); }
    if (query('q', '') !== '')     { $qs[] = 'q=' . urlencode(query('q', '')); }
    redirect('admin/fee-reminders.php' . ($qs ? '?' . implode('&', $qs) : ''));
}

require_once __DIR__ . '/_header.php';

$stage   = query('stage', '');
if (!in_array($stage, array('', 'awaiting_payment', 'not_applied', 'never_reminded'), true)) {
    $stage = '';
}
$search  = query('q', '');
$fx      = fx_rate_info('KES');
$allRows = fee_reminder_targets();
$rows    = ($search === '' && $stage === '') ? $allRows : fee_reminder_targets(null, $search, $stage);
$tracked = fee_reminders_tracked();
$rate    = $fx['rate'];

$withPhone     = 0;
$cntAppWait    = 0;
$cntNotApplied = 0;
$cntNever      = 0;
foreach ($allRows as $r) {
    if (msisdn((string) $r['phone']) !== null) { $withPhone++; }
    if ($r['app_id']) { $cntAppWait++; } else { $cntNotApplied++; }
    if (empty($r['fee_reminder_at'])) { $cntNever++; }
}

$smsR    = sms_readiness();
$mailR   = mail_readiness();
$cats    = categories_active();
$preview = ($rate !== null && $rows) ? sms_text_registration_incomplete($rows[0], fee_reminder_context($rows[0], $rate)) : '';
?>

<?php if (!$tracked): ?>
  <div class="callout callout--warn" style="margin-bottom:1.1rem">
    <strong>Database update needed.</strong> Import <code>sql/migrations/006_fee_reminders.sql</code>
    (or re-open <code>install.php</code>) so the date of each donor's last reminder is saved.
    Reminders still send without it.
  </div>
<?php endif; ?>

<?php if ($smsR['driver'] === 'log' || $mailR['logging'] || !empty($smsR['missing']) || !empty($mailR['missing'])): ?>
  <div class="callout callout--warn" style="margin-bottom:1.1rem">
    <strong>Delivery transport notice:</strong>
    <?php
      $notices = array();
      if ($smsR['driver'] === 'log') {
          $notices[] = 'SMS is in <code>log</code> mode (messages saved to SMS Log only)';
      } elseif (!empty($smsR['missing'])) {
          $notices[] = 'SMS setup incomplete (' . e(implode(', ', $smsR['missing'])) . ')';
      }
      if ($mailR['logging']) {
          $notices[] = 'Email is in <code>log</code> mode (messages saved to Email Log only)';
      } elseif (!empty($mailR['missing'])) {
          $notices[] = 'Email setup incomplete (' . e(implode(', ', $mailR['missing'])) . ')';
      }
      echo implode(' &middot; ', $notices);
    ?>.
    Configure live delivery under <a href="<?= e(url('admin/integrations.php')) ?>">Integrations</a>.
  </div>
<?php endif; ?>

<div class="kpis">
  <div class="kpi kpi--warn">
    <span class="kpi__label">Unpaid registrations</span>
    <span class="kpi__value"><?= count($allRows) ?></span>
    <span class="kpi__note"><?= $cntAppWait ?> awaiting M-Pesa &middot; <?= $cntNotApplied ?> never applied</span>
  </div>
  <div class="kpi kpi--navy">
    <span class="kpi__label">Reachable by SMS</span>
    <span class="kpi__value"><?= (int) $withPhone ?></span>
    <span class="kpi__note">of <?= count($allRows) ?> with a valid phone number</span>
  </div>
  <div class="kpi <?= $rate === null ? 'kpi--bad' : ($fx['mode'] === 'stale' ? 'kpi--warn' : 'kpi--ok') ?>">
    <span class="kpi__label">Exchange rate</span>
    <span class="kpi__value"><?= $rate === null ? 'Unavailable' : 'KES ' . number_format($rate, 2) ?></span>
    <span class="kpi__note">
      <?php if ($rate === null): ?>
        Sending blocked until a verified rate is set
      <?php else: ?>
        per 1 <?= e($fx['from']) ?> &middot;
        <?= e($fx['mode'] === 'manual' ? 'manual pin' : ($fx['mode'] === 'stale' ? 'stale cache' : ($fx['verified'] ? 'live (verified)' : 'live'))) ?>
      <?php endif; ?>
    </span>
  </div>
</div>

<div class="panel" style="margin-bottom:1.4rem">
  <div class="panel__head">
    <h2>Exchange rate &amp; KES benefit check</h2>
    <?php if ($rate !== null): ?>
      <?= $fx['verified'] ? badge('approved', 'Verified') : badge('pending', 'Unconfirmed') ?>
    <?php endif; ?>
  </div>
  <div class="panel__body">
    <?php if ($rate !== null): ?>
      <p style="margin:0 0 .6rem">
        <strong>1 <?= e($fx['from']) ?> = KES <?= number_format($rate, 4) ?></strong>
        &middot; source: <?= e($fx['source']) ?>
        <?php if ($fx['cross_rate'] !== null && $fx['cross_source'] !== ''): ?>
          &middot; cross-checked with <?= e($fx['cross_source']) ?> (KES <?= number_format($fx['cross_rate'], 2) ?>)
        <?php endif; ?>
        <?php if ($fx['fetched_at']): ?>
          &middot; <?= $fx['mode'] === 'manual' ? 'set' : 'fetched' ?> <?= e(fmt_date($fx['fetched_at'], 'j M Y, g:i A')) ?> UTC
        <?php endif; ?>
      </p>
      <?php if ($fx['mode'] === 'stale'): ?>
        <div class="callout callout--warn" style="margin-bottom:.8rem">
          The live feed could not be reached just now, so the last good rate
          (<?= number_format((float) $fx['age_hours'], 1) ?> hours old) is shown. Click <em>Refresh live rate</em>
          or pin a manual rate before sending.
        </div>
      <?php endif; ?>

      <?php if ($cats): ?>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin:.7rem 0 1rem">
          <?php foreach ($cats as $c): ?>
            <span class="chip">
              <?= e($c['name']) ?>:
              <strong>KES <?= number_format(cents_to_kes($c['price_cents'], $rate)) ?></strong>
              <?php if ($fx['mode'] !== 'same'): ?>
                (<?= e(money_short($c['price_cents'])) ?>)
              <?php endif; ?>
            </span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <div class="callout callout--warn" style="margin-bottom:.8rem">
        <strong>Sending is paused:</strong> No trustworthy exchange rate is available right now.
        <?= $fx['error'] !== '' ? '<br><span style="font-size:.85rem">' . e($fx['error']) . '</span>' : '' ?>
      </div>
    <?php endif; ?>

    <div style="display:flex;gap:.9rem;flex-wrap:wrap;align-items:flex-end">
      <form method="post" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="fx_refresh">
        <button class="btn btn--sm btn--outline" type="submit">Refresh live rate</button>
      </form>
      <?php if (is_super_admin()): ?>
        <form method="post" style="display:flex;gap:.5rem;align-items:flex-end;flex-wrap:wrap">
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

<div class="tabs">
  <a href="<?= e(url('admin/fee-reminders.php' . ($search !== '' ? '?q=' . urlencode($search) : ''))) ?>"<?= $stage === '' ? ' class="is-active"' : '' ?>>
    All unpaid (<?= count($allRows) ?>)
  </a>
  <a href="<?= e(url('admin/fee-reminders.php?stage=awaiting_payment' . ($search !== '' ? '&q=' . urlencode($search) : ''))) ?>"<?= $stage === 'awaiting_payment' ? ' class="is-active"' : '' ?>>
    Awaiting payment (<?= $cntAppWait ?>)
  </a>
  <a href="<?= e(url('admin/fee-reminders.php?stage=not_applied' . ($search !== '' ? '&q=' . urlencode($search) : ''))) ?>"<?= $stage === 'not_applied' ? ' class="is-active"' : '' ?>>
    Never applied (<?= $cntNotApplied ?>)
  </a>
  <?php if ($tracked): ?>
    <a href="<?= e(url('admin/fee-reminders.php?stage=never_reminded' . ($search !== '' ? '&q=' . urlencode($search) : ''))) ?>"<?= $stage === 'never_reminded' ? ' class="is-active"' : '' ?>>
      Never reminded (<?= $cntNever ?>)
    </a>
  <?php endif; ?>
</div>

<div class="panel">
  <form class="filters" method="get" action="<?= e(url('admin/fee-reminders.php')) ?>">
    <?php if ($stage !== ''): ?>
      <input type="hidden" name="stage" value="<?= e($stage) ?>">
    <?php endif; ?>
    <div class="field">
      <label class="label" for="q">Search</label>
      <input class="input" type="search" id="q" name="q" value="<?= e($search) ?>"
             placeholder="Name, email, phone or username">
    </div>
    <button class="btn btn--sm" type="submit">Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/fee-reminders.php' . ($stage !== '' ? '?stage=' . urlencode($stage) : ''))) ?>">Clear</a>
    <?php endif; ?>
  </form>

  <?php if ($rows || $allRows): ?>
    <form method="post" id="reminder-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="send">

      <div style="padding:1rem 1.3rem;border-bottom:1px solid var(--line);display:flex;gap:1.2rem;flex-wrap:wrap;align-items:center">
        <strong>Initiate notification:</strong>
        <label class="check" style="margin:0">
          <input type="checkbox" name="by_sms" value="1" checked>
          <span>SMS</span>
        </label>
        <label class="check" style="margin:0">
          <input type="checkbox" name="by_email" value="1" checked>
          <span>Email</span>
        </label>
        <label class="check" style="margin:0">
          <input type="checkbox" name="skip_recent" value="1" checked>
          <span>Skip donors reminded in the last 24 hours</span>
        </label>
        <span style="flex:1"></span>
        <?php if ($rows): ?>
          <button class="btn btn--sm btn--outline" type="submit" name="scope" value="selected"
                  <?= $rate === null ? 'disabled' : '' ?>
                  data-confirm="Send the reminder to the ticked donors?">Notify selected</button>
        <?php endif; ?>
        <?php if ($allRows): ?>
          <button class="btn btn--sm" type="submit" name="scope" value="all"
                  <?= $rate === null ? 'disabled' : '' ?>
                  data-confirm="Send the SMS &amp; email reminder to all <?= count($allRows) ?> unpaid registered donors now?">
            Notify everyone (<?= count($allRows) ?>)
          </button>
        <?php endif; ?>
      </div>

      <?php if ($preview !== ''): ?>
        <div style="padding:.85rem 1.3rem;background-color:var(--bg-tint);border-bottom:1px solid var(--line);font-size:.85rem">
          <strong>Sample SMS</strong> (<?= strlen($preview) ?> chars &middot; <?= sms_parts($preview) ?> part<?= sms_parts($preview) > 1 ? 's' : '' ?>):
          <span class="mono-sm"><?= e($preview) ?></span>
          <div class="hint" style="margin-top:.3rem">
            Each notification states the donor&rsquo;s own name, programme, registration fee, KES benefit
            converted at 1 <?= e($fx['from']) ?> = KES <?= number_format($rate, 2) ?>, and a direct link
            to the client login (<code><?= e(url('login.php')) ?></code>).
          </div>
        </div>
      <?php endif; ?>

      <?php if ($rows): ?>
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
                  <td class="num"><?= $ctx ? ($ctx['fee_kes'] > 0 ? ($ctx['approx'] ? 'from ' : '') . 'KES ' . number_format($ctx['fee_kes']) : 'Free') : '--' ?></td>
                  <td class="num"><strong><?= $ctx ? ($ctx['approx'] ? 'up to ' : '') . 'KES ' . number_format($ctx['benefit_kes']) : '--' ?></strong></td>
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
      <?php else: ?>
        <div class="empty">
          <h3>No matching donors in this filter</h3>
          <p>Switch tabs above or click <em>Notify everyone</em> to reach all <?= count($allRows) ?> unpaid donors.</p>
        </div>
      <?php endif; ?>
    </form>
    <div class="panel__foot muted">
      Benefit is the programme&rsquo;s compensation per approved collection in <?= e(fx_base()) ?>,
      converted to KES at the verified rate above. Donors without a chosen category are quoted
      the lowest fee and highest benefit on offer.
    </div>
  <?php else: ?>
    <div class="empty">
      <h3>Everyone has completed registration payment</h3>
      <p>No active donor is currently waiting on their registration fee.</p>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
