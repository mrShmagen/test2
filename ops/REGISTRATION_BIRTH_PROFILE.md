# Registration: DOB and ownerless cards
- Site MySQL only: `users.birth_date` stores the date entered during registration, in the same transaction as the user, consents and card binding. Server-side validation requires 18+ and a real calendar date. No 1C extension or API repository change.
- Optional manual migration: run `registration_birth_profile_install.sql` in the website schema (not the 1C exchange schema). Registration and profile initialize missing storage at runtime if permitted.
- Existing cards retain their linked status and real 1C bonus/cashback values. Users missing DOB can enter it once in the profile.
- Profile requests now store data in website table `pv_site_profile_requests`. Ownerless card: approval updates the website only. Named legacy card: other changed fields keep the manual admin/1C export workflow; DOB is website-only. Existing requests remain visible.
- History, purchase progress, referral receipt scope, lottery and boost count accept ownerless receipts only when the authenticated user's active card GUID matches, both owner GUIDs are NULL and the receipt timestamp is not before linking (UTC linked_at converted to local UTC+3).
- Lottery keeps the old owner-based daily identity for owned cards and uses the individual card GUID for ownerless cards. It never uses a shared zero GUID.
- MySQL 5.7 CI tests cover 18+ boundaries, registration atomicity, profile requests, receipt isolation and 9840/500=19 qualifying attempts before FTP deployment.
