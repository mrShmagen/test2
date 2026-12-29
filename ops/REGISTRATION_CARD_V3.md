# Registration v3 (test environment)
 
- Website registration validates phone, password and two consents first; holds only the password hash and submitted consent choices in PHP session for 15 minutes. No user row is created at this stage.
- Cashier issues a 4-digit code by clicking the existing New Card or Link Card command. No extra fields or client phone entry. The 1C request sends shop_guid from the current retail object. The code is not tied to the phone.
- Codes expire after 15 minutes, are single-use, HMAC-protected, and subject to shared guessing limits. Leading zeros are valid.
- On successful confirmation, user, consent audit, referral edge (if applicable), card claim, code consumption and reserve transition commit together in one MySQL transaction. Welcome promo proceeds via existing cabinet allocation.
- Registration and favorite shop initially match; favorite can be edited in Profile. Legacy users need no new registration.
 
## Coordinated test deployment
 
1. Temporarily close public cabinet/registration and pause cashier issuance. Back up the two TEST schemas. Run `registration_shops_install.sql` in the site schema selected by the private pass.php. Run `1c/loyalty_registration_v3.sql` from mrShmagen/test in the configured loyalty schema. This discards only outstanding codes, not accounts/cards.
2. Both schemas MUST be on the same MySQL 5.7 server. Grant the actual TEST site SQL account the narrowly scoped cross-schema rights in the migration comments. Do not copy production credentials or grant access to other schemas. The app verifies the MySQL server UUID and transactional engines; without these rights registration fails safely.
3. Deploy updated 1C endpoints including `1c/loyalty_registration_code.php` on the test API host; update the RMK extension procedures (see mrShmagen/test).
4. Admin > Shops: fill each shop's real GUID (not the code or warehouse GUID). Source: `Строка(Объект.ТорговыйОбъект.УникальныйИдентификатор())` in the current RMK, or matching reference in the central 1C store directory. No invented GUIDs. Mapping is one-time in the admin UI. If an unknown GUID is received, registration fails without consuming the code. 
5. Reopen test cabinet. Test new card, existing unlinked card, incorrect/expired/used code, unknown GUID, changing favorite shop, welcome promo, and simultaneous use of a code. Existing account login is unchanged. Check new user and card in the respective DBs.
6. Existing native applications which hardcode a six-digit input must be rebuilt separately; web/PWA supports four digits.
 
Do not deploy the test changes to an unrelated production installation. If MySQL schemas reside on different servers, this implementation intentionally does not create partial accounts: move the test schemas to the same instance or implement a separately reviewed durable coordination protocol.

## New reserve card wallet defaults (29.12.2026)

- When a reserve card is successfully issued during registration or linked to an existing account, fill only NULL wallet fields with `cashback_percent=1` and `bonus_balance=0` in the same transaction. Existing cards and known values are preserved.
- If the original narrow cross-schema grants are used, grant UPDATE on the two existing columns to the actual test site SQL account and, if distinct, the loyalty connection account used for legacy linking. Example (replace placeholders):
  `GRANT UPDATE (cashback_percent, bonus_balance) ON \`<loyalty_schema>\`.loyalty_cards_1c TO '<site_user>'@'<host>';`
- For a deployment missing these optional column grants, registration/linking remains available; PHP logs a permission error and the fields remain unknown. Verify grants and new registration before rollout. No DDL change is needed; no historical card balance is backfilled automatically.
- The current 1C bulk importer is not a live wallet synchronization: the existing export supplies NULL balance and recognizes only legacy fixed-percent program names. Do not rely on it for current wallet values or run it against issued ownerless reserve cards until the synchronization is revised and tested.
