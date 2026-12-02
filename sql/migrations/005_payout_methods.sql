-- ===========================================================================
--  VEXIL - migration 005
--
--    * withdrawals are paid by bank transfer or PayPal
--    * a donor keeps a PayPal address on file alongside their bank details
--    * each payout keeps an encrypted copy of where it is to be paid, taken
--      when it is requested
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

-- 'mpesa' and 'wire' stay in the list only so payouts already recorded that
-- way remain valid rows. Nothing new is created with them.
ALTER TABLE `payouts`
  MODIFY COLUMN `method` ENUM('bank','paypal','mpesa','wire') NOT NULL DEFAULT 'bank';

-- Room for a full PayPal address in the human-readable destination.
ALTER TABLE `payouts`
  MODIFY COLUMN `destination` VARCHAR(220) NOT NULL DEFAULT '';

-- Where this payout is to go, frozen at the moment it was requested and
-- encrypted, because it holds a full account number. Staff processing the
-- payout read it from here, so a donor editing their bank details afterwards
-- cannot change where an already-requested payment is sent.
ALTER TABLE `payouts`
  ADD COLUMN `payee_enc` TEXT NULL DEFAULT NULL AFTER `destination`;

-- A PayPal address is an identifier, not a secret, and the person sending
-- the money needs it in full, so it is stored as it is.
ALTER TABLE `users`
  ADD COLUMN `paypal_email` VARCHAR(190) NULL DEFAULT NULL AFTER `bank_updated_at`;
