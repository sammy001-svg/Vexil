<?php
/**
 * VEXIL - CLI administrator login seeder
 * ---------------------------------------------------------------------------
 * By default this reads ADMIN_SEED_NAME, ADMIN_SEED_EMAIL, ADMIN_SEED_USERNAME
 * and ADMIN_SEED_PASSWORD from .env (or the process environment) and creates or
 * updates the administrator account.
 *
 * Any of those can be overridden on the command line, and the password can be
 * generated instead of stored, so no plaintext has to sit in .env at all.
 *
 * Usage:
 *   php tools/seed-admin.php                 Create admin from ADMIN_SEED_* in .env
 *   php tools/seed-admin.php --update        Also update an existing matching admin
 *   php tools/seed-admin.php --random        Generate a strong password, print once
 *   php tools/seed-admin.php --password=...  Use this password
 *   php tools/seed-admin.php --username=sam --email=sam@vexil.com --name="Sam O"
 *   php tools/seed-admin.php --sql           Print SQL instead of touching the database
 *
 * --sql is for shared hosting with phpMyAdmin but no SSH: it needs no database
 * connection, prints a ready-to-run INSERT containing a real bcrypt hash, and
 * shows the plaintext password once so you can write it down.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

$root = dirname(__DIR__);
if (is_file($root . '/includes/config.php')) {
    require_once $root . '/includes/config.php';
} elseif (is_file($root . '/.env')) {
    require_once $root . '/includes/config.sample.php';
} else {
    fwrite(STDERR, "ERROR: Neither includes/config.php nor .env was found.\n");
    exit(1);
}

require_once $root . '/includes/db.php';
require_once $root . '/includes/functions.php';
require_once $root . '/includes/admin_seed.php';

// ---------------------------------------------------------------------------
// Arguments
// ---------------------------------------------------------------------------
$args = isset($argv) && is_array($argv) ? array_slice($argv, 1) : array();

if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
    echo "Usage:\n";
    echo "  php tools/seed-admin.php                 Create admin from ADMIN_SEED_* in .env\n";
    echo "  php tools/seed-admin.php --update        Update an existing matching admin\n";
    echo "  php tools/seed-admin.php --random        Generate a strong password, print once\n";
    echo "  php tools/seed-admin.php --password=...  Use this password\n";
    echo "  php tools/seed-admin.php --username=... --email=... --name=\"...\"\n";
    echo "  php tools/seed-admin.php --sql           Print SQL, change nothing (no DB needed)\n";
    exit(0);
}

$updateExisting = in_array('--update', $args, true);
$wantSql        = in_array('--sql', $args, true);
$wantRandom     = in_array('--random', $args, true);

$override = array();
foreach ($args as $arg) {
    if (preg_match('/^--(name|email|username|password)=(.*)$/s', $arg, $m)) {
        $override[$m[1]] = $m[2];
    }
}

/** A strong password with no look-alike characters. */
function seed_admin_password($length = 16)
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $symbols  = '!@#%&*?';
    $out = '';
    for ($i = 0; $i < $length - 2; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    // Guarantee a digit and a symbol so it always passes password_problem().
    $out .= (string) random_int(2, 9);
    $out .= $symbols[random_int(0, strlen($symbols) - 1)];
    return str_shuffle($out);
}

/** Quote a value for MySQL without needing a database connection. */
function seed_admin_quote($value)
{
    return "'" . addslashes((string) $value) . "'";
}

// ---------------------------------------------------------------------------
// Resolve the account details: .env first, command line wins
// ---------------------------------------------------------------------------
$cfg = admin_seed_env_config();
foreach (array('name' => 'full_name', 'email' => 'email', 'username' => 'username', 'password' => 'password') as $flag => $key) {
    if (isset($override[$flag])) {
        $cfg[$key] = $override[$flag];
    }
}

$generated = false;
if ($wantRandom || ($wantSql && trim($cfg['password']) === '')) {
    $cfg['password'] = seed_admin_password();
    $generated = true;
}

if (trim($cfg['password']) === '') {
    fwrite(STDERR, "SKIPPED: no password supplied.\n");
    fwrite(STDERR, "Set ADMIN_SEED_PASSWORD in .env, or pass --password=... , or use --random\n");
    fwrite(STDERR, "to have one generated for you (nothing is then stored in .env).\n");
    exit(1);
}

$errors = admin_seed_validate($cfg['full_name'], $cfg['email'], $cfg['username'], $cfg['password']);
if ($errors) {
    foreach ($errors as $err) {
        fwrite(STDERR, "ERROR: {$err}\n");
    }
    exit(1);
}

// ---------------------------------------------------------------------------
// SQL mode: print only, no database connection required
// ---------------------------------------------------------------------------
if ($wantSql) {
    $hash = password_hash($cfg['password'], PASSWORD_DEFAULT);

    echo "\n";
    echo "-- Vexil administrator. Generated " . gmdate('Y-m-d H:i:s') . " UTC.\n";
    echo "-- The hash below is bcrypt. The plaintext password is NOT in this SQL.\n";
    echo "-- Run it once in cPanel > phpMyAdmin > SQL, then sign in and change the password.\n\n";
    echo "INSERT INTO `users`\n";
    echo "  (`username`, `email`, `password_hash`, `full_name`, `role`, `status`,\n";
    echo "   `donor_status`, `must_apply`, `has_logged_in`)\n";
    echo "VALUES\n";
    echo "  (" . seed_admin_quote($cfg['username']) . ",\n";
    echo "   " . seed_admin_quote($cfg['email']) . ",\n";
    echo "   " . seed_admin_quote($hash) . ",\n";
    echo "   " . seed_admin_quote($cfg['full_name']) . ",\n";
    echo "   'admin', 'active', 'none', 0, 0)\n";
    echo "ON DUPLICATE KEY UPDATE\n";
    echo "  `password_hash` = VALUES(`password_hash`),\n";
    echo "  `role`          = 'admin',\n";
    echo "  `status`        = 'active';\n\n";
    echo "-- Username : " . $cfg['username'] . "\n";
    echo "-- Password : " . $cfg['password'] . ($generated ? "   (generated)" : "") . "\n";
    echo "-- Write the password down now. It is not stored anywhere.\n\n";
    exit(0);
}

// ---------------------------------------------------------------------------
// Database mode
// ---------------------------------------------------------------------------
if (!db_installed()) {
    fwrite(STDERR, "ERROR: Database tables are not installed yet. Import sql/schema.sql or run install.php first.\n");
    exit(1);
}

$result = admin_seed_upsert(
    $cfg['full_name'],
    $cfg['email'],
    $cfg['username'],
    $cfg['password'],
    $updateExisting
);

if (!$result['ok']) {
    if ($result['action'] === 'exists') {
        echo "OK: Admin account '{$cfg['username']}' ({$cfg['email']}) already exists (id={$result['id']}).\n";
        echo "Run with --update to update its password and profile.\n";
        exit(0);
    }
    foreach ($result['errors'] as $err) {
        fwrite(STDERR, "ERROR: {$err}\n");
    }
    exit(1);
}

$verb = $result['action'] === 'updated' ? 'Updated' : 'Created';
echo "OK: {$verb} admin account '{$cfg['username']}' ({$cfg['email']}, id={$result['id']}).\n";

if ($generated) {
    echo "\n";
    echo "  Password : {$cfg['password']}\n";
    echo "\n";
    echo "  Shown once and stored only as a bcrypt hash. Write it down now.\n";
} else {
    echo "Tip: clear ADMIN_SEED_PASSWORD in .env after seeding, or use --random next time\n";
    echo "     so no plaintext password is ever written to disk.\n";
}
echo "\nSign in at /admin/login.php and change the password.\n\n";
