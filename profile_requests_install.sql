CREATE TABLE IF NOT EXISTS loyalty_profile_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 card_guid CHAR(36) NOT NULL,
 owner_guid CHAR(36) NOT NULL,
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
