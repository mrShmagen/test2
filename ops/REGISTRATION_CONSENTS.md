# Registration documents and consent history

Registration publishes the two required choices (loyalty/site rules, age confirmation and
separate personal-data consent) and a separate informational privacy policy link without a checkbox.
The operator supplied the public business correspondence address; do not replace it with a residence
address. The legal texts are adapted to the site's features, not copied from another retailer.

* Both boxes start unchecked. The backend accepts only two explicit true boolean choices with current
  hashes. The personal-data choice hash also binds the current informational policy. The privacy policy
  is not an affirmative choice and does not create its own consent row.
* Each successful registration stores two immutable snapshots: UTC time, version, title, action label,
  text, hash and choice. New user, consent records and referral link are committed in one transaction.
  No existing user is backfilled. Historical records are unchanged.
* Advertising is addressed in the loyalty rules. Registration acceptance and browser Push permission
  are not advertising consent. Do not send advertising from the existing push campaign system without
  valid prior consent and withdrawal enforcement; separate marketing preferences are not implemented
  by this change. Transactional notifications and browser subscription flow are unchanged.
* For every legal edit, update the corresponding version in registration_documents.php. The server
  also hashes the exact text to prevent acceptance of stale forms.
* Database: first valid new registration creates pv_registration_consents (MySQL 5.7 InnoDB).
  If production lacks CREATE, run registration_consents_install.sql as an authorized administrator
  before activation. Runtime requires SELECT and INSERT on the history table and transactional users.
  Verify production permissions, retention/deletion procedures, processor contracts, data residency and
  any external push provider/transborder prerequisites against actual operations. This is not a legal
  compliance certification.
* CI runs the PHP and Node tests before FTP deployment. Verify in a clean browser on the deployed
  host (including mobile): both boxes empty, all documents open without form loss, two required choices,
  successful registration and two records. No tests send actual notifications.
