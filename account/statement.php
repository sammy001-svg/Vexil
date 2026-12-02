<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Earnings Statement';

$cat = $me['category_id'] ? category_find($me['category_id']) : null;
$bal = balances($me['id']);

// --- Period -----------------------------------------------------------------
$year  = (int) query('year', 0);
$years = all('SELECT DISTINCT YEAR(created_at) AS y FROM transactions WHERE user_id = ? ORDER BY y DESC',
    array((int) $me['id']));

$where  = 'user_id = ?';
$params = array((int) $me['id']);
if ($year > 0) {
    $where   .= ' AND YEAR(created_at) = ?';
    $params[] = $year;
}

$rows = all('SELECT * FROM transactions WHERE ' . $where . ' ORDER BY created_at ASC, id ASC', $params);

$periodCredit = 0;
$periodDebit  = 0;
foreach ($rows as $r) {
    if ($r['status'] === 'cancelled') {
        continue;
    }
    if ($r['direction'] === 'credit') {
        $periodCredit += (int) $r['amount_cents'];
    } else {
        $periodDebit += (int) $r['amount_cents'];
    }
}

$sessionsDone = (int) scalar('SELECT COUNT(*) FROM appointments WHERE user_id = ? AND status = "completed"',
    array((int) $me['id']), 0);

$periodLabel = $year > 0 ? (string) $year : 'All activity to date';

$phead = array(
    'title'   => 'Earnings statement',
    'sub'     => 'A printable record of everything credited to and paid from your account.',
    'crumb'   => 'Statement',
    'actions' => '<button class="btn btn--sm" type="button" onclick="window.print()">'
               . icon('print', 15) . ' Print or save as PDF</button>',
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

        <?php if (count($years) > 1 || $year > 0): ?>
          <div class="btn-row mb-2 no-print">
            <a class="btn btn--sm <?= $year === 0 ? '' : 'btn--ghost' ?>"
               href="<?= e(url('account/statement.php')) ?>">All time</a>
            <?php foreach ($years as $y): ?>
              <a class="btn btn--sm <?= $year === (int) $y['y'] ? '' : 'btn--ghost' ?>"
                 href="<?= e(url('account/statement.php?year=' . (int) $y['y'])) ?>">
                <?= (int) $y['y'] ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="panel statement">
          <div class="panel__body">

            <!-- Letterhead -->
            <div class="statement__head">
              <div>
                <div class="statement__brand">
                  <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="42" height="42">
                  <span class="brand__text">
                    <span class="brand__name"><?= e(setting('site_name', APP_NAME)) ?></span>
                    <span class="brand__sub">Donor Earnings Statement</span>
                  </span>
                </div>
                <p class="muted" style="font-size:.82rem;margin:.8rem 0 0;max-width:22rem">
                  <?= e(APP_LEGAL_NAME) ?><br>
                  <?= e(setting('address_us', '')) ?>
                </p>
                <div class="flagpair" style="margin-top:.6rem">
                  <img class="flag" src="<?= e(asset('img/flags/us.svg')) ?>" alt="United States" width="26" height="17">
                  <img class="flag" src="<?= e(asset('img/flags/ke.svg')) ?>" alt="Kenya" width="26" height="17">
                </div>
              </div>

              <dl class="statement__meta">
                <dt>Donor</dt>
                <dd style="margin:0 0 .5rem"><strong><?= e($me['full_name']) ?></strong></dd>
                <dt>Reference</dt>
                <dd style="margin:0 0 .5rem"><code class="mono"><?= e(donor_ref($me)) ?></code></dd>
                <dt>Programme</dt>
                <dd style="margin:0 0 .5rem"><?= e($cat ? $cat['name'] : 'Not enrolled') ?></dd>
                <dt>Period</dt>
                <dd style="margin:0 0 .5rem"><?= e($periodLabel) ?></dd>
                <dt>Issued</dt>
                <dd style="margin:0"><?= e(date('j F Y')) ?></dd>
              </dl>
            </div>

            <!-- Summary -->
            <div class="grid grid--4 mb-2 statement__sum">
              <div>
                <div class="balance__label">Credited this period</div>
                <div style="font-size:1.3rem;font-weight:700;color:var(--ok)"><?= e(money($periodCredit)) ?></div>
              </div>
              <div>
                <div class="balance__label">Withdrawn this period</div>
                <div style="font-size:1.3rem;font-weight:700;color:var(--body)"><?= e(money($periodDebit)) ?></div>
              </div>
              <div>
                <div class="balance__label">Available now</div>
                <div style="font-size:1.3rem;font-weight:700;color:var(--navy)"><?= e(money($bal['available'])) ?></div>
              </div>
              <div>
                <div class="balance__label">Lifetime earnings</div>
                <div style="font-size:1.3rem;font-weight:700;color:var(--navy)"><?= e(money($bal['lifetime'])) ?></div>
              </div>
            </div>

            <!-- Ledger -->
            <?php if ($rows): ?>
              <div class="table-wrap">
                <table class="table table--stack">
                  <thead>
                    <tr>
                      <th>Date</th><th>Description</th><th>Type</th>
                      <th>Status</th><th class="num">Credit</th><th class="num">Debit</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($rows as $r): ?>
                      <tr<?= $r['status'] === 'cancelled' ? ' style="opacity:.55"' : '' ?>>
                        <td class="nowrap td-date"><?= e(fmt_date($r['created_at'], 'j M Y')) ?></td>
                        <td class="td-main">
                          <span class="table__primary"><?= e($r['description']) ?></span>
                          <?php if ($r['reference']): ?>
                            <span class="table__sub"><?= e($r['reference']) ?></span>
                          <?php endif; ?>
                        </td>
                        <td><?= e(ucfirst($r['kind'])) ?></td>
                        <td><?= badge($r['status']) ?></td>
                        <td class="num"><?= $r['direction'] === 'credit' ? e(money($r['amount_cents'])) : '' ?></td>
                        <td class="num"><?= $r['direction'] === 'debit'  ? e(money($r['amount_cents'])) : '' ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

              <div class="statement__total">
                <span>Net credited over this period</span>
                <span><?= e(money($periodCredit - $periodDebit)) ?></span>
              </div>

            <?php else: ?>
              <div class="empty">
                <div class="empty__icon"><?= icon('doc', 22) ?></div>
                <h3>Nothing to show for this period</h3>
                <p>Your first credit appears here once a collection session is booked for you.</p>
              </div>
            <?php endif; ?>

            <p class="statement__note">
              <strong>About this statement.</strong>
              Amounts are in <?= e(CURRENCY) ?>. <em>Pending</em> entries are reserved against a
              booked session and clear once the sample passes laboratory assessment.
              <em>Cancelled</em> entries relate to sessions that were missed or called off and are
              excluded from the totals. Completed collection sessions to date:
              <?= (int) $sessionsDone ?>.
              Registration fees are charged separately in Kenyan shillings and do not appear on
              this statement; receipts for those are emailed to you individually.
              <br><br>
              This statement is produced for your own records. It is not a tax document, and
              Vexil does not withhold tax. You are responsible for any tax due in your country of
              residence &mdash; keep this alongside your payment receipts and speak to a local
              adviser about your position.
              <br><br>
              Queries: <?= e(setting('contact_email', '')) ?> &middot;
              <?= e(setting('contact_phone_us', '')) ?>
            </p>

          </div>
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
