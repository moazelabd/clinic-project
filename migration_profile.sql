-- Profile fields for users. Additive only: safe to run on the live database.
-- mysql -u USER -p DB_NAME < migration_profile.sql
ALTER TABLE users
  ADD COLUMN full_name VARCHAR(150) NULL AFTER username,
  ADD COLUMN phone VARCHAR(30) NULL AFTER full_name;
