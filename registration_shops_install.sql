-- MySQL 5.7. Run once in the TEST site database selected in pass.php.
-- Existing customers are intentionally left NULL.
ALTER TABLE shops ADD COLUMN guid_1c CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD UNIQUE KEY uq_shops_guid_1c (guid_1c);
ALTER TABLE users ADD COLUMN registration_shop_id INT UNSIGNED NULL,
    ADD COLUMN favorite_shop_id INT UNSIGNED NULL,
    ADD KEY idx_users_registration_shop (registration_shop_id),
    ADD KEY idx_users_favorite_shop (favorite_shop_id);
-- Populate GUIDs using Admin > Shops. No invented GUIDs or IDs.
-- Cross-schema grants: use the real test site account and existing 1C schema.
-- Run as database administrator (replace placeholders; do NOT run literally).
-- GRANT SELECT, UPDATE(user_id,linked_at,is_active) ON `<loyalty_schema>`.loyalty_cards_1c TO '<site_user>'@'<host>';
-- GRANT SELECT, UPDATE(consumed_at) ON `<loyalty_schema>`.loyalty_link_codes TO '<site_user>'@'<host>';
-- GRANT SELECT, UPDATE(state,issued_at) ON `<loyalty_schema>`.loyalty_card_reserve TO '<site_user>'@'<host>';
-- GRANT SELECT, INSERT ON `<loyalty_schema>`.loyalty_link_log TO '<site_user>'@'<host>';
