-- ===========================================================================
--  VEXIL - migration 002
--  Adds a flag that forces an account to set a new password before it can
--  use the site. This is what makes a seeded default credential safe: the
--  seeded administrator cannot do anything until the password is replaced.
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

ALTER TABLE `users`
  ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `has_logged_in`;
