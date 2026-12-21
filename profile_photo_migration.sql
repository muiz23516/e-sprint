-- Run this in phpMyAdmin while the e-SPRINT database is selected.
-- Safe to run more than once: it adds the column only when missing.
SET @profile_photo_column_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'profile_photo_path'
);

SET @profile_photo_sql := IF(
    @profile_photo_column_exists = 0,
    'ALTER TABLE users ADD COLUMN profile_photo_path VARCHAR(255) NULL AFTER theme',
    'SELECT ''profile_photo_path column already exists'' AS migration_status'
);

PREPARE profile_photo_stmt FROM @profile_photo_sql;
EXECUTE profile_photo_stmt;
DEALLOCATE PREPARE profile_photo_stmt;
