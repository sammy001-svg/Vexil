<?php
/**
 * VEXIL - shared administrator account seeder
 * ---------------------------------------------------------------------------
 * Used by both install.php and tools/seed-admin.php so validation and
 * creation/update rules live in one place.
 */

/**
 * Load ADMIN_SEED_* configuration from .env / environment.
 *
 * @return array
 */
function admin_seed_env_config()
{
    if (!function_exists('env')) {
        require_once __DIR__ . '/env.php';
        load_env_file(dirname(__DIR__) . '/.env');
    }

    return array(
        'full_name' => trim((string) env('ADMIN_SEED_NAME', 'Vexil Administrator')),
        'email'     => trim((string) env('ADMIN_SEED_EMAIL', 'admin@vexil.com')),
        'username'  => trim((string) env('ADMIN_SEED_USERNAME', 'admin')),
        'password'  => (string) env('ADMIN_SEED_PASSWORD', ''),
    );
}

/**
 * Validate administrator account fields. Returns a list of error messages.
 *
 * @param string $name
 * @param string $email
 * @param string $username
 * @param string $password
 * @return array
 */
function admin_seed_validate($name, $email, $username, $password)
{
    $errors = array();

    if (strlen(trim((string) $name)) < 3) {
        $errors[] = 'Enter the administrator full name.';
    }
    if (!valid_email($email)) {
        $errors[] = 'Enter a valid email address.';
    }
    if (!preg_match('/^[a-zA-Z0-9._-]{3,40}$/', (string) $username)) {
        $errors[] = 'The username may contain letters, numbers, dots, dashes and underscores only.';
    }
    $problem = password_problem((string) $password);
    if ($problem) {
        $errors[] = $problem;
    }

    return $errors;
}

/**
 * Create (or optionally update) an administrator user.
 *
 * @param string $name
 * @param string $email
 * @param string $username
 * @param string $password
 * @param bool   $updateExisting When true, updates an existing matching admin account
 * @return array{ok:bool,action:string,id:?int,errors:array}
 */
function admin_seed_upsert($name, $email, $username, $password, $updateExisting = false)
{
    $name     = trim((string) $name);
    $email    = trim((string) $email);
    $username = trim((string) $username);
    $password = (string) $password;

    $errors = admin_seed_validate($name, $email, $username, $password);
    if ($errors) {
        return array('ok' => false, 'action' => 'error', 'id' => null, 'errors' => $errors);
    }

    $matches = all(
        'SELECT id, username, email, role FROM users WHERE username = ? OR email = ?',
        array($username, $email)
    );

    if (count($matches) > 1) {
        return array(
            'ok'     => false,
            'action' => 'conflict',
            'id'     => null,
            'errors' => array('Username and email belong to different existing accounts.'),
        );
    }

    if (count($matches) === 1) {
        $existing = $matches[0];
        if (!$updateExisting) {
            return array(
                'ok'     => false,
                'action' => 'exists',
                'id'     => (int) $existing['id'],
                'errors' => array('That username or email is already taken.'),
            );
        }

        if ($existing['role'] !== 'admin') {
            return array(
                'ok'     => false,
                'action' => 'conflict',
                'id'     => (int) $existing['id'],
                'errors' => array('Existing account with that username or email is not an admin.'),
            );
        }

        update_row('users', array(
            'username'      => $username,
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'full_name'     => $name,
            'status'        => 'active',
            'must_apply'    => 0,
        ), 'id = ?', array((int) $existing['id']));

        return array(
            'ok'     => true,
            'action' => 'updated',
            'id'     => (int) $existing['id'],
            'errors' => array(),
        );
    }

    $id = insert('users', array(
        'username'      => $username,
        'email'         => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'full_name'     => $name,
        'role'          => 'admin',
        'status'        => 'active',
        'donor_status'  => 'none',
        'must_apply'    => 0,
    ));

    return array(
        'ok'     => true,
        'action' => 'created',
        'id'     => (int) $id,
        'errors' => array(),
    );
}

/**
 * Seed the administrator account using ADMIN_SEED_* variables from .env.
 *
 * @param bool $updateExisting
 * @return array{ok:bool,action:string,id:?int,errors:array,config:array}
 */
function admin_seed_from_env($updateExisting = false)
{
    $cfg = admin_seed_env_config();
    if (trim($cfg['password']) === '') {
        return array(
            'ok'     => false,
            'action' => 'skipped',
            'id'     => null,
            'errors' => array('ADMIN_SEED_PASSWORD is not set in .env.'),
            'config' => $cfg,
        );
    }

    $res           = admin_seed_upsert($cfg['full_name'], $cfg['email'], $cfg['username'], $cfg['password'], $updateExisting);
    $res['config'] = $cfg;
    return $res;
}

