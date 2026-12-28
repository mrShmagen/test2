-- Run only in the WEBSITE MySQL schema selected in phpMyAdmin (DB_NAME).
-- Safe to run again; existing profile dates, cards and requests are retained.
SET @pv_birth_ddl = IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='birth_date'),
  'SELECT ''birth_date already exists''',
  'ALTER TABLE users ADD COLUMN birth_date DATE NULL DEFAULT NULL');
PREPARE pv_birth_stmt FROM @pv_birth_ddl;
EXECUTE pv_birth_stmt;
DEALLOCATE PREPARE pv_birth_stmt;

CREATE TABLE IF NOT EXISTS pv_site_profile_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 card_guid CHAR(36) NOT NULL,
 owner_guid CHAR(36) NULL,
 old_data JSON NOT NULL,
 new_data JSON NOT NULL,
 status ENUM('pending','approved','rejected','applied') NOT NULL DEFAULT 'pending',
 open_user_id INT DEFAULT NULL,
 admin_id INT DEFAULT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 decided_at DATETIME NULL,
 applied_at DATETIME NULL,
 UNIQUE KEY one_open_request (open_user_id),
 KEY user_history (user_id,id),
 KEY status_idx (status,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
