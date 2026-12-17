CREATE TABLE IF NOT EXISTS pv_remember_tokens (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    credential_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    native_verified TINYINT(1) NOT NULL DEFAULT 0,
    expires_at BIGINT UNSIGNED NOT NULL,
    KEY idx_pv_remember_user (user_id),
    KEY idx_pv_remember_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
