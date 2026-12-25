-- ===========================================================================
--  VEXIL - migration 010
--
--    * adds 'upgrade' to payments.purpose so top-up fees sit on the same
--      STK Push / Manual Paybill rails as registration fees
--    * adds category_upgrades so staff can approve a registered, paid donor
--      for a higher category without a second application, track the top-up
--      difference in KES, and unlock the new tier once the difference clears
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

ALTER TABLE `payments`
  MODIFY COLUMN `purpose` ENUM('registration','rebooking','upgrade','other') NOT NULL DEFAULT 'registration';

CREATE TABLE IF NOT EXISTS `category_upgrades` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference`        VARCHAR(24)  NOT NULL,
  `user_id`          INT UNSIGNED NOT NULL,
  `from_category_id` INT UNSIGNED NOT NULL,
  `to_category_id`   INT UNSIGNED NOT NULL,
  `paid_so_far_kes`  INT UNSIGNED NOT NULL DEFAULT 0,
  `target_fee_kes`   INT UNSIGNED NOT NULL DEFAULT 0,
  `difference_kes`   INT UNSIGNED NOT NULL DEFAULT 0,
  `payment_id`       INT UNSIGNED      DEFAULT NULL,
  `status`           ENUM('approved','completed','cancelled') NOT NULL DEFAULT 'approved',
  `note`             TEXT              DEFAULT NULL,
  `approved_by`      INT UNSIGNED      DEFAULT NULL,
  `approved_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at`     DATETIME          DEFAULT NULL,
  `cancelled_by`     INT UNSIGNED      DEFAULT NULL,
  `cancelled_at`     DATETIME          DEFAULT NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_upgrade_reference` (`reference`),
  KEY `ix_upgrade_user` (`user_id`, `status`),
  KEY `ix_upgrade_payment` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

