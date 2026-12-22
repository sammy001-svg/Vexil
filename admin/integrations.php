<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Integrations';
$pageSubtitle = 'SMS gateway and M-Pesa payment credentials';

if (is_post()) {
    require_super_admin();
    csrf_verify();
    $action = input('action');

    try {
        // ---------------------------------------------------------------- SMS
        if ($action === 'save_sms') {
            $driver = input('sms_driver') === 'shanfix' ? 'shanfix' : 'log';
            if (!cred_locked('SMS_DRIVER'))        { cred_save('SMS_DRIVER', $driver, false); }
            // The URL and the Client ID are shown in the form in full, so an
            // empty box means the operator cleared it and expects it gone.
            // The API key is not shown, so an empty box there means "leave the
            // saved key alone" - retyping a secret to change something beside
            // it would be its own kind of hostile.
            if (!cred_locked('SHANFIX_SMS_URL')) {
                $v = trim(input('sms_url'));
                cred_save('SHANFIX_SMS_URL', $v === '' ? '__CLEAR__' : $v, false);
            }
            if (!cred_locked('SHANFIX_SMS_CLIENT_ID')) {
                $v = trim(input('sms_client_id'));
                cred_save('SHANFIX_SMS_CLIENT_ID', $v === '' ? '__CLEAR__' : $v, false);
            }
            if (!cred_locked('SHANFIX_SMS_KEY')) { cred_save('SHANFIX_SMS_KEY', input('sms_key'), true); }

            // A blank is a decision, not a no-op: it means "use whichever sender
            // my Shanfix account defaults to", which is the only way forward
            // when nothing of your own has been approved yet.
            $sender = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', input('sms_sender')));
            if (strlen($sender) > 11) {
                throw new RuntimeException('A sender ID can be at most 11 characters.');
            }
            setting_set('sms_sender_id', $sender);
            setting_set('sms_enabled', input('sms_enabled') !== '' ? '1' : '0');

            audit('integrations.sms', null, null, array('driver' => $driver));
            flash('success', 'SMS settings saved.');

        // ------------------------------------------------------------- M-Pesa
        } elseif ($action === 'save_mpesa') {
            $env = input('mpesa_env') === 'production' ? 'production' : 'sandbox';
            if (!cred_locked('MPESA_ENV'))             { cred_save('MPESA_ENV', $env, false); }
            if (!cred_locked('MPESA_CONSUMER_KEY'))    { cred_save('MPESA_CONSUMER_KEY', input('consumer_key'), true); }
            if (!cred_locked('MPESA_CONSUMER_SECRET')) { cred_save('MPESA_CONSUMER_SECRET', input('consumer_secret'), true); }
            if (!cred_locked('MPESA_PASSKEY'))         { cred_save('MPESA_PASSKEY', input('passkey'), true); }

            if (!cred_locked('MPESA_SHORTCODE')) {
                $sc = preg_replace('/\D/', '', input('shortcode'));
                if ($sc !== '') { cred_save('MPESA_SHORTCODE', $sc, false); }
            }
            if (!cred_locked('MPESA_TYPE')) {
                cred_save('MPESA_TYPE', input('mpesa_type') === 'till' ? 'till' : 'paybill', false);
            }
            if (!cred_locked('MPESA_PARTY_B')) {
                cred_save('MPESA_PARTY_B', preg_replace('/\D/', '', input('party_b')), false);
            }
            if (!cred_locked('MPESA_CALLBACK_URL')) {
                $cb = trim(input('callback_url'));
                if ($cb !== '' && !filter_var($cb, FILTER_VALIDATE_URL)) {
                    throw new RuntimeException('That callback URL is not a valid address.');
                }
                cred_save('MPESA_CALLBACK_URL', $cb === '' ? '__CLEAR__' : $cb, false);
            }
            setting_set('mpesa_enabled', input('mpesa_enabled') !== '' ? '1' : '0');

            audit('integrations.mpesa', null, null, array('env' => $env));
            flash('success', 'M-Pesa settings saved. Test the credentials below before taking payments.');

        // --------------------------------------------------------------- Email
        } elseif ($action === 'save_mail') {
            $transport = input('mail_transport');
            if (!in_array($transport, array('log', 'mail', 'smtp'), true)) {
                $transport = 'log';
            }

            $from = trim(input('mail_from'));
            if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('The From address is not a valid email address.');
            }
            $reply = trim(input('mail_reply_to'));
            if ($reply !== '' && !filter_var($reply, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('The Reply-To address is not a valid email address.');
            }
            $bcc = trim(input('mail_bcc'));
            if ($bcc !== '' && !filter_var($bcc, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('The blind-copy address is not a valid email address.');
            }

            // Sending as an address on a domain you do not control is the
            // single most common reason donor mail lands in spam, so say so
            // rather than letting it be discovered weeks later.
            if ($transport !== 'log' && $from !== '') {
                $domain = strtolower(substr(strrchr($from, '@'), 1));
                $free   = array('gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com');
                if (in_array($domain, $free, true)) {
                    flash('info', 'Heads up: sending as <code>' . e($from) . '</code> means every donor '
                        . 'email claims to come from ' . e($domain) . ', which that provider has not '
                        . 'authorised you to do. Most will land in spam. Use an address on your own '
                        . 'domain for the From line and put this one in Reply-To.');
                }
            }

            if (!cred_locked('MAIL_TRANSPORT')) { cred_save('MAIL_TRANSPORT', $transport, false); }

            foreach (array(
                'MAIL_FROM'       => $from,
                'MAIL_FROM_NAME'  => trim(input('mail_from_name')),
                'MAIL_REPLY_TO'   => $reply,
                'MAIL_BCC_ADMIN'  => $bcc,
                'SMTP_HOST'       => trim(input('smtp_host')),
                'SMTP_USER'       => trim(input('smtp_user')),
            ) as $name => $value) {
                if (!cred_locked($name)) {
                    cred_save($name, $value === '' ? '__CLEAR__' : $value, false);
                }
            }

            if (!cred_locked('SMTP_PORT')) {
                $port = (int) preg_replace('/\D/', '', input('smtp_port'));
                if ($port < 1 || $port > 65535) {
                    throw new RuntimeException('The SMTP port must be a number between 1 and 65535.');
                }
                cred_save('SMTP_PORT', $port, false);
            }
            if (!cred_locked('SMTP_SECURE')) {
                $sec = input('smtp_secure');
                cred_save('SMTP_SECURE', in_array($sec, array('tls', 'ssl', 'none'), true) ? $sec : 'tls', false);
            }
            // Not shown in the form, so a blank means "keep the saved one".
            if (!cred_locked('SMTP_PASS')) { cred_save('SMTP_PASS', input('smtp_pass'), true); }

            audit('integrations.mail', null, null, array('transport' => $transport));
            flash('success', 'Email settings saved. Check the connection below before relying on it.');

        // -------------------------------------------------------------- Tests
        } elseif ($action === 'check_mail') {
            $res = mail_connection_check();
            flash($res['ok'] ? 'success' : 'error', e($res['message']));

        } elseif ($action === 'test_mail') {
            $res = mail_test_send(trim(input('test_email')));
            flash($res['ok'] ? 'success' : 'error', e($res['message']));

        } elseif ($action === 'test_mpesa') {
            $res = mpesa_test_credentials();
            flash($res['ok'] ? 'success' : 'error', e($res['message']));

        } elseif ($action === 'register_c2b') {
            $res = c2b_register_urls();
            flash($res['ok'] ? 'success' : 'error', e($res['message']));

        } elseif ($action === 'find_sms_endpoint') {
            $res = shanfix_discover_endpoint();

            // Save it when we found a working one, so the fix is one press
            // rather than copy-typing a URL back into the box.
            if (!empty($res['ok']) && !cred_locked('SHANFIX_SMS_URL')) {
                cred_save('SHANFIX_SMS_URL', $res['send_url'], false);
                audit('integrations.sms_endpoint', null, null, array('url' => $res['send_url']));
                flash('success', e($res['message']) . ' Saved.');
            } else {
                flash(!empty($res['ok']) ? 'success' : 'error', e($res['message']));
            }

        } elseif ($action === 'test_sms') {
            $res = sms_test_credentials(input('test_number'));
            flash($res['ok'] ? 'success' : 'error', e($res['message']));
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/integrations.php');
}

require_once __DIR__ . '/_header.php';

$sms   = sms_readiness();
$mp    = mpesa_readiness();
$mail  = mail_readiness();
$admin = is_super_admin();

/**
 * Render the "where is this value from" note beside a field.
 *
 * Only a secret pinned in .env is genuinely uneditable. An operational
 * setting sitting in .env is just the current default, and saving here
 * replaces it, so the two must not read the same.
 */
function src_note($const)
{
    $s = cred_source($const);

    if ($s === 'env') {
        if (cred_locked($const)) {
            return '<span class="chip" style="border-color:#EFDFBC;background:var(--warn-bg);color:var(--warn)">'
                 . 'secret set in .env &mdash; not editable here</span>';
        }
        return '<span class="chip">default from .env &mdash; you can override it</span>';
    }
    if ($s === 'panel') {
        return '<span class="chip" style="border-color:#C6E3D2;color:var(--ok)">saved here</span>';
    }
    return '<span class="chip">not set</span>';
}
?>

<?php if (!$admin): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    You are signed in as staff. Only a full administrator can change integration credentials.
  </div>
<?php endif; ?>

<?php if (!crypto_available()): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    <strong>OpenSSL is not available on this server</strong>, so credentials saved here cannot be
    encrypted at rest. Put them in <code>.env</code> instead, or ask your host to enable the
    OpenSSL extension.
  </div>
<?php endif; ?>

<div class="admin-cols">

  <!-- ================================================================ SMS -->
  <div class="panel">
    <div class="panel__head">
      <h2>Shanfix SMS</h2>
      <?= $sms['live'] ? badge('approved', 'Live') : badge('cancelled', 'Not sending') ?>
    </div>
    <div class="panel__body">

      <?php if ($sms['driver'] === 'log'): ?>
        <div class="callout callout--warn mb-2">
          Driver is <strong>log only</strong>: messages are recorded but nothing is transmitted.
          Switch it to Shanfix SMS once your endpoint and key are in.
        </div>
      <?php elseif ($sms['missing']): ?>
        <div class="callout callout--warn mb-2">
          Shanfix SMS is selected but still needs: <strong><?= e(implode(', ', $sms['missing'])) ?></strong>.
        </div>
      <?php else: ?>
        <div class="callout callout--ok mb-2">
          Sending as <strong><?= e($sms['sender']) ?></strong> through
          <code><?= e($sms['url']) ?></code>
        </div>
      <?php endif; ?>

      <form method="post" data-guard>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_sms">

        <div class="field">
          <label class="label" for="sms_driver">Driver <?= src_note('SMS_DRIVER') ?></label>
          <select class="select" id="sms_driver" name="sms_driver"<?= cred_locked('SMS_DRIVER') || !$admin ? ' disabled' : '' ?>>
            <option value="log"<?= $sms['driver'] === 'log' ? ' selected' : '' ?>>Log only &mdash; record, do not send</option>
            <option value="shanfix"<?= $sms['driver'] === 'shanfix' ? ' selected' : '' ?>>Shanfix SMS &mdash; send for real</option>
          </select>
        </div>

        <div class="field">
          <label class="label" for="sms_url">Endpoint URL <?= src_note('SHANFIX_SMS_URL') ?></label>
          <input class="input" type="url" id="sms_url" name="sms_url"
                 value="<?= e(cred('SHANFIX_SMS_URL', '')) ?>"
                 placeholder="https://your-shanfix-host/api/v1/sendsms"
                 <?= cred_locked('SHANFIX_SMS_URL') || !$admin ? 'disabled' : '' ?>>
          <span class="hint">
            The send address is <code>/api/v1/sendsms</code>. Paste just the host and
            that path is added for you.
            <?php if ($sms['endpoint'] !== '' && $sms['endpoint'] !== cred('SHANFIX_SMS_URL', '')): ?>
              <br>Posting to <code><?= e($sms['endpoint']) ?></code>.
            <?php endif; ?>
          </span>
        </div>

        <?php $senderWarn = sms_sender_warning(); ?>
        <?php if ($senderWarn): ?>
          <div class="callout callout--warn mb-2" style="font-size:.88rem">
            <strong>Shanfix refused the sender ID
            &ldquo;<?= e($senderWarn['sender']) ?>&rdquo;.</strong>
            Messages are still being delivered, under your Shanfix account default sender.
            Get that sender ID approved in your portal, or clear the field below.
          </div>
        <?php endif; ?>

        <div class="callout mb-2" style="font-size:.88rem">
          Shanfix authenticates on <strong>two</strong> credentials, a Client ID and an API key.
          Both are on the <strong>API</strong> page of your Shanfix Bulk SMS portal, and a
          request missing either one is refused with <code>401</code>.
        </div>

        <div class="field">
          <label class="label" for="sms_client_id">Client ID <?= src_note('SHANFIX_SMS_CLIENT_ID') ?></label>
          <input class="input" type="text" id="sms_client_id" name="sms_client_id"
                 value="<?= e(shanfix_client_id()) ?>"
                 placeholder="from the API page of your Shanfix portal"
                 <?= cred_locked('SHANFIX_SMS_CLIENT_ID') || !$admin ? 'disabled' : '' ?>>
          <span class="hint">
            Sent as the <code>X-Client-Id</code> header. Not a secret, so it is shown here in
            full to check against the portal.
          </span>
        </div>

        <div class="field">
          <label class="label" for="sms_key">API key <?= src_note('SHANFIX_SMS_KEY') ?></label>
          <input class="input" type="text" id="sms_key" name="sms_key" autocomplete="off"
                 placeholder="<?= cred('SHANFIX_SMS_KEY', '') !== ''
                                  ? 'Saved: ' . strip_tags(mask_secret(cred('SHANFIX_SMS_KEY'))) . ' - type to replace'
                                  : 'Paste the API key that goes with that Client ID' ?>"
                 <?= cred_locked('SHANFIX_SMS_KEY') || !$admin ? 'disabled' : '' ?>>
          <span class="hint">
            Stored encrypted and sent as the <code>X-Api-Key</code> header.
            Leave blank to keep the current key.
          </span>
        </div>

        <div class="field">
          <label class="label" for="sms_sender">Sender ID</label>
          <input class="input" type="text" id="sms_sender" name="sms_sender" maxlength="11"
                 value="<?= e($sms['sender']) ?>" placeholder="blank = your Shanfix account default"
                 <?= !$admin ? 'disabled' : '' ?>>
          <span class="hint">
            Up to 11 letters or digits, and it must be <strong>approved</strong> on your Shanfix
            account. An unapproved sender ID is refused with <code>400</code>, not 401 &mdash;
            so this is worth checking before you suspect your credentials.
            <strong>Leave it blank</strong> and Shanfix uses whichever sender your account
            defaults to, which is the quickest way to start sending.
            <?php if ($sms['sender'] !== ''): ?>
              <br>Messages are sent as <code><?= e($sms['sender']) ?></code> and their text
              begins <code><?= e($sms['sender']) ?>:</code>.
            <?php else: ?>
              <br>No sender ID set, so Shanfix chooses one. Message text begins
              <code><?= e(sms_brand()) ?>:</code>.
            <?php endif; ?>
          </span>
        </div>

        <label class="check">
          <input type="checkbox" name="sms_enabled" value="1"
                 <?= setting('sms_enabled', '1') === '1' ? 'checked' : '' ?><?= !$admin ? ' disabled' : '' ?>>
          <span>Send SMS at all</span>
        </label>

        <?php if ($admin): ?>
          <button class="btn btn--block mt-1" type="submit" data-busy="Saving...">Save SMS settings</button>
        <?php endif; ?>
      </form>

      <hr>

      <form method="post" style="margin-bottom:1.1rem">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="find_sms_endpoint">
        <button class="btn btn--outline btn--block" type="submit" data-busy="Looking..."
                <?= $admin ? '' : 'disabled' ?>>
          Find the right address
        </button>
        <p class="hint mt-1">
          Sends nothing and costs nothing. Tries the account-balance endpoint at each address
          your URL could mean, and saves the one that answers. Use this if a send came back
          <code>404</code>. It checks up to six addresses, so give it a few seconds.
        </p>
      </form>

      <form method="post" data-guard>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_sms">
        <div class="field">
          <label class="label" for="test_number">Send a real test message to</label>
          <input class="input" type="tel" id="test_number" name="test_number"
                 value="<?= e(current_user()['phone']) ?>" placeholder="0712 345 678">
        </div>
        <button class="btn btn--ghost btn--block" type="submit" data-busy="Sending...">
          Test the gateway
        </button>
        <p class="hint mt-1">
          This sends a chargeable message. The result below tells you whether the gateway
          accepted it; delivery to the handset is then your provider's business.
        </p>
      </form>
    </div>
  </div>

  <!-- ============================================================= M-PESA -->
  <div class="panel">
    <div class="panel__head">
      <h2>M-Pesa (Safaricom Daraja)</h2>
      <?= $mp['configured'] ? badge('approved', e($mp['env'])) : badge('cancelled', 'Not configured') ?>
    </div>
    <div class="panel__body">

      <?php if (!$mp['configured']): ?>
        <div class="callout callout--warn mb-2">
          Still needed: <strong><?= e(implode(', ', $mp['missing'])) ?></strong>.
          Applicants cannot pay a registration fee until these are in.
        </div>
      <?php elseif (!$mp['callback_ok']): ?>
        <div class="callout callout--warn mb-2">
          <strong>Credentials are in, but the callback URL will not work.</strong>
          <?= e($mp['callback_why']) ?>
          Safaricom pushes the result of every payment to that address, so without it a payment
          can be taken and never confirmed.
        </div>
      <?php else: ?>
        <div class="callout callout--ok mb-2">
          Configured for <strong><?= e($mp['env']) ?></strong>, shortcode
          <code><?= e($mp['shortcode']) ?></code>.
        </div>
      <?php endif; ?>

      <form method="post" data-guard>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_mpesa">

        <div class="form-grid">
          <div class="field">
            <label class="label" for="mpesa_env">Environment <?= src_note('MPESA_ENV') ?></label>
            <select class="select" id="mpesa_env" name="mpesa_env"<?= cred_locked('MPESA_ENV') || !$admin ? ' disabled' : '' ?>>
              <option value="sandbox"<?= $mp['env'] === 'sandbox' ? ' selected' : '' ?>>Sandbox &mdash; test money</option>
              <option value="production"<?= $mp['env'] === 'production' ? ' selected' : '' ?>>Production &mdash; real money</option>
            </select>
          </div>

          <div class="field">
            <label class="label" for="mpesa_type">Account type <?= src_note('MPESA_TYPE') ?></label>
            <select class="select" id="mpesa_type" name="mpesa_type"<?= cred_locked('MPESA_TYPE') || !$admin ? ' disabled' : '' ?>>
              <option value="paybill"<?= $mp['type'] === 'paybill' ? ' selected' : '' ?>>Paybill</option>
              <option value="till"<?= $mp['type'] === 'till' ? ' selected' : '' ?>>Till (Buy Goods)</option>
            </select>
          </div>

          <div class="field">
            <label class="label" for="consumer_key">Consumer key <?= src_note('MPESA_CONSUMER_KEY') ?></label>
            <input class="input" type="text" id="consumer_key" name="consumer_key" autocomplete="off"
                   placeholder="<?= cred('MPESA_CONSUMER_KEY', '') !== ''
                                    ? 'Saved: ' . strip_tags(mask_secret(cred('MPESA_CONSUMER_KEY'))) . ' - type to replace'
                                    : 'From your Daraja app' ?>"
                   <?= cred_locked('MPESA_CONSUMER_KEY') || !$admin ? 'disabled' : '' ?>>
          </div>

          <div class="field">
            <label class="label" for="consumer_secret">Consumer secret <?= src_note('MPESA_CONSUMER_SECRET') ?></label>
            <input class="input" type="password" id="consumer_secret" name="consumer_secret" autocomplete="new-password"
                   placeholder="<?= cred('MPESA_CONSUMER_SECRET', '') !== '' ? 'Saved - type to replace' : 'From your Daraja app' ?>"
                   <?= cred_locked('MPESA_CONSUMER_SECRET') || !$admin ? 'disabled' : '' ?>>
          </div>

          <div class="field">
            <label class="label" for="shortcode">Shortcode <?= src_note('MPESA_SHORTCODE') ?></label>
            <input class="input" type="text" id="shortcode" name="shortcode" inputmode="numeric"
                   value="<?= e(cred('MPESA_SHORTCODE', '')) ?>" placeholder="e.g. 174379"
                   <?= cred_locked('MPESA_SHORTCODE') || !$admin ? 'disabled' : '' ?>>
            <span class="hint">Your paybill or till number. Sandbox uses 174379.</span>
          </div>

          <div class="field">
            <label class="label" for="passkey">Passkey <?= src_note('MPESA_PASSKEY') ?></label>
            <input class="input" type="password" id="passkey" name="passkey" autocomplete="new-password"
                   placeholder="<?= cred('MPESA_PASSKEY', '') !== '' ? 'Saved - type to replace' : 'Lipa na M-Pesa Online passkey' ?>"
                   <?= cred_locked('MPESA_PASSKEY') || !$admin ? 'disabled' : '' ?>>
          </div>

          <div class="field">
            <label class="label" for="party_b">Head office store <?= src_note('MPESA_PARTY_B') ?></label>
            <input class="input" type="text" id="party_b" name="party_b" inputmode="numeric"
                   value="<?= e(cred('MPESA_PARTY_B', '')) ?>" placeholder="tills only"
                   <?= cred_locked('MPESA_PARTY_B') || !$admin ? 'disabled' : '' ?>>
            <span class="hint">Only needed for a till. Leave blank for a paybill.</span>
          </div>

          <div class="field field--full">
            <label class="label" for="callback_url">Callback URL <?= src_note('MPESA_CALLBACK_URL') ?></label>
            <input class="input" type="url" id="callback_url" name="callback_url"
                   value="<?= e(cred('MPESA_CALLBACK_URL', '')) ?>"
                   placeholder="<?= e(url('mpesa-callback.php')) ?>"
                   <?= cred_locked('MPESA_CALLBACK_URL') || !$admin ? 'disabled' : '' ?>>
            <span class="hint">
              Leave blank to use <code><?= e(url('mpesa-callback.php')) ?></code>.
              <strong>Whitelist the exact address in the Daraja portal.</strong>
              It must be public HTTPS &mdash; Safaricom will not deliver to localhost or plain HTTP.
            </span>
          </div>
        </div>

        <label class="check">
          <input type="checkbox" name="mpesa_enabled" value="1"
                 <?= setting('mpesa_enabled', '1') === '1' ? 'checked' : '' ?><?= !$admin ? ' disabled' : '' ?>>
          <span>Offer M-Pesa to applicants</span>
        </label>

        <?php if ($admin): ?>
          <button class="btn btn--block mt-1" type="submit" data-busy="Saving...">Save M-Pesa settings</button>
        <?php endif; ?>
      </form>

      <hr>

      <form method="post" data-guard>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_mpesa">
        <button class="btn btn--ghost btn--block" type="submit" data-busy="Asking Safaricom...">
          Test these credentials with Safaricom
        </button>
        <p class="hint mt-1">
          Requests a live access token. It moves no money and costs nothing, and it is the only
          way to be certain your keys and environment match.
        </p>
      </form>

      <div class="callout mt-2">
        <strong>Current callback:</strong>
        <code style="word-break:break-all"><?= e($mp['callback']) ?></code>
        <?= $mp['callback_ok'] ? badge('approved', 'Reachable') : badge('rejected', 'Will not work') ?>
      </div>

      <?php if (manual_pay_installed()):
        $c2bRegAt = setting('c2b_registered_at', '');
        $paybillNo = manual_paybill_number(); ?>
        <hr>
        <h3 style="font-size:.96rem;margin-bottom:.4rem">Paybill C2B auto-verification</h3>
        <p class="muted" style="font-size:.86rem;margin-bottom:.75rem">
          When registered with Safaricom, manual Paybill payments to
          <strong><?= $paybillNo !== '' ? e($paybillNo) : 'your Paybill' ?></strong>
          are delivered straight to Vexil so submitted M-Pesa codes verify automatically.
          Status: <?= $c2bRegAt !== ''
              ? badge('approved', 'Registered ' . e(fmt_date($c2bRegAt, 'j M Y')))
              : badge('pending', 'Not registered yet') ?>
        </p>
        <div class="callout mb-2" style="font-size:.83rem">
          <strong>Confirmation URL:</strong><br>
          <code style="word-break:break-all"><?= e(c2b_url('confirmation')) ?></code>
        </div>
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="register_c2b">
          <button class="btn btn--outline btn--block" type="submit"
                  data-busy="Registering with Safaricom..."
                  <?= $admin && $paybillNo !== '' ? '' : 'disabled' ?>>
            Register Paybill confirmations with Safaricom
          </button>
          <?php if ($paybillNo === ''): ?>
            <span class="hint mt-1" style="display:block">Set a Shortcode above (or Paybill in Settings) first.</span>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ============================================================== Email -->
<div class="panel" style="margin-top:1.4rem">
  <div class="panel__head">
    <h2>Email</h2>
    <?= $mail['live'] ? badge('approved', 'Sending')
        : ($mail['logging'] ? badge('cancelled', 'Log only') : badge('rejected', 'Not configured')) ?>
  </div>
  <div class="panel__body">

    <?php if ($mail['logging']): ?>
      <div class="callout callout--warn mb-2">
        Transport is <strong>log only</strong>: every message is written to the email log and
        nothing leaves the server. Donors receive nothing. Switch to SMTP below to send for real.
      </div>
    <?php elseif ($mail['missing']): ?>
      <div class="callout callout--warn mb-2">
        Email is set to <strong><?= e($mail['transport']) ?></strong> but still needs:
        <strong><?= e(implode(', ', $mail['missing'])) ?></strong>.
      </div>
    <?php else: ?>
      <div class="callout callout--ok mb-2">
        Sending as <strong><?= e($mail['from_name']) ?> &lt;<?= e($mail['from']) ?>&gt;</strong>
        <?php if ($mail['transport'] === 'smtp'): ?>
          through <code><?= e($mail['host']) ?>:<?= (int) $mail['port'] ?></code>
          (<?= e($mail['secure'] === 'none' ? 'no encryption' : strtoupper($mail['secure'])) ?>)
        <?php else: ?>
          using the server's own <code>mail()</code>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="admin-cols">
      <div>
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_mail">

          <div class="field">
            <label class="label" for="mail_transport">How email is sent <?= src_note('MAIL_TRANSPORT') ?></label>
            <select class="select" id="mail_transport" name="mail_transport"<?= cred_locked('MAIL_TRANSPORT') || !$admin ? ' disabled' : '' ?>>
              <option value="smtp"<?= $mail['transport'] === 'smtp' ? ' selected' : '' ?>>SMTP &mdash; your mailbox or relay (recommended)</option>
              <option value="mail"<?= $mail['transport'] === 'mail' ? ' selected' : '' ?>>PHP mail() &mdash; whatever the server provides</option>
              <option value="log"<?= $mail['transport'] === 'log' ? ' selected' : '' ?>>Log only &mdash; record, do not send</option>
            </select>
            <span class="hint">
              SMTP is the one to use on cPanel: create a mailbox such as
              <code>no-reply@yourdomain.com</code> and sign in as it below. <code>mail()</code>
              works on some hosts but is widely treated as spam because nothing authenticates it.
            </span>
          </div>

          <div class="field">
            <label class="label" for="mail_from">From address <?= src_note('MAIL_FROM') ?></label>
            <input class="input" type="email" id="mail_from" name="mail_from"
                   value="<?= e($mail['from']) ?>" placeholder="no-reply@yourdomain.com"
                   <?= cred_locked('MAIL_FROM') || !$admin ? 'disabled' : '' ?>>
            <span class="hint">
              Must be on a domain you control, or donor mail will be filtered as forgery.
            </span>
          </div>

          <div class="field">
            <label class="label" for="mail_from_name">From name <?= src_note('MAIL_FROM_NAME') ?></label>
            <input class="input" type="text" id="mail_from_name" name="mail_from_name"
                   value="<?= e($mail['from_name']) ?>" placeholder="Vexil Donor Services"
                   <?= cred_locked('MAIL_FROM_NAME') || !$admin ? 'disabled' : '' ?>>
          </div>

          <div class="field">
            <label class="label" for="mail_reply_to">Reply-To <?= src_note('MAIL_REPLY_TO') ?></label>
            <input class="input" type="email" id="mail_reply_to" name="mail_reply_to"
                   value="<?= e($mail['reply_to']) ?>" placeholder="donors@yourdomain.com"
                   <?= cred_locked('MAIL_REPLY_TO') || !$admin ? 'disabled' : '' ?>>
            <span class="hint">Where a donor's reply goes. Usually a mailbox someone reads.</span>
          </div>

          <div class="field">
            <label class="label" for="mail_bcc">Blind-copy every message to <?= src_note('MAIL_BCC_ADMIN') ?></label>
            <input class="input" type="email" id="mail_bcc" name="mail_bcc"
                   value="<?= e($mail['bcc']) ?>" placeholder="optional"
                   <?= cred_locked('MAIL_BCC_ADMIN') || !$admin ? 'disabled' : '' ?>>
            <span class="hint">
              Optional archive copy. Leave blank unless you need it &mdash; it doubles your
              sending volume and copies donor correspondence to a second mailbox.
            </span>
          </div>

          <hr style="border:0;border-top:1px solid var(--line);margin:1.2rem 0">
          <p class="muted" style="font-size:.86rem;margin-top:0">
            The rest applies only when the transport is <strong>SMTP</strong>.
          </p>

          <div class="field">
            <label class="label" for="smtp_host">SMTP host <?= src_note('SMTP_HOST') ?></label>
            <input class="input" type="text" id="smtp_host" name="smtp_host"
                   value="<?= e($mail['host']) ?>" placeholder="mail.yourdomain.com"
                   <?= cred_locked('SMTP_HOST') || !$admin ? 'disabled' : '' ?>>
            <span class="hint">On cPanel this is usually <code>mail.yourdomain.com</code>.</span>
          </div>

          <div class="grid--split" style="--split:1fr 1fr;display:grid;gap:.9rem">
            <div class="field">
              <label class="label" for="smtp_port">Port <?= src_note('SMTP_PORT') ?></label>
              <input class="input" type="number" id="smtp_port" name="smtp_port" min="1" max="65535"
                     value="<?= (int) $mail['port'] ?>"
                     <?= cred_locked('SMTP_PORT') || !$admin ? 'disabled' : '' ?>>
            </div>
            <div class="field">
              <label class="label" for="smtp_secure">Encryption <?= src_note('SMTP_SECURE') ?></label>
              <select class="select" id="smtp_secure" name="smtp_secure"<?= cred_locked('SMTP_SECURE') || !$admin ? ' disabled' : '' ?>>
                <option value="tls"<?= $mail['secure'] === 'tls' ? ' selected' : '' ?>>STARTTLS (port 587)</option>
                <option value="ssl"<?= $mail['secure'] === 'ssl' ? ' selected' : '' ?>>SSL (port 465)</option>
                <option value="none"<?= $mail['secure'] === 'none' ? ' selected' : '' ?>>None (port 25)</option>
              </select>
            </div>
          </div>
          <span class="hint" style="display:block;margin:-.3rem 0 .9rem">
            Port and encryption go together: 587 with STARTTLS, or 465 with SSL. Mixing them is
            the usual reason a connection hangs or is refused.
          </span>

          <div class="field">
            <label class="label" for="smtp_user">Username <?= src_note('SMTP_USER') ?></label>
            <input class="input" type="text" id="smtp_user" name="smtp_user" autocomplete="off"
                   value="<?= e($mail['user']) ?>" placeholder="usually the full email address"
                   <?= cred_locked('SMTP_USER') || !$admin ? 'disabled' : '' ?>>
          </div>

          <div class="field">
            <label class="label" for="smtp_pass">Password <?= src_note('SMTP_PASS') ?></label>
            <input class="input" type="password" id="smtp_pass" name="smtp_pass" autocomplete="new-password"
                   placeholder="<?= cred('SMTP_PASS', '') !== ''
                                    ? 'Saved - type to replace'
                                    : 'The mailbox password' ?>"
                   <?= cred_locked('SMTP_PASS') || !$admin ? 'disabled' : '' ?>>
            <span class="hint">
              Stored encrypted. Leave blank to keep the saved one. If your provider uses
              two-factor sign-in, this needs to be an app password, not your normal one.
            </span>
          </div>

          <?php if ($admin): ?>
            <button class="btn btn--block" type="submit" data-busy="Saving...">Save email settings</button>
          <?php endif; ?>
        </form>
      </div>

      <div>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="check_mail">
          <button class="btn btn--outline btn--block" type="submit" data-busy="Checking..."
                  <?= $admin ? '' : 'disabled' ?>>
            Check the connection without sending
          </button>
          <span class="hint" style="display:block;margin-top:.5rem">
            Opens the SMTP conversation, proves the host, port, encryption and login, then hangs
            up. Answers "are my settings right?" without waiting on a message that may be
            filtered.
          </span>
        </form>

        <form method="post" style="margin-top:1.2rem">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="test_mail">
          <div class="field">
            <label class="label" for="test_email">Send a test message to</label>
            <input class="input" type="email" id="test_email" name="test_email"
                   value="<?= e(current_user()['email']) ?>" required
                   <?= $admin ? '' : 'disabled' ?>>
          </div>
          <button class="btn btn--block" type="submit" data-busy="Sending..."
                  <?= $admin ? '' : 'disabled' ?>>Send a test email</button>
          <span class="hint" style="display:block;margin-top:.5rem">
            Goes out exactly as a donor's would, and is recorded in
            <a href="<?= e(url('admin/emails.php')) ?>">the email log</a>.
          </span>
        </form>

        <div class="callout mt-2" style="margin-top:1.4rem;font-size:.88rem">
          <strong>If mail sends but never arrives</strong>, the settings here are fine and the
          problem is that receiving servers do not trust your domain. Add an
          <strong>SPF</strong> record authorising your host to send for it, and
          <strong>DKIM</strong> to sign it &mdash; cPanel creates both under
          <em>Email Deliverability</em>. Until then expect donor mail to land in spam.
        </div>
      </div>
    </div>
  </div>
</div>

<div class="panel mt-2" style="margin-top:1.4rem">
  <div class="panel__head"><h2>Where these values come from</h2></div>
  <div class="panel__body">
    <table class="table" style="margin-bottom:1rem">
      <thead><tr><th>Kind</th><th>Which wins</th><th>Why</th></tr></thead>
      <tbody>
        <tr>
          <td class="table__primary">Secrets<span class="table__sub">API key, consumer key and secret, passkey, mailbox password</span></td>
          <td><code>.env</code> &rarr; this page</td>
          <td>A secret pinned in <code>.env</code> cannot be changed from here, so a stolen admin
              session cannot swap your live payment keys for someone else's.</td>
        </tr>
        <tr>
          <td class="table__primary">Settings<span class="table__sub">driver, transport, environment, shortcode, sender ID, mail addresses, toggles</span></td>
          <td>this page &rarr; <code>.env</code></td>
          <td>These are switches an operator flips day to day. <code>.env</code> supplies the
              starting default; saving here replaces it, and clearing a value falls back to it.</td>
        </tr>
      </tbody>
    </table>

    <p style="font-size:.92rem;margin-bottom:0">
      Secrets saved here are <strong>encrypted at rest</strong>, so a database dump does not
      reveal them, and they are never shown back to you in full: fields display a mask, and
      leaving one blank keeps the value already stored.
    </p>
  </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
