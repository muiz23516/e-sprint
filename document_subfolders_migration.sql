-- e-SPRINT v2.4.1: nested project document folders
-- Run once against an existing e-SPRINT database (select the correct database first).
-- Existing documents are retained in the project root (folder_id NULL).

CREATE TABLE IF NOT EXISTS document_folders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  parent_id BIGINT UNSIGNED NULL,
  folder_name VARCHAR(150) NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_document_folders_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_document_folders_parent FOREIGN KEY (parent_id) REFERENCES document_folders(id) ON DELETE CASCADE,
  CONSTRAINT fk_document_folders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_document_folders_project_parent (project_id, parent_id),
  INDEX idx_document_folders_parent (parent_id),
  INDEX idx_document_folders_creator (created_by)
) ENGINE=InnoDB;

SET @schema_name = DATABASE();

-- Add documents.folder_id only when it does not already exist.
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE BINARY TABLE_SCHEMA = BINARY @schema_name
     AND BINARY TABLE_NAME = BINARY 'documents'
     AND BINARY COLUMN_NAME = BINARY 'folder_id') = 0,
  'ALTER TABLE documents ADD COLUMN folder_id BIGINT UNSIGNED NULL AFTER project_id',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Add the folder foreign key only when it does not already exist.
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
   WHERE BINARY CONSTRAINT_SCHEMA = BINARY @schema_name
     AND BINARY TABLE_NAME = BINARY 'documents'
     AND BINARY CONSTRAINT_NAME = BINARY 'fk_documents_folder'
     AND BINARY CONSTRAINT_TYPE = BINARY 'FOREIGN KEY') = 0,
  'ALTER TABLE documents ADD CONSTRAINT fk_documents_folder FOREIGN KEY (folder_id) REFERENCES document_folders(id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Add a direct parent index for nested-folder traversal if it is not already present.
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE BINARY TABLE_SCHEMA = BINARY @schema_name
     AND BINARY TABLE_NAME = BINARY 'document_folders'
     AND BINARY INDEX_NAME = BINARY 'idx_document_folders_parent') = 0,
  'ALTER TABLE document_folders ADD INDEX idx_document_folders_parent (parent_id)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Add an index for project + folder browsing if it is not already present.
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE BINARY TABLE_SCHEMA = BINARY @schema_name
     AND BINARY TABLE_NAME = BINARY 'documents'
     AND BINARY INDEX_NAME = BINARY 'idx_documents_project_folder') = 0,
  'ALTER TABLE documents ADD INDEX idx_documents_project_folder (project_id, folder_id, created_at)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SELECT 'Nested document folders are ready. Existing files remain in each project root.' AS migration_result;

-- Add a direct folder index for document lookup and FK support if it is not already present.
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE BINARY TABLE_SCHEMA = BINARY @schema_name
     AND BINARY TABLE_NAME = BINARY 'documents'
     AND BINARY INDEX_NAME = BINARY 'idx_documents_folder_id') = 0,
  'ALTER TABLE documents ADD INDEX idx_documents_folder_id (folder_id)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
