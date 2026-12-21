-- e-SPRINT Project Control Centre migration (v2.3.1)
-- Run against the existing e-SPRINT database. Existing issue records are preserved.
-- Binary metadata comparisons avoid MySQL/MariaDB #1267 collation conflicts.

SET @schema_name = DATABASE();

SET @ddl = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE issues ADD COLUMN impact_area ENUM(''Schedule'',''Scope'',''Cost'',''Quality'',''Technical'',''Client'',''Resource'',''Other'') NOT NULL DEFAULT ''Other'' AFTER severity',
  'SELECT 1') FROM information_schema.columns WHERE BINARY table_schema = BINARY @schema_name AND BINARY table_name = BINARY 'issues' AND BINARY column_name = BINARY 'impact_area');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE issues ADD COLUMN work_item_id BIGINT UNSIGNED NULL AFTER project_id',
  'SELECT 1') FROM information_schema.columns WHERE BINARY table_schema = BINARY @schema_name AND BINARY table_name = BINARY 'issues' AND BINARY column_name = BINARY 'work_item_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE issues ADD INDEX idx_issues_work_item (work_item_id)',
  'SELECT 1') FROM information_schema.statistics WHERE BINARY table_schema = BINARY @schema_name AND BINARY table_name = BINARY 'issues' AND BINARY index_name = BINARY 'idx_issues_work_item');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE issues ADD CONSTRAINT fk_issues_work_item FOREIGN KEY (work_item_id) REFERENCES project_work_items(id) ON DELETE SET NULL',
  'SELECT 1') FROM information_schema.referential_constraints WHERE BINARY constraint_schema = BINARY @schema_name AND BINARY constraint_name = BINARY 'fk_issues_work_item');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS project_actions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  issue_id BIGINT UNSIGNED NULL,
  work_item_id BIGINT UNSIGNED NULL,
  title VARCHAR(220) NOT NULL,
  description TEXT NULL,
  expected_outcome TEXT NULL,
  owner_id BIGINT UNSIGNED NULL,
  priority ENUM('High','Medium','Low') NOT NULL DEFAULT 'Medium',
  status ENUM('Not Started','In Progress','Blocked','Pending Verification','Completed','Cancelled') NOT NULL DEFAULT 'Not Started',
  start_date DATE NULL,
  due_date DATE NULL,
  progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  completed_at DATETIME NULL,
  verified_by BIGINT UNSIGNED NULL,
  verified_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pc_actions_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_actions_issue FOREIGN KEY (issue_id) REFERENCES issues(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_actions_work_item FOREIGN KEY (work_item_id) REFERENCES project_work_items(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_actions_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_actions_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_actions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  INDEX idx_pc_actions_due (project_id, status, due_date),
  INDEX idx_pc_actions_owner (owner_id, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_action_updates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  action_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('Not Started','In Progress','Blocked','Pending Verification','Completed','Cancelled') NOT NULL,
  progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  update_note TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pc_action_updates_action FOREIGN KEY (action_id) REFERENCES project_actions(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_action_updates_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
  INDEX idx_pc_action_updates_action (action_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_risks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(220) NOT NULL,
  description TEXT NOT NULL,
  probability TINYINT UNSIGNED NOT NULL DEFAULT 3,
  impact TINYINT UNSIGNED NOT NULL DEFAULT 3,
  status ENUM('Identified','Under Assessment','Mitigation In Progress','Materialised','Closed') NOT NULL DEFAULT 'Identified',
  mitigation_plan TEXT NULL,
  contingency_plan TEXT NULL,
  owner_id BIGINT UNSIGNED NULL,
  review_date DATE NULL,
  materialised_issue_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pc_risks_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_risks_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_risks_issue FOREIGN KEY (materialised_issue_id) REFERENCES issues(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_risks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  INDEX idx_pc_risks_review (project_id, status, review_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_decisions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(220) NOT NULL,
  description TEXT NOT NULL,
  requested_from VARCHAR(190) NOT NULL,
  requested_date DATE NOT NULL,
  required_by DATE NULL,
  impact_if_delayed TEXT NULL,
  owner_id BIGINT UNSIGNED NULL,
  status ENUM('Pending','Approved','Rejected','Deferred','Cancelled') NOT NULL DEFAULT 'Pending',
  decision_note TEXT NULL,
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pc_decisions_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_decisions_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_decisions_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_decisions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  INDEX idx_pc_decisions_due (project_id, status, required_by)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_communications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  issue_id BIGINT UNSIGNED NULL,
  channel ENUM('WhatsApp','Phone','Email','Meeting','Face-to-face','Other') NOT NULL DEFAULT 'Other',
  participants VARCHAR(500) NOT NULL,
  subject VARCHAR(220) NOT NULL,
  outcome TEXT NOT NULL,
  next_action TEXT NULL,
  owner_id BIGINT UNSIGNED NULL,
  follow_up_date DATE NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pc_comms_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_comms_issue FOREIGN KEY (issue_id) REFERENCES issues(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_comms_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_comms_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  INDEX idx_pc_comms_followup (project_id, follow_up_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_control_alert_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  entity_type ENUM('issue','action','risk','decision') NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  recipient_id BIGINT UNSIGNED NOT NULL,
  alert_code VARCHAR(40) NOT NULL,
  alert_date DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pc_alert_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_alert_recipient FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_pc_alert_daily (entity_type, entity_id, recipient_id, alert_code, alert_date),
  INDEX idx_pc_alert_date (alert_date)
) ENGINE=InnoDB;
