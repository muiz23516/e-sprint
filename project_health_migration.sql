-- e-SPRINT v2.5.0
-- Project Health & Intervention: automated exception detection and controlled recovery.
-- Run this after project_control_migration.sql on existing installations.
-- Safe to run more than once. Existing project, task, issue and action records are preserved.

CREATE TABLE IF NOT EXISTS project_health_exceptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  exception_key VARCHAR(160) NOT NULL,
  source_type ENUM('project','task','milestone','action','submission','issue','risk','decision') NOT NULL,
  source_id BIGINT UNSIGNED NULL,
  work_item_id BIGINT UNSIGNED NULL,
  title VARCHAR(220) NOT NULL,
  details TEXT NOT NULL,
  severity ENUM('Critical','High','Medium','Low') NOT NULL DEFAULT 'Medium',
  status ENUM('Detected','Intervention Open','Monitoring','Resolved','Dismissed') NOT NULL DEFAULT 'Detected',
  owner_id BIGINT UNSIGNED NULL,
  action_id BIGINT UNSIGNED NULL,
  root_cause TEXT NULL,
  recovery_plan TEXT NULL,
  target_date DATE NULL,
  review_note TEXT NULL,
  first_detected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  resolved_by BIGINT UNSIGNED NULL,
  resolved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_ph_exception_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_ph_exception_work_item FOREIGN KEY (work_item_id) REFERENCES project_work_items(id) ON DELETE SET NULL,
  CONSTRAINT fk_ph_exception_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_ph_exception_action FOREIGN KEY (action_id) REFERENCES project_actions(id) ON DELETE SET NULL,
  CONSTRAINT fk_ph_exception_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_ph_exception_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE KEY uq_ph_exception_key (project_id, exception_key),
  INDEX idx_ph_exception_status (project_id, status, severity),
  INDEX idx_ph_exception_owner (owner_id, status),
  INDEX idx_ph_exception_seen (project_id, last_seen_at)
) ENGINE=InnoDB;

SELECT 'Project Health & Intervention migration completed.' AS migration_status;
