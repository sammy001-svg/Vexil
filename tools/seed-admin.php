<?php
/**
 * VEXIL - CLI administrator login seeder
 * ---------------------------------------------------------------------------
 * Reads ADMIN_SEED_NAME, ADMIN_SEED_EMAIL, ADMIN_SEED_USERNAME and
 * ADMIN_SEED_PASSWORD from .env (or process environment) and creates or
 * updates the administrator account.
 *
 * Usage:
 *   php tools/seed-admin.php           Create admin if it does not exist yet
 *   php tools/seed-admin.php --update  Also update password/details if it exists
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

$args = isset($argv) && is_array($argv) ? array_slice($argv, 1) : array();
if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
    echo "Usage:\n";
    echo "  php tools/seed-admin.php           Create admin from ADMIN_SEED_* in .env\n";
    echo "  php tools/seed-admin.php --update  Update existing matching admin from .env\n";
    exit(0);
}

$updateExisting = in_array('--update', $args, true);

if (!db_installed()) {
    fwrite(STDERR, "ERROR: Database tables are not installed yet. Import sql/schema.sql or run install.php first.\n");
    exit(1);
}

$result = admin_seed_from_env($updateExisting);
$cfg    = $result['config'];

if ($result['action'] === 'skipped') {
    fwrite(STDERR, "SKIPPED: ADMIN_SEED_PASSWORD is empty in .env.\n");
    fwrite(STDERR, "Set ADMIN_SEED_NAME, ADMIN_SEED_EMAIL, ADMIN_SEED_USERNAME and ADMIN_SEED_PASSWORD in .env, then run again.\n");
    exit(1);
}

if (!$result['ok']) {
    if ($result['action'] === 'exists') {
        echo "OK: Admin account '{$cfg['username']}' ({$cfg['email']}) already exists (id={$result['id']}).\n";
        echo "Run with --update to update its password and profile from .env.\n";
        exit(0);
    }
    foreach ($result['errors'] as $err) {
        fwrite(STDERR, "ERROR: {$err}\n");
    }
    exit(1);
}

$verb = $result['action'] === 'updated' ? 'Updated' : 'Created';
echo "OK: {$verb} admin account '{$cfg['username']}' ({$cfg['email']}, id={$result['id']}).\n";
echo "Tip: Clear ADMIN_SEED_PASSWORD in .env after seeding if you do not want the plain password kept on disk.\n";

