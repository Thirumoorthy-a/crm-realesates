-- Select the CRM database in phpMyAdmin, then Import this file. Additive only.
CREATE TABLE IF NOT EXISTS agent_calls (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id VARCHAR(100) NOT NULL,
    lead_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    dial_status VARCHAR(30) NOT NULL,
    result VARCHAR(30) NULL,
    duration_seconds INT UNSIGNED NULL,
    started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY agent_calls_client_id_unique (client_id),
    KEY agent_calls_started_at_index (started_at),
    KEY agent_calls_user_id_started_at_index (user_id, started_at),
    CONSTRAINT agent_calls_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE SET NULL,
    CONSTRAINT agent_calls_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
