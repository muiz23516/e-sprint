-- e-SPRINT v2.1.0 Project Lifecycle, Scope Progress & Gantt Timeline Migration
-- Select the existing e-SPRINT database in phpMyAdmin before running this script.

SET @schema_name = DATABASE();

SET @column_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE BINARY TABLE_SCHEMA = BINARY @schema_name AND BINARY TABLE_NAME = BINARY 'projects' AND BINARY COLUMN_NAME = BINARY 'kickoff_date') = 0,
  'ALTER TABLE projects ADD COLUMN kickoff_date DATE NULL AFTER end_date',
  'SELECT 1'
);
PREPARE lifecycle_stmt FROM @column_sql; EXECUTE lifecycle_stmt; DEALLOCATE PREPARE lifecycle_stmt;

SET @column_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE BINARY TABLE_SCHEMA = BINARY @schema_name AND BINARY TABLE_NAME = BINARY 'projects' AND BINARY COLUMN_NAME = BINARY 'kickoff_completed_at') = 0,
  'ALTER TABLE projects ADD COLUMN kickoff_completed_at DATETIME NULL AFTER kickoff_date',
  'SELECT 1'
);
PREPARE lifecycle_stmt FROM @column_sql; EXECUTE lifecycle_stmt; DEALLOCATE PREPARE lifecycle_stmt;

SET @column_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE BINARY TABLE_SCHEMA = BINARY @schema_name AND BINARY TABLE_NAME = BINARY 'projects' AND BINARY COLUMN_NAME = BINARY 'timeline_generated_at') = 0,
  'ALTER TABLE projects ADD COLUMN timeline_generated_at DATETIME NULL AFTER kickoff_completed_at',
  'SELECT 1'
);
PREPARE lifecycle_stmt FROM @column_sql; EXECUTE lifecycle_stmt; DEALLOCATE PREPARE lifecycle_stmt;

SET @column_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE BINARY TABLE_SCHEMA = BINARY @schema_name AND BINARY TABLE_NAME = BINARY 'projects' AND BINARY COLUMN_NAME = BINARY 'schedule_status') = 0,
  'ALTER TABLE projects ADD COLUMN schedule_status ENUM(''Not Generated'',''Pending Approval'',''Approved'',''Revisions'') NOT NULL DEFAULT ''Not Generated'' AFTER timeline_generated_at',
  'SELECT 1'
);
PREPARE lifecycle_stmt FROM @column_sql; EXECUTE lifecycle_stmt; DEALLOCATE PREPARE lifecycle_stmt;

CREATE TABLE IF NOT EXISTS project_phases (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  phase_name VARCHAR(220) NOT NULL,
  description TEXT NULL,
  sequence_no INT UNSIGNED NOT NULL DEFAULT 1,
  weight_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  planned_start_date DATE NOT NULL,
  planned_end_date DATE NOT NULL,
  actual_start_date DATE NULL,
  actual_end_date DATE NULL,
  progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  status ENUM('Not Started','In Progress','Blocked','Completed','Delayed','On Hold') NOT NULL DEFAULT 'Not Started',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_project_phases_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_project_phases_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_project_phase_weight CHECK (weight_percent >= 0 AND weight_percent <= 100),
  CONSTRAINT chk_project_phase_progress CHECK (progress_percent >= 0 AND progress_percent <= 100),
  INDEX idx_project_phases_project_sequence (project_id, sequence_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_work_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  phase_id BIGINT UNSIGNED NOT NULL,
  parent_id BIGINT UNSIGNED NULL,
  item_type ENUM('scope','task') NOT NULL,
  item_name VARCHAR(220) NOT NULL,
  description TEXT NULL,
  sequence_no INT UNSIGNED NOT NULL DEFAULT 1,
  owner_id BIGINT UNSIGNED NULL,
  weight_percent DECIMAL(5,2) NOT NULL DEFAULT 100.00,
  duration_days SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  planned_start_date DATE NOT NULL,
  planned_end_date DATE NOT NULL,
  actual_start_date DATE NULL,
  actual_end_date DATE NULL,
  progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  status ENUM('Not Started','In Progress','Blocked','Completed','Delayed','On Hold') NOT NULL DEFAULT 'Not Started',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_project_work_items_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_project_work_items_phase FOREIGN KEY (phase_id) REFERENCES project_phases(id) ON DELETE CASCADE,
  CONSTRAINT fk_project_work_items_parent FOREIGN KEY (parent_id) REFERENCES project_work_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_project_work_items_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_project_work_items_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_project_work_item_weight CHECK (weight_percent >= 0 AND weight_percent <= 100),
  CONSTRAINT chk_project_work_item_progress CHECK (progress_percent >= 0 AND progress_percent <= 100),
  CONSTRAINT chk_project_work_item_dates CHECK (planned_end_date >= planned_start_date),
  INDEX idx_project_work_items_project_phase (project_id, phase_id, sequence_no),
  INDEX idx_project_work_items_parent (parent_id),
  INDEX idx_project_work_items_owner (owner_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_work_item_dependencies (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  work_item_id BIGINT UNSIGNED NOT NULL,
  predecessor_work_item_id BIGINT UNSIGNED NOT NULL,
  dependency_type ENUM('FS') NOT NULL DEFAULT 'FS',
  lag_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_work_item_dependency_item FOREIGN KEY (work_item_id) REFERENCES project_work_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_work_item_dependency_predecessor FOREIGN KEY (predecessor_work_item_id) REFERENCES project_work_items(id) ON DELETE CASCADE,
  CONSTRAINT chk_work_item_dependency_not_self CHECK (work_item_id <> predecessor_work_item_id),
  UNIQUE KEY uq_work_item_dependency (work_item_id, predecessor_work_item_id),
  INDEX idx_work_item_dependency_predecessor (predecessor_work_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_scope_progress_submissions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  work_item_id BIGINT UNSIGNED NOT NULL,
  submitted_by BIGINT UNSIGNED NOT NULL,
  completion_percent DECIMAL(5,2) NOT NULL,
  remarks TEXT NOT NULL,
  evidence_reference VARCHAR(255) NULL,
  status ENUM('Pending Review','Approved','Returned') NOT NULL DEFAULT 'Pending Review',
  reviewer_id BIGINT UNSIGNED NULL,
  review_note TEXT NULL,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL,
  CONSTRAINT fk_scope_submission_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_scope_submission_item FOREIGN KEY (work_item_id) REFERENCES project_work_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_scope_submission_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_scope_submission_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_scope_submission_completion CHECK (completion_percent >= 0 AND completion_percent <= 100),
  INDEX idx_scope_submission_project_status (project_id, status, submitted_at),
  INDEX idx_scope_submission_item (work_item_id, submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_schedule_baselines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  version_no INT UNSIGNED NOT NULL,
  baseline_name VARCHAR(180) NOT NULL,
  kickoff_date DATE NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  is_current TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_schedule_baseline_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_schedule_baseline_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_schedule_baseline_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE KEY uq_schedule_baseline_version (project_id, version_no),
  INDEX idx_schedule_baseline_current (project_id, is_current)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_schedule_baseline_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  baseline_id BIGINT UNSIGNED NOT NULL,
  source_type ENUM('phase','work_item') NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  parent_source_id BIGINT UNSIGNED NULL,
  phase_id BIGINT UNSIGNED NULL,
  item_name VARCHAR(220) NOT NULL,
  item_type VARCHAR(30) NOT NULL,
  sequence_no INT UNSIGNED NOT NULL DEFAULT 1,
  weight_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  owner_id BIGINT UNSIGNED NULL,
  planned_start_date DATE NOT NULL,
  planned_end_date DATE NOT NULL,
  CONSTRAINT fk_schedule_baseline_item_baseline FOREIGN KEY (baseline_id) REFERENCES project_schedule_baselines(id) ON DELETE CASCADE,
  INDEX idx_schedule_baseline_items_source (baseline_id, source_type, source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS project_schedule_baseline_dependencies (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  baseline_id BIGINT UNSIGNED NOT NULL,
  work_item_source_id BIGINT UNSIGNED NOT NULL,
  predecessor_source_id BIGINT UNSIGNED NOT NULL,
  dependency_type ENUM('FS') NOT NULL DEFAULT 'FS',
  lag_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_schedule_baseline_dependency_baseline FOREIGN KEY (baseline_id) REFERENCES project_schedule_baselines(id) ON DELETE CASCADE,
  INDEX idx_schedule_baseline_dependency (baseline_id, work_item_source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'e-SPRINT project lifecycle migration completed.' AS migration_result;
