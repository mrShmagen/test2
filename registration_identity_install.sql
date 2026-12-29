-- MySQL 5.7. Run only on the website database (u1677858_pivland_app).
-- users.name already exists. Existing accounts keep their existing name and NULL gender.
SET @pv_gender_ddl = IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='gender'),
  'SELECT ''gender already exists''',
  'ALTER TABLE users ADD COLUMN gender ENUM(''male'',''female'') NULL DEFAULT NULL');
PREPARE pv_gender_stmt FROM @pv_gender_ddl;
EXECUTE pv_gender_stmt;
DEALLOCATE PREPARE pv_gender_stmt;
