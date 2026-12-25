<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$id   = (int) query('id', 0);
$user = $id ? one('SELECT * FROM users WHERE id = ?', array($id)) : null;

if (!$user) {
    $pageTitle = 'Donor not found';
    require_once __DIR__ . '/_header.php';
    echo '<div class="panel"><div class="empty"><h3>Donor not found</h3><p class="mt-2">'
       . '<a class="btn btn--sm" href="' . e(url('admin/donors.php')) . '">Back to donors</a></p></div></div>';
    require_once __DIR__ . '/_footer.php';
    exit;
}

// --------------------------------------------------------------- actions ---
if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');

    try {
        switch ($action) {

            case 'schedule':
                $date = input('session_date');
                if ($date === '' || !strtotime($date)) {
                    throw new RuntimeException('Choose a collection date.');
                }
                appointment_create($id, date('Y-m-d', strtotime($date)), input('session_time'), array(
                    'facility'     => input('facility'),
                    'city'         => input('city'),
                    'country'      => input('country'),
                    'instructions' => input('instructions'),
                    'credit'       => input('credit') !== '',
                ));
                flash('success', 'Session scheduled for ' . e(fmt_date_long($date))
                    . ' and the donor has been emailed.');
                break;

            case 'ledger':
                $amount = (int) round(((float) str_replace(',', '', input('amount'))) * 100);
                if ($amount <= 0) {
                    throw new RuntimeException('Enter an amount greater than zero.');
                }
                if (input('description') === '') {
                    throw new RuntimeException('Describe the adjustment so the donor understands it.');
                }
                transaction_manual($id, input('direction'), input('kind'), $amount,
                    input('description'), input('tx_status'));
                flash('success', 'Ledger entry added.');
                break;

            case 'email':
                if (input('subject') === '' || strlen(input('message')) < 10) {
                    throw new RuntimeException('Write a subject and a message.');
                }
                mail_custom($user, input('subject'), input('message'));
                notify($id, input('subject'), excerpt(input('message'), 140), null, 'info');
                audit('donor.email', 'user', $id, array('subject' => input('subject')));
                flash('success', 'Message sent to ' . e($user['email']) . '.');
                break;

            case 'status':
                $new = input('donor_status');
                if (!in_array($new, array('none', 'pending', 'approved', 'rejected', 'retired'), true)) {
                    throw new RuntimeException('Unknown donor status.');
                }
                $fields = array('donor_status' => $new);
                if (input('category_id') !== '') {
                    $fields['category_id'] = (int) input('category_id') ?: null;
                }
                if (input('account_status') !== '') {
                    $fields['status'] = input('account_status');
                }
                update_row('users', $fields, 'id = ?', array($id));
                audit('donor.status', 'user', $id, $fields);
                flash('success', 'Donor record updated.');
                break;

            case 'session_status':
                appointment_set_status((int) input('appointment_id'), input('new_status'), input('session_notes'));
                flash('success', 'Session updated and the donor notified.');
                break;

            case 'reschedule':
                $date = input('session_date');
                if ($date === '' || !strtotime($date)) {
                    throw new RuntimeException('Choose the new date.');
                }
                appointment_reschedule((int) input('appointment_id'),
                    date('Y-m-d', strtotime($date)), input('session_time'),
                    array('instructions' => input('instructions')));
                flash('success', 'Session moved to ' . e(fmt_date_long($date)) . ' and the donor emailed.');
                break;

            case 'fee_reminder':
                $res = fee_reminders_send(array($id), input('by_sms') !== '', input('by_email') !== '', 0);
                if ($res['targets'] === 0) {
                    flash('info', 'This donor has already completed or moved past the registration payment.');
                } else {
                    $ch = array();
                    if ($res['sms_sent'])  { $ch[] = 'SMS'; }
                    if ($res['mail_sent']) { $ch[] = 'email'; }
                    flash($ch ? 'success' : 'warning',
                        ($ch ? 'Registration payment reminder sent via ' . implode(' &amp; ', $ch)
                             : 'Could not reach the donor on the selected channels')
                        . ' (1 ' . e(fx_base()) . ' = KES ' . number_format($res['rate'], 2) . ').');
                }
                break;

            case 'upgrade_approve':
                $adminUser = current_user();
                $res = upgrade_approve(
                    $id,
                    (int) input('to_category_id'),
                    $adminUser ? (int) $adminUser['id'] : null,
                    input('note')
                );
                flash('success', 'Upgrade to <strong>' . e($res['to_name'])
                    . '</strong> approved. Donor notified by SMS and email (top-up due: <strong>'
                    . e(kes($res['difference_kes'])) . '</strong>).');
                break;

            case 'upgrade_resend':
                upgrade_resend_notice((int) input('upgrade_id'));
                flash('success', 'Congratulatory upgrade SMS and email re-sent to the donor.');
                break;

            case 'upgrade_cancel':
                $adminUser = current_user();
                upgrade_cancel((int) input('upgrade_id'), $adminUser ? (int) $adminUser['id'] : null);
                flash('success', 'Category upgrade cancelled.');
                break;
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/donor.php?id=' . $id);
}

$pageTitle    = $user['full_name'];
$pageSubtitle = 'Donor record';

require_once __DIR__ . '/_header.php';

$bal        = balances($id);
$cat        = $user['category_id'] ? category_find($user['category_id']) : null;
$app        = application_latest($id);
$sessions   = appointments_for_user($id, 50);
$txs        = transactions_for_user($id, 25);
$payouts    = all('SELECT * FROM payouts WHERE user_id = ? ORDER BY id DESC LIMIT 10', array($id));
$categories = categories_all();
$completed  = (int) scalar('SELECT COUNT(*) FROM appointments WHERE user_id = ? AND status = "completed"', array($id), 0);
?>

<div class="toolbar">
  <div>
    <a href="<?= e(url('admin/donors.php')) ?>" style="font-size:.88rem">&larr; All donors</a>
    <h2 style="margin-top:.3rem">
      <?= e($user['full_name']) ?> <?= badge($user['donor_status']) ?>
      <?php if ($user['status'] !== 'active'): ?><?= badge($user['status']) ?><?php endif; ?>
    </h2>
    <div class="muted" style="font-size:.88rem">
      <code class="mono"><?= e($user['username']) ?></code> &middot;
      <a href="mailto:<?= e($user['email']) ?>"><?= e($user['email']) ?></a> &middot;
      <?= e($user['phone'] ?: 'no phone') ?> &middot;
      registered <?= e(fmt_date($user['created_at'])) ?>
    </div>
  </div>
  <?php if ($app): ?>
    <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/application.php?id=' . (int) $app['id'])) ?>">
      View application <?= e($app['reference']) ?>
    </a>
  <?php endif; ?>
</div>

<div class="kpis">
  <div class="kpi kpi--warn">
    <span class="kpi__label">Pending</span>
    <span class="kpi__value"><?= e(money($bal['pending'])) ?></span>
    <span class="kpi__note">Booked, not yet collected</span>
  </div>
  <div class="kpi kpi--ok">
    <span class="kpi__label">Available</span>
    <span class="kpi__value"><?= e(money($bal['available'])) ?></span>
    <span class="kpi__note">Owed to this donor</span>
  </div>
  <div class="kpi kpi--navy">
    <span class="kpi__label">Paid out</span>
    <span class="kpi__value"><?= e(money($bal['paid'])) ?></span>
    <span class="kpi__note"><?= $completed ?> completed sessions</span>
  </div>
  <div class="kpi kpi--gold">
    <span class="kpi__label">Programme</span>
    <span class="kpi__value" style="font-size:1.15rem;line-height:1.4"><?= e($cat ? $cat['name'] : 'None') ?></span>
    <span class="kpi__note"><?= $cat ? e(money($cat['price_cents'])) . ' per collection' : 'No category assigned' ?></span>
  </div>
</div>

<div class="admin-cols">

  <!-- ================================================= left: activity ==== -->
  <div>

    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head">
        <h2>Collection sessions</h2>
        <span class="muted" style="font-size:.85rem"><?= count($sessions) ?> total</span>
      </div>
      <?php if ($sessions): ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Date</th><th>Location</th><th>Status</th><th class="num">Amount</th><th class="num">Manage</th></tr>
            </thead>
            <tbody>
              <?php foreach ($sessions as $s): ?>
                <tr>
                  <td>
                    <span class="table__primary"><?= e(fmt_date($s['session_date'])) ?></span>
                    <span class="table__sub"><?= e(fmt_time($s['session_time'])) ?> EAT</span>
                  </td>
                  <td><span class="table__sub"><?= e($s['city']) ?>, <?= e($s['country']) ?></span></td>
                  <td><?= badge($s['status']) ?></td>
                  <td class="num"><?= $s['amount_cents'] !== null ? e(money($s['amount_cents'])) : '--' ?></td>
                  <td class="num">
                    <?php if ($s['status'] === 'scheduled'): ?>
                      <div class="table__actions">
                        <form method="post" class="inline-form">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="session_status">
                          <input type="hidden" name="appointment_id" value="<?= (int) $s['id'] ?>">
                          <input type="hidden" name="new_status" value="completed">
                          <button class="btn btn--sm btn--ok" type="submit"
                                  data-confirm="Mark this session complete? The pending balance becomes available and the donor is emailed.">
                            Complete
                          </button>
                        </form>
                        <form method="post" class="inline-form">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="session_status">
                          <input type="hidden" name="appointment_id" value="<?= (int) $s['id'] ?>">
                          <input type="hidden" name="new_status" value="missed">
                          <button class="btn btn--sm btn--ghost" type="submit"
                                  data-confirm="Mark as missed? The pending credit is cancelled.">
                            Missed
                          </button>
                        </form>
                      </div>
                    <?php else: ?>
                      <span class="muted">&mdash;</span>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php if ($s['status'] === 'scheduled'): ?>
                  <tr>
                    <td colspan="5" style="background-color:var(--bg-tint);padding-top:.5rem;padding-bottom:.7rem">
                      <form method="post" style="display:flex;gap:.5rem;align-items:flex-end;flex-wrap:wrap">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reschedule">
                        <input type="hidden" name="appointment_id" value="<?= (int) $s['id'] ?>">
                        <div class="field" style="margin:0">
                          <label class="label" style="font-size:.72rem">Move to</label>
                          <input class="input" type="date" name="session_date"
                                 value="<?= e($s['session_date']) ?>" min="<?= e(date('Y-m-d')) ?>" required
                                 style="padding-block:.4rem;font-size:.85rem">
                        </div>
                        <div class="field" style="margin:0">
                          <label class="label" style="font-size:.72rem">Time</label>
                          <input class="input" type="time" name="session_time"
                                 value="<?= e(substr((string) $s['session_time'], 0, 5)) ?>"
                                 style="padding-block:.4rem;font-size:.85rem">
                        </div>
                        <div class="field" style="margin:0;flex:1;min-width:180px">
                          <label class="label" style="font-size:.72rem">Note to donor</label>
                          <input class="input" type="text" name="instructions"
                                 value="<?= e($s['instructions']) ?>" placeholder="Optional"
                                 style="padding-block:.4rem;font-size:.85rem">
                        </div>
                        <button class="btn btn--sm btn--outline" type="submit">Reschedule &amp; email</button>
                      </form>
                    </td>
                  </tr>
                <?php endif; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty"><p>No sessions scheduled for this donor yet.</p></div>
      <?php endif; ?>
    </div>

    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head">
        <h2>Ledger</h2>
        <a href="<?= e(url('admin/transactions.php?user=' . $id)) ?>" style="font-size:.85rem">Full ledger</a>
      </div>
      <?php if ($txs): ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Date</th><th>Description</th><th>Status</th><th class="num">Amount</th></tr></thead>
            <tbody>
              <?php foreach ($txs as $t): ?>
                <tr>
                  <td><?= e(fmt_date($t['created_at'])) ?></td>
                  <td><span class="table__primary"><?= e($t['description']) ?></span>
                      <span class="table__sub"><?= e(ucfirst($t['kind'])) ?></span></td>
                  <td><?= badge($t['status']) ?></td>
                  <td class="num" style="color:<?= $t['direction'] === 'credit' ? 'var(--ok)' : 'var(--bad)' ?>;font-weight:650">
                    <?= $t['direction'] === 'credit' ? '+' : '&minus;' ?><?= e(money($t['amount_cents'])) ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty"><p>No ledger entries yet.</p></div>
      <?php endif; ?>
    </div>

    <?php if ($payouts): ?>
      <div class="panel">
        <div class="panel__head"><h2>Withdrawal requests</h2></div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Reference</th><th>Method</th><th class="num">Amount</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($payouts as $po): ?>
                <tr>
                  <td><code class="mono-sm"><?= e($po['reference']) ?></code>
                      <span class="table__sub"><?= e(fmt_date($po['created_at'])) ?></span></td>
                  <td><?= e(strtoupper($po['method'])) ?>
                      <span class="table__sub"><?= e($po['destination']) ?></span></td>
                  <td class="num"><?= e(money($po['amount_cents'])) ?></td>
                  <td><?= badge($po['status']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="panel__foot"><a href="<?= e(url('admin/payouts.php')) ?>">Process payouts</a></div>
      </div>
    <?php endif; ?>

  </div>

  <!-- ================================================ right: actions ===== -->
  <div>

    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head"><h2>Schedule a session</h2></div>
      <div class="panel__body">
        <?php if (!$cat): ?>
          <div class="callout callout--warn mb-2">
            This donor has no category assigned, so no compensation can be credited.
            Assign one below first.
          </div>
        <?php endif; ?>
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="schedule">
          <div class="form-grid" style="gap:.9rem">
            <div class="field">
              <label class="label" for="session_date">Date <span class="req">*</span></label>
              <input class="input" type="date" id="session_date" name="session_date"
                     value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" min="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="field">
              <label class="label" for="session_time">Time (EAT)</label>
              <input class="input" type="time" id="session_time" name="session_time" value="09:00">
            </div>
            <div class="field field--full">
              <label class="label" for="facility">Facility</label>
              <input class="input" type="text" id="facility" name="facility"
                     value="<?= e(setting('collection_facility', '')) ?>">
            </div>
            <div class="field">
              <label class="label" for="city">City</label>
              <input class="input" type="text" id="city" name="city" value="<?= e(setting('collection_city', '')) ?>">
            </div>
            <div class="field">
              <label class="label" for="country">Country</label>
              <input class="input" type="text" id="country" name="country" value="<?= e(setting('collection_country', '')) ?>">
            </div>
            <div class="field field--full">
              <label class="label" for="instructions">Note to the donor</label>
              <textarea class="textarea" id="instructions" name="instructions" rows="2"></textarea>
            </div>
          </div>
          <label class="check">
            <input type="checkbox" name="credit" value="1" checked>
            <span>Credit <?= $cat ? e(money($cat['price_cents'])) : 'the category rate' ?> as pending</span>
          </label>
          <button class="btn btn--block" type="submit" data-busy="Scheduling...">
            Schedule and email the donor
          </button>
        </form>
      </div>
    </div>

    <?php
    // Who brought this donor in, and who they have brought in. Staff need
    // both when a bonus is queried, and a referrer with a long list of
    // never-enrolled sign-ups is worth a second look.
    $refBy    = !empty($user['referred_by'])
        ? one('SELECT id, full_name FROM users WHERE id = ?', array((int) $user['referred_by'])) : null;
    $refStats = referral_stats($user['id']);
    ?>
    <?php if ($refBy || $refStats['total'] > 0 || has_avatar($user)): ?>
      <div class="panel" style="margin-bottom:1.4rem">
        <div class="panel__head"><h2>Referrals</h2></div>
        <div class="panel__body">
          <?php if (has_avatar($user)): ?>
            <div style="display:flex;align-items:center;gap:.9rem;margin-bottom:1rem">
              <img src="<?= e(avatar_url($user)) ?>" alt="" width="56" height="56"
                   style="width:56px;height:56px;border-radius:50%;object-fit:cover;border:1px solid var(--line)">
              <span class="muted" style="font-size:.85rem">Photo supplied by the donor.</span>
            </div>
          <?php endif; ?>

          <dl class="definition">
            <dt>Referred by</dt>
            <dd>
              <?php if ($refBy): ?>
                <a href="<?= e(url('admin/donor.php?id=' . (int) $refBy['id'])) ?>"><?= e($refBy['full_name']) ?></a>
                <?= !empty($user['referral_qualified_at'])
                      ? badge('approved', 'earning since ' . e(fmt_date($user['referral_qualified_at'], 'j M Y')))
                      : badge('pending', 'not yet qualified') ?>
              <?php else: ?>
                <span class="muted">Nobody &mdash; signed up directly</span>
              <?php endif; ?>
            </dd>
            <dt>Their code</dt>
            <dd class="mono-sm"><?= e($user['referral_code'] !== null ? $user['referral_code'] : 'not generated yet') ?></dd>
            <dt>People they referred</dt>
            <dd>
              <?= (int) $refStats['total'] ?>
              <?php if ($refStats['total'] > 0): ?>
                (<?= (int) $refStats['qualified'] ?> enrolled)
              <?php endif; ?>
            </dd>
            <dt>Bonuses earned</dt>
            <dd><strong><?= e(money($refStats['earned'])) ?></strong></dd>
          </dl>
        </div>
      </div>
    <?php endif; ?>

    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head"><h2>Donor status</h2></div>
      <div class="panel__body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="status">
          <div class="field">
            <label class="label" for="donor_status">Programme status</label>
            <select class="select" id="donor_status" name="donor_status">
              <?php foreach (array('none' => 'Not applied', 'pending' => 'Application pending',
                                   'approved' => 'Enrolled', 'rejected' => 'Declined',
                                   'retired' => 'Retired') as $k => $label): ?>
                <option value="<?= e($k) ?>"<?= $user['donor_status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label class="label" for="category_id">Category</label>
            <select class="select" id="category_id" name="category_id">
              <option value="">No category</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= (int) $user['category_id'] === (int) $c['id'] ? ' selected' : '' ?>>
                  <?= e($c['name']) ?> &mdash; <?= e(money_short($c['price_cents'])) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label class="label" for="account_status">Account</label>
            <select class="select" id="account_status" name="account_status">
              <?php foreach (array('active' => 'Active', 'suspended' => 'Suspended', 'closed' => 'Closed') as $k => $label): ?>
                <option value="<?= e($k) ?>"<?= $user['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button class="btn btn--ghost btn--block" type="submit">Update record</button>
        </form>
      </div>
    </div>

    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head"><h2>Manual ledger entry</h2></div>
      <div class="panel__body">
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="ledger">
          <div class="form-grid" style="gap:.9rem">
            <div class="field">
              <label class="label" for="direction">Direction</label>
              <select class="select" id="direction" name="direction">
                <option value="credit">Credit (pay the donor)</option>
                <option value="debit">Debit (reduce balance)</option>
              </select>
            </div>
            <div class="field">
              <label class="label" for="kind">Type</label>
              <select class="select" id="kind" name="kind">
                <option value="bonus">Bonus</option>
                <option value="referral">Referral</option>
                <option value="adjustment">Adjustment</option>
                <option value="session">Session</option>
              </select>
            </div>
            <div class="field">
              <label class="label" for="amount">Amount</label>
              <div class="input-group input-group--prefix">
                <span class="input-group__addon"><?= e(CURRENCY) ?></span>
                <input class="input" type="text" id="amount" name="amount" inputmode="decimal" placeholder="50.00">
              </div>
            </div>
            <div class="field">
              <label class="label" for="tx_status">Status</label>
              <select class="select" id="tx_status" name="tx_status">
                <option value="available">Available now</option>
                <option value="pending">Pending</option>
              </select>
            </div>
            <div class="field field--full">
              <label class="label" for="description">Description shown to the donor</label>
              <input class="input" type="text" id="description" name="description"
                     placeholder="e.g. Completion bonus, tenth session">
            </div>
          </div>
          <button class="btn btn--ghost btn--block" type="submit">Add entry</button>
        </form>
      </div>
    </div>

    <div class="panel">
      <div class="panel__head"><h2>Email this donor</h2></div>
      <div class="panel__body">
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="email">
          <div class="field">
            <label class="label" for="subject">Subject</label>
            <input class="input" type="text" id="subject" name="subject" placeholder="About your next session">
          </div>
          <div class="field">
            <label class="label" for="message">Message</label>
            <textarea class="textarea" id="message" name="message" rows="5"
                      placeholder="Sent on the Vexil letterhead to <?= e($user['email']) ?>."></textarea>
          </div>
          <button class="btn btn--block" type="submit" data-busy="Sending...">Send email</button>
        </form>
      </div>
    </div>

    <?php if (upgrades_installed()):
      $upgDonor   = one('SELECT * FROM users WHERE id = ?', array($id));
      $openUpg    = $upgDonor ? upgrade_open_for_user($id) : null;
      $higherCats = ($upgDonor && !$openUpg) ? upgrade_eligible_categories($upgDonor) : array();
      $curUpgCat  = $upgDonor ? upgrade_current_category($upgDonor) : null;
      $paidCredit = $upgDonor ? upgrade_paid_kes($upgDonor) : 0;
      $upgHist    = upgrades_for_user($id);
    ?>
      <?php if ($upgDonor && $upgDonor['role'] === 'user' && (upgrade_user_is_eligible($upgDonor) || $openUpg || $upgHist)): ?>
        <div class="panel" style="margin-top:1.4rem">
          <div class="panel__head">
            <h2>Category upgrade</h2>
            <?php if ($curUpgCat): ?>
              <span class="chip"><?= e($curUpgCat['name']) ?> &middot; Paid <?= e(kes($paidCredit)) ?></span>
            <?php endif; ?>
          </div>
          <div class="panel__body">
            <?php if ($openUpg): ?>
              <div class="callout callout--ok" style="margin-bottom:.9rem">
                <strong>Approved: <?= e($openUpg['from_name']) ?> &rarr; <?= e($openUpg['to_name']) ?></strong>
                <div style="margin-top:.3rem;font-size:.88rem">
                  Top-up due: <strong><?= e(kes($openUpg['difference_kes'])) ?></strong>
                  (<?= e(kes($openUpg['target_fee_kes'])) ?> &minus; <?= e(kes($openUpg['paid_so_far_kes'])) ?> paid)
                  &middot; Payment <a class="mono-sm" href="<?= e(url('admin/payments.php?q=' . urlencode((string) $openUpg['payment_reference']))) ?>"><?= e($openUpg['payment_reference']) ?></a>
                  <?= badge($openUpg['payment_status']) ?>
                </div>
                <?php if (!empty($openUpg['note'])): ?>
                  <div class="muted" style="margin-top:.3rem;font-size:.82rem"><?= e($openUpg['note']) ?></div>
                <?php endif; ?>
              </div>

              <div class="btn-row" style="gap:.5rem">
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="upgrade_resend">
                  <input type="hidden" name="upgrade_id" value="<?= (int) $openUpg['id'] ?>">
                  <button class="btn btn--sm btn--outline" type="submit" data-busy="Sending...">Resend SMS &amp; email</button>
                </form>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="upgrade_cancel">
                  <input type="hidden" name="upgrade_id" value="<?= (int) $openUpg['id'] ?>">
                  <button class="btn btn--sm btn--ghost" type="submit"
                          data-confirm="Cancel this approved upgrade and its unpaid top-up payment?">
                    Cancel upgrade
                  </button>
                </form>
              </div>
            <?php elseif ($higherCats): ?>
              <p class="muted" style="margin:0 0 .85rem;font-size:.88rem">
                Approve a higher donor category directly. The donor will be notified by SMS and email
                with congratulations and the KES difference to pay.
              </p>
              <form method="post" class="stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upgrade_approve">
                <div class="field" style="margin:0">
                  <label class="label" for="donor-upg-cat">Higher category</label>
                  <select class="select" id="donor-upg-cat" name="to_category_id" required>
                    <?php foreach ($higherCats as $hc): ?>
                      <option value="<?= (int) $hc['id'] ?>">
                        <?= e($hc['name']) ?> &mdash; Top-up <?= e(kes($hc['difference_kes'])) ?>
                        (<?= e(money_short($hc['price_cents'])) ?>/collection)
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field" style="margin:0">
                  <label class="label" for="donor-upg-note">Note (optional)</label>
                  <input class="input" id="donor-upg-note" name="note" maxlength="500"
                         placeholder="Optional reason or note">
                </div>
                <button class="btn btn--sm" type="submit" data-busy="Approving & notifying...">
                  Approve upgrade &amp; notify donor
                </button>
              </form>
            <?php elseif (upgrade_user_is_eligible($upgDonor)): ?>
              <p class="muted" style="margin:0;font-size:.88rem">
                This donor is already on the highest active category (<?= e($curUpgCat ? $curUpgCat['name'] : '--') ?>).
              </p>
            <?php endif; ?>

            <?php
              $pastUpg = array_values(array_filter($upgHist, function ($row) {
                  return $row['status'] !== 'approved';
              }));
            ?>
            <?php if ($pastUpg): ?>
              <div style="margin-top:1rem;padding-top:.85rem;border-top:1px solid var(--line)">
                <div class="muted" style="font-size:.76rem;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.4rem">
                  Upgrade history
                </div>
                <?php foreach ($pastUpg as $pu): ?>
                  <div style="display:flex;justify-content:space-between;align-items:center;font-size:.84rem;padding:.25rem 0">
                    <span>
                      <?= e($pu['from_name']) ?> &rarr; <strong><?= e($pu['to_name']) ?></strong>
                      (<?= e(kes($pu['difference_kes'])) ?>)
                    </span>
                    <span><?= badge($pu['status']) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <?php $unpaidRows = fee_reminder_targets(array($id)); ?>
    <?php if ($unpaidRows):
      $uFx  = fx_rate_info('KES');
      $uCtx = $uFx['rate'] !== null ? fee_reminder_context($unpaidRows[0], $uFx['rate']) : null; ?>
      <div class="panel" style="margin-top:1.4rem">
        <div class="panel__head"><h2>Registration payment reminder</h2></div>
        <div class="panel__body">
          <?php if ($uCtx): ?>
            <p style="font-size:.88rem;margin-bottom:.8rem">
              This donor has not completed their registration payment. Send a reminder with
              their login link showing a benefit of
              <strong><?= $uCtx['approx'] ? 'up to ' : '' ?>KES <?= number_format($uCtx['benefit_kes']) ?></strong>
              per collection (1 <?= e($uFx['from']) ?> = KES <?= number_format($uFx['rate'], 2) ?>).
            </p>
            <form method="post" data-guard>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="fee_reminder">
              <div style="display:flex;gap:1.2rem;margin-bottom:.9rem">
                <label class="check" style="margin:0"><input type="checkbox" name="by_sms" value="1" checked><span>SMS</span></label>
                <label class="check" style="margin:0"><input type="checkbox" name="by_email" value="1" checked><span>Email</span></label>
              </div>
              <button class="btn btn--outline btn--block" type="submit" data-busy="Sending...">
                Send registration reminder
              </button>
            </form>
          <?php else: ?>
            <div class="callout callout--warn">
              No verified KES exchange rate is available.
              <a href="<?= e(url('admin/fee-reminders.php')) ?>">Check or pin the rate</a> before sending.
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

  </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
