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
