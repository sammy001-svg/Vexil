-- ===========================================================================
--  VEXIL - migration 001
--  Adds: per-package registration fees, M-Pesa STK Push payments, SMS log.
--
--  Safe to run on an existing install. Either:
--    cPanel > phpMyAdmin > select your database > Import > this file
--  or re-open /install.php, which applies every file in sql/migrations/ and
--  skips anything already in place.
-- ===========================================================================
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- 1. Per-package registration fee, in whole Kenyan shillings.
--    M-Pesa only accepts whole KES, so there are no cents here.
--    0 means that package is free to apply for.
-- ---------------------------------------------------------------------------
ALTER TABLE `categories`
  ADD COLUMN `registration_fee_kes` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `price_cents`;

-- Starting fees, scaled with the tier. Change these in Admin > Categories.
UPDATE `categories` SET `registration_fee_kes` = 500  WHERE `slug` = 'standard';
UPDATE `categories` SET `registration_fee_kes` = 1000 WHERE `slug` = 'verified';
UPDATE `categories` SET `registration_fee_kes` = 1500 WHERE `slug` = 'premium';
UPDATE `categories` SET `registration_fee_kes` = 2500 WHERE `slug` = 'elite';
UPDATE `categories` SET `registration_fee_kes` = 5000 WHERE `slug` = 'directed';

-- ---------------------------------------------------------------------------
-- 2. Applications can now wait on payment before entering the review queue.
-- ---------------------------------------------------------------------------
ALTER TABLE `applications`
  MODIFY COLUMN `status`
    ENUM('awaiting_payment','pending','under_review','approved','rejected','withdrawn')
    NOT NULL DEFAULT 'pending';

ALTER TABLE `applications`
  ADD COLUMN `payment_id` INT UNSIGNED NULL DEFAULT NULL AFTER `category_id`,
  ADD COLUMN `fee_kes`    INT UNSIGNED NOT NULL DEFAULT 0 AFTER `payment_id`;

ALTER TABLE `applications` ADD KEY `ix_app_payment` (`payment_id`);

-- ---------------------------------------------------------------------------
-- 3. payments : one row per M-Pesa STK Push attempt
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference`           VARCHAR(24)  NOT NULL,
  `user_id`             INT UNSIGNED NOT NULL,
  `category_id`         INT UNSIGNED      DEFAULT NULL,
  `application_id`      INT UNSIGNED      DEFAULT NULL,
  `purpose`             ENUM('registration','rebooking','other') NOT NULL DEFAULT 'registration',
  `amount_kes`          INT UNSIGNED NOT NULL DEFAULT 0,
  `msisdn`              VARCHAR(20)  NOT NULL,
  `status`              ENUM('pending','processing','paid','failed','cancelled','expired')
                        NOT NULL DEFAULT 'pending',
  `merchant_request_id` VARCHAR(64)       DEFAULT NULL,
  `checkout_request_id` VARCHAR(64)       DEFAULT NULL,
  `mpesa_receipt`       VARCHAR(32)       DEFAULT NULL,
  `result_code`         INT               DEFAULT NULL,
  `result_desc`         VARCHAR(255)      DEFAULT NULL,
  `paid_at`             DATETIME          DEFAULT NULL,
  `confirmed_by`        INT UNSIGNED      DEFAULT NULL,
  `attempts`            TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `raw_request`         MEDIUMTEXT        DEFAULT NULL,
  `raw_callback`        MEDIUMTEXT        DEFAULT NULL,
  `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payment_reference` (`reference`),
  KEY `ix_payment_user` (`user_id`),
  KEY `ix_payment_status` (`status`),
  KEY `ix_payment_checkout` (`checkout_request_id`),
  KEY `ix_payment_receipt` (`mpesa_receipt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. sms_log : every SMS the platform hands to the gateway
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sms_log` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED      DEFAULT NULL,
  `msisdn`      VARCHAR(20)  NOT NULL,
  `message`     TEXT         NOT NULL,
  `template`    VARCHAR(40)       DEFAULT NULL,
  `provider`    VARCHAR(30)  NOT NULL DEFAULT 'shanfix',
  `status`      ENUM('sent','failed','logged','queued') NOT NULL DEFAULT 'logged',
  `provider_id` VARCHAR(80)       DEFAULT NULL,
  `parts`       TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `cost`        DECIMAL(10,4)     DEFAULT NULL,
  `error`       VARCHAR(255)      DEFAULT NULL,
  `response`    TEXT              DEFAULT NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_sms_user` (`user_id`),
  KEY `ix_sms_status` (`status`),
  KEY `ix_sms_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5. Settings
-- ---------------------------------------------------------------------------
INSERT INTO `settings` (`skey`,`sval`) VALUES
  ('sms_enabled',          '1'),
  ('sms_sender_id',        'VEXIL'),
  ('sms_on_register',      '1'),
  ('sms_on_application',   '1'),
  ('sms_on_approval',      '1'),
  ('sms_on_session',       '1'),
  ('sms_on_payment',       '1'),
  ('sms_reminder_days',    '2'),
  ('mpesa_enabled',        '1'),
  ('fee_required',         '1'),
  ('fee_currency_note',    'Registration fees are charged in Kenyan shillings through M-Pesa. Donor compensation is quoted and paid in US dollars.')
ON DUPLICATE KEY UPDATE `sval` = VALUES(`sval`);
