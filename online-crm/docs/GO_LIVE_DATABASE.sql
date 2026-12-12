-- Murugan CRM: complete additive mobile setup. Back up before importing.
USE `muruganlanddev_crmmuruganland`;

CREATE TABLE IF NOT EXISTS `mobile_access_tokens` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `user_id` BIGINT UNSIGNED NOT NULL,
 `token_hash` VARCHAR(64) NOT NULL,
 `password_stamp` VARCHAR(64) NOT NULL,
 `device_name` VARCHAR(100) NOT NULL,
 `push_token` TEXT NULL,
 `push_token_hash` VARCHAR(64) NULL,
 `notifications_enabled` TINYINT(1) NOT NULL DEFAULT 0,
 `expires_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 `last_used_at` TIMESTAMP NULL,
 `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
 UNIQUE KEY `mobile_access_tokens_token_hash_unique` (`token_hash`),
 UNIQUE KEY `mobile_access_tokens_push_token_hash_unique` (`push_token_hash`),
 KEY `mobile_access_tokens_expires_at_index` (`expires_at`),
 CONSTRAINT `mobile_access_tokens_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `mobile_reminder_acks` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `user_id` BIGINT UNSIGNED NOT NULL,
 `kind` VARCHAR(20) NOT NULL, `record_id` BIGINT UNSIGNED NOT NULL,
 `scheduled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `response` VARCHAR(10) NOT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY `mobile_reminder_identity` (`user_id`,`kind`,`record_id`,`scheduled_at`),
 CONSTRAINT `mobile_reminder_acks_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `migrations` (`migration`,`batch`)
SELECT '2026_11_26_000001_create_mobile_access_tokens', COALESCE(MAX(`batch`),0)+1 FROM `migrations`
HAVING NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration`='2026_11_26_000001_create_mobile_access_tokens');


-- Import once in the CRM database after backing up. Preserves all existing data.
-- Compatible with MySQL 8 and MariaDB; column check makes reimport safe.
SET @crm_has_temperature = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='leads' AND COLUMN_NAME='temperature');
SET @crm_temperature_sql = IF(@crm_has_temperature=0,'ALTER TABLE `leads` ADD COLUMN `temperature` VARCHAR(10) NOT NULL DEFAULT ''WARM'', ADD INDEX `leads_temperature_index` (`temperature`)','SELECT 1');
PREPARE crm_temperature_stmt FROM @crm_temperature_sql;
EXECUTE crm_temperature_stmt;
DEALLOCATE PREPARE crm_temperature_stmt;
SET @crm_sync_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='leads' AND COLUMN_NAME='sync_version')=0,'ALTER TABLE `leads` ADD COLUMN `sync_version` BIGINT UNSIGNED NOT NULL DEFAULT 1','SELECT 1');
PREPARE crm_sync_stmt FROM @crm_sync_sql; EXECUTE crm_sync_stmt; DEALLOCATE PREPARE crm_sync_stmt;
SET @crm_sync_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='followup_tasks' AND COLUMN_NAME='sync_version')=0,'ALTER TABLE `followup_tasks` ADD COLUMN `sync_version` BIGINT UNSIGNED NOT NULL DEFAULT 1','SELECT 1');
PREPARE crm_sync_stmt FROM @crm_sync_sql; EXECUTE crm_sync_stmt; DEALLOCATE PREPARE crm_sync_stmt;
CREATE TABLE IF NOT EXISTS `personal_access_tokens` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `tokenable_type` VARCHAR(255) NOT NULL, `tokenable_id` BIGINT UNSIGNED NOT NULL,
 `name` TEXT NOT NULL, `token` VARCHAR(64) NOT NULL,
 `abilities` TEXT NULL, `last_used_at` TIMESTAMP NULL, `expires_at` TIMESTAMP NULL,
 `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
 UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
 KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
 KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `mobile_requests` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `user_id` BIGINT UNSIGNED NOT NULL,
 `request_key` VARCHAR(100) NOT NULL, `fingerprint` VARCHAR(64) NOT NULL,
 `response` LONGTEXT NULL, `status` SMALLINT UNSIGNED NULL,
 `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
 UNIQUE KEY `mobile_requests_user_id_request_key_unique` (`user_id`,`request_key`),
 CONSTRAINT `mobile_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `mobile_targets` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `user_id` BIGINT UNSIGNED NOT NULL,
 `month` VARCHAR(7) NOT NULL, `bookings_target` INT UNSIGNED NOT NULL DEFAULT 0,
 `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
 UNIQUE KEY `mobile_targets_user_id_month_unique` (`user_id`,`month`),
 CONSTRAINT `mobile_targets_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `migrations` (`migration`,`batch`)
SELECT '2026_11_26_000002_extend_mobile_workspace', COALESCE(MAX(`batch`),0)+1 FROM `migrations`
HAVING NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration`='2026_11_26_000002_extend_mobile_workspace');

-- Additive repair for older deployments. No leads or notes are deleted.
USE `muruganlanddev_crmmuruganland`;
SET @crm_notes_column_sql = IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='leads' AND COLUMN_NAME='disposition'),
  'SELECT ''Notes disposition column already exists'' AS result',
  'ALTER TABLE `leads` ADD COLUMN `disposition` VARCHAR(60) NULL'
);
PREPARE crm_notes_column_stmt FROM @crm_notes_column_sql;
EXECUTE crm_notes_column_stmt;
DEALLOCATE PREPARE crm_notes_column_stmt;
-- Prevent legacy TIMESTAMP rules from expiring the token when last_used_at changes.
-- Existing expiry values are preserved. Sign in again if a token already expired.
ALTER TABLE `mobile_access_tokens`
 MODIFY `expires_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE `mobile_reminder_acks`
 MODIFY `scheduled_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 MODIFY `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;
SELECT COUNT(*) AS saved_activity_count FROM lead_activities;
