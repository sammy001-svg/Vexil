<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Settings';
$pageSubtitle = 'Company details, collection suite and programme rules';

$fields = array(
    'Company' => array(
        'site_name'        => array('Site name', 'text'),
        'site_tagline'     => array('Tagline', 'text'),
        'contact_email'    => array('Contact email', 'email'),
        'contact_phone_us' => array('United States telephone', 'text'),
        'contact_phone_ke' => array('Kenya telephone', 'text'),
        'address_us'       => array('United States address', 'textarea'),
        'address_ke'       => array('Kenya address', 'textarea'),
    ),
    'Collection suite' => array(
        'collection_facility'  => array('Facility name', 'text'),
        'collection_city'      => array('City', 'text'),
        'collection_country'   => array('Country', 'text'),
        'session_instructions' => array('Preparation instructions sent to donors', 'textarea'),
    ),
    'Programme rules' => array(
        'registrations_open' => array('Registration open', 'toggle'),
        'applications_open'  => array('Applications open', 'toggle'),
        'min_payout_money'   => array('Minimum withdrawal', 'money'),
    ),
    'Registration fees' => array(
        'fee_required'      => array('Collect a registration fee before review', 'toggle'),
        'mpesa_enabled'     => array('M-Pesa STK Push available to applicants', 'toggle'),
        'fee_currency_note' => array('Note shown to applicants about currency', 'textarea'),
    ),
    'SMS notifications' => array(
        'sms_enabled'        => array('Send SMS at all', 'toggle'),
        'sms_sender_id'      => array('Sender ID', 'text'),
        'sms_on_register'    => array('On registration (sends the username)', 'toggle'),
        'sms_on_application' => array('On application submitted', 'toggle'),
        'sms_on_approval'    => array('On approval or decline', 'toggle'),
        'sms_on_session'     => array('On sessions booked, moved and completed', 'toggle'),
        'sms_on_payment'     => array('On fee payments and payouts', 'toggle'),
    ),
);

if (is_post()) {
    require_admin();
    csrf_verify();

    foreach ($fields as $group) {
        foreach ($group as $key => $meta) {
            if ($meta[1] === 'toggle') {
                setting_set($key, input($key) !== '' ? '1' : '0');
            } elseif ($meta[1] === 'money') {
                $cents = (int) round(((float) str_replace(',', '', input($key))) * 100);
                setting_set('min_payout_cents', max(0, $cents));
            } else {
                setting_set($key, input($key));
            }
        }
    }

    audit('settings.update', 'settings', null);
    flash('success', 'Settings saved.');
    redirect('admin/settings.php');
}

require_once __DIR__ . '/_header.php';

$values = array();
foreach ($fields as $group) {
    foreach ($group as $key => $meta) {
        $values[$key] = $meta[1] === 'money'
            ? number_format(((int) setting('min_payout_cents', 5000)) / 100, 2, '.', '')
            : setting($key, '');
    }
}
?>

<form method="post" data-guard>
  <?= csrf_field() ?>

  <div class="admin-cols">
    <div>
      <?php foreach ($fields as $groupName => $group): ?>
        <div class="panel" style="margin-bottom:1.4rem">
          <div class="panel__head"><h2><?= e($groupName) ?></h2></div>
          <div class="panel__body">
            <?php foreach ($group as $key => $meta): ?>
              <div class="field">
                <?php if ($meta[1] === 'toggle'): ?>
                  <label class="check">
                    <input type="checkbox" name="<?= e($key) ?>" value="1"<?= $values[$key] === '1' ? ' checked' : '' ?>>
                    <span><?= e($meta[0]) ?></span>
                  </label>
                  <?php if ($key === 'registrations_open'): ?>
                    <span class="hint">Unticking this closes new donor registration on the public site.</span>
                  <?php elseif ($key === 'applications_open'): ?>
                    <span class="hint">Unticking this stops registered donors from submitting new applications.</span>
                  <?php endif; ?>

                <?php elseif ($meta[1] === 'textarea'): ?>
                  <label class="label" for="<?= e($key) ?>"><?= e($meta[0]) ?></label>
                  <textarea class="textarea" id="<?= e($key) ?>" name="<?= e($key) ?>" rows="3"><?= e($values[$key]) ?></textarea>

                <?php elseif ($meta[1] === 'money'): ?>
                  <label class="label" for="<?= e($key) ?>"><?= e($meta[0]) ?></label>
                  <div class="input-group input-group--prefix">
                    <span class="input-group__addon"><?= e(CURRENCY) ?></span>
                    <input class="input" type="text" id="<?= e($key) ?>" name="<?= e($key) ?>"
                           inputmode="decimal" value="<?= e($values[$key]) ?>">
                  </div>
                  <span class="hint">Donors cannot request less than this in a single withdrawal.</span>

                <?php else: ?>
                  <label class="label" for="<?= e($key) ?>"><?= e($meta[0]) ?></label>
                  <input class="input" type="<?= e($meta[1]) ?>" id="<?= e($key) ?>" name="<?= e($key) ?>"
                         value="<?= e($values[$key]) ?>">
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>

      <button class="btn btn--lg" type="submit" data-busy="Saving...">Save all settings</button>
    </div>

    <div>
      <div class="panel" style="margin-bottom:1.4rem">
        <div class="panel__head"><h2>Set in config.php</h2></div>
        <div class="panel__body">
          <p class="muted" style="font-size:.88rem">
            These live in <code>includes/config.php</code> on the server and are not editable here,
            because changing them wrongly would lock you out.
          </p>
          <dl class="definition">
            <dt>Database</dt><dd><?= e(DB_NAME) ?> @ <?= e(DB_HOST) ?></dd>
            <dt>Base URL</dt><dd><?= e(base_url()) ?></dd>
            <dt>Mail transport</dt><dd><?= e(MAIL_TRANSPORT) ?></dd>
            <dt>Mail from</dt><dd><?= e(MAIL_FROM) ?></dd>
            <dt>Currency</dt>
            <dd>
              <?= e(CURRENCY) ?> &middot; <?= currency_symbol() ?>
              <?php if (currency_symbol_is_fallback()): ?>
                <?= badge('rejected', 'symbol rejected') ?>
              <?php endif; ?>
            </dd>
            <dt>Company timezone</dt><dd><?= e(APP_TIMEZONE) ?></dd>
            <dt>Collection timezone</dt><dd><?= e(COLLECTION_TIMEZONE) ?></dd>
            <dt>Donor age range</dt><dd><?= (int) MIN_DONOR_AGE ?> to <?= (int) MAX_DONOR_AGE ?></dd>
            <dt>SMS driver</dt>
            <dd><?= e(defined('SMS_DRIVER') ? SMS_DRIVER : 'log') ?>
              <?= (defined('SMS_DRIVER') && SMS_DRIVER === 'shanfix' && defined('SHANFIX_SMS_URL') && SHANFIX_SMS_URL !== '')
                  ? badge('approved', 'Live') : badge('cancelled', 'Not sending') ?></dd>
            <dt>M-Pesa</dt>
            <dd><?= mpesa_unavailable_reason() === null
                  ? badge('approved', e(MPESA_ENV) . ' / ' . e(MPESA_SHORTCODE))
                  : badge('rejected', 'Not configured') ?></dd>
            <dt>M-Pesa callback</dt><dd class="mono-sm"><?= e(mpesa_callback_url()) ?></dd>
            <dt>Debug mode</dt><dd><?= DEBUG ? badge('rejected', 'ON - turn off in production') : badge('approved', 'Off') ?></dd>
            <dt>PHP version</dt><dd><?= e(PHP_VERSION) ?></dd>
          </dl>
        </div>
      </div>

      <?php if (currency_symbol_is_fallback()): ?>
        <div class="panel" style="margin-bottom:1.4rem;border-top:3px solid var(--bad)">
          <div class="panel__head"><h2>Currency symbol is misconfigured</h2></div>
          <div class="panel__body">
            <p style="font-size:.92rem">
              <code>CURRENCY_SYMBOL</code> is set to
              <code><?= e(CURRENCY_SYMBOL) ?></code>, which is not a usable currency sign.
              Left alone it would print in front of every amount on the site, so
              <?= e(money(20000)) ?> would read as
              <code><?= e(CURRENCY_SYMBOL . '200.00') ?></code>.
            </p>
            <p style="font-size:.92rem">
              Vexil is ignoring it and using <strong><?= currency_symbol() ?></strong> instead,
              so the figures you see are correct. To clear this warning, fix
              <code>CURRENCY_SYMBOL</code> in your <code>.env</code> &mdash; for
              <?= e(CURRENCY) ?> it should be <code><?= currency_symbol() ?></code> &mdash;
              or remove the line entirely and let Vexil choose it.
            </p>
          </div>
        </div>
      <?php endif; ?>

      <div class="panel">
        <div class="panel__head"><h2>Housekeeping</h2></div>
        <div class="panel__body">
          <?php if (is_file(BASE_PATH . '/install.php')): ?>
            <div class="callout callout--warn mb-2">
              <strong>install.php is still on the server.</strong> Delete it now that setup is done.
            </div>
          <?php else: ?>
            <div class="callout callout--ok mb-2">install.php has been removed. Good.</div>
          <?php endif; ?>

          <dl class="definition">
            <dt>Donors</dt><dd><?= (int) scalar('SELECT COUNT(*) FROM users WHERE role = "user"', array(), 0) ?></dd>
            <dt>Applications</dt><dd><?= (int) scalar('SELECT COUNT(*) FROM applications', array(), 0) ?></dd>
            <dt>Sessions</dt><dd><?= (int) scalar('SELECT COUNT(*) FROM appointments', array(), 0) ?></dd>
            <dt>Ledger entries</dt><dd><?= (int) scalar('SELECT COUNT(*) FROM transactions', array(), 0) ?></dd>
            <dt>Emails logged</dt><dd><?= (int) scalar('SELECT COUNT(*) FROM email_log', array(), 0) ?></dd>
          </dl>
        </div>
      </div>
    </div>
  </div>
</form>

<?php require_once __DIR__ . '/_footer.php'; ?>
