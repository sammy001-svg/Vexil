-- ===========================================================================
--  VEXIL - migration 004
--
--    * donor profile photographs
--    * bank details for direct-debit withdrawals, account number encrypted
--    * the referral programme: a code per donor, who referred whom, and when
--      that referral became payable
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Profile photograph. Stores only the file name; the file itself lives in
-- storage/uploads/avatars and is served by account/avatar.php, never linked
-- to directly, so nothing uploaded is ever in a web-reachable folder.
-- ---------------------------------------------------------------------------
ALTER TABLE `users`
  ADD COLUMN `avatar_file` VARCHAR(120) NULL DEFAULT NULL AFTER `city`;

-- ---------------------------------------------------------------------------
-- Bank details, kept on the donor so they are typed once.
--
-- The account number is the only part that identifies the account to someone
-- who should not have it, so it is the only part encrypted. Name, bank and
-- branch stay readable: staff processing a payout need to see them, and
-- encrypting them would mean decrypting on every list.
-- ---------------------------------------------------------------------------
ALTER TABLE `users`
  ADD COLUMN `bank_account_name` VARCHAR(140) NULL DEFAULT NULL AFTER `avatar_file`,
  ADD COLUMN `bank_name`         VARCHAR(140) NULL DEFAULT NULL AFTER `bank_account_name`,
  ADD COLUMN `bank_branch`       VARCHAR(140) NULL DEFAULT NULL AFTER `bank_name`,
  ADD COLUMN `bank_account_enc`  TEXT         NULL DEFAULT NULL AFTER `bank_branch`,
  ADD COLUMN `bank_swift`        VARCHAR(32)  NULL DEFAULT NULL AFTER `bank_account_enc`,
  ADD COLUMN `bank_updated_at`   DATETIME     NULL DEFAULT NULL AFTER `bank_swift`;

-- ---------------------------------------------------------------------------
-- Referrals.
--
-- referred_by is deliberately not a foreign key: a referrer whose account is
-- later closed must not cascade away the referred donor's own record, and the
-- bonus already paid stands on the ledger regardless.
--
-- referral_qualified_at is set when the referred donor's application has been
-- released into review with the registration fee settled. Until then nothing
-- is payable, so one nullable timestamp answers "does this count yet".
-- ---------------------------------------------------------------------------
ALTER TABLE `users`
  ADD COLUMN `referral_code`         VARCHAR(16)  NULL DEFAULT NULL AFTER `bank_updated_at`,
  ADD COLUMN `referred_by`           INT UNSIGNED NULL DEFAULT NULL AFTER `referral_code`,
  ADD COLUMN `referral_qualified_at` DATETIME     NULL DEFAULT NULL AFTER `referred_by`;

ALTER TABLE `users`
  ADD UNIQUE KEY `uq_users_referral_code` (`referral_code`);

ALTER TABLE `users`
  ADD KEY `ix_users_referred_by` (`referred_by`, `referral_qualified_at`);

-- ---------------------------------------------------------------------------
-- A referral bonus is an ordinary ledger credit of kind 'referral'. Recording
-- which donor's earning produced it keeps the bonus idempotent: one bonus per
-- source transaction, however many times a job re-runs.
-- ---------------------------------------------------------------------------
ALTER TABLE `transactions`
  ADD COLUMN `source_transaction_id` INT UNSIGNED NULL DEFAULT NULL AFTER `appointment_id`;

ALTER TABLE `transactions`
  ADD UNIQUE KEY `uq_tx_referral_source` (`user_id`, `kind`, `source_transaction_id`);

-- ---------------------------------------------------------------------------
-- Programme rules.
--   referral_percent  share of a referred donor's compensation paid to their
--                     referrer, as a whole percentage. The referred donor is
--                     never reduced - the company funds the bonus.
-- ---------------------------------------------------------------------------
INSERT INTO `settings` (`skey`,`sval`) VALUES
  ('referrals_open',   '1'),
  ('referral_percent', '15'),
  ('avatar_max_kb',    '4096')
ON DUPLICATE KEY UPDATE `sval` = VALUES(`sval`);
