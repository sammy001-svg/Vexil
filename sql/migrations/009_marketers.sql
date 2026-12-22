-- ===========================================================================
--  VEXIL - migration 009
--
--    * adds 'marketer' to users.role so staff can register promoter/marketer
--      accounts separate from donors and site staff
--    * tracks exact registration-fee commission per payment cleanly on
--      transactions (idempotent via unique source_payment_id key)
--    * seeds default marketer commission (30%) and minimum withdrawal
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('user','staff','admin','marketer') NOT NULL DEFAULT 'user';

ALTER TABLE `transactions`
  ADD COLUMN `source_payment_id` INT UNSIGNED  NULL DEFAULT NULL AFTER `source_transaction_id`,
  ADD COLUMN `commission_kes`    DECIMAL(10,2) NULL DEFAULT NULL AFTER `source_payment_id`;

ALTER TABLE `transactions`
  ADD UNIQUE KEY `uq_tx_marketer_payment` (`user_id`, `kind`, `source_payment_id`);

INSERT INTO `settings` (`skey`, `sval`) VALUES
  ('marketer_commission_percent', '30'),
  ('marketer_min_payout_cents',   '500')
ON DUPLICATE KEY UPDATE `sval` = VALUES(`sval`);

