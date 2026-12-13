-- Database schema for Erga & Rifqi Wedding Invitation Dashboard
-- Compatible with MySQL 8.0+ (MAMP / Hostinger)

CREATE DATABASE IF NOT EXISTS `marriage_abuy`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `marriage_abuy`;

CREATE TABLE IF NOT EXISTS `guests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_no` INT UNSIGNED NULL,
  `name` VARCHAR(160) NOT NULL,
  `gender` ENUM('male', 'female', 'couple', 'neutral') NOT NULL DEFAULT 'neutral',
  `salutation` VARCHAR(80) NOT NULL DEFAULT 'Bapak/ Ibu/ Saudara/ i',
  `name_suffix` VARCHAR(120) NOT NULL DEFAULT '',
  `display_mode` ENUM('default', 'stacked', 'inline') NOT NULL DEFAULT 'default',
  `phone_raw` VARCHAR(64) NOT NULL DEFAULT '',
  `phone_wa` VARCHAR(32) NOT NULL DEFAULT '',
  `category` VARCHAR(80) NOT NULL DEFAULT '',
  `wa_status` ENUM('pending', 'sent', 'failed') NOT NULL DEFAULT 'pending',
  `wa_sent_at` DATETIME NULL DEFAULT NULL,
  `notes` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_guests_gender` (`gender`),
  INDEX `idx_guests_wa_status` (`wa_status`),
  INDEX `idx_guests_phone_wa` (`phone_wa`),
  INDEX `idx_guests_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `app_settings` (
  `setting_key` VARCHAR(64) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(64) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_login_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `import_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `filename` VARCHAR(180) NOT NULL,
  `import_mode` VARCHAR(32) NOT NULL DEFAULT 'skip',
  `total_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `inserted_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `updated_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `skipped_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `imported_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_rate_limits` (
  `rate_key` VARCHAR(64) NOT NULL,
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `window_start` DATETIME NOT NULL,
  `locked_until` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`rate_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
  ('base_invitation_url', ''),
  ('wa_mode', 'web'),
  ('invitation_display_mode', 'stacked'),
  ('default_male_salutation', 'Bapak'),
  ('default_female_salutation', 'Ibu'),
  ('default_couple_salutation', 'Bapak/ Ibu'),
  ('default_neutral_salutation', 'Bapak/ Ibu/ Saudara/ i'),
  ('wa_message_template', 'Assalamu''alaikum Wr. Wb.\n\nKepada Yth. {sapaan} {nama_lengkap},\n\nTanpa mengurangi rasa hormat, perkenankan kami mengundang {sapaan} untuk menghadiri acara pernikahan kami:\n\n*Erga & Rifqi*\nMinggu, 24 Januari 2027\n\nBerikut tautan undangan digital kami:\n{link}\n\nMerupakan suatu kehormatan dan kebahagiaan bagi kami apabila {sapaan} berkenan hadir dan memberikan doa restu.\n\nWassalamu''alaikum Wr. Wb.')
ON DUPLICATE KEY UPDATE `setting_key` = VALUES(`setting_key`);
