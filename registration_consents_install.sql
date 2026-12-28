CREATE TABLE IF NOT EXISTS pv_registration_consents (
        user_id BIGINT UNSIGNED NOT NULL,
        document_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        document_version VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        document_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        document_title VARCHAR(255) NOT NULL,
        action_label VARCHAR(255) NOT NULL,
        document_text MEDIUMTEXT NOT NULL,
        accepted TINYINT(1) NOT NULL,
        required_choice TINYINT(1) NOT NULL,
        recorded_at DATETIME(6) NOT NULL COMMENT 'UTC',
        PRIMARY KEY (user_id, document_key),
        KEY consent_audit (document_key, accepted, recorded_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
