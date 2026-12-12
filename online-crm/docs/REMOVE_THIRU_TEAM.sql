-- Export your database first. Import the entire file in phpMyAdmin.
-- Removes only the team named "Thiru team". Employee accounts and connections stay.
USE `muruganlanddev_crmmuruganland`;
DELIMITER $$
DROP PROCEDURE IF EXISTS crm_remove_thiru_team_20261208$$
CREATE PROCEDURE crm_remove_thiru_team_20261208()
BEGIN
    DECLARE chosen_team BIGINT UNSIGNED DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    SELECT id INTO chosen_team FROM teams WHERE name='Thiru team' FOR UPDATE;
    IF chosen_team IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: Thiru team was not found. Nothing changed.';
    END IF;
    IF EXISTS (SELECT 1 FROM leads WHERE team_id=chosen_team) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stopped: Thiru team still has leads. Reassign or complete the lead cleanup first.';
    END IF;
    UPDATE users SET team_id=NULL WHERE team_id=chosen_team;
    DELETE FROM project_teams WHERE team_id=chosen_team;
    DELETE FROM teams WHERE id=chosen_team;
    INSERT INTO audit_logs (user_id,action,subject_type,subject_id,changes,created_at)
        VALUES (NULL,'maintenance.remove_thiru_team','team',chosen_team,
            JSON_OBJECT('name','Thiru team','employee_accounts_preserved',TRUE),NOW());
    COMMIT;
    SELECT 'Thiru team removed. Employee accounts and connections kept.' AS result;
END$$
CALL crm_remove_thiru_team_20261208()$$
DROP PROCEDURE crm_remove_thiru_team_20261208$$
DELIMITER ;
