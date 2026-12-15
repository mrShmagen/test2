-- Run once in the website database before deploying index.php and pv_security.php.
-- Existing users are preserved; their registration_phone stays NULL.
ALTER TABLE `users`
    ADD COLUMN `registration_phone` CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
    ADD UNIQUE KEY `uq_users_registration_phone` (`registration_phone`);
