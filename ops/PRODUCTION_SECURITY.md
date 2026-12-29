# Pivland: security and production rollout
Date: 2026-12-14. The security-review branch is a staging candidate, not a production release.

## Backup and hosting-only files
Git branches backup-before-production-20261214 in test2 and test preserve the original source trees. They do not include live DB rows, local config files, cron, uploads, or untracked hosting files. Export structure AND data of each database separately using its own account. Save the original production and new4 folders, API folder and nonpublic config. Never commit dumps or real credentials. Check restore in an isolated database. Do not copy production data into public staging.

## Private configuration
Move the actual pass.php to a directory outside ALL document roots (e.g. /var/www/u1677858/data/private/pivland/new4/pass.php, separate production config). Keep the existing webroot pass.php as a small compatibility wrapper:
```php
<?php
require_once '/var/www/u1677858/data/private/pivland/new4/pass.php';
```
For API config.php returning an array use `return require '/absolute/private/path/config.php';`. Do the same for game_db.local.php when used. Validate actual paths, PHP open_basedir and access rights; 0700 directories and 0600 files when PHP runs as the hosting account. Do not move keys blindly: coordinate changes to 1C endpoints and site. Revoke exposed historic keys, rotate database and FTP credentials and migrate off plaintext FTP. Restrict HTTP access to wrappers and internal files using the hosting web server config. Do not overwrite existing .htaccess. See apache-hardening.example for a starting point only. Prefer SFTP via verified SSH host key; staging deploy workflow proposes explicit FTPS strict as an alternative, connectivity must be confirmed. No downgrade to plaintext.

## Staging code
Web and admin login require actual password; remove guest-session fallback. Old sessions deliberately invalidated; test browser and native app cookie handling. Browser-session cookie scoped to installation path. Actual PHP session retention is host-specific. New registration requires 8-72 bytes, existing passwords remain valid. IP limiter uses a private directory under PHP sys_get_temp_dir; verify writable permissions, correct REMOTE_ADDR behind proxy, consider WAF and account-based throttling for production. Browser POSTs guarded by same-origin checks; native auth may omit Origin, requires password. Admin mutations use CSRF and POST. Mock checkout disabled; turn off cart in admin until true order processing exists. No database changes in this branch.

## Must test before publication
- Backup and restore; exact PHP version, PHP extensions, HTTPS/proxy, file permissions, no source/dump access.
- Existing user and new user, wrong password, logout, disabled/deleted account, admin/non-admin access, session after password changes, both native clients.
- Card linking and new-card issue, receipt privacy, welcome promo issuance, lottery, duplicate and cancelled receipt, promo reserve/release/redeem across 1C.
- Admin product changes, uploads, sorting, delete confirmation, profile requests, lottery settings and welcome promo settings; inventory and display feeds.
- Verify host-only code (track.php, display_common.php, display_feed.php, stock import and any other scripts), web server rules, .htaccess, cron, DB grants. These are not available in the repository.
- Do not expose demo games or test override controls to customers. Verify public flags; isolate staging database and disable staging public access.
- Add deployment-specific monitoring, admin 2FA, password recovery with proof of ownership, and log review. Review third-party scripts/CSP before enforcing strict CSP.
- Complete data protection / regulatory review before public launch; age gate alone is not identity or age verification. No online alcohol checkout.

Main and live hosting remain unchanged. The FTPS deployment change is intentionally not validated against live hosting. CI runs only on the staging branch; do not merge until hosting tests are complete.

## Update: deploying to test new4 at owner's request
The root pass.php is now a tracked loader only and is included in FTP deployment. It loads the sibling private/pass.php outside www. game_db.local.php is loaded from that same private directory. The old production site retains its own configuration; do not copy this loader there without verifying the production secret file. The API config wrapper must be installed separately in adm.pivland.ru/1c if its actual config was moved; test2 does not deploy that API directory. Plain FTP temporarily retained to avoid interrupting existing test delivery; migrate to verified FTPS or SFTP before public launch. The registration form limiter (3 per browser/day and 100 globally/15 min) is temporarily disabled on test new4 as of 2026-12-29 via `PV_REGISTRATION_LIMIT_ENABLED = false` in `pv_security.php`. Restore `true` and update the test expectation before public launch. Login and four-digit cashier-code verification/guessing limits remain unchanged. Cookie and IP are abuse signals, not proof of identity. Welcome promo already has per-account and per-card unique allocation; stronger per-person protection requires verified identity or cashier procedure. No change to promo eligibility rules or DB schema. Existing host-only patch.php and _patcher_backups must be reviewed and restricted on hosting before public launch.
