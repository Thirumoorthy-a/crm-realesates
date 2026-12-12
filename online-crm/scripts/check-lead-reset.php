<?php
// Isolated local fixture only. Never connects to the live database.
$db = new PDO('mysql:host=127.0.0.1;port=3307;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$schema = 'crm_reset_fixture_'.bin2hex(random_bytes(4));
$db->exec('CREATE DATABASE `'.$schema.'`');
$db->exec('USE `'.$schema.'`');
try {
    $db->exec('CREATE TABLE leads (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    foreach (['bookings','site_visits','visitors','referrals','lead_activities','followup_tasks','lead_assignments','lead_enquiries'] as $table) {
        $db->exec("CREATE TABLE $table (id BIGINT UNSIGNED PRIMARY KEY, lead_id BIGINT UNSIGNED, FOREIGN KEY (lead_id) REFERENCES leads(id)) ENGINE=InnoDB");
    }
    $db->exec('CREATE TABLE attachments (subject_id BIGINT UNSIGNED, subject_type VARCHAR(30)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE integration_events (status VARCHAR(30), error TEXT, processed_at DATETIME) ENGINE=InnoDB');
    $db->exec("CREATE TABLE integration_accounts (id INT PRIMARY KEY, credentials TEXT, settings TEXT, provider VARCHAR(30) DEFAULT 'whatsapp') ENGINE=InnoDB");
    $db->exec('CREATE TABLE audit_logs (user_id INT NULL, action VARCHAR(100),subject_type VARCHAR(100),subject_id INT, changes JSON,created_at DATETIME) ENGINE=InnoDB');
    $db->exec("CREATE TABLE whatsapp_messages (id INT PRIMARY KEY) ENGINE=InnoDB");
    $db->exec("INSERT INTO whatsapp_messages VALUES (1)");
    $fresh = in_array('--fresh', $argv, true);
    $sql = file_get_contents(__DIR__.'/../docs/'.($fresh ? 'FRESH_START_LEADS_AND_WHATSAPP.sql' : 'RESET_ALL_LEADS_ONCE_20261208.sql'));
    preg_match('/CREATE PROCEDURE.*?END\$\$/s', $sql, $match);
    $db->exec(substr($match[0], 0, -2));
    preg_match('/CREATE PROCEDURE ([a-z0-9_]+)/', $match[0], $name);
    $procedure = $name[1];
    $db->exec("INSERT INTO leads VALUES (1),(2)");
    $db->exec("INSERT INTO integration_accounts VALUES (5,'fixture-encrypted-credentials','{}','whatsapp')");
    $db->exec("INSERT INTO integration_events VALUES ('PENDING',NULL,NULL)");
    $db->exec('INSERT INTO bookings VALUES (1,1)');
    $blocked = false;
    try { $db->query('CALL '.$procedure.'()')->closeCursor(); } catch (PDOException $e) { $blocked = str_contains($e->getMessage(), 'leads have bookings'); }
    if (! $blocked || $db->query('SELECT COUNT(*) FROM leads')->fetchColumn() != 2) { throw new Exception('Booking rollback failed'); }
    $db->exec('DELETE FROM bookings');
    foreach (['lead_activities','followup_tasks','lead_assignments','lead_enquiries'] as $table) { $db->exec("INSERT INTO $table VALUES (1,1)"); }
    $stmt = $db->query('CALL '.$procedure.'()');
    $result = $stmt->fetch(PDO::FETCH_ASSOC); $stmt->closeCursor();
    if ($result['deleted_leads'] != 2 || $result['remaining_leads'] != 0 || $result['connections_kept'] != 1) { throw new Exception('Reset counts failed'); }
    if ($db->query('SELECT credentials FROM integration_accounts')->fetchColumn() !== 'fixture-encrypted-credentials') { throw new Exception('Connection changed'); }
    if ($db->query('SELECT status FROM integration_events')->fetchColumn() !== 'PURGED') { throw new Exception('Old intake not cancelled'); }
    if ($fresh) {
        if ($db->query('SELECT COUNT(*) FROM whatsapp_messages')->fetchColumn() != 0) { throw new Exception('Old messages remain'); }
        $settings = json_decode($db->query('SELECT settings FROM integration_accounts')->fetchColumn(), true);
        if (empty($settings['capture_since'])) { throw new Exception('Capture cutoff missing'); }
    }
    $db->exec('INSERT INTO leads VALUES (3)');
    $blocked = false;
    try { $db->query('CALL '.$procedure.'()')->closeCursor(); } catch (PDOException $e) { $blocked = str_contains($e->getMessage(), 'already completed'); }
    if (! $blocked || $db->query('SELECT COUNT(*) FROM leads')->fetchColumn() != 1) { throw new Exception('Repeat protection failed'); }
    echo "PASS: protected-history rollback, lead reset, connection preservation, stale intake cancellation, repeat protection\n";
} finally {
    $db->exec('DROP DATABASE `'.$schema.'`');
}
