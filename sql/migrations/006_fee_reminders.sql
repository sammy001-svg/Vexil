-- ===========================================================================
--  VEXIL - migration 006
--
--    * remembers when a donor was last reminded to complete their
--      registration payment, so staff can see it and avoid repeat texts
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

ALTER TABLE `users`
  ADD COLUMN `fee_reminder_at`    DATETIME          NULL DEFAULT NULL AFTER `must_apply`,
  ADD COLUMN `fee_reminder_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `fee_reminder_at`;

