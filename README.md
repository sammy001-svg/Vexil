# Vexil — Donor Compensation Platform

A complete PHP + MySQL website for a United States donor-compensation company whose
collection suite operates in Nairobi, Kenya. Built for cPanel shared hosting: no Composer,
no build step, no Node, no framework. Upload the files, point it at a database, done.

---

## 1. What it does

**Public site**
- Homepage with donor categories and the published rate for each
- Full category comparison with requirements and benefits per tier
- How-it-works, eligibility, about, FAQ, contact, privacy and donor-terms pages
- United States and Kenya flags throughout: utility bar, footer, admin panel, emails

**Donor side**
1. A visitor registers and chooses their own password.
2. The system generates a **username** and emails it to them immediately.
3. On their **first sign-in** the dashboard prompts them to apply and **choose a category**.
4. They complete a health and lifestyle questionnaire and submit.
5. When an administrator **approves** the application, the donor receives an acceptance email
   and their dashboard shows **their balance for the category they chose** plus the
   **collection (harvest) date the administrator set**.
6. After the session is marked complete, the balance clears and they can withdraw it.

**Admin side**
- Dashboard with pending applications, upcoming sessions, payouts and financial liability
- Application review: approve (choosing the collection date) or decline with a reason
- Donor records: schedule or reschedule sessions, adjust balances, email the donor
- Collection-session calendar; mark sessions complete or missed
- Ledger, payout processing, category and price editor, website enquiries
- Settings, staff accounts, email log with a test-send button, and an audit log

Every state change that matters to a donor sends an email, an SMS **and** an in-app
notification — from registration through to the payout landing. The full matrix is in
[section 7](#7-sms-notifications-shanfix-sms).

---

## 2. Requirements

| Item | Needed |
|---|---|
| PHP | 7.0 or newer (tested on 8.2) |
| Extensions | `pdo_mysql`, `openssl`; `mbstring` and `curl` recommended |
| Database | MySQL 5.6+ or MariaDB 10+ |
| Web server | Apache with `mod_rewrite` (the supplied `.htaccess`), or Nginx |

---

## 3. Installing on cPanel

1. **Upload.** Put the contents of this folder into `public_html` (or a subfolder).
2. **Create the database.** cPanel → *MySQL Databases*. Create a database and a user, and
   give that user **All Privileges** on it. Note the names — cPanel prefixes them with your
   account name, for example `myaccount_vexil`.
3. **Configure `.env`.** Copy `.env.example` to `.env` in your site root (e.g. `public_html/.env`)
   and set `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_URL`, `MAIL_TRANSPORT=mail` (or `smtp`), and
   `MAIL_FROM` to a real address on your domain. (Direct HTTP access to `.env` is blocked by
   `.htaccess`.) Alternatively, copy `includes/config.sample.php` to `includes/config.php`.
4. **Run the installer.** Visit `https://yourdomain.com/install.php`. It checks the server,
   creates the tables, seeds the five donor categories and creates your administrator account.
5. **Delete `install.php`.** The installer tells you to; do it.
6. **Sign in** at `/admin/` and work through *Settings* and *Categories & Prices*.

Prefer to do it by hand? Import `sql/schema.sql`, then `sql/seed.sql`, then everything in
`sql/migrations/` in filename order, then `sql/seed_admin.sql` to create the administrator.

### Getting into the admin panel

`sql/seed_admin.sql` creates the first administrator:

| | |
|---|---|
| Username | `admin` |
| Password | `VexilAdmin#2026` |

**That password is published in this repository, so it is not a secret.** It is only safe
because the seed sets `must_change_password`, and no admin page will load until you have
replaced it — your first sign-in goes straight to the change screen. Do not leave a freshly
seeded site reachable on the internet before signing in once.

To avoid a published password entirely, generate a private one instead:

```bash
php tools/seed-admin.php --random          # creates the account, prints the password once
php tools/seed-admin.php --sql --random    # prints an INSERT, for phpMyAdmin-only hosts
```

Locked out later? `php tools/seed-admin.php --update --random --username=admin`

The same forced change applies to staff accounts an administrator creates, and to any password
an administrator resets, since in both cases somebody else has seen the password.

### Working from the git repository

`.env` and `includes/config.php` are **not** tracked — they hold the database password, the
Shanfix SMS API key and the M-Pesa consumer secret and passkey. After cloning, on every machine
and on cPanel:

```bash
cp .env.example .env
# then edit .env
```

If you forget, the site says so plainly rather than failing with a PHP error. Also not tracked:
everything under `storage/logs/` and `storage/uploads/` (donor email addresses, phone numbers
and raw M-Pesa callbacks), and `storage/mpesa_token.json`, which is a live Safaricom credential.

**If a secret ever does get committed, rotate it.** Removing the file in a later commit does not
remove it from history — regenerate the Daraja keys and the SMS key instead.

### After installing

- **Settings** — real addresses, telephone numbers, collection-suite details, minimum withdrawal.
- **Categories & Prices** — set the rates you actually intend to pay.
- **Email Log** — send yourself a test message and confirm it arrives rather than landing in spam.
- **`.env` / `includes/config.php`** — confirm `DEBUG` is `false`.
- **HTTPS** — once your certificate is active, uncomment the redirect block in `.htaccess`.
- **`/tools/fetch-images.php`** — open it once, signed in as an admin, to self-host the photographs.

---

## 4. Configuration reference (`.env` / `includes/config.php`)

| Constant | Purpose |
|---|---|
| `DB_*` | Database connection |
| `APP_URL` | Public base URL. Leave `''` to auto-detect (works on cPanel and locally) |
| `APP_TIMEZONE` | Company timezone, default `America/New_York` |
| `COLLECTION_TIMEZONE` | Collection-suite timezone, default `Africa/Nairobi` |
| `MAIL_TRANSPORT` | `mail` (cPanel default), `smtp`, or `log` (write only, send nothing) |
| `MAIL_FROM`, `MAIL_FROM_NAME`, `MAIL_REPLY_TO` | Sender identity |
| `SMTP_*` | Used only when `MAIL_TRANSPORT` is `smtp`. A self-contained SMTP client with STARTTLS is built in — no Composer needed |
| `SMS_DRIVER` | `shanfix` to send, `log` to record only |
| `SHANFIX_SMS_URL` | Shanfix host, or the full `/api/v1/sendsms` address |
| `SHANFIX_SMS_CLIENT_ID` | Client ID from the portal's API page — **required** |
| `SHANFIX_SMS_KEY` | The API key for that Client ID — **required** |
| `SHANFIX_SMS_SENDER` | An approved sender ID |
| `MPESA_ENV` | `production` or `sandbox` |
| `MPESA_CONSUMER_KEY`, `_SECRET` | From your Daraja app |
| `MPESA_SHORTCODE`, `MPESA_PASSKEY` | Your paybill/till and its Lipa na M-Pesa passkey |
| `MPESA_CALLBACK_URL` | Public HTTPS URL. Empty auto-detects `<site>/mpesa-callback.php` |
| `MIN_DONOR_AGE`, `MAX_DONOR_AGE` | Age limits enforced at registration |
| `LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCKOUT_MINUTES` | Brute-force throttling |
| `DEBUG` | `true` shows errors on screen. Never leave on in production |

---

## 5. How the money works

Three balances, visible to the donor and to staff:

| Balance | Meaning |
|---|---|
| **Pending** | Credited when a session is scheduled, but not yet collected |
| **Available** | Session attended and sample cleared — withdrawable |
| **Paid out** | Already sent to the donor |

The flow:

```
approve application  ->  session scheduled  ->  pending credit at the category rate
mark session complete ->  credit becomes available  ->  donor requests a payout
admin marks payout sent -> debit recorded, receipt emailed
```

Marking a session **missed** or **cancelled** cancels its pending credit. All amounts are
stored as integer cents in `transactions`; nothing uses floating point.

---

## 6. Emails sent

| Template | Trigger |
|---|---|
| `welcome` | Registration — **carries the generated username** |
| `application_received` | Application submitted |
| `application_approved` | Approved — **carries the collection date and the balance** |
| `application_rejected` | Declined, with the reviewer's reason |
| `session_scheduled` | Session booked or rescheduled |
| `session_completed` | Sample cleared, funds now available |
| `payout_paid` | Withdrawal sent, acts as the receipt |
| `password_reset` | Reset link, valid once, expires in 2 hours |
| `custom` | Free-form message written by an administrator |

All of them are logged to the `email_log` table and `storage/logs/mail.log`, and are viewable
under **Admin → Email Log**, including a rendered preview of exactly what was sent.

---

## 6A. Configuring integrations

**Admin → Integrations** is where the SMS gateway and M-Pesa are set up. Nothing needs a file
edit, which matters on cPanel where an operator may only have a browser.

Two rules govern where a value comes from:

| | Order of precedence | Why |
|---|---|---|
| **Secrets** — API key, consumer key/secret, passkey | `.env` → panel → config default | A compromised admin session must not be able to swap live payment keys |
| **Settings** — driver, environment, shortcode, sender ID, toggles | panel → `.env` → config default | These are switches an operator flips day to day |

A secret pinned in `.env` shows as disabled and marked *set in .env*. Everything else is
editable, and clearing it falls back to whatever `.env` says.

Secrets saved through the panel are **encrypted at rest** (AES-256-CBC, encrypt-then-MAC) using
`APP_KEY`, or `storage/app.key` which is generated on first use and is gitignored. A database
dump does not reveal your Daraja passkey. Secrets are never shown back in full — fields display
a mask, and leaving one blank keeps the stored value.

Both integrations have a **test button**. The M-Pesa one requests a real Daraja access token:
it moves no money and is the only way to be certain your keys and environment match. The SMS
one sends a real (chargeable) message.

---

## 6A. Email

Email is set up in **Admin → Integrations**, with no file editing. Three transports:

| Transport | What it does |
|---|---|
| **SMTP** | Signs in to a mailbox and sends through it. Use this. |
| **PHP mail()** | Hands the message to the server. Works on some hosts, widely filtered as spam because nothing authenticates it. |
| **Log only** | Writes to the email log and transmits nothing. Right for a staging copy. |

On cPanel: create a mailbox such as `no-reply@yourdomain.com`, then use
`mail.yourdomain.com` on port 587 with STARTTLS, signing in as the full address.

Two tools sit beside the form:

- **Check the connection without sending** opens the SMTP conversation, proves the host, port,
  encryption and login, then hangs up. A test message that never arrives cannot tell you
  whether the login failed or a spam filter ate it; this answers the first half in a second.
- **Send a test email** goes out exactly as a donor's would and is recorded in the email log.

Every value except the password can also come from `.env`
(`MAIL_TRANSPORT`, `MAIL_FROM`, `MAIL_FROM_NAME`, `MAIL_REPLY_TO`, `MAIL_BCC_ADMIN`,
`SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`); the panel overrides it. `SMTP_PASS` is
a secret, so a value in `.env` is pinned and the panel cannot change it.

### If mail sends but never arrives

The settings are fine and the receiving servers do not trust your domain. Add an **SPF**
record authorising your host to send for it and **DKIM** to sign it — cPanel creates both
under *Email Deliverability*. Until then, expect donor mail to land in spam.

Sending as a `gmail.com` or `yahoo.com` address makes this certain rather than likely, because
every message then claims to come from a domain that has not authorised you. The panel warns
when you save one. Put your own domain in the From line and the free address in Reply-To.

---

## 7. SMS notifications (Shanfix SMS)

Vexil sends a short SMS alongside the email at every moment that matters.

**Shanfix authenticates on two credentials, a Client ID and an API key.** Both are on the
**API** page of your Shanfix Bulk SMS portal. A request carrying only one of them is refused
with `401 Unauthorized: Missing Client ID or API Key`, so neither is optional.

Set them in **Admin → Integrations** (no file editing, stored encrypted), or in `.env`:

```ini
SMS_DRIVER="shanfix"                 # 'log' records without sending
SHANFIX_SMS_URL="https://your-shanfix-host"
SHANFIX_SMS_CLIENT_ID="..."          # from the portal's API page
SHANFIX_SMS_KEY="..."                # the key that goes with that Client ID
SHANFIX_SMS_SENDER="VEXIL"           # an *approved* sender ID
```

### The wire format

```
POST <host>/api/v1/sendsms.php
X-Client-Id: <client id>
X-Api-Key:   <api key>
{"to": "2547XXXXXXXX", "message": "...", "sender_id": "VEXIL"}

200  {"success":true,"message_id":123,"units_charged":1,"remaining_units":"498.00"}
4xx  {"success":false,"error":"Unauthorized: Invalid credentials"}
```

The credentials go in both the headers and the body: the headers are what the gateway reads
first, the body is its documented fallback and survives a proxy that strips unknown headers.
**The `.php` matters.** A live Shanfix install serves `/api/v1/sendsms.php` and returns the
web server's own 404 on the extensionless spelling, so that is the default. `SHANFIX_SMS_URL`
may be just the host and the rest is appended; a URL that already has a path is sent exactly
as given.

**The sender ID must be approved on your Shanfix account.** An unapproved one is refused with
`400`, not 401 — a useful distinction, because the two failures look identical from the
outside and 401 sends people off regenerating credentials that were never at fault. Leave the
field blank and `sender_id` is omitted entirely, so Shanfix uses your account default; that is
the quickest way to start sending while your own sender ID is still being approved.

One value drives all three places it appears: what the gateway is told, the prefix on the
message body, and what Admin → SMS reports. `sms_sender_id()` resolves it — saved setting
first, then `SHANFIX_SMS_SENDER`, then blank.

### When a send fails

The error recorded against the message is the gateway's own wording plus what that status
means on this API, not a bare status code:

| Status | What it means |
|---|---|
| `400` | The message was rejected — usually an unapproved sender ID or an invalid number |
| `401` | Client ID and API key are missing, or are not a matching pair |
| `403` | Credentials are valid but the account is suspended — check its balance |
| `404` | Nothing at that address — press **Find the right address** (below) |
| `429` | Over 60 single sends in a minute. This one was not sent |
| `503` | Shanfix reports the service unavailable; nothing is wrong at your end |

A send with one credential missing is refused **before** the request is made, and says which
one — because the gateway answers that case with the same 401 as a wrong key, which sends
people off regenerating credentials that were never the problem.

**Admin → SMS** has two tools for this:

- **Check the connection without sending** calls `/api/v1/balance`, which takes the same
  credentials as a send but costs nothing and reaches nobody. It separates three failures that
  otherwise look alike — wrong credentials (401), suspended account (403), and an unapproved
  sender ID (400 on a send, while the check still succeeds) — and reports your remaining SMS
  units, which is the next thing to fail once the sender ID is sorted.
- **Send without a sender ID** omits `sender_id` for that one message, so Shanfix uses your
  account default. It proves the credentials and the route work while your own sender ID is
  still being approved.
- **Find the right address** (on Admin → Integrations) answers a `404`. It probes the balance
  endpoint, in both spellings, at each address your URL could mean — the host root, every
  ancestor of the path you entered, and a few common sub-paths such as `/sms` and `/bulksms`
  — and saves the first that answers. It sends **no credentials**: the API replies
  `401 Missing Client ID or API Key` to an empty request while a wrong address replies `404`,
  and that difference is enough to locate it. So it works before any key is entered, and your
  credentials are never posted to an address that has not been confirmed as the gateway.

If nothing can be reached at all, it says so and gives the transport error rather than listing
eight URLs — a server with no DNS or no CA bundle is not an addressing problem, and sending
you off to rewrite a correct URL would waste your time.

Every failed send names the address it asked for, so a `404` says what Vexil actually
requested rather than leaving you to guess.

### An unapproved sender ID does not lose messages

If Shanfix refuses a send because the sender ID is not approved, Vexil sends the message again
immediately under the account default sender, and it arrives. Losing a donor's appointment
reminder over a configuration detail would be the wrong trade.

The fallback is never silent. Every admin page carries a standing warning naming the refused
sender for as long as the problem lasts, the log row records that the message went out under a
different sender, and the test box says so rather than claiming the configured one was used.
The warning clears itself the moment a message is accepted under the configured sender, so it
cannot outlive the fault.

The retry fires only on that one failure — HTTP 400 whose message names the sender and says
it is not approved. An invalid phone number, bad credentials or a rate limit all fail as they
did before.

### The full lifecycle

No state change a donor cares about is silent. Each one sends an **email**, an **SMS**, and an
**in-app notification** in the bell menu, except where the table says otherwise — and the two
exceptions are deliberate, not gaps.

| # | Moment | Email template | SMS says | In-app | Switch |
|---|---|---|---|---|---|
| 1 | Account created | `welcome` | the generated username | yes | `sms_on_register` |
| 2 | Application saved, fee outstanding | `fee_due` | &mdash; (see below) | yes | `sms_on_payment` |
| 3 | STK prompt sent to the handset | &mdash; | expect the prompt now | &mdash; | `sms_on_payment` |
| 4 | Fee received | `payment_received` | amount and M-Pesa receipt | yes | `sms_on_payment` |
| 5 | Fee failed | &mdash; | plain-language reason | yes | `sms_on_payment` |
| 6 | Application released to review | `application_received` | reference, 3&ndash;5 days | yes | `sms_on_application` |
| 7 | Approved | `application_approved` | programme and date | yes | `sms_on_approval` |
| 8 | Declined | `application_rejected` | pointer to the dashboard | yes | `sms_on_approval` |
| 9 | Session booked or moved | `session_scheduled` | date, time, venue | yes | `sms_on_session` |
| 10 | **Session reminder** | `session_reminder` | date, time, what to bring | yes | `sms_on_reminder` |
| 11 | Session completed and cleared | `session_completed` | amount now available | yes | `sms_on_session` |
| 12 | Session missed or cancelled | `session_missed` | held amount released | yes | `sms_on_session` |
| 13 | Withdrawal requested | `payout_requested` | amount, reference, 3 days | yes | `sms_on_payment` |
| 14 | Withdrawal declined | `payout_rejected` | the money is still yours | yes | `sms_on_payment` |
| 15 | Payout sent | `payout_paid` | amount and reference | yes | `sms_on_payment` |
| &mdash; | Password reset / changed | `password_reset`, `mail_custom` | &mdash; | yes | &mdash; |
| &mdash; | Staff message to a donor | `mail_custom` | Admin → SMS broadcast | yes | &mdash; |

Row 3 sends no email and writes no in-app notice **on purpose**: the donor is looking at the
payment screen at that moment, and the PIN prompt is already on their handset. Row 5 has no
email because the donor is still on that screen and can simply press *Try again* — the SMS
exists only for someone whose prompt timed out after they walked away. Row 2 sends no SMS at
the moment of applying for the same reason: row 3's text arrives seconds later and two
near-identical messages would be billed twice and read as a glitch. A donor who really did
walk away is texted a day later by the fee nudge below.

Each event can be switched off individually under **Admin → Settings → SMS notifications**.
Row 10 is the only one that needs a scheduled task — see below. Everything else is sent by
the action that caused it.

### Two things need a cron job

Everything in the table above is sent by the action that caused it, with two exceptions that
are driven by the clock instead. Both live in `cron/send-reminders.php`:

1. **Session reminders** — row 10, a configurable number of days before each booked collection.
2. **Outstanding fees** — one nudge to a donor whose registration fee is still unpaid after
   24 hours, so an application never sits outside the clinical queue unnoticed.

```
cPanel → Cron Jobs, once a day:
  /usr/local/bin/php /home/USER/public_html/cron/send-reminders.php
```

No shell cron? **Admin → Settings → Scheduled task** shows a key-protected URL you can point
any scheduler at. That panel also shows when the job last ran, and warns you if it has never
run or has stopped firing.

| Option | Effect |
|---|---|
| `--dry-run` | List who would be contacted; send nothing, stamp nothing |
| `--days=N` | Override the configured reminder window for one run |
| `--limit=N` | Stop after N donors per job (default 200) |
| `--only=sessions`<br>`--only=fees` | Run one of the two jobs only |
| `--quiet` | Print only the closing summary |

Set the reminder window under **Admin → Settings → Session reminders**; `0` switches
reminders off without affecting the fee nudge.

The job is **safe to run as often as you like.** Each appointment carries `reminder_sent_at`
and each payment carries `fee_reminder_sent_at`, so nobody is ever contacted twice. If every
channel fails for one donor, their stamp is not written and the next run retries them. The
runner exits non-zero with the file to import if migration 003 has not been applied.

**Admin → SMS** shows the full log with billable part counts, a test-send box, and a
broadcast tool targeting enrolled donors, applicants, or everyone with an upcoming session.

Numbers are normalised to `2547XXXXXXXX` by `msisdn()` in [includes/sms.php](includes/sms.php),
so `0712345678`, `+254712345678` and `712345678` all work. Messages are kept under 160
characters wherever possible, because each extra part is billed separately.

**Swapping gateway:** the only transport-specific code is `sms_driver_shanfix()`, with
`shanfix_endpoint()` and `shanfix_client_id()` beside it. Point those at another provider and
nothing else changes — the fifteen message templates and every call site are transport-agnostic.

---

## 8. Registration fees and M-Pesa STK Push

Each donor package carries **its own registration fee**, in whole Kenyan shillings, set under
**Admin → Categories & Prices**. A fee of `0` makes that package free to apply for.

### The flow

```
donor submits application  ->  status: awaiting_payment
                           ->  payment row created
donor presses "Pay"        ->  STK push, PIN prompt on their handset
Safaricom posts callback   ->  payment paid
                           ->  application released into the review queue
                           ->  receipt email + SMS sent
```

The application is **held out of the clinical queue** until the fee settles, so staff never
review unpaid applications. If the callback never arrives, the donor's page queries Safaricom
directly after ~25 seconds, and staff can press **Ask Safaricom** on any record.

### Configuration

```php
define('MPESA_ENV',             'production');
define('MPESA_CONSUMER_KEY',    '...');
define('MPESA_CONSUMER_SECRET', '...');
define('MPESA_SHORTCODE',       '');      // your paybill or till
define('MPESA_PASSKEY',         '');      // Lipa na M-Pesa Online passkey
define('MPESA_TYPE',            'paybill');
define('MPESA_CALLBACK_URL',    '');      // empty = <site>/mpesa-callback.php
```

**The callback URL must be public HTTPS.** Safaricom will not deliver to `localhost`, to plain
HTTP, or to a self-signed certificate — so this cannot be tested from a local XAMPP install.
Whitelist the exact URL in the Daraja portal for your app.

### Safety properties

- Amounts and phone numbers are taken from **our** stored record, never from the callback
- Matching is on `CheckoutRequestID`, which only Safaricom and we know
- Repeated callbacks for a settled payment are ignored (idempotent)
- The endpoint always answers `200` so Safaricom does not queue retries
- An amount mismatch is written to the audit log but never blocks the donor
- Every raw callback body lands in `storage/logs/mpesa-callback.log`
- Manual settlement requires a real M-Pesa receipt number and full admin rights
- Pushes are capped at 6 attempts per payment

### Reconciling by hand

**Admin → Registration Fees** lists every attempt. Try **Ask Safaricom** first — it queries the
live status and settles the record automatically. Only use **Mark received** after you have
seen the money in your own M-Pesa statement. **Waive the fee** releases an application without
payment.

---

### If every outbound request fails with a certificate error

PHP has no CA bundle. Certificate verification is never switched off to work around this — an
unverified connection to a payment gateway is worse than a failed one — so the fix is to give
it a trust store. Either point `CA_BUNDLE` at one, or download
[cacert.pem](https://curl.se/ca/cacert.pem) into `storage/` and it is picked up automatically,
with no `php.ini` access needed. Most Linux and cPanel hosts already have this set up.

---

## 8A. Profile photos, withdrawals and referrals

### Profile photos

A donor uploads one under **My details**, and the portal asks for one until they do. Nothing
uploaded is written inside the web root: files live in `storage/uploads/avatars` and are served
by `account/avatar.php`, which sets the type itself. A file nobody can request as a script
cannot be executed as one, whatever it contains.

On top of that the bytes must pass `getimagesize()`, the stored name is generated rather than
taken from the upload, and the extension comes from the detected type. Where GD is present the
image is re-encoded and resized, which discards EXIF and anything appended after the image
data. A donor may see only their own photo; staff may see any, because they review
applications.

### Withdrawals

Withdrawals are paid **by bank transfer or PayPal**, nothing else. A donor saves both sets of
details once, under **Wallet → Payout details**, and from then on a withdrawal is three
things: an amount, which of the two to pay to, and one button.

The **Request withdrawal** button sits beside the balance on every portal page and opens a small
dialog showing the saved destinations as choices (`Equity Bank ••••4821`,
`d•••@example.com`). Fields appear only for a method with nothing on file yet. The dialog
and the wallet page render the same form from one file, so they cannot drift apart. Without
JavaScript the button is a link to the wallet, where the same form is on the page.

**The account number is encrypted at rest and never sent back to the browser**, not even into
a form field. To change other bank details, the donor leaves the account-number box empty and
the number on file is kept.

**Each payout freezes where it is to go.** At the moment it is requested, the full payee
— account number included — is encrypted onto the payout itself. Staff processing it on
**Admin → Payouts** open *Payment details* on the row and pay to exactly that. A donor editing
their saved details afterwards cannot redirect a payment already asked for. Open payouts from
before this was introduced fall back to the donor's current details, labelled as such.

M-Pesa and international wire are no longer offered. Old payouts recorded that way stay valid
and keep their labels. Apply `sql/migrations/005_payout_methods.sql`, or press *Create the
tables* in `install.php`.

### Referrals

Every donor has a referral code and a link (`register.php?ref=CODE`). Someone arriving on that
link sees who referred them before they sign up.

| When | What happens |
|---|---|
| They register on the link | The referral is recorded. Nothing is owed yet. |
| They complete their application **and** the registration fee settles | The referral qualifies. The referrer is emailed and texted. |
| Every collection they are paid for | The referrer is credited **15%** of that payment. |

Two properties worth being explicit about:

- **The referred donor is never reduced.** The bonus is funded by Vexil and added on top, so
  someone you refer is paid exactly what they would have been paid otherwise. The portal says
  so in three places, because the first thing most people assume is that it comes out of their
  money.
- **A bonus is paid once per earning.** A unique key on
  `(user_id, kind, source_transaction_id)` enforces it, so re-running anything cannot pay
  twice.

Qualification deliberately waits for the fee rather than the sign-up: that is what stops
bonuses being farmed from accounts that register and go no further. Self-referral is refused,
and a second code cannot overwrite the first — the person who actually brought someone in is
the one who gets paid.

The rate and the on/off switch are under **Admin → Settings → Referral programme**. Changing
the rate affects future bonuses only; what has already been credited stands.

---

## 9. Design

Light interface only — there is no dark mode and no theme toggle. Every surface is a flat
fill; **there are no gradients anywhere** in the CSS.

| Token | Value | Used for |
|---|---|---|
| `--navy` | `#0C2B3E` | Masthead, footer, page banners |
| `--primary` | `#0B5D8A` | Buttons, links, active states |
| `--us-red` | `#B22234` | United States accent, required-field marks, alert counts |
| `--ke-green` | `#006B3F` | Kenya accent, tick marks, confirmations |
| `--gold` | `#A9802B` | Lifetime-earnings tile, review stars |
| `--ink` / `--body` / `--muted` | `#16242E` / `#45596B` / `#6E8290` | Text hierarchy |
| `--bg` / `--bg-alt` | `#FFFFFF` / `#F4F7F9` | Page and alternating sections |

The red and green accents are drawn from the two national flags, which is what ties the
palette to the brand. Typeface is Inter from Google Fonts, with a system-font fallback.

### Images

All photographs are free stock images from **Pexels**, whose licence permits free use —
including commercially — with no attribution required. `includes/images.php` is the manifest.

To use your own photograph anywhere, drop a JPEG named after its manifest key into
`assets/img/photos/` (for example `hero.jpg`). Local files always take precedence over the
CDN, so no code change is needed. The flags and logo are hand-built SVGs with no dependencies.

---

## 10. File map

```
/
├── index.php, categories.php, how-it-works.php, eligibility.php,
│   about.php, faq.php, contact.php, privacy.php, terms.php, 404.php
├── register.php, login.php, logout.php,
│   forgot-password.php, reset-password.php
├── install.php            delete after setup
├── sitemap.php, robots.txt, .htaccess
│
├── account/               donor portal (sign-in required)
│   ├── index.php          overview: next action, progress stepper, balances
│   ├── apply.php          application form with package selection
│   ├── application.php    status and what was submitted
│   ├── sessions.php       collection dates, with add-to-calendar
│   ├── calendar.php       .ics download for one session (2 reminders)
│   ├── wallet.php         balances, ledger, withdrawal requests
│   ├── statement.php      printable earnings statement, filterable by year
│   ├── notifications.php, profile.php, security.php
│
├── admin/                 staff area (admin/staff role required)
│   ├── login.php, index.php
│   ├── applications.php   queue and filters
│   ├── application.php    review: approve + set the collection date, or decline
│   ├── donors.php, donor.php
│   ├── sessions.php, transactions.php, payouts.php
│   ├── categories.php     prices and requirements
│   ├── messages.php, emails.php, settings.php, staff.php, audit.php
│
├── mpesa-callback.php     public endpoint Safaricom POSTs payment results to
│
├── account/payment.php    donor pays the registration fee, with live STK polling
├── admin/payments.php     reconcile fees, ask Safaricom, settle by hand, waive
├── admin/sms.php          SMS log, test send, broadcast
│
├── includes/              bootstrap, config, db, auth, mailer, domain logic, layout
│   ├── sms.php            Shanfix SMS gateway + message templates
│   ├── mpesa.php          Daraja client: OAuth, STK push, status query
│   ├── payments.php       registration fee lifecycle
│   └── http.php           cURL/stream helpers shared by both
├── assets/                css, js, flags, logo, photos
├── cron/send-reminders.php  session reminders; the one scheduled task
├── sql/                   schema.sql, seed.sql
│   └── migrations/        001_sms_mpesa.sql, 003_notifications.sql
├── storage/               logs and uploads (writable)
└── tools/
    ├── fetch-images.php   self-host the stock photographs
    └── seed-admin.php     create or reset the administrator login
```

### Upgrading an existing install

Run the migrations once — open `/install.php` and press **Create the tables** (it applies
every file in `sql/migrations/` in order and skips anything already present), or import them
through phpMyAdmin. Until you do, every page shows a short notice telling you exactly that;
nothing is lost and existing donors, applications and balances are untouched.

`003_notifications.sql` adds `appointments.reminder_sent_at`. Without it the reminder runner
refuses to start and tells you which file to import, rather than failing with a SQL error.

---

## 11. Security

- Passwords stored with `password_hash()` (bcrypt), rehashed on sign-in when the cost changes
- CSRF token on every state-changing form, verified server side
- All SQL through PDO prepared statements — no string interpolation anywhere
- Output escaped with `e()` at every print site
- Session cookie is `HttpOnly`, `SameSite=Lax`, `Secure` over HTTPS; ID regenerated on login
- Login throttling per IP, with a lockout window
- Password reset tokens are single-use, SHA-256 hashed at rest, and expire in 2 hours
- `includes/`, `sql/` and `storage/` blocked by `.htaccess`
- Forgot-password gives an identical response whether or not the account exists
- Honeypot fields on the public registration and contact forms
- Every administrative action written to `audit_log` with actor and IP

---

## 12. Before you accept real donors

This is working software, but a donor-compensation business is a regulated activity. The
`privacy.php` and `terms.php` pages are **templates with a visible placeholder notice** and are
not legal advice. Before enrolling anyone:

- Have the donor agreement, consent forms and privacy notice drafted or reviewed by counsel
  qualified in **both** United States and Kenyan law — parentage, consent and compensation all
  carry real consequences.
- Confirm your obligations for donor tissue under the applicable United States framework
  (FDA 21 CFR Part 1271 for human cells and tissue) and the Kenyan health authorities.
- Decide and document your data-retention periods, then make the privacy notice match.
- Serve the site over HTTPS before taking any personal or health information.

The platform gives you the audit log, consent capture and record separation you will need to
evidence compliance; it cannot decide the policies for you.
