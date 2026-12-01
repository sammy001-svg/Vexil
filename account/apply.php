<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$me        = current_user();
$pageTitle = 'Donor Application';

$categories = categories_active();
if (!$categories) {
    flash('error', 'No donor categories are open at the moment. Please try again later.');
    redirect('account/');
}
if (!can_apply($me)) {
    flash('info', 'You already have an application on file. You can follow its progress here.');
    redirect('account/application.php');
}

$preCat = isset($_SESSION['intended_category']) ? (int) $_SESSION['intended_category'] : 0;

$errors = array();
$form   = array(
    'category_id' => $preCat ?: (int) $categories[0]['id'],
    'height_cm' => '', 'weight_kg' => '', 'blood_type' => '', 'eye_color' => '', 'hair_color' => '',
    'ethnicity' => '', 'education' => '', 'occupation' => '', 'marital_status' => '',
    'tobacco' => 'no', 'alcohol' => 'no', 'medications' => '', 'medical_history' => '',
    'family_history' => '', 'motivation' => '',
);

if (is_post()) {
    csrf_verify();

    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }
    $form['category_id']   = (int) $form['category_id'];
    $form['consent_terms']  = input('consent_terms')  !== '';
    $form['consent_screen'] = input('consent_screen') !== '';

    $chosen = category_find($form['category_id']);
    if (!$chosen || !(int) $chosen['is_active']) {
        $errors['category_id'] = 'Choose one of the donor categories below.';
    }

    if ($form['height_cm'] !== '' && ((int) $form['height_cm'] < 120 || (int) $form['height_cm'] > 230)) {
        $errors['height_cm'] = 'Enter your height in centimetres, between 120 and 230.';
    }
    if ($form['weight_kg'] !== '' && ((int) $form['weight_kg'] < 40 || (int) $form['weight_kg'] > 200)) {
        $errors['weight_kg'] = 'Enter your weight in kilograms, between 40 and 200.';
    }
    if ($form['education'] === '')  { $errors['education']  = 'Select your highest level of education.'; }
    if ($form['occupation'] === '') { $errors['occupation'] = 'Tell us your occupation.'; }
    if (strlen($form['medical_history']) < 3) {
        $errors['medical_history'] = 'Enter your medical history, or write "None" if you have none.';
    }
    if (strlen($form['family_history']) < 3) {
        $errors['family_history'] = 'Enter your family medical history, or write "None known".';
    }
    if (!$form['consent_terms'])  { $errors['consent_terms']  = 'You must accept the donor terms to apply.'; }
    if (!$form['consent_screen']) { $errors['consent_screen'] = 'Screening consent is required for every category.'; }

    if (!$errors) {
        try {
            $picked = category_find($form['category_id']);
            $fee    = fee_required_for($picked) ? category_fee_kes($picked) : 0;

            if ($fee > 0) {
                // Paid package: hold the application until the fee settles.
                $appId = application_create($me['id'], $form['category_id'], $form, 'awaiting_payment');
                $payId = payment_create($me['id'], $form['category_id'], $appId, $fee, $me['phone']);
                update_row('applications', array('payment_id' => $payId), 'id = ?', array($appId));
                fee_due_announce($payId);
                unset($_SESSION['intended_category']);

                $created = payment_find($payId);
                flash('info', '<strong>One step left.</strong> The ' . e($picked['name'])
                    . ' programme carries a one-off registration fee of ' . e(kes($fee))
                    . '. Pay it below and your application goes straight to our clinical team.');
                redirect('account/payment.php?ref=' . urlencode($created['reference']));
            }

            application_create($me['id'], $form['category_id'], $form);
            unset($_SESSION['intended_category']);

            flash('success', '<strong>Application submitted.</strong> Our clinical team will review '
                . 'it within three to five business days and email you the decision. '
                . 'A confirmation has been sent to ' . e($me['email']) . '.');
            redirect('account/application.php');

        } catch (Exception $ex) {
            error_log('Vexil application failed: ' . $ex->getMessage());
            $errors['form'] = 'We could not save your application. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="portal">
  <div class="wrap">
    <div class="portal-grid">
      <?php require __DIR__ . '/../includes/account-nav.php'; ?>

      <div>
        <?php
        $phead = array(
            'title' => 'Donor application',
            'sub'   => 'Choose your package, then tell us about your health. Everything here is '
                     . 'verified during screening, so please answer accurately.',
            'crumb' => 'Apply',
            'meta'  => array(
                '<span class="chip">' . icon('clock', 14) . ' About five minutes</span>',
                '<span class="chip">' . icon('shield', 14) . ' Reviewed by clinicians</span>',
                '<span class="chip">Decision in 3-5 business days</span>',
            ),
        );
        require __DIR__ . '/../includes/account-head.php';
        ?>

        <div class="alert-stack"><?php render_flashes(); ?></div>

        <?php if ($errors): ?>
          <div class="alert alert--error">
            <strong>Please check the highlighted fields.</strong>
            <?= isset($errors['form']) ? ' ' . e($errors['form']) : '' ?>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('account/apply.php')) ?>" data-guard novalidate>
          <?= csrf_field() ?>

          <!-- ------------------------------------------- category selection -- -->
          <div class="panel mb-2">
            <div class="panel__head">
              <h2>1. Choose your category</h2>
              <span class="muted" style="font-size:.86rem">
                Applying for <strong data-selected-name><?= e($categories[0]['name']) ?></strong>
                at <strong data-selected-rate></strong>
              </span>
            </div>
            <div class="panel__body">
              <?php if (isset($errors['category_id'])): ?>
                <span class="error-text mb-2"><?= e($errors['category_id']) ?></span>
              <?php endif; ?>

              <div class="stack">
                <?php foreach ($categories as $c): ?>
                  <label class="option-card">
                    <input type="radio" name="category_id" value="<?= (int) $c['id'] ?>"
                           data-price="<?= e(money_short($c['price_cents'])) ?> per approved collection"
                           data-name="<?= e($c['name']) ?>"
                           <?= (int) $form['category_id'] === (int) $c['id'] ? ' checked' : '' ?>>
                    <span class="option-card__inner">
                      <span class="option-card__row">
                        <span class="option-card__name"><?= e($c['name']) ?></span>
                        <span class="option-card__price"><?= e(money_short($c['price_cents'])) ?>
                          <span style="font-size:.78rem;font-weight:500;color:var(--muted)">/ collection</span>
                        </span>
                      </span>
                      <span class="option-card__desc"><?= e($c['tagline']) ?></span>
                      <span class="option-card__meta">
                        <span class="chip"><?= e($c['screening_level']) ?></span>
                        <span class="chip">Up to <?= (int) $c['monthly_cap'] ?> sessions / month</span>
                        <?php $cFee = category_fee_kes($c); ?>
                        <?php if (setting('fee_required', '1') === '1' && $cFee > 0): ?>
                          <span class="chip" style="border-color:var(--warn);color:var(--warn)">
                            <?= e(kes($cFee)) ?> registration fee
                          </span>
                        <?php else: ?>
                          <span class="chip" style="border-color:#C6E3D2;color:var(--ok)">No registration fee</span>
                        <?php endif; ?>
                      </span>
                    </span>
                  </label>
                <?php endforeach; ?>
              </div>

              <?php if (setting('fee_required', '1') === '1'): ?>
                <div class="callout callout--warn mt-2">
                  <strong>Each programme carries a one-off registration fee</strong>, shown on the
                  card above and payable by M-Pesa in Kenyan shillings. You pay it after you
                  submit this form, and your application only reaches our clinical team once it
                  has been received. It is separate from your compensation, which is paid to you
                  in US dollars for every approved collection.
                </div>
              <?php endif; ?>

              <p class="hint mt-2">
                Unsure? Choose Standard. If your screening results qualify you for a higher tier,
                your coordinator will offer the upgrade before your first session.
                <a href="<?= e(url('categories.php')) ?>" target="_blank" rel="noopener">Compare categories</a>.
              </p>
            </div>
          </div>

          <!-- --------------------------------------------- physical profile -- -->
          <div class="panel mb-2">
            <div class="panel__head"><h2>2. Physical profile</h2></div>
            <div class="panel__body">
              <div class="form-grid">
                <div class="field">
                  <label class="label" for="height_cm">Height (cm)</label>
                  <input class="input<?= isset($errors['height_cm']) ? ' is-invalid' : '' ?>" type="number"
                         id="height_cm" name="height_cm" value="<?= e($form['height_cm']) ?>"
                         min="120" max="230" placeholder="178">
                  <?php if (isset($errors['height_cm'])): ?><span class="error-text"><?= e($errors['height_cm']) ?></span><?php endif; ?>
                </div>

                <div class="field">
                  <label class="label" for="weight_kg">Weight (kg)</label>
                  <input class="input<?= isset($errors['weight_kg']) ? ' is-invalid' : '' ?>" type="number"
                         id="weight_kg" name="weight_kg" value="<?= e($form['weight_kg']) ?>"
                         min="40" max="200" placeholder="76">
                  <?php if (isset($errors['weight_kg'])): ?><span class="error-text"><?= e($errors['weight_kg']) ?></span><?php endif; ?>
                </div>

                <div class="field">
                  <label class="label" for="blood_type">Blood type</label>
                  <select class="select" id="blood_type" name="blood_type">
                    <option value="">I do not know</option>
                    <?php foreach (array('O+','O-','A+','A-','B+','B-','AB+','AB-') as $b): ?>
                      <option value="<?= e($b) ?>"<?= $form['blood_type'] === $b ? ' selected' : '' ?>><?= e($b) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="field">
                  <label class="label" for="eye_color">Eye colour</label>
                  <select class="select" id="eye_color" name="eye_color">
                    <option value="">Select...</option>
                    <?php foreach (array('Brown','Dark brown','Hazel','Green','Blue','Grey') as $v): ?>
                      <option value="<?= e($v) ?>"<?= $form['eye_color'] === $v ? ' selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="field">
                  <label class="label" for="hair_color">Hair colour</label>
                  <select class="select" id="hair_color" name="hair_color">
                    <option value="">Select...</option>
                    <?php foreach (array('Black','Dark brown','Brown','Light brown','Blonde','Red','Grey') as $v): ?>
                      <option value="<?= e($v) ?>"<?= $form['hair_color'] === $v ? ' selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="field">
                  <label class="label" for="ethnicity">Ethnic background</label>
                  <input class="input" type="text" id="ethnicity" name="ethnicity"
                         value="<?= e($form['ethnicity']) ?>" placeholder="e.g. Kenyan, Luo">
                </div>
              </div>
            </div>
          </div>

          <!-- ----------------------------------------- education and habits -- -->
          <div class="panel mb-2">
            <div class="panel__head"><h2>3. Background and lifestyle</h2></div>
            <div class="panel__body">
              <div class="form-grid">
                <div class="field">
                  <label class="label" for="education">Highest education <span class="req">*</span></label>
                  <select class="select<?= isset($errors['education']) ? ' is-invalid' : '' ?>"
                          id="education" name="education" required>
                    <option value="">Select...</option>
                    <?php foreach (array('Secondary school','Certificate','Diploma','Bachelor degree',
                                         'Master degree','Doctorate','Professional qualification') as $v): ?>
                      <option value="<?= e($v) ?>"<?= $form['education'] === $v ? ' selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?php if (isset($errors['education'])): ?><span class="error-text"><?= e($errors['education']) ?></span><?php endif; ?>
                </div>

                <div class="field">
                  <label class="label" for="occupation">Occupation <span class="req">*</span></label>
                  <input class="input<?= isset($errors['occupation']) ? ' is-invalid' : '' ?>" type="text"
                         id="occupation" name="occupation" value="<?= e($form['occupation']) ?>" required
                         placeholder="e.g. Software developer">
                  <?php if (isset($errors['occupation'])): ?><span class="error-text"><?= e($errors['occupation']) ?></span><?php endif; ?>
                </div>

                <div class="field">
                  <label class="label" for="marital_status">Marital status</label>
                  <select class="select" id="marital_status" name="marital_status">
                    <option value="">Select...</option>
                    <?php foreach (array('Single','Married','Divorced','Widowed','In a partnership') as $v): ?>
                      <option value="<?= e($v) ?>"<?= $form['marital_status'] === $v ? ' selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="field">
                  <label class="label" for="tobacco">Tobacco use</label>
                  <select class="select" id="tobacco" name="tobacco">
                    <option value="no"<?= $form['tobacco'] === 'no' ? ' selected' : '' ?>>Never / not in the last 6 months</option>
                    <option value="occasional"<?= $form['tobacco'] === 'occasional' ? ' selected' : '' ?>>Occasionally</option>
                    <option value="yes"<?= $form['tobacco'] === 'yes' ? ' selected' : '' ?>>Regularly</option>
                  </select>
                  <span class="hint">Tobacco use in the last 6 months disqualifies all tiers.</span>
                </div>

                <div class="field">
                  <label class="label" for="alcohol">Alcohol use</label>
                  <select class="select" id="alcohol" name="alcohol">
                    <option value="no"<?= $form['alcohol'] === 'no' ? ' selected' : '' ?>>None</option>
                    <option value="occasional"<?= $form['alcohol'] === 'occasional' ? ' selected' : '' ?>>Occasionally</option>
                    <option value="yes"<?= $form['alcohol'] === 'yes' ? ' selected' : '' ?>>Regularly</option>
                  </select>
                </div>
              </div>
            </div>
          </div>

          <!-- --------------------------------------------- medical history -- -->
          <div class="panel mb-2">
            <div class="panel__head"><h2>4. Medical history</h2></div>
            <div class="panel__body">
              <div class="callout callout--warn mb-2">
                Answer honestly. Everything here is checked during screening, and a material
                inaccuracy ends your enrolment.
              </div>

              <div class="field">
                <label class="label" for="medications">Current medications</label>
                <textarea class="textarea" id="medications" name="medications" rows="3"
                          placeholder="List anything you take regularly, or write None."><?= e($form['medications']) ?></textarea>
              </div>

              <div class="field">
                <label class="label" for="medical_history">Your medical history <span class="req">*</span></label>
                <textarea class="textarea<?= isset($errors['medical_history']) ? ' is-invalid' : '' ?>"
                          id="medical_history" name="medical_history" rows="4" required
                          placeholder="Surgeries, chronic conditions, allergies, hospital admissions. Write None if there are none."><?= e($form['medical_history']) ?></textarea>
                <?php if (isset($errors['medical_history'])): ?><span class="error-text"><?= e($errors['medical_history']) ?></span><?php endif; ?>
              </div>

              <div class="field">
                <label class="label" for="family_history">Family medical history <span class="req">*</span></label>
                <textarea class="textarea<?= isset($errors['family_history']) ? ' is-invalid' : '' ?>"
                          id="family_history" name="family_history" rows="4" required
                          placeholder="Conditions in parents, grandparents and siblings: diabetes, heart disease, cancers, inherited conditions. Write None known if unsure."><?= e($form['family_history']) ?></textarea>
                <?php if (isset($errors['family_history'])): ?><span class="error-text"><?= e($errors['family_history']) ?></span><?php endif; ?>
              </div>

              <div class="field">
                <label class="label" for="motivation">Why do you want to join the programme?</label>
                <textarea class="textarea" id="motivation" name="motivation" rows="3"
                          placeholder="Optional, but it helps our reviewers."><?= e($form['motivation']) ?></textarea>
              </div>
            </div>
          </div>

          <!-- --------------------------------------------------- consents -- -->
          <div class="panel mb-2">
            <div class="panel__head"><h2>5. Consent</h2></div>
            <div class="panel__body">
              <label class="check">
                <input type="checkbox" name="consent_terms" value="1"
                       <?= !empty($form['consent_terms']) ? ' checked' : '' ?>>
                <span>I have read and accept the
                  <a href="<?= e(url('terms.php')) ?>" target="_blank" rel="noopener">donor terms</a>,
                  including the provisions on compensation and on parental rights.
                  <span class="req">*</span></span>
              </label>
              <?php if (isset($errors['consent_terms'])): ?><span class="error-text"><?= e($errors['consent_terms']) ?></span><?php endif; ?>

              <label class="check mt-1">
                <input type="checkbox" name="consent_screen" value="1"
                       <?= !empty($form['consent_screen']) ? ' checked' : '' ?>>
                <span>I consent to the clinical and laboratory screening required for the category
                  I selected, and I understand the results will be shared with me.
                  <span class="req">*</span></span>
              </label>
              <?php if (isset($errors['consent_screen'])): ?><span class="error-text"><?= e($errors['consent_screen']) ?></span><?php endif; ?>

              <p class="hint mt-2">
                Submitting this form does not create an obligation. You may withdraw at any time
                before your first collection session.
              </p>
            </div>
          </div>

          <div class="btn-row btn-row--end">
            <a class="btn btn--ghost" href="<?= e(url('account/')) ?>">Cancel</a>
            <button class="btn btn--lg" type="submit" data-busy="Submitting...">Submit my application</button>
          </div>
        </form>

      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
