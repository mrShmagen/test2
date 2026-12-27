<?php
function pv_push_migrate(PDO $p): void {
    try {
        foreach(['pv_push_config','pv_push_devices','pv_push_campaigns','pv_push_inbox','pv_push_delivery'] as $table)
            $p->query("SELECT 1 FROM $table LIMIT 0");
        $p->exec('INSERT IGNORE INTO pv_push_config(id) VALUES (1)');
        return;
    } catch(PDOException $e) {if(($e->errorInfo[1]??0)!==1146)throw $e;}
    $ddl=<<<'SQL'
CREATE TABLE IF NOT EXISTS pv_push_config (
 id TINYINT UNSIGNED PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 0,
 receipt_enabled TINYINT NOT NULL DEFAULT 0, bonus_enabled TINYINT NOT NULL DEFAULT 0,
 receipt_cursor BIGINT UNSIGNED NOT NULL DEFAULT 0, gold_enabled TINYINT NOT NULL DEFAULT 0,
 worker_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO pv_push_config (id) VALUES (1);
CREATE TABLE IF NOT EXISTS pv_push_devices (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
 device_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 endpoint_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 endpoint VARCHAR(2048) CHARACTER SET ascii NOT NULL,
 public_key VARCHAR(128) CHARACTER SET ascii NOT NULL, auth_token VARCHAR(64) CHARACTER SET ascii NOT NULL,
 credential_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 active TINYINT NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL,
 UNIQUE KEY device_hash (device_hash), UNIQUE KEY endpoint_hash (endpoint_hash), KEY user_active (user_id,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pv_push_campaigns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(120) NOT NULL, body VARCHAR(500) NOT NULL,
 target VARCHAR(32) NOT NULL, target_value VARCHAR(160) NOT NULL DEFAULT '', link VARCHAR(120) NOT NULL DEFAULT '',
 preview TINYINT NOT NULL DEFAULT 0, scheduled_at DATETIME NOT NULL,
 state ENUM('pending','ready','cancelled') NOT NULL DEFAULT 'pending',
 event_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 admin_id INT NULL, created_at DATETIME NOT NULL,
 UNIQUE KEY event_key (event_key), KEY due (state,scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pv_push_inbox (
 campaign_id BIGINT UNSIGNED NOT NULL, user_id INT NOT NULL, read_at DATETIME NULL, clicked_at DATETIME NULL,
 PRIMARY KEY (campaign_id,user_id), KEY user_unread (user_id,read_at,campaign_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pv_push_delivery (
 campaign_id BIGINT UNSIGNED NOT NULL, device_id BIGINT UNSIGNED NOT NULL, user_id INT NOT NULL,
 endpoint_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state ENUM('pending','sending','accepted','failed','expired','skipped','unknown') NOT NULL DEFAULT 'pending',
 attempted_at DATETIME NULL, http_status SMALLINT UNSIGNED NULL,
 PRIMARY KEY (campaign_id,device_id), KEY pending (state,campaign_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    foreach(explode(';',$ddl) as $statement) if(trim($statement)!=='') $p->exec($statement);
}
