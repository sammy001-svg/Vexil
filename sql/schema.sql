-- ===========================================================================
--  VEXIL - Donor Compensation Platform
--  MySQL / MariaDB schema. Import through cPanel > phpMyAdmin > Import,
--  or let /install.php run it for you.
-- ===========================================================================
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- settings : editable key/value configuration managed from the admin panel
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `skey`       VARCHAR(64)  NOT NULL,
  `sval`       TEXT         NULL,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- users : donors (role=user) and staff (role=staff / role=admin)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`        VARCHAR(40)  NOT NULL,
  `email`           VARCHAR(190) NOT NULL,
  `password_hash`   VARCHAR(255) NOT NULL,
  `full_name`       VARCHAR(120) NOT NULL,
  `phone`           VARCHAR(40)       DEFAULT NULL,
  `dob`             DATE              DEFAULT NULL,
  `country`         VARCHAR(80)       DEFAULT NULL,
  `city`            VARCHAR(80)       DEFAULT NULL,
  `role`            ENUM('user','staff','admin') NOT NULL DEFAULT 'user',
  `status`          ENUM('active','suspended','closed') NOT NULL DEFAULT 'active',
  `donor_status`    ENUM('none','pending','approved','rejected','retired') NOT NULL DEFAULT 'none',
  `category_id`     INT UNSIGNED      DEFAULT NULL,
  `must_apply`      TINYINT(1)   NOT NULL DEFAULT 1,
  `has_logged_in`   TINYINT(1)   NOT NULL DEFAULT 0,
  `last_login_at`   DATETIME          DEFAULT NULL,
  `last_login_ip`   VARCHAR(45)       DEFAULT NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `ix_users_role` (`role`),
  KEY `ix_users_donor_status` (`donor_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- categories : donor tiers shown on the homepage, with compensation rates
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`            VARCHAR(60)  NOT NULL,
  `name`            VARCHAR(80)  NOT NULL,
  `tagline`         VARCHAR(190)      DEFAULT NULL,
  `description`     TEXT              DEFAULT NULL,
  `price_cents`     INT UNSIGNED NOT NULL DEFAULT 0,
  `screening_level` VARCHAR(80)       DEFAULT NULL,
  `monthly_cap`     TINYINT UNSIGNED NOT NULL DEFAULT 8,
  `requirements`    TEXT              DEFAULT NULL,
  `benefits`        TEXT              DEFAULT NULL,
  `photo_key`       VARCHAR(60)       DEFAULT NULL,
  `is_featured`     TINYINT(1)   NOT NULL DEFAULT 0,
  `is_active`       TINYINT(1)   NOT NULL DEFAULT 1,
  `sort_order`      SMALLINT     NOT NULL DEFAULT 0,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- applications : a request from a donor to join a category
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `applications` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference`       VARCHAR(24)  NOT NULL,
  `user_id`         INT UNSIGNED NOT NULL,
  `category_id`     INT UNSIGNED NOT NULL,
  `status`          ENUM('pending','under_review','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
  `height_cm`       SMALLINT UNSIGNED DEFAULT NULL,
  `weight_kg`       SMALLINT UNSIGNED DEFAULT NULL,
  `blood_type`      VARCHAR(8)        DEFAULT NULL,
  `eye_color`       VARCHAR(30)       DEFAULT NULL,
  `hair_color`      VARCHAR(30)       DEFAULT NULL,
  `ethnicity`       VARCHAR(60)       DEFAULT NULL,
  `education`       VARCHAR(60)       DEFAULT NULL,
  `occupation`      VARCHAR(90)       DEFAULT NULL,
  `marital_status`  VARCHAR(30)       DEFAULT NULL,
  `tobacco`         ENUM('no','occasional','yes') NOT NULL DEFAULT 'no',
  `alcohol`         ENUM('no','occasional','yes') NOT NULL DEFAULT 'no',
  `medications`     TEXT              DEFAULT NULL,
  `medical_history` TEXT              DEFAULT NULL,
  `family_history`  TEXT              DEFAULT NULL,
  `motivation`      TEXT              DEFAULT NULL,
  `consent_terms`   TINYINT(1)   NOT NULL DEFAULT 0,
  `consent_screen`  TINYINT(1)   NOT NULL DEFAULT 0,
  `admin_notes`     TEXT              DEFAULT NULL,
  `reject_reason`   TEXT              DEFAULT NULL,
  `reviewed_by`     INT UNSIGNED      DEFAULT NULL,
  `reviewed_at`     DATETIME          DEFAULT NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_app_reference` (`reference`),
  KEY `ix_app_user` (`user_id`),
  KEY `ix_app_status` (`status`),
  KEY `ix_app_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- appointments : harvesting / collection sessions scheduled by the admin
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`        INT UNSIGNED NOT NULL,
  `application_id` INT UNSIGNED      DEFAULT NULL,
  `category_id`    INT UNSIGNED      DEFAULT NULL,
  `session_date`   DATE         NOT NULL,
  `session_time`   TIME              DEFAULT '09:00:00',
  `facility`       VARCHAR(140) NOT NULL DEFAULT 'Vexil Andrology Suite',
  `city`           VARCHAR(80)  NOT NULL DEFAULT 'Nairobi',
  `country`        VARCHAR(80)  NOT NULL DEFAULT 'Kenya',
  `status`         ENUM('scheduled','completed','missed','cancelled') NOT NULL DEFAULT 'scheduled',
  `instructions`   TEXT              DEFAULT NULL,
  `notes`          TEXT              DEFAULT NULL,
  `created_by`     INT UNSIGNED      DEFAULT NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_appt_user` (`user_id`),
  KEY `ix_appt_date` (`session_date`),
  KEY `ix_appt_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- transactions : donor ledger. pending -> available -> paid
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transactions` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`        INT UNSIGNED NOT NULL,
  `appointment_id` INT UNSIGNED      DEFAULT NULL,
  `direction`      ENUM('credit','debit') NOT NULL DEFAULT 'credit',
  `kind`           ENUM('session','bonus','referral','adjustment','payout') NOT NULL DEFAULT 'session',
  `amount_cents`   INT          NOT NULL DEFAULT 0,
  `status`         ENUM('pending','available','paid','cancelled') NOT NULL DEFAULT 'pending',
  `description`    VARCHAR(190) NOT NULL DEFAULT '',
  `reference`      VARCHAR(40)       DEFAULT NULL,
  `created_by`     INT UNSIGNED      DEFAULT NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_tx_user` (`user_id`),
  KEY `ix_tx_status` (`status`),
  KEY `ix_tx_appt` (`appointment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- payouts : donor-initiated withdrawal requests
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payouts` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference`     VARCHAR(24)  NOT NULL,
  `user_id`       INT UNSIGNED NOT NULL,
  `amount_cents`  INT UNSIGNED NOT NULL DEFAULT 0,
  `method`        ENUM('bank','mpesa','wire') NOT NULL DEFAULT 'mpesa',
  `destination`   VARCHAR(140) NOT NULL DEFAULT '',
  `status`        ENUM('requested','approved','paid','rejected') NOT NULL DEFAULT 'requested',
  `notes`         TEXT              DEFAULT NULL,
  `processed_by`  INT UNSIGNED      DEFAULT NULL,
  `processed_at`  DATETIME          DEFAULT NULL,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payout_reference` (`reference`),
  KEY `ix_payout_user` (`user_id`),
  KEY `ix_payout_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- notifications : in-app items for donors
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `icon`       VARCHAR(30)  NOT NULL DEFAULT 'info',
  `title`      VARCHAR(160) NOT NULL,
  `body`       TEXT              DEFAULT NULL,
  `link`       VARCHAR(190)      DEFAULT NULL,
  `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_notif_user` (`user_id`,`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- password_resets
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64)     NOT NULL,
  `expires_at` DATETIME     NOT NULL,
  `used_at`    DATETIME          DEFAULT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_reset_token` (`token_hash`),
  KEY `ix_reset_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- login_attempts : brute-force throttling
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip`         VARCHAR(45)  NOT NULL,
  `identifier` VARCHAR(190) NOT NULL DEFAULT '',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_attempt_ip` (`ip`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- contact_messages : public contact form
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(120) NOT NULL,
  `email`      VARCHAR(190) NOT NULL,
  `phone`      VARCHAR(40)       DEFAULT NULL,
  `subject`    VARCHAR(160) NOT NULL DEFAULT '',
  `message`    TEXT         NOT NULL,
  `ip`         VARCHAR(45)       DEFAULT NULL,
  `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_msg_read` (`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- email_log : every message the platform attempts to send
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `email_log` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `to_email`   VARCHAR(190) NOT NULL,
  `to_name`    VARCHAR(120)      DEFAULT NULL,
  `subject`    VARCHAR(190) NOT NULL,
  `body`       MEDIUMTEXT        DEFAULT NULL,
  `template`   VARCHAR(60)       DEFAULT NULL,
  `status`     ENUM('sent','failed','logged') NOT NULL DEFAULT 'logged',
  `error`      VARCHAR(255)      DEFAULT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_email_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- audit_log : who did what in the admin panel
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_log` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id`   INT UNSIGNED      DEFAULT NULL,
  `actor_name` VARCHAR(120)      DEFAULT NULL,
  `action`     VARCHAR(80)  NOT NULL,
  `entity`     VARCHAR(40)       DEFAULT NULL,
  `entity_id`  INT UNSIGNED      DEFAULT NULL,
  `meta`       TEXT              DEFAULT NULL,
  `ip`         VARCHAR(45)       DEFAULT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_audit_actor` (`actor_id`),
  KEY `ix_audit_entity` (`entity`,`entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
