# Registration documents and consent history

The repository contained no authoritative legal texts or operator details at implementation time.
The module is deliberately disabled in registration_documents.php. This is not a legal compliance
claim and does not change the existing registration flow until texts are approved.

Activation:
1. Supply approved full plain-text documents for terms, privacy, personal_data, loyalty and advertising.
   Confirm that the mandatory documents are necessary for the account and that the advertising consent
   describes the actual allowed channels, scope and withdrawal process. Do not equate consent with
   browser notification permission or with authorization to advertise restricted goods.
2. Fill each entry of registration_documents.php with ['version'=>'YYYY-MM-DD', 'text'=>'...'].
   Increase the document version whenever wording changes. The server independently hashes the complete
   presented text and relevant metadata so an old form cannot silently accept a changed document.
3. Set enabled to true, test against the test host, then verify registration in a clean browser.
   With enabled=true an incomplete document config or inaccessible history gives a generic service
   error, never a successful registration with missing proof.
4. Database: first valid registration creates pv_registration_consents (MySQL 5.7 InnoDB).
   If production lacks CREATE, run the included registration_consents_install.sql as an authorized
   database administrator before activation. Runtime requires SELECT and INSERT on this table;
   existing users and referrals must continue to be transactional. No existing records are backfilled.

A registration records one immutable snapshot for each document, including the optional advertising
choice even when false, UTC date/time, document version/hash/title/action label and exact text.
Existing user accounts have no recorded affirmative consent by default. This table is evidence at
registration, not a current marketing-preference system. Do not use the initial record as perpetual
marketing permission; a withdrawal/current preference and enforcement at send time need a separate
workflow. Push subscription and transactional notifications are unchanged. No communications are sent
by these tests or by saving consent.

The browser uses a native dialog, renders plain text through textContent, and preserves the form.
Footer links remain available after login when configured. Test in iOS/Android plus keyboard navigation.
