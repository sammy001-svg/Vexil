-- ===========================================================================
--  VEXIL - migration 007
--
--    * registration fees can be paid manually through the Paybill, using the
--      donor's application reference as the account number
--    * the donor submits the M-Pesa transaction code; it is verified against
--      payments Safaricom reports to us (C2B confirmation) or by staff
--    * every Paybill payment Safaricom confirms is kept in mpesa_c2b, so a
--      code can be proven, matched once and never reused
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

ALTER TABLE `payments`
  ADD COLUMN `method` ENUM('stk','manual') NOT NULL DEFAULT 'stk' AFTER `purpose`;

ALTER TABLE `payments`
  ADD COLUMN `manual_code`         VARCHAR(20)  NULL DEFAULT NULL AFTER `mpesa_receipt`,
  ADD COLUMN `manual_phone`        VARCHAR(20)  NULL DEFAULT NULL AFTER `manual_code`,
  ADD COLUMN `manual_status`       ENUM('submitted','verified','rejected') NULL DEFAULT NULL AFTER `manual_phone`,
  ADD COLUMN `manual_submitted_at` DATETIME     NULL DEFAULT NULL AFTER `manual_status`,
  ADD COLUMN `manual_attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `manual_submitted_at`,
  ADD COLUMN `manual_note`         VARCHAR(255) NULL DEFAULT NULL AFTER `manual_attempts`;

-- A transaction code can settle one payment only.
ALTER TABLE `payments`
  ADD UNIQUE KEY `uq_payment_manual_code` (`manual_code`);

ALTER TABLE `payments`
  ADD KEY `ix_payment_manual_status` (`manual_status`);

-- Every Paybill payment Safaricom confirms to us.
CREATE TABLE IF NOT EXISTS `mpesa_c2b` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `trans_id`     VARCHAR(20)  NOT NULL,
  `trans_type`   VARCHAR(40)       DEFAULT NULL,
  `trans_time`   DATETIME          DEFAULT NULL,
  `amount_kes`   INT UNSIGNED NOT NULL DEFAULT 0,
  `shortcode`    VARCHAR(20)       DEFAULT NULL,
  `bill_ref`     VARCHAR(40)       DEFAULT NULL,
  `msisdn`       VARCHAR(80)       DEFAULT NULL,
  `payer_name`   VARCHAR(120)      DEFAULT NULL,
  `payment_id`   INT UNSIGNED      DEFAULT NULL,
  `matched_at`   DATETIME          DEFAULT NULL,
  `note`         VARCHAR(255)      DEFAULT NULL,
  `raw`          MEDIUMTEXT        DEFAULT NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_c2b_trans` (`trans_id`),
  KEY `ix_c2b_payment` (`payment_id`),
  KEY `ix_c2b_billref` (`bill_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `settings` (`skey`,`sval`) VALUES
  ('manual_pay_enabled', '1')
ON DUPLICATE KEY UPDATE `sval` = `sval`;

