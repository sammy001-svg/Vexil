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
    'WhatsApp floating chat' => array(
        'whatsapp_number'    => array('WhatsApp number', 'text'),
        'whatsapp_message'   => array('Pre-filled greeting message (optional)', 'text'),
        'whatsapp_questions' => array('Quick starter questions shown in chat dialog (one per line)', 'textarea'),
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
        'fee_required'         => array('Collect a registration fee before review', 'toggle'),
        'mpesa_enabled'        => array('M-Pesa STK Push available to applicants', 'toggle'),
        'manual_pay_enabled'   => array('Offer manual M-Pesa Paybill option (with code verification)', 'toggle'),
        'manual_paybill'       => array('Paybill Business Number (blank = Daraja shortcode)', 'text'),
        'manual_paybill_name'  => array('Paybill account name shown to donors', 'text'),
        'payments_alert_email' => array('Alert email when a donor submits a Paybill code', 'email'),
        'fee_currency_note'    => array('Note shown to applicants about currency', 'textarea'),
    ),
    'SMS notifications' => array(
        'sms_enabled'        => array('Send SMS at all', 'toggle'),
        'sms_sender_id'      => array('Sender ID', 'text'),
        'sms_on_register'    => array('On registration (sends the username)', 'toggle'),
        'sms_on_application' => array('On application submitted', 'toggle'),
        'sms_on_approval'    => array('On approval or decline', 'toggle'),
        'sms_on_session'     => array('On sessions booked, moved, missed and completed', 'toggle'),
        'sms_on_payment'     => array('On fee payments, withdrawals and payouts', 'toggle'),
        'sms_on_reminder'    => array('Reminder before a booked session', 'toggle'),
    ),
    'Referral programme' => array(
        'referrals_open'   => array('Referral programme open', 'toggle'),
        'referral_percent' => array('Bonus to the referrer, as a percentage', 'number'),
    ),
    'Marketer programme' => array(
        'marketer_commission_percent' => array('Commission on referred donor registration fees (%)', 'number'),
        'marketer_min_payout_money'   => array('Minimum marketer withdrawal', 'money'),
    ),
    'Session reminders' => array(
        'sms_reminder_days' => array('Send the reminder this many days ahead', 'number'),
    ),
);

if (is_post()) {
    require_admin();
    csrf_verify();

    $waRaw  = trim((string) input('whatsapp_number'));
    $waNorm = $waRaw !== '' ? whatsapp_normalize($waRaw) : '';
    if ($waRaw !== '' && $waNorm === null) {
        flash('error', 'Enter a valid WhatsApp number including country code (for example +254 712 345 678 or 0712 345 678), or leave it blank to hide the floating WhatsApp button.');
        redirect('admin/settings.php');
    }

    foreach ($fields as $group) {
        foreach ($group as $key => $meta) {
            if ($key === 'whatsapp_number') {
                setting_set($key, $waNorm);
            } elseif ($meta[1] === 'toggle') {
                setting_set($key, input($key) !== '' ? '1' : '0');
            } elseif ($meta[1] === 'money') {
                $cents = (int) round(((float) str_replace(',', '', input($key))) * 100);
                $targetKey = $key === 'marketer_min_payout_money' ? 'marketer_min_payout_cents' : 'min_payout_cents';
                setting_set($targetKey, max(0, $cents));
            } elseif ($meta[1] === 'number') {
                // Reminder days top out at 30; percentages at 100.
                $cap = in_array($key, array('referral_percent', 'marketer_commission_percent'), true) ? 100 : 30;
                setting_set($key, max(0, min($cap, (int) input($key))));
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
        if ($meta[1] === 'money') {
            $srcKey = $key === 'marketer_min_payout_money' ? 'marketer_min_payout_cents' : 'min_payout_cents';
            $defVal = $key === 'marketer_min_payout_money' ? 500 : 5000;
            $values[$key] = number_format(((int) setting($srcKey, $defVal)) / 100, 2, '.', '');
        } elseif ($key === 'sms_reminder_days') {
            $values[$key] = (string) (int) setting('sms_reminder_days', 2);
        } elseif ($key === 'referral_percent') {
            $values[$key] = (string) (int) setting('referral_percent', 15);
        } elseif ($key === 'marketer_commission_percent') {
            $values[$key] = (string) (int) setting('marketer_commission_percent', 30);
        } else {
            $values[$key] = setting($key, '');
        }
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
                  <textarea class="textarea" id="<?= e($key) ?>" name="<?= e($key) ?>" rows="<?= $key === 'whatsapp_questions' ? 4 : 3 ?>"<?= $key === 'whatsapp_questions' ? ' placeholder="' . e("How do I register and apply as a donor?\nWhat are the donor categories and payment rates?\nI need help with my registration fee payment.") . '"' : '' ?>><?= e($values[$key]) ?></textarea>
                  <?php if ($key === 'whatsapp_questions'): ?>
                    <span class="hint">Visitors see these clickable questions when they open the floating WhatsApp dialog (leave blank to use default donor questions).</span>
                  <?php endif; ?>

                <?php elseif ($meta[1] === 'number'): ?>
                  <label class="label" for="<?= e($key) ?>"><?= e($meta[0]) ?></label>
                  <input class="input" type="number" id="<?= e($key) ?>" name="<?= e($key) ?>"
                         min="0" max="<?= in_array($key, array('referral_percent', 'marketer_commission_percent'), true) ? 100 : 30 ?>" step="1"
                         value="<?= e($values[$key]) ?>" style="max-width:9rem">
                  <?php if ($key === 'referral_percent'): ?>
                    <span class="hint">
                      What a referrer earns from every payment made to someone they brought in,
                      for as long as that donor keeps donating. <strong>Vexil pays this</strong>
                      &mdash; the referred donor's own compensation is never reduced, so the cost
                      sits on your margin. Changing it affects future bonuses only; what has
                      already been credited stands. <strong>0</strong> closes the programme.
                    </span>
                  <?php elseif ($key === 'marketer_commission_percent'): ?>
                    <span class="hint">
                      Share of each referred donor&rsquo;s registration fee credited to their marketer
                      when payment settles (default <strong>30%</strong>).
                    </span>
                  <?php else: ?>
                    <span class="hint">
                      Set to <strong>0</strong> to stop sending reminders. Reminders only go out when
                      <code>cron/send-reminders.php</code> is scheduled &mdash; see the panel on the right.
                    </span>
                  <?php endif; ?>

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
                         value="<?= e($values[$key]) ?>"
                         <?php if ($key === 'whatsapp_number'): ?>placeholder="e.g. +254 712 345 678 or 0712 345 678" inputmode="tel"<?php elseif ($key === 'whatsapp_message'): ?>placeholder="Hello, I would like to enquire about Vexil."<?php endif; ?>>
                  <?php if ($key === 'whatsapp_number'): ?>
                    <span class="hint">
                      Used solely for the floating WhatsApp chat button on the website &mdash; never
                      displayed as a public contact telephone number. Include country code (digits or
                      local Kenyan format like <code>0712 345 678</code>). Leave blank to hide the button.
                    </span>
                  <?php elseif ($key === 'whatsapp_message'): ?>
                    <span class="hint">Optional greeting pre-filled in WhatsApp when a user taps the button.</span>
                  <?php endif; ?>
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
            because changing them wrongly would lock you out. Email, SMS and M-Pesa are set up
            under <a href="<?= e(url('admin/integrations.php')) ?>">Integrations</a>.
          </p>
          <dl class="definition">
            <dt>Database</dt><dd><?= e(DB_NAME) ?> @ <?= e(DB_HOST) ?></dd>
            <dt>Base URL</dt><dd><?= e(base_url()) ?></dd>
            <?php $mailR = mail_readiness(); ?>
            <dt>Mail transport</dt>
            <dd><?= e($mailR['transport']) ?>
              <?= $mailR['live'] ? badge('approved', 'Sending')
                  : ($mailR['logging'] ? badge('cancelled', 'Log only')
                  : badge('rejected', 'Missing ' . e(implode(', ', $mailR['missing'])))) ?></dd>
            <dt>Mail from</dt><dd><?= $mailR['from'] !== '' ? e($mailR['from'])
                   : '<span class="muted">not set</span>' ?></dd>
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
            <?php $smsR = sms_readiness(); ?>
            <dt>SMS driver</dt>
            <dd><?= e($smsR['driver']) ?>
              <?= $smsR['live'] ? badge('approved', 'Live')
                  : badge('cancelled', $smsR['missing']
                      ? 'Missing ' . e(implode(', ', $smsR['missing'])) : 'Not sending') ?></dd>
            <dt>SMS sender ID</dt>
            <dd><?= $smsR['sender'] !== '' ? e($smsR['sender'])
                   : '<span class="muted">Shanfix account default</span>' ?></dd>
            <dt>M-Pesa</dt>
            <dd><?= mpesa_unavailable_reason() === null
                  ? badge('approved', e(MPESA_ENV) . ' / ' . e(MPESA_SHORTCODE))
                  : badge('rejected', 'Not configured') ?></dd>
            <dt>Paybill (manual)</dt>
            <dd><?= manual_pay_enabled()
                  ? badge('approved', 'Paybill ' . e(manual_paybill_number()))
                  : badge('cancelled', manual_pay_unavailable_reason() ? 'Off / needs setup' : 'Off') ?></dd>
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

      <div class="panel" style="margin-bottom:1.4rem">
        <div class="panel__head"><h2>Scheduled task</h2></div>
        <div class="panel__body">
          <?php
          $remDays  = (int) setting('sms_reminder_days', 2);
          $lastRun  = setting('cron_reminders_last_run', '');
          $lastNote = setting('cron_reminders_last_note', '');
          $staleAt  = $lastRun !== '' ? strtotime($lastRun . ' UTC') : 0;
          $isStale  = $staleAt > 0 && (time() - $staleAt) > 172800; // two days
          ?>

          <?php if ($lastRun === ''): ?>
            <div class="callout callout--warn mb-2">
              <strong>This has never run.</strong> Until it is scheduled below, donors get no
              reminder before their session, and nobody chases an unpaid registration fee.
            </div>
          <?php elseif ($isStale): ?>
            <div class="callout callout--warn mb-2">
              <strong>Last run was <?= e(fmt_date($lastRun, 'j M Y, g:i A')) ?> UTC</strong> &mdash;
              more than two days ago. Check the cron job is still in place.
            </div>
          <?php else: ?>
            <div class="callout callout--ok mb-2">
              Last run <?= e(fmt_date($lastRun, 'j M Y, g:i A')) ?> UTC<?= $lastNote !== '' ? ' &middot; ' . e($lastNote) : '' ?>.
            </div>
          <?php endif; ?>

          <p class="muted" style="font-size:.88rem;margin-top:0">
            One daily job does two things that a web page cannot, because both are driven by the
            clock rather than by a click:
          </p>
          <ol class="muted" style="font-size:.88rem;padding-left:1.2rem;margin:.4rem 0 .9rem">
            <li>Reminds donors
              <?= $remDays > 0 ? e($remDays) . ' day' . ($remDays === 1 ? '' : 's') . ' before'
                               : '<strong>(off)</strong> before' ?>
              each booked collection.</li>
            <li>Chases any registration fee still unpaid after 24 hours, so an application
              never sits outside the clinical queue unnoticed.</li>
          </ol>
          <p class="muted" style="font-size:.88rem">
            Add this to <strong>cPanel &rarr; Cron Jobs</strong>, once a day:
          </p>
          <pre class="mono-sm" style="background:var(--surface-2,#F4F7F9);border:1px solid var(--line,#DCE4EA);border-radius:6px;padding:.7rem;overflow:auto;font-size:.8rem"><?= e('/usr/local/bin/php ' . strtr(BASE_PATH, DIRECTORY_SEPARATOR, '/') . '/cron/send-reminders.php') ?></pre>

          <p class="muted" style="font-size:.88rem;margin-top:.8rem">
            No shell cron? Point a URL scheduler at this address instead. Treat it like a
            password &mdash; anyone holding it can trigger a send.
          </p>
          <pre class="mono-sm" style="background:var(--surface-2,#F4F7F9);border:1px solid var(--line,#DCE4EA);border-radius:6px;padding:.7rem;overflow:auto;font-size:.8rem"><?= e(url('cron/send-reminders.php') . '?key=' . cron_key()) ?></pre>

          <p class="muted" style="font-size:.84rem;margin-top:.8rem">
            To see what it would do without contacting anyone, run it with
            <code>--dry-run</code>.
          </p>
        </div>
      </div>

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
