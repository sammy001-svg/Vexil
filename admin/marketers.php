<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Marketers';
$pageSubtitle = 'Promoters earning ' . (int) marketer_commission_percent() . '% commission on referred registration fees';

$hasSchema = marketers_installed();

if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');

    try {
        if ($action === 'create') {
            $created = marketer_create(array(
                'full_name'    => input('full_name'),
                'email'        => input('email'),
                'phone'        => input('phone'),
                'promo_code'   => input('promo_code'),
                'password'     => input('password'),
                'must_change'  => input('must_change') !== '',
                'send_welcome' => input('send_welcome') !== '',
            ));
            flash('success', 'Marketer account created for <strong>' . e($created['full_name'])
                . '</strong> (username <code class="mono">' . e($created['username'])
                . '</code>, promo code <code class="mono">' . e($created['referral_code']) . '</code>).');
            redirect('admin/marketers.php?view=' . (int) $created['id']);

        } elseif ($action === 'promo') {
            $uid  = (int) input('id');
            $mkt  = one('SELECT * FROM users WHERE id = ? AND role = "marketer"', array($uid));
            if (!$mkt) { throw new RuntimeException('Marketer account not found.'); }
            $code = marketer_normalize_promo(input('promo_code'));
            if (!preg_match('/^[A-Z0-9_-]{3,16}$/', $code)) {
                throw new RuntimeException('Promo code must be 3-16 letters, numbers, dashes or underscores.');
            }
            if (scalar('SELECT 1 FROM users WHERE UPPER(referral_code) = ? AND id <> ? LIMIT 1', array($code, $uid))) {
                throw new RuntimeException('That promo code is already assigned to another account.');
            }
            update_row('users', array('referral_code' => $code, 'updated_at' => gmdate('Y-m-d H:i:s')),
                'id = ?', array($uid));
            audit('marketer.promo_update', 'user', $uid, array('promo' => $code));
            flash('success', 'Promo code updated to <code class="mono">' . e($code) . '</code>.');
            redirect('admin/marketers.php?view=' . $uid);

        } elseif ($action === 'status') {
            $uid = (int) input('id');
            $mkt = one('SELECT * FROM users WHERE id = ? AND role = "marketer"', array($uid));
            if (!$mkt) { throw new RuntimeException('Marketer account not found.'); }
            $to = input('to') === 'active' ? 'active' : 'suspended';
            update_row('users', array('status' => $to, 'updated_at' => gmdate('Y-m-d H:i:s')), 'id = ?', array($uid));
            audit('marketer.status', 'user', $uid, array('status' => $to));
            flash('success', 'Marketer account ' . ($to === 'active' ? 'reactivated' : 'suspended') . '.');
            redirect('admin/marketers.php?view=' . $uid);

        } elseif ($action === 'password') {
            $uid  = (int) input('id');
            $mkt  = one('SELECT * FROM users WHERE id = ? AND role = "marketer"', array($uid));
            if (!$mkt) { throw new RuntimeException('Marketer account not found.'); }
            $pass = (string) input('password');
            $prob = password_problem($pass);
            if ($prob) { throw new RuntimeException($prob); }
            update_row('users', array(
                'password_hash'        => password_hash($pass, PASSWORD_DEFAULT),
                'must_change_password' => 1,
                'updated_at'           => gmdate('Y-m-d H:i:s'),
            ), 'id = ?', array($uid));
            audit('marketer.password_reset', 'user', $uid);
            flash('success', 'Password reset. They will be asked to choose their own password on next sign-in.');
            redirect('admin/marketers.php?view=' . $uid);
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
        $vid = (int) input('id');
        redirect('admin/marketers.php' . ($vid > 0 ? '?view=' . $vid : ''));
    }
    redirect('admin/marketers.php');
}

require_once __DIR__ . '/_header.php';

$search    = query('q', '');
$viewId    = (int) query('view', 0);
$marketers = all(
    'SELECT u.*
       FROM users u
      WHERE u.role = "marketer"'
      . ($search !== '' ? ' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ? OR u.referral_code LIKE ? OR u.phone LIKE ?)' : '')
      . ' ORDER BY u.id DESC',
    $search !== '' ? array_fill(0, 5, '%' . $search . '%') : array()
);

$allMarketers = $search === '' ? $marketers : all('SELECT * FROM users WHERE role = "marketer"');
$totalRefDonors = 0;
$totalPaidDonors = 0;
$totalCommCents = 0;
$totalAvailCents = 0;
$statsByMkt = array();

foreach ($allMarketers as $mk) {
    $st = marketer_stats((int) $mk['id']);
    $statsByMkt[(int) $mk['id']] = $st;
    $totalRefDonors  += $st['donors_total'];
    $totalPaidDonors += $st['donors_paid'];
    $totalCommCents  += $st['earned_cents'];
    $totalAvailCents += $st['available_cents'];
}

$viewMkt   = $viewId ? one('SELECT * FROM users WHERE id = ? AND role = "marketer"', array($viewId)) : null;
$viewStats = $viewMkt ? (isset($statsByMkt[$viewId]) ? $statsByMkt[$viewId] : marketer_stats($viewId)) : null;
$pct       = marketer_commission_percent();
?>

<?php if (!$hasSchema): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    <strong>Database update needed.</strong> Import <code>sql/migrations/009_marketers.sql</code>
    (or re-open <code>install.php</code>) before creating marketer accounts.
  </div>
<?php endif; ?>

<div class="kpis">
  <div class="kpi kpi--navy">
    <span class="kpi__label">Marketers</span>
    <span class="kpi__value"><?= count($allMarketers) ?></span>
    <span class="kpi__note"><?= (int) $pct ?>% commission per paid registration</span>
  </div>
  <div class="kpi kpi--ok">
    <span class="kpi__label">Referred donors</span>
    <span class="kpi__value"><?= (int) $totalRefDonors ?></span>
    <span class="kpi__note"><?= (int) $totalPaidDonors ?> paid &amp; credited</span>
  </div>
  <div class="kpi kpi--gold">
    <span class="kpi__label">Total commissions</span>
    <span class="kpi__value">KES <?= number_format(marketer_cents_to_kes($totalCommCents)) ?></span>
    <span class="kpi__note"><?= e(money($totalCommCents)) ?> in ledger</span>
  </div>
  <div class="kpi kpi--warn">
    <span class="kpi__label">Unwithdrawn balance</span>
    <span class="kpi__value"><?= e(money($totalAvailCents)) ?></span>
    <a href="<?= e(url('admin/payouts.php')) ?>">View withdrawal requests</a>
  </div>
</div>

<?php if ($viewMkt && $viewStats):
  $vCode = referral_code($viewMkt);
  $vLink = referral_link($viewMkt);
?>
  <div class="panel" style="margin-bottom:1.5rem;border-top:3px solid var(--primary)">
    <div class="panel__head">
      <div>
        <h2 style="margin:0"><?= e($viewMkt['full_name']) ?> <?= badge($viewMkt['status']) ?></h2>
        <div class="muted" style="font-size:.84rem">
          <code><?= e($viewMkt['username']) ?></code> &middot;
          <?= e($viewMkt['email']) ?> &middot;
          <?= e($viewMkt['phone'] ? msisdn_display($viewMkt['phone']) : 'no phone') ?>
        </div>
      </div>
      <div class="btn-row">
        <a class="btn btn--sm btn--ghost" href="<?= e(url('admin/marketers.php')) ?>">Close details</a>
      </div>
    </div>

    <div class="panel__body">
      <div class="admin-cols" style="margin-bottom:1.2rem">
        <div>
          <dl class="definition">
            <dt>Promo code</dt>
            <dd>
              <code class="mono"><?= e($vCode) ?></code>
              <button class="btn btn--sm btn--ghost" type="button" data-copy="<?= e($vCode) ?>" style="margin-left:.4rem">
                <span data-copy-label>Copy code</span>
              </button>
            </dd>
            <dt>Referral link</dt>
            <dd>
              <code class="mono-sm" style="word-break:break-all"><?= e($vLink) ?></code>
              <button class="btn btn--sm btn--ghost" type="button" data-copy="<?= e($vLink) ?>" style="margin-left:.4rem">
                <span data-copy-label>Copy link</span>
              </button>
            </dd>
            <dt>Donors registered</dt>
            <dd><?= (int) $viewStats['donors_total'] ?> total (<?= (int) $viewStats['donors_paid'] ?> paid)</dd>
            <dt>Earned / Available</dt>
            <dd>
              <strong>KES <?= number_format($viewStats['earned_kes']) ?></strong>
              (<?= e(money($viewStats['earned_cents'])) ?>) &middot;
              Available: <strong><?= e(money($viewStats['available_cents'])) ?></strong>
            </dd>
          </dl>
        </div>

        <div>
          <form method="post" style="display:flex;gap:.5rem;align-items:flex-end;margin-bottom:.9rem">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="promo">
            <input type="hidden" name="id" value="<?= (int) $viewMkt['id'] ?>">
            <div class="field" style="margin:0;flex:1">
              <label class="label" for="edit-promo" style="font-size:.72rem">Promo code</label>
              <input class="input" type="text" id="edit-promo" name="promo_code"
                     value="<?= e($vCode) ?>" style="padding-block:.4rem;text-transform:uppercase">
            </div>
            <button class="btn btn--sm btn--outline" type="submit">Update code</button>
          </form>

          <form method="post" style="display:flex;gap:.5rem;align-items:flex-end;margin-bottom:.9rem">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <input type="hidden" name="id" value="<?= (int) $viewMkt['id'] ?>">
            <div class="field" style="margin:0;flex:1">
              <label class="label" for="reset-pw" style="font-size:.72rem">Reset password</label>
              <input class="input" type="text" id="reset-pw" name="password" required
                     value="<?= e(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'), 0, 10)) ?>"
                     style="padding-block:.4rem">
            </div>
            <button class="btn btn--sm btn--ghost" type="submit" data-confirm="Reset this marketer's password?">Reset</button>
          </form>

          <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="id" value="<?= (int) $viewMkt['id'] ?>">
            <input type="hidden" name="to" value="<?= $viewMkt['status'] === 'active' ? 'suspended' : 'active' ?>">
            <button class="btn btn--sm btn--ghost" type="submit"
                    data-confirm="<?= $viewMkt['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> this marketer account?">
              <?= $viewMkt['status'] === 'active' ? 'Suspend marketer' : 'Reactivate marketer' ?>
            </button>
          </form>
        </div>
      </div>

      <h3 style="font-size:.98rem;margin:0 0 .6rem">Donors registered under <?= e($viewMkt['full_name']) ?></h3>
      <?php if ($viewStats['donors']): ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>Donor</th><th>Programme</th><th>Joined</th>
                <th>Registration fee</th><th class="num">Commission (<?= (int) $pct ?>%)</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($viewStats['donors'] as $d): ?>
                <tr>
                  <td>
                    <a href="<?= e(url('admin/donor.php?id=' . (int) $d['id'])) ?>"><?= e($d['full_name']) ?></a>
                    <span class="table__sub"><?= e($d['username']) ?></span>
                  </td>
                  <td><?= e($d['category_name'] ? $d['category_name'] : '--') ?></td>
                  <td><?= e(fmt_date($d['created_at'], 'j M Y')) ?></td>
                  <td>
                    <?php if ($d['payment_status'] === 'paid'): ?>
                      <?= badge('paid', 'Paid KES ' . number_format((int) $d['payment_kes'])) ?>
                    <?php elseif ($d['payment_id']): ?>
                      <?= badge('awaiting_payment', 'Unpaid (KES ' . number_format((int) $d['payment_kes']) . ')') ?>
                    <?php else: ?>
                      <?= badge('pending', 'Not applied') ?>
                    <?php endif; ?>
                  </td>
                  <td class="num">
                    <?php if ((int) $d['commission_cents'] > 0): ?>
                      <strong>KES <?= number_format((float) $d['commission_kes']) ?></strong>
                      <span class="table__sub"><?= e(money($d['commission_cents'])) ?></span>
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
        <p class="muted" style="margin:0">No donors have registered with this marketer&rsquo;s link or promo code yet.</p>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="admin-cols">

  <div class="panel">
    <div class="panel__head">
      <h2>Registered marketers</h2>
      <span class="muted" style="font-size:.85rem"><?= count($marketers) ?> account<?= count($marketers) === 1 ? '' : 's' ?></span>
    </div>

    <form class="filters" method="get" action="<?= e(url('admin/marketers.php')) ?>">
      <div class="field">
        <label class="label" for="q">Search</label>
        <input class="input" type="search" id="q" name="q" value="<?= e($search) ?>"
               placeholder="Name, email, phone or promo code">
      </div>
      <button class="btn btn--sm" type="submit">Search</button>
      <?php if ($search !== ''): ?>
        <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/marketers.php')) ?>">Clear</a>
      <?php endif; ?>
    </form>

    <?php if ($marketers): ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Marketer</th><th>Promo code &amp; link</th>
              <th class="num">Donors</th><th class="num">Earned</th><th class="num">Available</th>
              <th>Status</th><th class="num"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($marketers as $m):
              $mid   = (int) $m['id'];
              $st    = isset($statsByMkt[$mid]) ? $statsByMkt[$mid] : marketer_stats($mid);
              $code  = referral_code($m);
              $link  = referral_link($m);
            ?>
              <tr>
                <td>
                  <div class="person">
                    <span class="avatar-sm"><?= e(strtoupper(substr($m['full_name'], 0, 1))) ?></span>
                    <div>
                      <div class="person__name"><?= e($m['full_name']) ?></div>
                      <div class="person__meta">
                        <code><?= e($m['username']) ?></code> &middot; <?= e($m['email']) ?>
                        <?php if ($m['phone']): ?>
                          &middot; <?= e(msisdn_display($m['phone'])) ?>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </td>
                <td>
                  <code class="mono-sm"><?= e($code) ?></code>
                  <button class="btn btn--sm btn--ghost" type="button" data-copy="<?= e($link) ?>"
                          style="padding:.15rem .45rem;font-size:.74rem;min-height:auto">
                    <span data-copy-label>Copy link</span>
                  </button>
                </td>
                <td class="num">
                  <strong><?= (int) $st['donors_total'] ?></strong>
                  <span class="table__sub"><?= (int) $st['donors_paid'] ?> paid</span>
                </td>
                <td class="num">
                  <strong>KES <?= number_format($st['earned_kes']) ?></strong>
                  <span class="table__sub"><?= e(money($st['earned_cents'])) ?></span>
                </td>
                <td class="num"><?= e(money($st['available_cents'])) ?></td>
                <td><?= badge($m['status']) ?></td>
                <td class="num">
                  <a class="btn btn--sm btn--outline" href="<?= e(url('admin/marketers.php?view=' . $mid)) ?>">Manage</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="empty">
        <h3>No marketers registered yet</h3>
        <p>Create a marketer account on the right to issue a promo code and referral link.</p>
      </div>
    <?php endif; ?>
  </div>

  <div>
    <div class="panel">
      <div class="panel__head"><h2>Register a marketer</h2></div>
      <div class="panel__body">
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create">

          <div class="field">
            <label class="label" for="full_name">Full name <span class="req">*</span></label>
            <input class="input" type="text" id="full_name" name="full_name" required placeholder="e.g. Grace Wanjiku">
          </div>

          <div class="field">
            <label class="label" for="email">Email address <span class="req">*</span></label>
            <input class="input" type="email" id="email" name="email" required placeholder="marketer@example.com">
          </div>

          <div class="field">
            <label class="label" for="phone">Mobile number (for SMS alerts &amp; M-Pesa) <span class="req">*</span></label>
            <input class="input" type="tel" id="phone" name="phone" required placeholder="0712 345 678">
          </div>

          <div class="field">
            <label class="label" for="promo_code">Promo / referral code <span class="muted">(optional)</span></label>
            <input class="input" type="text" id="promo_code" name="promo_code"
                   placeholder="Leave blank to auto-generate (e.g. GRACE30)"
                   style="text-transform:uppercase;letter-spacing:.04em">
            <span class="hint">3-16 letters/numbers. Donors can click the referral link or enter this code at signup.</span>
          </div>

          <div class="field">
            <label class="label" for="password">Initial password <span class="req">*</span></label>
            <input class="input" type="text" id="password" name="password" required
                   value="<?= e(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'), 0, 12)) ?>">
            <span class="hint">Give this to the marketer so they can sign in at <code>/login.php</code>.</span>
          </div>

          <label class="check">
            <input type="checkbox" name="must_change" value="1" checked>
            <span>Require password change on first sign-in</span>
          </label>

          <label class="check mb-2">
            <input type="checkbox" name="send_welcome" value="1" checked>
            <span>Send welcome email &amp; SMS with promo code</span>
          </label>

          <button class="btn btn--block" type="submit" data-busy="Creating marketer..."
                  <?= $hasSchema ? '' : 'disabled' ?>>
            Register marketer
          </button>
        </form>
      </div>
    </div>
  </div>

</div>

<?php require_once __DIR__ . '/_footer.php'; ?>

