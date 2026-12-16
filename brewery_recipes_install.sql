CREATE TABLE IF NOT EXISTS brewery_recipes (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(64) NOT NULL UNIQUE,
 name VARCHAR(150) NOT NULL,
 description VARCHAR(500) NOT NULL,
 rarity ENUM('common','rare','unique','legendary') NOT NULL DEFAULT 'common',
 required_skill INT UNSIGNED NOT NULL DEFAULT 1,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO brewery_recipes (code,name,description,rarity,required_skill) VALUES
('light_lager','Светлый лагер','Лёгкий золотистый виртуальный напиток.','common',1),
('wheat','Пшеничное','Мягкий виртуальный напиток с фруктовыми нотами.','common',1),
('amber_ale','Янтарный эль','Виртуальный напиток с карамельным характером.','common',1),
('dark_lager','Тёмный лагер','Виртуальный напиток с насыщенным солодовым вкусом.','common',1),
('pilsner','Пильзнер','Освежающий виртуальный напиток с хмелевой горчинкой.','common',1)
ON DUPLICATE KEY UPDATE code=VALUES(code);
