-- ===========================================================================
--  VEXIL - administrator seed
-- ===========================================================================
--
--  Creates the first administrator so you can sign in to /admin/.
--  Unlike most SQL in this repository, this file is meant to be RUN, not
--  read: import it in cPanel > phpMyAdmin > SQL, or from a shell with
--
--      mysql -u YOURUSER -p YOURDATABASE < sql/seed_admin.sql
--
--  Safe to run twice: the ON DUPLICATE KEY clause resets the account back to
--  the default rather than creating a second one.
--
--  ---------------------------------------------------------------------
--   SIGN IN WITH        username : admin
--                       password : VexilAdmin#2026
--  ---------------------------------------------------------------------
--
--  THAT PASSWORD IS PUBLIC. It is printed above, in a repository anyone can
--  read. It is only safe because `must_change_password` is set to 1 below:
--  the account cannot reach a single admin page until the password has been
--  replaced. Your first sign-in goes straight to the change screen.
--
--  Even so, do not leave a freshly seeded site reachable on the internet
--  before you have signed in once and set your own password.
--
--  PREFER NOT TO USE A PUBLISHED PASSWORD AT ALL?
--  Generate a private one, which never touches this repository:
--
--      php tools/seed-admin.php --random
--          creates the account and prints a strong password once
--
--      php tools/seed-admin.php --sql --random
--          prints an INSERT like the one below with your own hash, for
--          servers where you only have phpMyAdmin
--
--  REQUIREMENTS
--  Run sql/schema.sql first, plus sql/migrations/002_force_password_change.sql
--  (or just open /install.php, which applies everything in order).
--
-- ===========================================================================

SET NAMES utf8mb4;

INSERT INTO `users`
  (`username`, `email`, `password_hash`, `full_name`, `role`, `status`,
   `donor_status`, `must_apply`, `has_logged_in`, `must_change_password`)
VALUES
  ('admin',
   'admin@vexil.local',
   -- bcrypt hash of: VexilAdmin#2026
   '$2y$10$uRsm/eQTrDTkKzNI1wAYru/b6yNVl5QNAjNMQCxIZoUKdPbeTg/t6',
   'Vexil Administrator',
   'admin', 'active', 'none', 0, 0, 1)
ON DUPLICATE KEY UPDATE
  `password_hash`        = VALUES(`password_hash`),
  `full_name`            = VALUES(`full_name`),
  `role`                 = 'admin',
  `status`               = 'active',
  `must_change_password` = 1;


-- ---------------------------------------------------------------------------
-- Confirm it worked. Should return one row, with must_change_password = 1.
-- ---------------------------------------------------------------------------
SELECT `id`, `username`, `email`, `role`, `status`, `must_change_password`
  FROM `users`
 WHERE `username` = 'admin';


-- ===========================================================================
--  Useful one-liners, commented out on purpose.
-- ===========================================================================

-- Who currently has access?
-- SELECT id, username, email, role, status, last_login_at
--   FROM users WHERE role IN ('admin','staff') ORDER BY role, username;

-- Lock an administrator out without deleting them:
-- UPDATE users SET status = 'suspended' WHERE username = 'admin';

-- Force someone to pick a new password at their next sign-in:
-- UPDATE users SET must_change_password = 1 WHERE username = 'admin';

-- Promote an existing donor account to administrator (keeps their password):
-- UPDATE users SET role = 'admin' WHERE username = 'CHANGE_ME';
