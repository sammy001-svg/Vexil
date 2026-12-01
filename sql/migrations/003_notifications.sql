-- ===========================================================================
--  VEXIL - migration 003
--  Supports the full notification lifecycle. Both new columns exist so the
--  cron runner can be scheduled as often as you like without ever contacting
--  the same donor twice:
--    * appointments.reminder_sent_at     - session reminder has gone out
--    * payments.fee_reminder_sent_at     - outstanding-fee nudge has gone out
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

ALTER TABLE `appointments`
  ADD COLUMN `reminder_sent_at` DATETIME NULL DEFAULT NULL AFTER `notes`;

ALTER TABLE `appointments`
  ADD KEY `ix_appt_reminder` (`status`, `session_date`, `reminder_sent_at`);

-- Same idea for the one nudge sent to a donor who walked away from the M-Pesa
-- prompt and left their application stuck out of the clinical queue.
ALTER TABLE `payments`
  ADD COLUMN `fee_reminder_sent_at` DATETIME NULL DEFAULT NULL AFTER `attempts`;

ALTER TABLE `payments`
  ADD KEY `ix_payment_fee_nudge` (`status`, `fee_reminder_sent_at`);

-- How many days before a session the reminder goes out. 0 switches it off.
-- Withdrawal notices are governed by the existing sms_on_payment switch, so
-- there is no separate key for them.
INSERT INTO `settings` (`skey`,`sval`) VALUES
  ('sms_reminder_days',  '2'),
  ('sms_on_reminder',    '1')
ON DUPLICATE KEY UPDATE `sval` = VALUES(`sval`);

-- Dropped again: an earlier draft of this file added a switch nothing read.
DELETE FROM `settings` WHERE `skey` = 'sms_on_payout';
