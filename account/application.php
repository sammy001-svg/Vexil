<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'My Application';
$app       = application_latest($me['id']);

// Withdraw an application that is still open.
if (is_post() && input('action') === 'withdraw' && $app
    && in_array($app['status'], array('awaiting_payment', 'pending', 'under_review'), true)) {
    csrf_verify();
    update_row('applications', array(
        'status'     => 'withdrawn',
        'updated_at' => gmdate('Y-m-d H:i:s'),
    ), 'id = ? AND user_id = ?', array((int) $app['id'], (int) $me['id']));
    update_row('users', array('donor_status' => 'none', 'must_apply' => 1), 'id = ?', array((int) $me['id']));
    audit('application.withdraw', 'application', $app['id']);
    flash('info', 'Your application has been withdrawn. You can apply again whenever you are ready.');
    redirect('account/application.php');
}

$history = $app ? all(
    'SELECT a.*, c.name AS category_name FROM applications a
       JOIN categories c ON c.id = a.category_id
      WHERE a.user_id = ? ORDER BY a.id DESC', array($me['id'])) : array();

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => 'My application',
            'sub'   => 'Current status, the package you applied for and what you told us.',
            'crumb' => 'Application',
            'meta'  => $app ? array_filter(array(
                '<span class="chip">' . icon('doc', 14) . ' ' . e($app['reference']) . '</span>',
                '<span class="chip">' . e($app['category_name']) . '</span>',
                '<span class="chip">Submitted ' . e(fmt_date($app['created_at'])) . '</span>',
                badge($app['status']),
            )) : array(),
            'actions' => can_apply($me)
                ? '<a class="btn btn--sm" href="' . e(url('account/apply.php')) . '">'
                  . ($app ? 'Apply again' : 'Start an application') . '</a>'
                : '',
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <?php if (!$app): ?>
          <div class="panel">
            <div class="empty">
              <div class="empty__icon"><?= icon('doc', 24) ?></div>
              <h3>You have not applied yet</h3>
              <p>Choose a donor category and complete the health questionnaire. It takes about five
                 minutes, and our clinical team responds within three to five business days.</p>
              <div class="btn-row mt-2" style="justify-content:center">
                <a class="btn" href="<?= e(url('account/apply.php')) ?>">Apply to become a donor</a>
                <a class="btn btn--ghost" href="<?= e(url('categories.php')) ?>">Compare categories</a>
              </div>
            </div>
          </div>

        <?php else: ?>

          <?php /* ------------------------------------------- status banner -- */ ?>
          <?php if ($app['status'] === 'approved'): ?>
            <div class="alert alert--success">
              <strong>Approved.</strong> You are enrolled in the <?= e($app['category_name']) ?>
              programme at <?= e(money($app['price_cents'])) ?> per approved collection.
              Your collection dates appear under
              <a href="<?= e(url('account/sessions.php')) ?>">Collection Dates</a>.
            </div>
          <?php elseif ($app['status'] === 'rejected'): ?>
            <div class="alert alert--error">
              <strong>Not approved.</strong>
              <?= $app['reject_reason'] ? ' ' . nl2br(e($app['reject_reason'])) : '' ?>
              <div class="mt-1">You may apply again, including for a different category.</div>
            </div>
          <?php elseif ($app['status'] === 'withdrawn'): ?>
            <div class="alert alert--warning"><strong>Withdrawn.</strong> This application was withdrawn by you.</div>
          <?php elseif ($app['status'] === 'awaiting_payment'):
            $duePayment = payment_for_application($app['id']); ?>
            <div class="alert alert--warning">
              <strong>Waiting on your registration fee.</strong>
              This application has not reached our clinical team yet. It is released for review as
              soon as your one-off fee of
              <?= e(kes($duePayment ? $duePayment['amount_kes'] : $app['fee_kes'])) ?> is received.
              <div class="mt-1">
                <a href="<?= e(url('account/payment.php'
                    . ($duePayment ? '?ref=' . urlencode($duePayment['reference']) : ''))) ?>">
                  Pay now by M-Pesa
                </a>
              </div>
            </div>
          <?php else: ?>
            <div class="alert alert--info">
              <strong>Status: <?= e(ucwords(str_replace('_', ' ', $app['status']))) ?>.</strong>
              Decisions normally take three to five business days. We will email
              <?= e($me['email']) ?> as soon as yours is made.
            </div>
          <?php endif; ?>

          <div class="grid grid--split" style="--split:1fr 1fr;gap:1.4rem;align-items:start;">

            <div class="panel">
              <div class="panel__head">
                <h2>Application summary</h2>
                <?= badge($app['status']) ?>
              </div>
              <div class="panel__body">
                <dl class="definition">
                  <dt>Reference</dt><dd><code class="mono"><?= e($app['reference']) ?></code></dd>
                  <dt>Category</dt><dd><?= e($app['category_name']) ?></dd>
                  <dt>Rate per collection</dt><dd><?= e(money($app['price_cents'])) ?></dd>
                  <dt>Screening level</dt><dd><?= e($app['screening_level']) ?></dd>
                  <dt>Submitted</dt><dd><?= e(fmt_date($app['created_at'], 'j F Y')) ?></dd>
                  <?php if ($app['reviewed_at']): ?>
                    <dt>Reviewed</dt><dd><?= e(fmt_date($app['reviewed_at'], 'j F Y')) ?></dd>
                  <?php endif; ?>
                </dl>

                <?php if (in_array($app['status'], array('awaiting_payment', 'pending', 'under_review'), true)): ?>
                  <form method="post" class="mt-2"
                        onsubmit="return confirm('Withdraw this application? You can apply again later.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="withdraw">
                    <button class="btn btn--ghost btn--sm" type="submit">Withdraw this application</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>

            <div class="panel">
              <div class="panel__head"><h2>What you told us</h2></div>
              <div class="panel__body">
                <dl class="definition">
                  <dt>Height</dt><dd><?= $app['height_cm'] ? (int) $app['height_cm'] . ' cm' : '&mdash;' ?></dd>
                  <dt>Weight</dt><dd><?= $app['weight_kg'] ? (int) $app['weight_kg'] . ' kg' : '&mdash;' ?></dd>
                  <dt>Blood type</dt><dd><?= $app['blood_type'] ? e($app['blood_type']) : 'Unknown' ?></dd>
                  <dt>Eye / hair</dt>
                  <dd><?= e($app['eye_color'] ?: '--') ?> / <?= e($app['hair_color'] ?: '--') ?></dd>
                  <dt>Education</dt><dd><?= e($app['education'] ?: '--') ?></dd>
                  <dt>Occupation</dt><dd><?= e($app['occupation'] ?: '--') ?></dd>
                  <dt>Tobacco</dt><dd><?= e(ucfirst($app['tobacco'])) ?></dd>
                  <dt>Alcohol</dt><dd><?= e(ucfirst($app['alcohol'])) ?></dd>
                </dl>
              </div>
            </div>
          </div>

          <div class="panel mt-2">
            <div class="panel__head"><h2>Health declarations</h2></div>
            <div class="panel__body">
              <h4>Current medications</h4>
              <p class="muted"><?= $app['medications'] ? nl2br(e($app['medications'])) : 'None declared' ?></p>
              <h4 class="mt-2">Medical history</h4>
              <p class="muted"><?= nl2br(e($app['medical_history'])) ?></p>
              <h4 class="mt-2">Family medical history</h4>
              <p class="muted"><?= nl2br(e($app['family_history'])) ?></p>
              <?php if ($app['motivation']): ?>
                <h4 class="mt-2">Your motivation</h4>
                <p class="muted"><?= nl2br(e($app['motivation'])) ?></p>
              <?php endif; ?>
            </div>
            <div class="panel__foot muted">
              Something here is wrong or out of date?
              <a href="<?= e(url('contact.php')) ?>">Tell us</a> rather than leaving it &mdash;
              inaccurate declarations end enrolments.
            </div>
          </div>

          <?php if (count($history) > 1): ?>
            <div class="panel mt-2">
              <div class="panel__head"><h2>Previous applications</h2></div>
              <div class="table-wrap">
                <table class="table table--stack">
                  <thead><tr><th>Reference</th><th>Category</th><th>Submitted</th><th>Status</th></tr></thead>
                  <tbody>
                    <?php foreach (array_slice($history, 1) as $h): ?>
                      <tr>
                        <td><code class="mono"><?= e($h['reference']) ?></code></td>
                        <td><?= e($h['category_name']) ?></td>
                        <td><?= e(fmt_date($h['created_at'])) ?></td>
                        <td><?= badge($h['status']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          <?php endif; ?>

        <?php endif; ?>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
