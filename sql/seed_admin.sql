-- ===========================================================================
--  VEXIL - administrator seed (TEMPLATE)
-- ===========================================================================
--
--  Passwords are stored as bcrypt hashes. You cannot write one by hand, and
--  this file deliberately does NOT ship with a working password: this
--  repository is public, and a default admin credential in it would be a live
--  way into every Vexil site that ever ran this file.
--
--  Generate your own statement instead. From the project folder:
--
--      php tools/seed-admin.php --sql \
--          --username=youradmin \
--          --email=you@yourdomain.com \
--          --name="Your Name"
--
--  That prints a ready-to-run INSERT with a real hash, plus the plaintext
--  password once. Paste the INSERT into cPanel > phpMyAdmin > SQL, write the
--  password down, then sign in at /admin/login.php and change it.
--
--  If you have command-line access to the server, skip the SQL entirely:
--
--      php tools/seed-admin.php --random --username=youradmin --email=you@yourdomain.com
--
--  which creates the account and prints a strong random password.
--
--  Resetting a locked-out administrator:
--
--      php tools/seed-admin.php --update --random --username=youradmin
--
-- ===========================================================================


-- ---------------------------------------------------------------------------
-- Template. Replace the three placeholders before running.
-- PASTE_BCRYPT_HASH_HERE must come from tools/seed-admin.php --sql
-- ---------------------------------------------------------------------------

-- INSERT INTO `users`
--   (`username`, `email`, `password_hash`, `full_name`, `role`, `status`,
--    `donor_status`, `must_apply`, `has_logged_in`)
-- VALUES
--   ('CHANGE_USERNAME',
--    'CHANGE_EMAIL',
--    'PASTE_BCRYPT_HASH_HERE',
--    'CHANGE_FULL_NAME',
--    'admin', 'active', 'none', 0, 0)
-- ON DUPLICATE KEY UPDATE
--   `password_hash` = VALUES(`password_hash`),
--   `role`          = 'admin',
--   `status`        = 'active';


-- ---------------------------------------------------------------------------
-- Useful one-liners
-- ---------------------------------------------------------------------------

-- Who currently has access?
-- SELECT id, username, email, role, status, last_login_at
--   FROM users WHERE role IN ('admin','staff') ORDER BY role, username;

-- Promote an existing donor account to administrator (no password change):
-- UPDATE users SET role = 'admin' WHERE username = 'CHANGE_USERNAME';

-- Suspend an administrator without deleting them:
-- UPDATE users SET status = 'suspended' WHERE username = 'CHANGE_USERNAME';
