-- Database of the Pivland customer site. Execute manually once.
CREATE TABLE IF NOT EXISTS app_push_devices (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 install_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 fcm_token VARCHAR(2048) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 user_id INT UNSIGNED NULL,
 session_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 enabled TINYINT NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY install_hash(install_hash), UNIQUE KEY token_hash(token_hash),
 KEY eligible(user_id,enabled,updated_at), KEY session_hash(session_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS app_push_campaigns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, created_by INT UNSIGNED NOT NULL,
 title VARCHAR(100) NOT NULL, body VARCHAR(300) NOT NULL, route VARCHAR(24) NOT NULL,
 audience VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS app_push_queue (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, campaign_id BIGINT UNSIGNED NOT NULL,
 device_id BIGINT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
 session_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('queued','sending','sent','failed','skipped') NOT NULL DEFAULT 'queued',
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 last_error VARCHAR(100) NULL, UNIQUE KEY campaign_device(campaign_id,device_id),
 KEY ready(status,available_at,id), KEY campaign(campaign_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
