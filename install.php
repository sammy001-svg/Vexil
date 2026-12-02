<?php
/**
 * VEXIL - installer
 * ---------------------------------------------------------------------------
 * Open this file in your browser once after uploading, then DELETE IT.
 *   1. checks the server
 *   2. checks the database credentials in includes/config.php
 *   3. creates the tables and seeds the donor categories
 *   4. creates your first administrator account
 */

if (is_file(__DIR__ . '/includes/config.php')) {
    require_once __DIR__ . '/includes/config.php';
} elseif (is_file(__DIR__ . '/.env')) {
    require_once __DIR__ . '/includes/config.sample.php';
} else {
    http_response_code(503);
    exit('<!doctype html><meta charset="utf-8"><title>Configuration missing</title>'
        . '<div style="font:16px/1.65 system-ui,sans-serif;max-width:38rem;margin:10vh auto;padding:0 1.2rem">'
        . '<h1 style="font-size:1.4rem">Configuration missing</h1>'
        . '<p>Copy <code>.env.example</code> to <code>.env</code> in the site root '
        . '(or copy <code>includes/config.sample.php</code> to <code>includes/config.php</code>) '
        . 'and fill in your database details, then reload this page.</p>'
        . '<pre style="background:#F4F7F9;border:1px solid #DCE4EA;border-radius:6px;padding:.9rem">'
        . 'cp .env.example .env</pre></div>');
}
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/admin_seed.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name(SESSION_NAME);
    session_start();
}
date_default_timezone_set(APP_TIMEZONE);

$step    = (int) (isset($_GET['step']) ? $_GET['step'] : 1);
$errors  = array();
$notices = array();

// --------------------------------------------------------------- checks ---
$checks = array(
    'PHP 7.0 or newer'      => array(version_compare(PHP_VERSION, '7.0.0', '>='), PHP_VERSION),
    'PDO MySQL driver'      => array(extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'loaded' : 'missing'),
    'OpenSSL / random_bytes'=> array(function_exists('random_bytes'), function_exists('random_bytes') ? 'available' : 'missing'),
    'mbstring (recommended)'=> array(extension_loaded('mbstring'), extension_loaded('mbstring') ? 'loaded' : 'not loaded'),
    'storage/ writable'     => array(is_writable(BASE_PATH . '/storage') || @mkdir(BASE_PATH . '/storage', 0775, true),
                                     is_writable(BASE_PATH . '/storage') ? 'writable' : 'not writable'),
    'mail() available'      => array(function_exists('mail'), function_exists('mail') ? 'yes' : 'no'),
);
$allRequiredOk = $checks['PHP 7.0 or newer'][0] && $checks['PDO MySQL driver'][0]
              && $checks['OpenSSL / random_bytes'][0];

// ----------------------------------------------------------- db connect ---
$dbOk = false;
$dbError = '';
try {
    db();
    $dbOk = true;
} catch (Exception $ex) {
    $dbError = $ex->getMessage();
}
// db() exits on failure when not in DEBUG, so detect that path too.
if (!$dbOk && $dbError === '') {
    $dbError = 'Could not connect using the credentials in includes/config.php.';
}

$installed = $dbOk && db_installed();
$hasAdmin  = false;
if ($installed) {
    $hasAdmin = (bool) scalar('SELECT 1 FROM users WHERE role = "admin" LIMIT 1');
}

// -------------------------------------------------------------- actions ---
if (isset($_POST['action'])) {

    if ($_POST['action'] === 'migrate' && $dbOk) {
        try {
            $files = array('sql/schema.sql', 'sql/seed.sql');

            // Migrations run in filename order after the base schema.
            $migrations = glob(BASE_PATH . '/sql/migrations/*.sql');
            if ($migrations) {
                sort($migrations);
                foreach ($migrations as $m) {
                    $files[] = 'sql/migrations/' . basename($m);
                }
            }

            $applied = 0;
            $skipped = 0;

            foreach ($files as $file) {
                $sql = @file_get_contents(BASE_PATH . '/' . $file);
                if ($sql === false) {
                    throw new RuntimeException('Could not read ' . $file);
                }
                $isMigration = strpos($file, 'migrations/') !== false;

                // Split on semicolons at end of line, which is safe for these files.
                foreach (preg_split('/;\s*[\r\n]+/', $sql) as $stmt) {
                    // Drop leading comment lines rather than skipping the whole chunk.
                    // A statement preceded by a comment used to be dropped in silence,
                    // so a migration could report success having applied none of itself.
                    // \v is any vertical whitespace, so no literal newline is needed here.
                    $lines = preg_split('/\v/', $stmt);
                    while ($lines && (trim($lines[0]) === "" || substr(ltrim($lines[0]), 0, 2) === "--")) {
                        array_shift($lines);
                    }
                    $stmt = implode(PHP_EOL, $lines);
                    $stmt = trim($stmt);
                    if ($stmt === '' || strpos($stmt, '--') === 0) {
                        continue;
                    }
                    try {
                        db()->exec($stmt);
                        $applied++;
                    } catch (PDOException $pe) {
                        // Migrations are expected to be re-runnable: a column or
                        // key that already exists is not an error.
                        $msg = $pe->getMessage();
                        $harmless = stripos($msg, 'duplicate column') !== false
                                 || stripos($msg, 'duplicate key name') !== false
                                 || stripos($msg, 'already exists') !== false
                                 || stripos($msg, 'duplicate entry') !== false;
                        if ($isMigration && $harmless) {
                            $skipped++;
                            continue;
                        }
                        throw $pe;
                    }
                }
            }

            $installed = true;
            $notices[] = 'Tables created, categories seeded and ' . count($migrations)
                       . ' migration file(s) applied (' . $applied . ' statements run'
                       . ($skipped ? ', ' . $skipped . ' already in place' : '') . ').';
            $step = 3;
        } catch (Exception $ex) {
            $errors[] = 'Database setup failed: ' . $ex->getMessage();
        }
    }

    if ($_POST['action'] === 'admin' && $installed) {
        $name  = trim((string) $_POST['full_name']);
        $email = trim((string) $_POST['email']);
        $user  = trim((string) $_POST['username']);
        $pass  = (string) $_POST['password'];

        $result = admin_seed_upsert($name, $email, $user, $pass, false);
        if (!$result['ok'] && $result['action'] === 'exists') {
            $errors[] = 'That username or email is already taken by a non-admin account.';
        } elseif (!$result['ok']) {
            foreach ($result['errors'] as $e) { $errors[] = $e; }
        } else {
            $hasAdmin  = true;
            $notices[] = $result['action'] === 'created'
                ? 'Administrator account created.'
                : 'Administrator account already exists (id=' . $result['id'] . ').';
            $step = 4;
        }
    }

    if ($_POST['action'] === 'admin_from_env' && $installed) {
        $result = admin_seed_from_env(false);
        if ($result['action'] === 'skipped') {
            $errors[] = 'ADMIN_SEED_PASSWORD is not set in .env — fill it in then try again.';
        } elseif ($result['action'] === 'exists') {
            $notices[] = 'An administrator already exists (id=' . $result['id'] . '). '
                . 'Run <code>php tools/seed-admin.php --update</code> to change credentials.';
            $hasAdmin = true;
            $step = 4;
        } elseif (!$result['ok']) {
            foreach ($result['errors'] as $e) { $errors[] = $e; }
        } else {
            $hasAdmin  = true;
            $notices[] = 'Administrator seeded from .env as &ldquo;' . e($result['config']['username']) . '&rdquo;.';
            $step = 4;
        }
    }
}

if ($step === 1 && $dbOk && $installed && $hasAdmin) { $step = 4; }
if ($step === 1 && $dbOk && $installed)              { $step = 3; }

$css = <<<'CSS'
*{box-sizing:border-box}
body{margin:0;background-color:#F4F7F9;color:#45596B;
 font:16px/1.65 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
.wrap{max-width:720px;margin:0 auto;padding:40px 20px 70px}
.card{background-color:#fff;border:1px solid #DCE4EA;border-radius:10px;padding:32px;margin-bottom:22px}
h1{font-size:1.7rem;color:#16242E;margin:0 0 .3em;letter-spacing:-.015em}
h2{font-size:1.15rem;color:#16242E;margin:0 0 .6em}
p{margin:0 0 1em}
.brand{display:flex;align-items:center;gap:12px;margin-bottom:26px}
.brand strong{font-size:1.45rem;color:#0C2B3E;letter-spacing:.06em;text-transform:uppercase}
.brand span{font-size:.7rem;letter-spacing:.14em;text-transform:uppercase;color:#6E8290;display:block}
.steps{display:flex;gap:6px;margin-bottom:26px;flex-wrap:wrap}
.steps div{flex:1;min-width:110px;padding:10px 12px;border-radius:6px;background-color:#fff;
 border:1px solid #DCE4EA;font-size:.8rem;color:#6E8290}
.steps div.on{background-color:#0B5D8A;border-color:#0B5D8A;color:#fff;font-weight:600}
.steps div.done{background-color:#E8F4ED;border-color:#C6E3D2;color:#1C7C4A;font-weight:600}
table{width:100%;border-collapse:collapse;font-size:.92rem;margin-bottom:1em}
th,td{text-align:left;padding:9px 10px;border-bottom:1px solid #EDF1F4}
th{color:#6E8290;font-size:.75rem;letter-spacing:.07em;text-transform:uppercase}
.ok{color:#1C7C4A;font-weight:600}.bad{color:#B3261E;font-weight:600}.warn{color:#9A6700;font-weight:600}
.btn{display:inline-block;padding:12px 24px;background-color:#0B5D8A;color:#fff;border:1px solid #0B5D8A;
 border-radius:6px;font:inherit;font-size:.95rem;font-weight:600;text-decoration:none;cursor:pointer}
.btn:hover{background-color:#084A6E;border-color:#084A6E}
.btn.ghost{background-color:#fff;color:#0B5D8A;border-color:#CFE3EF}
label{display:block;font-size:.86rem;font-weight:600;color:#16242E;margin-bottom:6px}
input{display:block;width:100%;padding:11px 12px;border:1px solid #DCE4EA;border-radius:6px;
 font:inherit;font-size:.95rem;margin-bottom:16px}
input:focus{outline:none;border-color:#0B5D8A;box-shadow:0 0 0 3px rgba(11,93,138,.14)}
.alert{padding:14px 16px;border-radius:6px;border:1px solid;border-left-width:4px;margin-bottom:18px;font-size:.92rem}
.alert.bad{background-color:#FBEBEA;border-color:#EFC9C6;color:#8F1E17}
.alert.ok{background-color:#E8F4ED;border-color:#BFDFCD;color:#14603A}
.alert.warn{background-color:#FBF3E2;border-color:#EBD9B0;color:#7A5200}
code{background-color:#F4F7F9;padding:2px 6px;border-radius:3px;font-size:.88em;color:#0C2B3E}
.flags{display:flex;gap:8px;margin-top:14px}
.flags img{width:34px;height:23px;border:1px solid #DCE4EA;border-radius:2px}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}
@media(max-width:560px){.grid2{grid-template-columns:1fr}}
CSS;
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install Vexil</title>
<meta name="robots" content="noindex, nofollow">
<style><?= $css ?></style>
</head>
<body>
<div class="wrap">

  <div class="brand">
    <img src="assets/img/logo.svg" alt="" width="44" height="44">
    <div>
      <strong>Vexil</strong>
      <span>Donor Platform Installer</span>
    </div>
  </div>

  <div class="steps">
    <div class="<?= $step > 1 ? 'done' : ($step === 1 ? 'on' : '') ?>">1. Server check</div>
    <div class="<?= $step > 2 ? 'done' : ($step === 2 ? 'on' : '') ?>">2. Database</div>
    <div class="<?= $step > 3 ? 'done' : ($step === 3 ? 'on' : '') ?>">3. Administrator</div>
    <div class="<?= $step === 4 ? 'on' : '' ?>">4. Finish</div>
  </div>

  <?php foreach ($errors as $m): ?><div class="alert bad"><?= e($m) ?></div><?php endforeach; ?>
  <?php foreach ($notices as $m): ?><div class="alert ok"><?= e($m) ?></div><?php endforeach; ?>

  <?php if ($step === 1): ?>
    <div class="card">
      <h1>Server check</h1>
      <p>Vexil needs the following to run on this host.</p>
      <table>
        <thead><tr><th>Requirement</th><th>Found</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($checks as $label => $c): ?>
            <tr>
              <td><?= e($label) ?></td>
              <td><code><?= e($c[1]) ?></code></td>
              <td class="<?= $c[0] ? 'ok' : (strpos($label, 'recommended') !== false || strpos($label, 'mail') !== false ? 'warn' : 'bad') ?>">
                <?= $c[0] ? 'OK' : 'Check this' ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if (!$allRequiredOk): ?>
        <div class="alert bad">
          Fix the items marked above before continuing. In cPanel you can change the PHP version
          and enable extensions under <strong>Select PHP Version</strong>.
        </div>
      <?php else: ?>
        <a class="btn" href="install.php?step=2">Continue to the database</a>
      <?php endif; ?>
    </div>

  <?php elseif ($step === 2): ?>
    <div class="card">
      <h1>Database</h1>

      <?php if (!$dbOk): ?>
        <div class="alert bad">
          <strong>Cannot connect to MySQL.</strong><br>
          <?= e($dbError) ?>
        </div>
        <p>Open <code>includes/config.php</code> and set <code>DB_NAME</code>, <code>DB_USER</code>
           and <code>DB_PASS</code> to the values from cPanel &rarr; <strong>MySQL Databases</strong>.
           On cPanel these usually start with your account name, for example
           <code>myaccount_vexil</code>.</p>
        <p>Then reload this page.</p>
        <a class="btn ghost" href="install.php?step=2">Test again</a>

      <?php elseif ($installed): ?>
        <div class="alert ok">
          Connected to <code><?= e(DB_NAME) ?></code> and the Vexil tables already exist.
        </div>
        <a class="btn" href="install.php?step=3">Continue</a>

      <?php else: ?>
        <div class="alert ok">Connected to <code><?= e(DB_NAME) ?></code> successfully.</div>
        <p>This will create the Vexil tables and seed the five donor categories with their
           compensation rates. Existing tables of the same name are left untouched.</p>
        <form method="post">
          <input type="hidden" name="action" value="migrate">
          <button class="btn" type="submit">Create the tables</button>
        </form>
      <?php endif; ?>
    </div>

  <?php elseif ($step === 3): ?>
    <div class="card">
      <h1>Administrator account</h1>

      <?php
        $seedCfg  = admin_seed_env_config();
        $hasEnvPw = $seedCfg['password'] !== '';
      ?>

      <?php if ($hasAdmin): ?>
        <div class="alert warn">
          An administrator account already exists. Creating another is fine, but if you only
          wanted to finish setup, skip ahead.
        </div>
      <?php endif; ?>

      <?php if ($hasEnvPw): ?>
        <div class="alert ok">
          <strong>ADMIN_SEED_PASSWORD found in .env.</strong> Fields pre-filled from your environment.
          Click <em>Seed from .env</em> to create the account automatically, or adjust the form and
          click <em>Create the administrator</em>.
        </div>
        <form method="post" style="margin-bottom:12px">
          <input type="hidden" name="action" value="admin_from_env">
          <button class="btn" type="submit">Seed from .env</button>
        </form>
        <hr style="border:none;border-top:1px solid #DCE4EA;margin:18px 0">
      <?php endif; ?>

      <p>This account signs in at <code>/admin/</code> and can do everything: review applications,
         set collection dates, pay donors and change prices.</p>

      <form method="post">
        <input type="hidden" name="action" value="admin">
        <div class="grid2">
          <div>
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" required
                   value="<?= e(isset($_POST['full_name']) ? $_POST['full_name'] : $seedCfg['full_name']) ?>">
          </div>
          <div>
            <label for="email">Email address</label>
            <input type="email" id="email" name="email" required
                   value="<?= e(isset($_POST['email']) ? $_POST['email'] : $seedCfg['email']) ?>">
          </div>
          <div>
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required
                   value="<?= e(isset($_POST['username']) ? $_POST['username'] : ($seedCfg['username'] ?: 'admin')) ?>">
          </div>
          <div>
            <label for="password">Password</label>
            <input type="text" id="password" name="password" required
                   value="<?= e(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'), 0, 14)) ?>">
          </div>
        </div>
        <p style="font-size:.85rem;color:#6E8290">
          At least <?= (int) PASSWORD_MIN_LENGTH ?> characters with a letter and a number.
          Write this down now.
        </p>
        <button class="btn" type="submit">Create the administrator</button>
        <?php if ($hasAdmin): ?>
          <a class="btn ghost" href="install.php?step=4" style="margin-left:8px">Skip</a>
        <?php endif; ?>
      </form>
    </div>

  <?php else: ?>
    <div class="card">
      <h1>Vexil is installed</h1>
      <div class="alert bad">
        <strong>Delete install.php now.</strong> While it remains on the server, anyone who finds
        it can create an administrator account. Remove it in cPanel &rarr; File Manager.
      </div>

      <h2>Next steps</h2>
      <ol>
        <li>Delete <code>install.php</code> from the server.</li>
        <li>Sign in at <a href="admin/login.php">/admin/</a> with the account you just created.</li>
        <li>Open <strong>Settings</strong> and put in your real addresses, telephone numbers and
            collection suite details.</li>
        <li>Open <strong>Categories &amp; Prices</strong> and set the compensation rates you
            actually intend to pay.</li>
        <li>Open <strong>Email Log</strong> and send yourself a test message to confirm mail works
            on this host.</li>
        <li>Set <code>DEBUG</code> to <code>false</code> in <code>includes/config.php</code> and
            put a real address in <code>MAIL_FROM</code>.</li>
      </ol>

      <p style="margin-top:22px">
        <a class="btn" href="admin/login.php">Go to the admin panel</a>
        <a class="btn ghost" href="index.php" style="margin-left:8px">View the website</a>
      </p>

      <div class="flags">
        <img src="assets/img/flags/us.svg" alt="Flag of the United States">
        <img src="assets/img/flags/ke.svg" alt="Flag of Kenya">
      </div>
    </div>
  <?php endif; ?>

</div>
</body>
</html>
