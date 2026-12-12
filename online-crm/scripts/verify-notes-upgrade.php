<?php
// Only the isolated local QA MariaDB instance; never the hosting database.
$pdo=new PDO('mysql:host=127.0.0.1;port=3307;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE DATABASE IF NOT EXISTS crm_notes_upgrade_qa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE crm_notes_upgrade_qa');
foreach([
 'CREATE TABLE IF NOT EXISTS users (id BIGINT UNSIGNED PRIMARY KEY)',
 'CREATE TABLE IF NOT EXISTS leads (id BIGINT UNSIGNED PRIMARY KEY)',
 'CREATE TABLE IF NOT EXISTS followup_tasks (id BIGINT UNSIGNED PRIMARY KEY)',
 'CREATE TABLE IF NOT EXISTS migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,migration VARCHAR(255),batch INT)',
 'CREATE TABLE IF NOT EXISTS lead_activities (id BIGINT UNSIGNED PRIMARY KEY,lead_id BIGINT UNSIGNED,remarks TEXT)',
 'CREATE TABLE IF NOT EXISTS mobile_access_tokens (id BIGINT UNSIGNED PRIMARY KEY,user_id BIGINT UNSIGNED,expires_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,last_used_at TIMESTAMP NULL)',
 "INSERT IGNORE INTO users VALUES(1)", "INSERT IGNORE INTO leads VALUES(1)", "INSERT IGNORE INTO followup_tasks VALUES(1)",
 "INSERT IGNORE INTO lead_activities VALUES(1,1,'Keep this QA note')",
 "INSERT IGNORE INTO mobile_access_tokens VALUES(1,1,'2030-01-01 00:00:00',NULL)",
] as $sql)$pdo->exec($sql);
$expiry=$pdo->query('SELECT expires_at FROM mobile_access_tokens WHERE id=1')->fetchColumn();
$sql=str_replace('USE `muruganlanddev_crmmuruganland`;','USE `crm_notes_upgrade_qa`;',file_get_contents(__DIR__.'/../docs/GO_LIVE_DATABASE.sql'));
for($i=0;$i<2;$i++){
 $query=$pdo->query($sql);do{}while($query->nextRowset());$query->closeCursor();
}
$pdo->exec('UPDATE mobile_access_tokens SET last_used_at=NOW() WHERE id=1');
if($pdo->query('SELECT expires_at FROM mobile_access_tokens WHERE id=1')->fetchColumn()!==$expiry)throw new RuntimeException('Expiry changed during token use');
if((int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn()!==1 || $pdo->query('SELECT remarks FROM lead_activities WHERE id=1')->fetchColumn()!=='Keep this QA note')throw new RuntimeException('History was not preserved');
echo "Upgrade imported twice; existing lead, note and token expiry preserved.\n";
