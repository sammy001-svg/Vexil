-- ===========================================================================
--  VEXIL - migration 008
--
--    * records responses sent from Admin > Enquiries via email and SMS
--    * tracks when and how each enquiry was answered
--
--  Safe to run on an existing install, and safe to run twice.
-- ===========================================================================
SET NAMES utf8mb4;

ALTER TABLE `contact_messages`
  ADD COLUMN `replied_at` DATETIME    NULL DEFAULT NULL AFTER `is_read`,
  ADD COLUMN `replied_by` INT UNSIGNED NULL DEFAULT NULL AFTER `replied_at`,
  ADD COLUMN `reply_via`  VARCHAR(30) NULL DEFAULT NULL AFTER `replied_by`;

CREATE TABLE IF NOT EXISTS `contact_replies` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `message_id`      INT UNSIGNED NOT NULL,
  `replied_by`      INT UNSIGNED      DEFAULT NULL,
  `replied_by_name` VARCHAR(120)      DEFAULT NULL,
  `subject`         VARCHAR(190) NOT NULL DEFAULT '',
  `body`            TEXT         NOT NULL,
  `sms_text`        TEXT              DEFAULT NULL,
  `email_to`        VARCHAR(190)      DEFAULT NULL,
  `sms_to`          VARCHAR(40)       DEFAULT NULL,
  `sent_email`      TINYINT(1)   NOT NULL DEFAULT 0,
  `sent_sms`        TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_reply_message` (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

