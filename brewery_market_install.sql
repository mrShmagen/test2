CREATE TABLE IF NOT EXISTS `user_gold_coins` (
    `user_id` INT NOT NULL,
    `balance` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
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


-- Run in the site's existing database. Safe to rerun: prices and stock are preserved.
CREATE TABLE IF NOT EXISTS brewery_recipe_offers (
 recipe_id INT UNSIGNED NOT NULL PRIMARY KEY,
 price_gold INT UNSIGNED NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 CONSTRAINT fk_brewery_offer_recipe FOREIGN KEY (recipe_id) REFERENCES brewery_recipes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brewery_recipe_inventory (
 user_id INT NOT NULL,
 recipe_id INT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY (user_id, recipe_id),
 CONSTRAINT fk_brewery_inventory_recipe FOREIGN KEY (recipe_id) REFERENCES brewery_recipes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brewery_recipe_purchases (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 request_token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 recipe_id INT UNSIGNED NOT NULL,
 price_gold INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_brewery_purchase_request (user_id, request_token),
 CONSTRAINT fk_brewery_purchase_recipe FOREIGN KEY (recipe_id) REFERENCES brewery_recipes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- All offers in this table belong to Pivland; absence of a stock counter means unlimited.
INSERT INTO brewery_recipe_offers (recipe_id, price_gold)
SELECT id, 10 FROM brewery_recipes
WHERE code IN ('light_lager','wheat','amber_ale','dark_lager','pilsner')
ON DUPLICATE KEY UPDATE recipe_id=brewery_recipe_offers.recipe_id;
