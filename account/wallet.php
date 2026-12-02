<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Wallet and Payouts';

$bal    = balances($me['id']);
$cat    = $me['category_id'] ? category_find($me['category_id']) : null;
$minOut = (int) setting('min_payout_cents', 5000);
$errors = array();

$bank = bank_details($me);

$form = array(
    'amount'       => '',
    'method'       => bank_details_complete($me) ? 'bank' : 'mpesa',
    'destination'  => '',
    'account_name' => $bank ? $bank['account_name'] : $me['full_name'],
    'bank_name'    => $bank ? $bank['bank_name']    : '',
    'branch'       => $bank ? $bank['branch']       : '',
    'account'      => $bank ? $bank['account']      : '',
    'swift'        => $bank ? $bank['swift']        : '',
);

if (is_post() && input('action') === 'payout') {
    csrf_verify();

    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }

    $cents = (int) round(((float) str_replace(array(',', ' '), '', $form['amount'])) * 100);

    if (!in_array($form['method'], array('mpesa', 'bank', 'wire'), true)) {
        $errors['method'] = 'Choose a payment method.';
    }
    if ($cents <= 0) {
        $errors['amount'] = 'Enter the amount you want to withdraw.';
    }

    $destination = '';

    if ($form['method'] === 'mpesa') {
        if (msisdn($form['destination']) === null) {
            $errors['destination'] = 'Enter the M-Pesa number to pay, for example 0712 345 678.';
        } else {
            $destination = msisdn_display(msisdn($form['destination']));
        }

    } else {
        // Bank and wire both need real account details. They are saved on the
        // donor so this is typed once, and the account number is encrypted.
        $bankErrors = array();
        if (bank_details_save($me['id'], array(
                'account_name' => $form['account_name'],
                'bank_name'    => $form['bank_name'],
                'branch'       => $form['branch'],
                'account'      => $form['account'],
                'swift'        => $form['swift'],
            ), $bankErrors)) {
            $me          = current_user(true);
            $destination = bank_destination($me);
        } else {
            $errors += $bankErrors;
        }
    }

    if (!$errors && $destination !== '') {
        try {
            payout_request($me['id'], $cents, $form['method'], $destination);
            flash('success', '<strong>Withdrawal requested.</strong> ' . e(money($cents))
                . ' will be sent to ' . e($destination)
                . '. Payments are normally processed within three business days, and you will '
                . 'receive a receipt by email.');
            redirect('account/wallet.php');
        } catch (Exception $ex) {
            $errors['amount'] = $ex->getMessage();
        }
    }
}

$page = max(1, (int) query('page', 1));
$total = (int) scalar('SELECT COUNT(*) FROM transactions WHERE user_id = ?', array($me['id']), 0);
$p     = paginate($total, 20, $page);
$txs   = transactions_for_user($me['id'], $p['per'], $p['offset']);

$payouts = all('SELECT * FROM payouts WHERE user_id = ? ORDER BY id DESC LIMIT 20', array($me['id']));

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => 'Wallet',
            'sub'   => $cat
                ? 'Earning <strong>' . e(money($cat['price_cents'])) . '</strong> per approved '
                  . 'collection on the ' . e($cat['name']) . ' programme.'
                : 'Your balances appear here once you are enrolled in a programme.',
            'crumb' => 'Wallet',
            'meta'  => array(
                '<span class="chip">' . icon('money', 14) . ' Paid in ' . e(CURRENCY) . '</span>',
                '<span class="chip">Minimum withdrawal ' . e(money($minOut)) . '</span>',
            ),
            'actions' => '<a class="btn btn--sm btn--ghost" href="' . e(url('account/statement.php')) . '">'
                       . icon('print', 15) . ' Statement</a>',
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <div class="balances">
          <div class="balance balance--pending">
            <span class="balance__label">Pending</span>
            <span class="balance__value"><?= e(money($bal['pending'])) ?></span>
            <span class="balance__note">Booked, awaiting collection</span>
          </div>
          <div class="balance balance--available">
            <span class="balance__label">Available</span>
            <span class="balance__value"><?= e(money($bal['available'])) ?></span>
            <span class="balance__note">Ready to withdraw</span>
          </div>
          <div class="balance balance--paid">
            <span class="balance__label">Paid out</span>
            <span class="balance__value"><?= e(money($bal['paid'])) ?></span>
            <span class="balance__note">Already sent to you</span>
          </div>
          <div class="balance balance--lifetime">
            <span class="balance__label">Lifetime</span>
            <span class="balance__value"><?= e(money($bal['lifetime'])) ?></span>
            <span class="balance__note">Total earned with Vexil</span>
          </div>
        </div>

        <div class="grid grid--split" style="--split:1.8fr 1fr;gap:1.4rem;align-items:start;">

          <!-- ------------------------------------------------- ledger -- -->
          <div class="panel">
            <div class="panel__head">
              <h2>Transaction history</h2>
              <span class="muted" style="font-size:.85rem"><?= (int) $total ?> entries</span>
            </div>

            <?php if ($txs): ?>
              <div class="table-wrap">
                <table class="table table--stack">
                  <thead>
                    <tr><th>Date</th><th>Description</th><th>Status</th><th class="num">Amount</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($txs as $t): ?>
                      <tr>
                        <td class="td-date"><?= e(fmt_date($t['created_at'], 'j M Y')) ?></td>
                        <td class="td-main">
                          <span class="table__primary"><?= e($t['description']) ?></span>
                          <?php if ($t['reference']): ?>
                            <span class="table__sub"><?= e($t['reference']) ?></span>
                          <?php endif; ?>
                        </td>
                        <td><?= badge($t['status']) ?></td>
                        <td class="num" style="color:<?= $t['direction'] === 'credit' ? 'var(--ok)' : 'var(--bad)' ?>;font-weight:650">
                          <?= $t['direction'] === 'credit' ? '+' : '&minus;' ?><?= e(money($t['amount_cents'])) ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <?php render_pagination($p, 'wallet.php'); ?>
            <?php else: ?>
              <div class="empty">
                <div class="empty__icon"><?= icon('money', 24) ?></div>
                <h3>No transactions yet</h3>
                <p>Your first credit appears here as soon as a collection session is booked for you.</p>
              </div>
            <?php endif; ?>
          </div>

          <!-- ------------------------------------------- payout request -- -->
          <div>
            <div class="panel mb-2">
              <div class="panel__head"><h2>Request a withdrawal</h2></div>
              <div class="panel__body">
                <?php if ($bal['available'] < $minOut): ?>
                  <div class="callout callout--warn">
                    You need at least <?= e(money($minOut)) ?> available to request a withdrawal.
                    You currently have <?= e(money($bal['available'])) ?>.
                  </div>
                <?php else: ?>
                  <form method="post" data-guard novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="payout">

                    <div class="field">
                      <label class="label" for="amount">Amount to withdraw</label>
                      <div class="input-group input-group--prefix">
                        <span class="input-group__addon"><?= e(CURRENCY) ?></span>
                        <input class="input<?= isset($errors['amount']) ? ' is-invalid' : '' ?>" type="text"
                               id="amount" name="amount" inputmode="decimal"
                               value="<?= e($form['amount'] !== '' ? $form['amount'] : number_format($bal['available'] / 100, 2, '.', '')) ?>">
                      </div>
                      <?php if (isset($errors['amount'])): ?>
                        <span class="error-text"><?= e($errors['amount']) ?></span>
                      <?php else: ?>
                        <span class="hint">Available <?= e(money($bal['available'])) ?>.
                          Minimum <?= e(money($minOut)) ?>.</span>
                      <?php endif; ?>
                    </div>

                    <div class="field">
                      <label class="label" for="method">Payment method</label>
                      <select class="select" id="method" name="method" data-withdraw-method>
                        <option value="bank"<?= $form['method'] === 'bank' ? ' selected' : '' ?>>Bank transfer (direct debit)</option>
                        <option value="mpesa"<?= $form['method'] === 'mpesa' ? ' selected' : '' ?>>M-Pesa</option>
                        <option value="wire"<?= $form['method'] === 'wire' ? ' selected' : '' ?>>International wire</option>
                      </select>
                    </div>

                    <!-- Mirrors the dialog, because this is the page the
                         dialog posts to and the page it falls back to. A
                         validation failure lands here, so the fields that
                         failed have to exist here too. -->
                    <div data-withdraw-pane="mpesa"<?= $form['method'] === 'mpesa' ? '' : ' hidden' ?>>
                      <div class="field">
                        <label class="label" for="destination">M-Pesa number</label>
                        <input class="input<?= isset($errors['destination']) ? ' is-invalid' : '' ?>" type="tel"
                               id="destination" name="destination" value="<?= e($form['destination']) ?>"
                               placeholder="0712 345 678">
                        <?php if (isset($errors['destination'])): ?>
                          <span class="error-text"><?= e($errors['destination']) ?></span>
                        <?php endif; ?>
                      </div>
                    </div>

                    <div data-withdraw-pane="bank"<?= $form['method'] === 'mpesa' ? ' hidden' : '' ?>>
                      <div class="field">
                        <label class="label" for="account_name">Account holder's name</label>
                        <input class="input<?= isset($errors['account_name']) ? ' is-invalid' : '' ?>" type="text"
                               id="account_name" name="account_name" value="<?= e($form['account_name']) ?>"
                               placeholder="As the bank holds it">
                        <?php if (isset($errors['account_name'])): ?>
                          <span class="error-text"><?= e($errors['account_name']) ?></span>
                        <?php else: ?>
                          <span class="hint">A name that does not match the account is the
                            commonest reason a transfer is sent back.</span>
                        <?php endif; ?>
                      </div>

                      <div class="field">
                        <label class="label" for="bank_name">Bank</label>
                        <input class="input<?= isset($errors['bank_name']) ? ' is-invalid' : '' ?>" type="text"
                               id="bank_name" name="bank_name" value="<?= e($form['bank_name']) ?>"
                               placeholder="Equity Bank, KCB, Co-operative Bank...">
                        <?php if (isset($errors['bank_name'])): ?>
                          <span class="error-text"><?= e($errors['bank_name']) ?></span>
                        <?php endif; ?>
                      </div>

                      <div class="grid--split" style="--split:1fr 1fr;display:grid;gap:.9rem">
                        <div class="field">
                          <label class="label" for="account">Account number</label>
                          <input class="input<?= isset($errors['account']) ? ' is-invalid' : '' ?>" type="text"
                                 id="account" name="account" autocomplete="off"
                                 value="<?= e($form['account']) ?>" placeholder="0123456789">
                          <?php if (isset($errors['account'])): ?>
                            <span class="error-text"><?= e($errors['account']) ?></span>
                          <?php endif; ?>
                        </div>
                        <div class="field">
                          <label class="label" for="branch">Branch <span class="muted">(optional)</span></label>
                          <input class="input" type="text" id="branch" name="branch"
                                 value="<?= e($form['branch']) ?>" placeholder="Westlands">
                        </div>
                      </div>

                      <div class="field">
                        <label class="label" for="swift">
                          SWIFT / BIC <span class="muted">(for an international wire)</span>
                        </label>
                        <input class="input<?= isset($errors['swift']) ? ' is-invalid' : '' ?>" type="text"
                               id="swift" name="swift" maxlength="11" value="<?= e($form['swift']) ?>"
                               placeholder="EQBLKENA">
                        <?php if (isset($errors['swift'])): ?>
                          <span class="error-text"><?= e($errors['swift']) ?></span>
                        <?php endif; ?>
                      </div>

                      <p class="hint">
                        <?= icon('lock', 13) ?>
                        Your account number is stored encrypted and is never shown in full again.
                      </p>
                    </div>

                    <button class="btn btn--block" type="submit" data-busy="Requesting...">
                      Request withdrawal
                    </button>
                    <p class="hint mt-1">Processed within three business days. A receipt is emailed
                       when the money leaves us.</p>
                  </form>
                <?php endif; ?>
              </div>
            </div>

            <div class="panel">
              <div class="panel__head"><h2>Withdrawal requests</h2></div>
              <?php if ($payouts): ?>
                <div class="table-wrap">
                  <table class="table table--stack">
                    <thead><tr><th>Reference</th><th class="num">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                      <?php foreach ($payouts as $po): ?>
                        <tr>
                          <td>
                            <span class="table__primary"><code class="mono"><?= e($po['reference']) ?></code></span>
                            <span class="table__sub"><?= e(fmt_date($po['created_at'])) ?> &middot; <?= e(strtoupper($po['method'])) ?></span>
                          </td>
                          <td class="num"><?= e(money($po['amount_cents'])) ?></td>
                          <td><?= badge($po['status']) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php else: ?>
                <div class="empty"><p>No withdrawal requests yet.</p></div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="callout mt-2">
          <strong>How the three balances work.</strong>
          <em>Pending</em> is money reserved for a session that has been booked but not yet collected.
          <em>Available</em> is money from a completed session that cleared the laboratory, which you
          can withdraw now. <em>Paid out</em> is money already sent to you.
        </div>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
