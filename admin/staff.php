<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Staff Accounts';
$pageSubtitle = 'Who can sign in to this administration area';

if (is_post()) {
    require_super_admin();
    csrf_verify();
    $action = input('action');

    try {
        if ($action === 'create') {
            $name  = input('full_name');
            $email = input('email');
            $role  = input('role') === 'admin' ? 'admin' : 'staff';
            $pass  = (string) input('password');

            if (strlen($name) < 3)       { throw new RuntimeException('Enter the full name.'); }
            if (!valid_email($email))    { throw new RuntimeException('Enter a valid email address.'); }
            if (scalar('SELECT 1 FROM users WHERE email = ?', array($email))) {
                throw new RuntimeException('An account already uses that email address.');
            }
            $problem = password_problem($pass);
            if ($problem) { throw new RuntimeException($problem); }

            $username = generate_username($name);
            $newId = insert('users', array(
                'username'      => $username,
                'email'         => $email,
                'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
                'full_name'     => $name,
                'role'          => $role,
                'status'        => 'active',
                'donor_status'  => 'none',
                'must_apply'    => 0,
                'has_logged_in' => 0,
                // You chose this password, so they must replace it before
                // they can use the panel.
                'must_change_password' => 1,
            ));

            $user = one('SELECT * FROM users WHERE id = ?', array($newId));
            mail_custom($user, 'Your Vexil staff account',
                "A staff account has been created for you on the Vexil administration panel.\n\n"
              . "Username: {$username}\nEmail: {$email}\nRole: " . ucfirst($role) . "\n\n"
              . "Sign in at " . url('admin/login.php') . " using the password you were given "
              . "separately, and change it as soon as you are in.");

            audit('staff.create', 'user', $newId, array('role' => $role));
            flash('success', 'Staff account created. Username <code class="mono">' . e($username)
                . '</code> has been emailed to ' . e($email) . '.');

        } elseif ($action === 'role') {
            $uid  = (int) input('id');
            $role = input('role');
            if (!in_array($role, array('admin', 'staff', 'user'), true)) {
                throw new RuntimeException('Unknown role.');
            }
            if ($uid === (int) current_user()['id']) {
                throw new RuntimeException('You cannot change your own role.');
            }
            update_row('users', array('role' => $role), 'id = ?', array($uid));
            audit('staff.role', 'user', $uid, array('role' => $role));
            flash('success', 'Role updated.');

        } elseif ($action === 'suspend') {
            $uid = (int) input('id');
            if ($uid === (int) current_user()['id']) {
                throw new RuntimeException('You cannot suspend your own account.');
            }
            $to = input('to') === 'active' ? 'active' : 'suspended';
            update_row('users', array('status' => $to), 'id = ?', array($uid));
            audit('staff.status', 'user', $uid, array('status' => $to));
            flash('success', 'Account ' . ($to === 'active' ? 'reactivated' : 'suspended') . '.');

        } elseif ($action === 'password') {
            $uid  = (int) input('id');
            $pass = (string) input('password');
            $problem = password_problem($pass);
            if ($problem) { throw new RuntimeException($problem); }
            update_row('users', array(
                'password_hash'        => password_hash($pass, PASSWORD_DEFAULT),
                'must_change_password' => 1,
            ), 'id = ?', array($uid));
            audit('staff.password_reset', 'user', $uid);
            flash('success', 'Password reset. Give it to them through a secure channel &mdash; '
                . 'they will be asked to choose their own the next time they sign in.');
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/staff.php');
}

require_once __DIR__ . '/_header.php';

$staff = all('SELECT * FROM users WHERE role IN ("admin","staff") ORDER BY role ASC, full_name ASC');
$meId  = (int) current_user()['id'];
?>

<?php if (!is_super_admin()): ?>
  <div class="callout callout--warn" style="margin-bottom:1.3rem">
    You are signed in as staff. Only full administrators can create or change staff accounts.
  </div>
<?php endif; ?>

<div class="admin-cols">

  <div class="panel">
    <div class="panel__head">
      <h2>Staff and administrators</h2>
      <span class="muted" style="font-size:.85rem"><?= count($staff) ?> accounts</span>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Name</th><th>Role</th><th>Last signed in</th><th>Status</th><th class="num">Action</th></tr></thead>
        <tbody>
          <?php foreach ($staff as $s): ?>
            <tr>
              <td>
                <div class="person">
                  <span class="avatar-sm"><?= e(strtoupper(substr($s['full_name'], 0, 1))) ?></span>
                  <div>
                    <div class="person__name"><?= e($s['full_name']) ?>
                      <?php if ((int) $s['id'] === $meId): ?>
                        <span class="chip" style="font-size:.7rem">you</span>
                      <?php endif; ?>
                    </div>
                    <div class="person__meta"><?= e($s['username']) ?> &middot; <?= e($s['email']) ?></div>
                  </div>
                </div>
              </td>
              <td><?= $s['role'] === 'admin' ? badge('approved', 'Administrator') : badge('scheduled', 'Staff') ?></td>
              <td><?= $s['last_login_at'] ? e(fmt_date($s['last_login_at'], 'j M Y, g:i A')) : '<span class="muted">never</span>' ?></td>
              <td><?= badge($s['status']) ?></td>
              <td class="num">
                <?php if (is_super_admin() && (int) $s['id'] !== $meId): ?>
                  <div class="table__actions">
                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="role">
                      <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                      <input type="hidden" name="role" value="<?= $s['role'] === 'admin' ? 'staff' : 'admin' ?>">
                      <button class="btn btn--sm btn--ghost" type="submit"
                              data-confirm="Change this account to <?= $s['role'] === 'admin' ? 'staff' : 'administrator' ?>?">
                        Make <?= $s['role'] === 'admin' ? 'staff' : 'admin' ?>
                      </button>
                    </form>
                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="suspend">
                      <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                      <input type="hidden" name="to" value="<?= $s['status'] === 'active' ? 'suspended' : 'active' ?>">
                      <button class="btn btn--sm btn--ghost" type="submit"
                              data-confirm="<?= $s['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> this account?">
                        <?= $s['status'] === 'active' ? 'Suspend' : 'Reactivate' ?>
                      </button>
                    </form>
                  </div>
                <?php else: ?>
                  <span class="muted">&mdash;</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div>
    <?php if (is_super_admin()): ?>
      <div class="panel" style="margin-bottom:1.4rem">
        <div class="panel__head"><h2>Add a staff account</h2></div>
        <div class="panel__body">
          <form method="post" data-guard>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">

            <div class="field">
              <label class="label" for="full_name">Full name</label>
              <input class="input" type="text" id="full_name" name="full_name" required>
            </div>
            <div class="field">
              <label class="label" for="email">Email</label>
              <input class="input" type="email" id="email" name="email" required>
            </div>
            <div class="field">
              <label class="label" for="role">Role</label>
              <select class="select" id="role" name="role">
                <option value="staff">Staff &mdash; review applications, schedule sessions, pay donors</option>
                <option value="admin">Administrator &mdash; everything, including settings and staff</option>
              </select>
            </div>
            <div class="field">
              <label class="label" for="password">Initial password</label>
              <div class="input-group">
                <input class="input" type="text" id="password" name="password" required
                       value="<?= e(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'), 0, 12)) ?>">
              </div>
              <span class="hint">Give it to them in person or by telephone, never by email.</span>
            </div>

            <button class="btn btn--block" type="submit" data-busy="Creating...">Create account</button>
          </form>
        </div>
      </div>

      <div class="panel">
        <div class="panel__head"><h2>Reset a password</h2></div>
        <div class="panel__body">
          <form method="post" data-guard>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="field">
              <label class="label" for="id">Account</label>
              <select class="select" id="id" name="id">
                <?php foreach ($staff as $s): ?>
                  <option value="<?= (int) $s['id'] ?>"><?= e($s['full_name']) ?> (<?= e($s['username']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label class="label" for="newpass">New password</label>
              <input class="input" type="text" id="newpass" name="password" required
                     value="<?= e(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'), 0, 12)) ?>">
            </div>
            <button class="btn btn--ghost btn--block" type="submit"
                    data-confirm="Reset this password now?">Reset password</button>
          </form>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
