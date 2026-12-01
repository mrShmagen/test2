-- Run in the website database (DB_NAME), not the 1C database.
CREATE TABLE IF NOT EXISTS lottery_settings (
 id TINYINT UNSIGNED PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 0,
 step_amount DECIMAL(12,2) NOT NULL DEFAULT 500.00,
 step_chance INT UNSIGNED NOT NULL DEFAULT 5,
 max_chance INT UNSIGNED NOT NULL DEFAULT 100,
 prize_title VARCHAR(150) NOT NULL DEFAULT '1 литр пива',
 same_day_user_id INT UNSIGNED NOT NULL DEFAULT 0,
 boost_enabled TINYINT NOT NULL DEFAULT 0,
 boost_title VARCHAR(255) NOT NULL DEFAULT '',
 boost_codes TEXT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO lottery_settings(id) VALUES(1);
CREATE TABLE IF NOT EXISTS lottery_user_settings (
 user_id INT UNSIGNED PRIMARY KEY,
 mode ENUM('normal','excluded','gift','test_win','test_loss') NOT NULL DEFAULT 'normal',
 updated_by INT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS lottery_days (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
 owner_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 play_date DATE NOT NULL, play_mode ENUM('combined','split') NOT NULL,
 total_units INT UNSIGNED NOT NULL, used_units INT UNSIGNED NOT NULL DEFAULT 0,
 eligible_total DECIMAL(15,2) NOT NULL, step_amount DECIMAL(12,2) NOT NULL,
 step_chance INT UNSIGNED NOT NULL, max_chance INT UNSIGNED NOT NULL,
 prize_title VARCHAR(150) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY user_day(user_id,play_date), UNIQUE KEY owner_day(owner_guid,play_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS lottery_spins (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, day_id BIGINT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL, request_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 chance INT UNSIGNED NOT NULL, won TINYINT NOT NULL, special_gift TINYINT NOT NULL DEFAULT 0,
 used_units INT UNSIGNED DEFAULT NULL,
 boosted TINYINT NOT NULL DEFAULT 0,
 prize_code CHAR(10) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
 prize_title VARCHAR(150) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY user_request(user_id,request_token), UNIQUE KEY prize_code(prize_code), KEY day_id(day_id), KEY user_id(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
