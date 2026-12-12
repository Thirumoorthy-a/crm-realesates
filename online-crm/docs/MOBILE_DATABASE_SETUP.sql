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
