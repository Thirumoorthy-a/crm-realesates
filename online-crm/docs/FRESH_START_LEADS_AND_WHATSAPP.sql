-- FRESH START: deletes all current leads, lead history and stored WhatsApp messages.
-- Preserves connections, tokens, ad assignment rules, customers, teams and employees.
-- Old event receipts remain to prevent webhook replay. WhatsApp future capture restarts now.
-- FIRST export the entire database. Pause both intake and queue cron jobs while running.
-- Connections, encrypted credentials, customers, teams, employees and projects are kept.
-- Stops if any selected lead has bookings, site visits, visitors, referrals or documents.
-- Import this whole file with phpMyAdmin Import, not individual procedure fragments.
USE `muruganlanddev_crmmuruganland`;

DELIMITER $$
DROP PROCEDURE IF EXISTS crm_fresh_start_20261208_v2$$
CREATE PROCEDURE crm_fresh_start_20261208_v2()
BEGIN
    DECLARE removed_count BIGINT DEFAULT 0;
    DECLARE protected_count BIGINT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        DROP TEMPORARY TABLE IF EXISTS crm_reset_lead_ids;
        RESIGNAL;
    END;

    START TRANSACTION;
    IF EXISTS (SELECT 1 FROM audit_logs WHERE action='maintenance.fresh_start_20261208_v2') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: this one-time lead reset was already completed.';
    END IF;
    CREATE TEMPORARY TABLE crm_reset_lead_ids (id BIGINT UNSIGNED PRIMARY KEY);
    INSERT INTO crm_reset_lead_ids SELECT id FROM leads ORDER BY id FOR UPDATE;
    SELECT COUNT(*) INTO removed_count FROM crm_reset_lead_ids;

    -- Separate statements avoid MySQL temporary-table "Cannot reopen table" errors.
    SELECT COUNT(*) INTO protected_count FROM bookings b JOIN crm_reset_lead_ids t ON t.id=b.lead_id;
    IF protected_count>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: leads have bookings. No data deleted; review sales/payment history first.';
    END IF;
    SELECT COUNT(*) INTO protected_count FROM site_visits b JOIN crm_reset_lead_ids t ON t.id=b.lead_id;
    IF protected_count>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: leads have site visits. No data deleted.';
    END IF;
    SELECT COUNT(*) INTO protected_count FROM visitors b JOIN crm_reset_lead_ids t ON t.id=b.lead_id;
    IF protected_count>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: leads have visitor records. No data deleted.';
    END IF;
    SELECT COUNT(*) INTO protected_count FROM referrals b JOIN crm_reset_lead_ids t ON t.id=b.lead_id;
    IF protected_count>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: leads have referral records. No data deleted.';
    END IF;
    SELECT COUNT(*) INTO protected_count FROM attachments b JOIN crm_reset_lead_ids t ON t.id=b.subject_id WHERE b.subject_type='lead';
    IF protected_count>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: leads have attached documents. No data deleted.';
    END IF;

    -- Keep event receipts/deduplication identities. Cancel already queued intake.
    UPDATE integration_events SET status='PURGED', error=NULL, processed_at=NOW()
        WHERE status IN ('PENDING','FAILED','PROCESSING');
    DELETE FROM whatsapp_messages;
    UPDATE integration_accounts
        SET settings=JSON_SET(COALESCE(settings, JSON_OBJECT()), '$.capture_since', DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%dT%H:%i:%sZ'))
        WHERE provider='whatsapp';
    DELETE b FROM lead_activities b JOIN crm_reset_lead_ids t ON t.id=b.lead_id;
    DELETE b FROM followup_tasks b JOIN crm_reset_lead_ids t ON t.id=b.lead_id;
    DELETE b FROM lead_assignments b JOIN crm_reset_lead_ids t ON t.id=b.lead_id;
    DELETE b FROM lead_enquiries b JOIN crm_reset_lead_ids t ON t.id=b.lead_id;
    DELETE b FROM leads b JOIN crm_reset_lead_ids t ON t.id=b.id;
    IF ROW_COUNT()<>removed_count THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: deletion count mismatch. All changes rolled back.';
    END IF;
    INSERT INTO audit_logs (user_id,action,subject_type,subject_id,changes,created_at)
        VALUES (NULL,'maintenance.fresh_start_20261208_v2','maintenance',0,
                JSON_OBJECT('deleted_leads',removed_count,'connections_preserved',TRUE),NOW());
    COMMIT;
    DROP TEMPORARY TABLE crm_reset_lead_ids;
    SELECT removed_count AS deleted_leads, (SELECT COUNT(*) FROM leads) AS remaining_leads,
           (SELECT COUNT(*) FROM integration_accounts) AS connections_kept;
END$$
CALL crm_fresh_start_20261208_v2()$$
DROP PROCEDURE crm_fresh_start_20261208_v2$$
DELIMITER ;
