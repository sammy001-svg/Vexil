<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$id  = (int) query('id', 0);
$app = $id ? application_find($id) : null;

if (!$app) {
    require_once __DIR__ . '/_header.php';
    echo '<div class="panel"><div class="empty"><h3>Application not found</h3>'
       . '<p>It may have been removed.</p><p class="mt-2">'
       . '<a class="btn btn--sm" href="' . e(url('admin/applications.php')) . '">Back to applications</a>'
       . '</p></div></div>';
    require_once __DIR__ . '/_footer.php';
    exit;
}

// --------------------------------------------------------------- actions ---
if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');

    try {
        if ($action === 'approve') {
            $date = input('session_date');
            $time = input('session_time');

            if ($date === '' || !strtotime($date)) {
                throw new RuntimeException('Choose the collection date before approving.');
            }
            if (strtotime($date) < strtotime(date('Y-m-d'))) {
                throw new RuntimeException('The collection date cannot be in the past.');
            }

            application_approve($id, date('Y-m-d', strtotime($date)), $time, array(
                'facility'     => input('facility'),
                'city'         => input('city'),
                'country'      => input('country'),
                'instructions' => input('instructions'),
                'notes'        => input('notes'),
                'credit'       => input('credit') !== '',
            ));

            flash('success', '<strong>Approved.</strong> ' . e($app['full_name'])
                . ' is enrolled in the ' . e($app['category_name']) . ' programme, scheduled for '
                . e(fmt_date_long($date)) . '. The approval email with the date and the balance '
                . 'has been sent to ' . e($app['email']) . '.');
            redirect('admin/application.php?id=' . $id);

        } elseif ($action === 'reject') {
            $reason = input('reject_reason');
            if (strlen($reason) < 10) {
                throw new RuntimeException('Give the donor a reason of at least a sentence.');
            }
            application_reject($id, $reason);
            flash('success', 'Application declined and the donor has been emailed.');
            redirect('admin/application.php?id=' . $id);

        } elseif ($action === 'review') {
            application_mark_review($id);
            flash('success', 'Marked as under review.');
            redirect('admin/application.php?id=' . $id);

        } elseif ($action === 'note') {
            update_row('applications', array('admin_notes' => input('admin_notes')),
                'id = ?', array($id));
            audit('application.note', 'application', $id);
            flash('success', 'Internal note saved.');
            redirect('admin/application.php?id=' . $id);
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
        redirect('admin/application.php?id=' . $id);
    }
}

$pageTitle    = 'Application ' . $app['reference'];
$pageSubtitle = $app['full_name'] . ' - ' . $app['category_name'];

require_once __DIR__ . '/_header.php';

$bal        = balances($app['user_id']);
$feePayment = payment_for_application($id);
$sessions   = appointments_for_user($app['user_id'], 10);
$reviewer  = $app['reviewed_by'] ? one('SELECT full_name FROM users WHERE id = ?', array($app['reviewed_by'])) : null;
$age       = age_from_dob($app['dob']);
$isOpen    = in_array($app['status'], array('pending', 'under_review'), true);
$defaultDate = date('Y-m-d', strtotime('+10 days'));
?>

<div class="toolbar">
  <div>
    <a href="<?= e(url('admin/applications.php')) ?>" style="font-size:.88rem">&larr; All applications</a>
    <h2 style="margin-top:.3rem">
      <?= e($app['full_name']) ?> <?= badge($app['status']) ?>
    </h2>
    <div class="muted" style="font-size:.88rem">
      Reference <code class="mono"><?= e($app['reference']) ?></code> &middot;
      submitted <?= e(fmt_date($app['created_at'], 'j F Y')) ?>
      <?php if ($reviewer): ?>
        &middot; reviewed by <?= e($reviewer['full_name']) ?> on <?= e(fmt_date($app['reviewed_at'])) ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="btn-row">
    <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/donor.php?id=' . (int) $app['user_id'])) ?>">
      Open donor record
    </a>
    <?php if ($isOpen && $app['status'] === 'pending'): ?>
      <form method="post" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="review">
        <button class="btn btn--outline btn--sm" type="submit">Mark under review</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="admin-cols">

  <!-- =============================================== left: the application -->
  <div>
    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head">
        <h2>Donor details</h2>
        <span class="muted" style="font-size:.85rem"><?= e($app['username']) ?></span>
      </div>
      <div class="panel__body">
        <div class="grid grid--2">
          <dl class="definition">
            <dt>Full name</dt><dd><?= e($app['full_name']) ?></dd>
            <dt>Email</dt><dd><a href="mailto:<?= e($app['email']) ?>"><?= e($app['email']) ?></a></dd>
            <dt>Telephone</dt><dd><?= e($app['phone'] ?: '--') ?></dd>
            <dt>Date of birth</dt><dd><?= e(fmt_date($app['dob'], 'j F Y')) ?><?= $age !== null ? ' (' . $age . ')' : '' ?></dd>
            <dt>Location</dt><dd><?= e(trim(($app['city'] ?: '') . ', ' . ($app['country'] ?: ''), ', ')) ?></dd>
          </dl>
          <dl class="definition">
            <dt>Height</dt><dd><?= $app['height_cm'] ? (int) $app['height_cm'] . ' cm' : '--' ?></dd>
            <dt>Weight</dt><dd><?= $app['weight_kg'] ? (int) $app['weight_kg'] . ' kg' : '--' ?></dd>
            <dt>Blood type</dt><dd><?= e($app['blood_type'] ?: 'Unknown') ?></dd>
            <dt>Eye / hair</dt><dd><?= e($app['eye_color'] ?: '--') ?> / <?= e($app['hair_color'] ?: '--') ?></dd>
            <dt>Ethnicity</dt><dd><?= e($app['ethnicity'] ?: '--') ?></dd>
          </dl>
        </div>

        <hr>

        <div class="grid grid--2">
          <dl class="definition">
            <dt>Education</dt><dd><?= e($app['education'] ?: '--') ?></dd>
            <dt>Occupation</dt><dd><?= e($app['occupation'] ?: '--') ?></dd>
            <dt>Marital status</dt><dd><?= e($app['marital_status'] ?: '--') ?></dd>
          </dl>
          <dl class="definition">
            <dt>Tobacco</dt>
            <dd><?= $app['tobacco'] === 'no' ? badge('approved', 'None') : badge('rejected', ucfirst($app['tobacco'])) ?></dd>
            <dt>Alcohol</dt><dd><?= e(ucfirst($app['alcohol'])) ?></dd>
            <dt>Consents</dt>
            <dd>
              <?= (int) $app['consent_terms']  ? badge('approved', 'Terms') : badge('rejected', 'Terms missing') ?>
              <?= (int) $app['consent_screen'] ? badge('approved', 'Screening') : badge('rejected', 'Screening missing') ?>
            </dd>
          </dl>
        </div>
      </div>
    </div>

    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head"><h2>Health declarations</h2></div>
      <div class="panel__body">
        <h4>Current medications</h4>
        <p class="muted"><?= $app['medications'] ? nl2br(e($app['medications'])) : 'None declared' ?></p>
        <h4 class="mt-2">Personal medical history</h4>
        <p class="muted"><?= nl2br(e($app['medical_history'])) ?></p>
        <h4 class="mt-2">Family medical history</h4>
        <p class="muted"><?= nl2br(e($app['family_history'])) ?></p>
        <?php if ($app['motivation']): ?>
          <h4 class="mt-2">Motivation</h4>
          <p class="muted"><?= nl2br(e($app['motivation'])) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <div class="panel">
      <div class="panel__head"><h2>Internal notes</h2></div>
      <div class="panel__body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="note">
          <div class="field">
            <label class="label" for="admin_notes">Visible to staff only</label>
            <textarea class="textarea" id="admin_notes" name="admin_notes" rows="4"
                      placeholder="Screening results, follow-up calls, anything the next reviewer should know."><?= e($app['admin_notes']) ?></textarea>
          </div>
          <button class="btn btn--ghost btn--sm" type="submit">Save note</button>
        </form>
      </div>
    </div>
  </div>

  <!-- ============================================== right: the decision -->
  <div>

    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head"><h2>Category applied for</h2></div>
      <div class="panel__body">
        <h3 style="margin-bottom:.2rem"><?= e($app['category_name']) ?></h3>
        <div style="font-size:1.9rem;font-weight:750;color:var(--navy);line-height:1.2">
          <?= e(money($app['price_cents'])) ?>
        </div>
        <p class="muted" style="font-size:.86rem">per approved collection &middot;
           up to <?= (int) $app['monthly_cap'] ?> sessions a month</p>
        <div class="chip"><?= e($app['screening_level']) ?></div>

        <hr>
        <dl class="definition">
          <dt>Registration fee</dt>
          <dd>
            <?php if (!$feePayment): ?>
              <span class="muted">none charged</span>
            <?php else: ?>
              <?= e(kes($feePayment['amount_kes'])) ?> <?= badge($feePayment['status']) ?>
            <?php endif; ?>
          </dd>
          <?php if ($feePayment && $feePayment['mpesa_receipt']): ?>
            <dt>M-Pesa receipt</dt><dd><code class="mono"><?= e($feePayment['mpesa_receipt']) ?></code></dd>
          <?php endif; ?>
          <dt>Pending balance</dt><dd><?= e(money($bal['pending'])) ?></dd>
          <dt>Available</dt><dd><?= e(money($bal['available'])) ?></dd>
          <dt>Lifetime</dt><dd><?= e(money($bal['lifetime'])) ?></dd>
        </dl>

        <?php if ($feePayment && $feePayment['status'] !== 'paid'): ?>
          <div class="callout callout--warn mt-2">
            <strong>This applicant has not paid yet.</strong> Their application is held out of the
            review queue until the fee settles.
            <div class="mt-1"><a href="<?= e(url('admin/payments.php?q=' . urlencode($feePayment['reference']))) ?>">
              Open the payment record
            </a></div>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($isOpen): ?>

      <!-- ------------------------------------------------------ approve -- -->
      <div class="decision" style="margin-bottom:1.4rem">
        <h3>Approve and schedule</h3>
        <p class="muted">
          Approving enrols the donor, books the collection session, credits
          <strong><?= e(money($app['price_cents'])) ?></strong> as a pending balance, and emails
          the donor with the date and the balance.
        </p>

        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="approve">

          <div class="form-grid" style="gap:.9rem">
            <div class="field">
              <label class="label" for="session_date">Collection date <span class="req">*</span></label>
              <input class="input" type="date" id="session_date" name="session_date"
                     value="<?= e($defaultDate) ?>" min="<?= e(date('Y-m-d')) ?>" required>
              <span class="hint">You decide this date. The donor cannot change it themselves.</span>
            </div>

            <div class="field">
              <label class="label" for="session_time">Time (EAT)</label>
              <input class="input" type="time" id="session_time" name="session_time" value="09:00">
            </div>

            <div class="field field--full">
              <label class="label" for="facility">Facility</label>
              <input class="input" type="text" id="facility" name="facility"
                     value="<?= e(setting('collection_facility', 'Vexil Andrology Suite')) ?>">
            </div>

            <div class="field">
              <label class="label" for="city">City</label>
              <input class="input" type="text" id="city" name="city"
                     value="<?= e(setting('collection_city', 'Nairobi')) ?>">
            </div>

            <div class="field">
              <label class="label" for="country">Country</label>
              <input class="input" type="text" id="country" name="country"
                     value="<?= e(setting('collection_country', 'Kenya')) ?>">
            </div>

            <div class="field field--full">
              <label class="label" for="instructions">Note to the donor (optional)</label>
              <textarea class="textarea" id="instructions" name="instructions" rows="3"
                        placeholder="Included in the approval email and shown on their dashboard."></textarea>
            </div>
          </div>

          <label class="check">
            <input type="checkbox" name="credit" value="1" checked>
            <span>Credit <?= e(money($app['price_cents'])) ?> to the donor as a pending balance</span>
          </label>

          <button class="btn btn--ok btn--block mt-1" type="submit"
                  data-busy="Approving and emailing..."
                  data-confirm="Approve this application, schedule the session and email the donor?">
            Approve, schedule and notify
          </button>
        </form>
      </div>

      <!-- ------------------------------------------------------- reject -- -->
      <div class="decision decision--reject">
        <h3>Decline</h3>
        <p class="muted">The donor is emailed your reason. Write something they can act on.</p>
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reject">
          <div class="field">
            <label class="label" for="reject_reason">Reason sent to the donor <span class="req">*</span></label>
            <textarea class="textarea" id="reject_reason" name="reject_reason" rows="4" required
                      placeholder="For example: semen parameters were below the Premium threshold on both assessments. You may reapply to the Standard programme."></textarea>
          </div>
          <button class="btn btn--danger btn--block" type="submit"
                  data-busy="Sending..."
                  data-confirm="Decline this application and email the donor?">
            Decline and notify
          </button>
        </form>
      </div>

    <?php else: ?>

      <div class="panel" style="margin-bottom:1.4rem">
        <div class="panel__head"><h2>Decision</h2></div>
        <div class="panel__body">
          <p><strong>Status:</strong> <?= badge($app['status']) ?></p>
          <?php if ($app['reject_reason']): ?>
            <h4 class="mt-2">Reason given to the donor</h4>
            <p class="muted"><?= nl2br(e($app['reject_reason'])) ?></p>
          <?php endif; ?>
          <?php if ($app['status'] === 'approved'): ?>
            <p class="muted">Manage this donor's sessions and balance from the donor record.</p>
            <a class="btn btn--sm" href="<?= e(url('admin/donor.php?id=' . (int) $app['user_id'])) ?>">
              Open donor record
            </a>
          <?php endif; ?>
        </div>
      </div>

    <?php endif; ?>

    <?php if ($sessions): ?>
      <div class="panel">
        <div class="panel__head"><h2>Sessions</h2></div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Date</th><th>Status</th><th class="num">Amount</th></tr></thead>
            <tbody>
              <?php foreach ($sessions as $s): ?>
                <tr>
                  <td><?= e(fmt_date($s['session_date'])) ?></td>
                  <td><?= badge($s['status']) ?></td>
                  <td class="num"><?= $s['amount_cents'] !== null ? e(money($s['amount_cents'])) : '--' ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

  </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
