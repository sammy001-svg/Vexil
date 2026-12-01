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

Every state change that matters to a donor sends an email **and** writes an in-app notification.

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
| `SHANFIX_SMS_URL`, `_KEY`, `_SENDER` | Shanfix SMS endpoint, API key and sender ID |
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

## 7. SMS notifications (Shanfix SMS)

Vexil sends a short SMS alongside the email at every moment that matters. Configure it in
`includes/config.php`:

```php
define('SMS_DRIVER',       'shanfix');   // 'log' records without sending
define('SHANFIX_SMS_URL',  'https://.../api/send');
define('SHANFIX_SMS_KEY',  'your-api-key');
define('SHANFIX_SMS_SENDER','VEXIL');    // your approved sender ID
```

| Event | Message |
|---|---|
| Registration | Carries the generated **username** |
| Application submitted | Reference number and review time |
| Fee prompt sent | Tells them to expect the M-Pesa prompt |
| Fee received | Amount and M-Pesa receipt |
| Fee failed | Plain-language reason, with a retry pointer |
| Approved | Programme and the collection date |
| Session booked or moved | Date, time, venue and preparation |
| Session completed | Amount now available to withdraw |
| Payout sent | Amount and reference |

Each event can be switched off individually under **Admin → Settings → SMS notifications**.

**Admin → SMS** shows the full log with billable part counts, a test-send box, and a
broadcast tool targeting enrolled donors, applicants, or everyone with an upcoming session.

Numbers are normalised to `2547XXXXXXXX` by `msisdn()` in [includes/sms.php](includes/sms.php),
so `0712345678`, `+254712345678` and `712345678` all work. Messages are kept under 160
characters wherever possible, because each extra part is billed separately.

**Swapping gateway:** the only transport-specific code is `sms_driver_shanfix()`. It posts
JSON (`api_key`, `sender_id`, `phone`, `message`) with the key in both `Authorization: Bearer`
and `X-API-Key`, and accepts any 2xx that does not look like a failure. Adjust that one
function to match whatever Shanfix actually expects.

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
├── sql/                   schema.sql, seed.sql
│   └── migrations/        001_sms_mpesa.sql
├── storage/               logs and uploads (writable)
└── tools/fetch-images.php self-host the stock photographs
```

### Upgrading an existing install

Run the migration once — open `/install.php` and press **Create the tables** (it skips
anything already present), or import `sql/migrations/001_sms_mpesa.sql` through phpMyAdmin.
Until you do, every page shows a short notice telling you exactly that; nothing is lost and
existing donors, applications and balances are untouched.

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
