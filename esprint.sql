-- e-SPRINT PMO Project Monitoring System
-- MySQL 8.0+ / MariaDB 10.5+
CREATE DATABASE IF NOT EXISTS esprint_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE esprint_db;

SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS project_schedule_baseline_dependencies;
DROP TABLE IF EXISTS project_schedule_baseline_items;
DROP TABLE IF EXISTS project_schedule_baselines;
DROP TABLE IF EXISTS project_scope_progress_submissions;
DROP TABLE IF EXISTS project_work_item_dependencies;
DROP TABLE IF EXISTS project_work_items;
DROP TABLE IF EXISTS project_phases;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS documents;
DROP TABLE IF EXISTS issues;
DROP TABLE IF EXISTS progress_updates;
DROP TABLE IF EXISTS milestones;
DROP TABLE IF EXISTS project_executives;
DROP TABLE IF EXISTS projects;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  staff_id VARCHAR(50) NULL UNIQUE,
  full_name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(40) NULL,
  designation VARCHAR(140) NULL,
  department VARCHAR(140) NOT NULL DEFAULT 'Project Management Office',
  employment_start_date DATE NULL,
  role ENUM('hod','pm','exec') NOT NULL,
  reporting_manager_id BIGINT UNSIGNED NULL,
  account_status ENUM('active','pending_activation','inactive') NOT NULL DEFAULT 'active',
  password_hash VARCHAR(255) NOT NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  admin_remarks TEXT NULL,
  theme ENUM('light','dark') NOT NULL DEFAULT 'light',
  profile_photo_path VARCHAR(255) NULL,
  last_login_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_reporting_manager FOREIGN KEY (reporting_manager_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_users_role_status (role, account_status),
  INDEX idx_users_department (department)
) ENGINE=InnoDB;

CREATE TABLE projects (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_code VARCHAR(40) NOT NULL UNIQUE,
  project_name VARCHAR(220) NOT NULL,
  client VARCHAR(190) NOT NULL,
  description TEXT NULL,
  scope_summary TEXT NULL,
  manager_id BIGINT UNSIGNED NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  kickoff_date DATE NULL,
  kickoff_completed_at DATETIME NULL,
  timeline_generated_at DATETIME NULL,
  schedule_status ENUM('Not Generated','Pending Approval','Approved','Revisions') NOT NULL DEFAULT 'Not Generated',
  status ENUM('Active','Delayed','On Hold','Completed') NOT NULL DEFAULT 'Active',
  priority ENUM('High','Medium','Low') NOT NULL DEFAULT 'Medium',
  progress DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_projects_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_projects_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_project_dates CHECK (end_date >= start_date),
  CONSTRAINT chk_project_progress CHECK (progress >= 0 AND progress <= 100),
  INDEX idx_projects_status (status),
  INDEX idx_projects_manager (manager_id)
) ENGINE=InnoDB;

CREATE TABLE project_executives (
  project_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  assigned_by BIGINT UNSIGNED NULL,
  assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (project_id, user_id),
  CONSTRAINT fk_project_exec_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_project_exec_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_project_exec_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_project_exec_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE milestones (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  milestone_name VARCHAR(220) NOT NULL,
  description TEXT NULL,
  owner_id BIGINT UNSIGNED NULL,
  due_date DATE NOT NULL,
  weight_percent DECIMAL(5,2) NOT NULL DEFAULT 10.00,
  status ENUM('Not Started','In Progress','Submitted','Completed','Delayed','On Hold') NOT NULL DEFAULT 'Not Started',
  submission_note TEXT NULL,
  submitted_at DATETIME NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  review_note TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_milestones_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_milestones_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_milestones_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_milestones_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_milestone_weight CHECK (weight_percent > 0 AND weight_percent <= 100),
  INDEX idx_milestones_project_status (project_id, status),
  INDEX idx_milestones_owner_due (owner_id, due_date)
) ENGINE=InnoDB;

CREATE TABLE project_phases (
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
) ENGINE=InnoDB;

CREATE TABLE project_work_items (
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
) ENGINE=InnoDB;

CREATE TABLE project_work_item_dependencies (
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
) ENGINE=InnoDB;

CREATE TABLE project_scope_progress_submissions (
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
) ENGINE=InnoDB;

CREATE TABLE project_schedule_baselines (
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
) ENGINE=InnoDB;

CREATE TABLE project_schedule_baseline_items (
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
) ENGINE=InnoDB;

CREATE TABLE project_schedule_baseline_dependencies (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  baseline_id BIGINT UNSIGNED NOT NULL,
  work_item_source_id BIGINT UNSIGNED NOT NULL,
  predecessor_source_id BIGINT UNSIGNED NOT NULL,
  dependency_type ENUM('FS') NOT NULL DEFAULT 'FS',
  lag_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_schedule_baseline_dependency_baseline FOREIGN KEY (baseline_id) REFERENCES project_schedule_baselines(id) ON DELETE CASCADE,
  INDEX idx_schedule_baseline_dependency (baseline_id, work_item_source_id)
) ENGINE=InnoDB;

CREATE TABLE progress_updates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  submitted_by BIGINT UNSIGNED NOT NULL,
  delta_percent DECIMAL(5,2) NOT NULL,
  remarks TEXT NOT NULL,
  evidence_reference VARCHAR(255) NULL,
  status ENUM('Pending Review','Approved','Returned') NOT NULL DEFAULT 'Pending Review',
  reviewer_id BIGINT UNSIGNED NULL,
  review_note TEXT NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_progress_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_progress_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_progress_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_progress_delta CHECK (delta_percent > 0 AND delta_percent <= 100),
  INDEX idx_progress_project_status (project_id, status),
  INDEX idx_progress_submitter (submitted_by)
) ENGINE=InnoDB;

CREATE TABLE issues (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(220) NOT NULL,
  description TEXT NOT NULL,
  severity ENUM('High','Medium','Low') NOT NULL DEFAULT 'Medium',
  status ENUM('Open','In Progress','On Hold','Resolved','Closed') NOT NULL DEFAULT 'Open',
  owner_id BIGINT UNSIGNED NULL,
  reported_by BIGINT UNSIGNED NOT NULL,
  due_date DATE NULL,
  next_action TEXT NULL,
  escalated TINYINT(1) NOT NULL DEFAULT 0,
  escalation_note TEXT NULL,
  resolved_by BIGINT UNSIGNED NULL,
  resolved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_issues_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_issues_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_issues_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_issues_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_issues_project_status (project_id, status),
  INDEX idx_issues_severity (severity)
) ENGINE=InnoDB;

CREATE TABLE document_folders (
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

CREATE TABLE documents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  folder_id BIGINT UNSIGNED NULL,
  display_name VARCHAR(255) NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  stored_filename VARCHAR(255) NOT NULL,
  relative_path VARCHAR(500) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  file_size BIGINT UNSIGNED NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Project document',
  notes TEXT NULL,
  uploaded_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_documents_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_documents_folder FOREIGN KEY (folder_id) REFERENCES document_folders(id) ON DELETE SET NULL,
  CONSTRAINT fk_documents_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT,
  INDEX idx_documents_project (project_id),
  INDEX idx_documents_project_folder (project_id, folder_id, created_at),
  INDEX idx_documents_folder_id (folder_id),
  INDEX idx_documents_uploader (uploaded_by)
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  project_id BIGINT UNSIGNED NULL,
  module VARCHAR(80) NOT NULL,
  action VARCHAR(100) NOT NULL,
  message VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_activity_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
  INDEX idx_activity_created (created_at),
  INDEX idx_activity_project (project_id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  type VARCHAR(40) NOT NULL DEFAULT 'info',
  title VARCHAR(180) NOT NULL,
  message VARCHAR(500) NOT NULL,
  target_page VARCHAR(80) NOT NULL DEFAULT 'dashboard.php',
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_notifications_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
  INDEX idx_notifications_user_read (user_id, read_at, created_at)
) ENGINE=InnoDB;

CREATE TABLE system_settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NOT NULL,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_settings_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Demo accounts: all start with Sprint@2026 and are forced to change it at first login.
-- Change the HOD password immediately after importing this file.
INSERT INTO users
(id, staff_id, full_name, email, phone, designation, department, employment_start_date, role, account_status, password_hash, must_change_password)
VALUES
(1, 'PMO-HOD-001', 'Aina Rahman', 'aina.rahman@pmo.gov.my', NULL, 'Head of Department', 'Project Management Office', '2024-01-01', 'hod', 'active', '$2y$12$2nuqz9pP8kawe/Gjr2bx.uN7jm8KkocEiKJDTiFPbR0GKsGF8NXHC', 1),
(2, 'PMO-PM-001', 'Farid Hakim', 'farid.hakim@pmo.gov.my', NULL, 'Project Manager', 'Project Management Office', '2024-03-01', 'pm', 'active', '$2y$12$2nuqz9pP8kawe/Gjr2bx.uN7jm8KkocEiKJDTiFPbR0GKsGF8NXHC', 1),
(3, 'PMO-PE-001', 'Nur Izzah', 'nur.izzah@pmo.gov.my', NULL, 'Project Executive', 'Project Management Office', '2025-01-01', 'exec', 'active', '$2y$12$2nuqz9pP8kawe/Gjr2bx.uN7jm8KkocEiKJDTiFPbR0GKsGF8NXHC', 1),
(4, 'PMO-PM-002', 'Daniel Lim', 'daniel.lim@pmo.gov.my', NULL, 'Project Manager', 'Project Management Office', '2024-06-01', 'pm', 'active', '$2y$12$2nuqz9pP8kawe/Gjr2bx.uN7jm8KkocEiKJDTiFPbR0GKsGF8NXHC', 1),
(5, 'PMO-PE-002', 'Siti Hajar', 'siti.hajar@pmo.gov.my', NULL, 'Project Executive', 'Project Management Office', '2025-02-01', 'exec', 'active', '$2y$12$2nuqz9pP8kawe/Gjr2bx.uN7jm8KkocEiKJDTiFPbR0GKsGF8NXHC', 1),
(6, 'PMO-PE-003', 'Amirul Zaki', 'amirul.zaki@pmo.gov.my', NULL, 'Project Executive', 'Project Management Office', '2025-03-01', 'exec', 'active', '$2y$12$2nuqz9pP8kawe/Gjr2bx.uN7jm8KkocEiKJDTiFPbR0GKsGF8NXHC', 1);

UPDATE users SET reporting_manager_id=2 WHERE id=3;
UPDATE users SET reporting_manager_id=2 WHERE id=5;
UPDATE users SET reporting_manager_id=4 WHERE id=6;

INSERT INTO projects (id, project_code, project_name, client, description, scope_summary, manager_id, start_date, end_date, status, priority, progress, created_by) VALUES
(1,'PRJ-001','Integrated Health Information System','Ministry of Health','Implementation of an integrated health information platform to streamline information management and reporting.','System development, integration, migration and user acceptance testing',2,'2026-01-12','2026-12-18','Active','High',74,1),
(2,'PRJ-002','Digital Records Modernisation','Corporate Services Division','Modernisation of document and records management processes across the department.','Requirements, digitisation, workflow configuration and deployment',2,'2026-02-02','2026-11-30','Delayed','High',58,1),
(3,'PRJ-003','PMO Performance Dashboard','PMO','A consolidated dashboard for project performance and management reporting.','Data model, dashboard interface, reporting and testing',4,'2026-03-16','2027-01-29','Active','Medium',46,1),
(4,'PRJ-004','ICT Infrastructure Upgrade','Digital Technology Division','Refresh of core ICT infrastructure and supporting network components.','Assessment, procurement, installation and handover',2,'2026-01-05','2026-10-30','On Hold','Medium',32,1),
(5,'PRJ-005','e-Procurement Enhancement','Procurement Division','Enhancement of procurement workflows, reporting and user experience.','Enhancement development, integration, UAT and release',4,'2026-04-01','2026-12-22','Active','High',81,1),
(6,'PRJ-006','PMO Governance Framework','PMO','Development and rollout of the project governance framework and standard templates.','Governance model, guidelines, templates and knowledge transfer',4,'2026-01-20','2026-09-30','Completed','Low',100,1);

INSERT INTO project_executives (project_id,user_id,assigned_by) VALUES
(1,3,1),(1,5,1),(2,3,1),(4,5,1),(3,6,1),(5,6,1),(6,6,1);

INSERT INTO milestones (id,project_id,milestone_name,description,owner_id,due_date,weight_percent,status,created_by) VALUES
(1,1,'Requirements validation','Final review and sign-off of business and system requirements.',3,'2026-12-09',15,'Submitted',2),
(2,1,'Integration testing','Complete integration test scenarios and resolve high-priority defects.',5,'2026-12-12',25,'In Progress',2),
(3,2,'Data migration validation','Validate migrated records and obtain business owner confirmation.',3,'2026-12-08',20,'Delayed',2),
(4,3,'Dashboard prototype','Complete prototype review with PMO stakeholders.',6,'2026-12-16',30,'In Progress',4),
(5,5,'User acceptance testing','Prepare test scripts and coordinate user acceptance testing.',6,'2026-12-19',20,'Not Started',4),
(6,4,'Infrastructure readiness review','Review readiness and outstanding procurement dependencies.',5,'2026-11-28',20,'On Hold',2),
(7,1,'User acceptance testing','Coordinate UAT execution and record acceptance results.',3,'2026-12-15',20,'Not Started',2);

INSERT INTO progress_updates (id,project_id,submitted_by,delta_percent,remarks,evidence_reference,status,created_at) VALUES
(1,1,3,8,'Requirements validation completed and supporting evidence uploaded.','Requirements Validation Checklist','Pending Review',NOW() - INTERVAL 1 DAY),
(2,2,3,5,'Migration validation is partially completed; exception list attached.','Migration Exception List.xlsx','Pending Review',NOW() - INTERVAL 2 DAY),
(3,5,6,6,'Configuration and internal testing completed for the latest enhancement.','UAT Preparation Checklist.pdf','Approved',NOW() - INTERVAL 4 DAY);

INSERT INTO issues (id,project_id,title,description,severity,status,owner_id,reported_by,due_date,next_action,created_at) VALUES
(1,2,'Incomplete legacy records','Several records contain incomplete metadata and require clarification from the business owner.','High','Open',3,3,'2026-12-10','Obtain the missing metadata list from the business owner.',NOW() - INTERVAL 5 DAY),
(2,1,'Third-party API response delay','The external integration endpoint is responding inconsistently during peak testing.','Medium','In Progress',5,5,'2026-12-12','Arrange a technical troubleshooting session with the vendor.',NOW() - INTERVAL 3 DAY),
(3,4,'Pending procurement confirmation','Final procurement confirmation is required before the infrastructure schedule can resume.','Medium','On Hold',5,5,'2026-12-16','Follow up with the procurement unit.',NOW() - INTERVAL 8 DAY),
(4,3,'Dashboard data mapping clarification','Two reporting fields need confirmation before the dashboard calculation can be finalised.','Low','Resolved',6,6,'2026-12-05','Mapping confirmed and documented.',NOW() - INTERVAL 7 DAY);

INSERT INTO activity_logs (user_id,project_id,module,action,message,created_at) VALUES
(3,1,'Progress Tracking','Submitted progress update','Nur Izzah submitted a progress update',NOW() - INTERVAL 1 DAY),
(2,2,'Issue & Follow-up','Flagged issue','Farid Hakim flagged a project issue',NOW() - INTERVAL 1 DAY),
(5,1,'Documents & Evidence','Uploaded evidence','Siti Hajar uploaded new evidence',NOW() - INTERVAL 3 DAY),
(4,5,'Milestones','Approved milestone','Daniel Lim approved a milestone',NOW() - INTERVAL 4 DAY);

INSERT INTO notifications (user_id,project_id,type,title,message,target_page,created_at) VALUES
(1,1,'review','Progress update awaiting review','Nur Izzah submitted a progress update for Integrated Health Information System.','progress.php',NOW() - INTERVAL 1 HOUR),
(2,2,'issue','High severity issue is open','Incomplete legacy records requires follow-up.','issues.php',NOW() - INTERVAL 2 HOUR),
(3,1,'milestone','Milestone submitted','Requirements validation has been submitted for review.','milestones.php',NOW() - INTERVAL 3 HOUR);

INSERT INTO system_settings (setting_key,setting_value) VALUES
('organisation_name','Project Management Office'),
('default_department','Project Management Office'),
('max_upload_mb','15');

-- e-SPRINT Project Control Centre migration (v2.3.0)
-- Run once against the existing e-SPRINT database. Existing issue records are preserved.

SET @schema_name = DATABASE();

SET @ddl = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE issues ADD COLUMN impact_area ENUM(''Schedule'',''Scope'',''Cost'',''Quality'',''Technical'',''Client'',''Resource'',''Other'') NOT NULL DEFAULT ''Other'' AFTER severity',
  'SELECT 1') FROM information_schema.columns WHERE table_schema=@schema_name AND table_name='issues' AND column_name='impact_area');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE issues ADD COLUMN work_item_id BIGINT UNSIGNED NULL AFTER project_id',
  'SELECT 1') FROM information_schema.columns WHERE table_schema=@schema_name AND table_name='issues' AND column_name='work_item_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE issues ADD INDEX idx_issues_work_item (work_item_id)',
  'SELECT 1') FROM information_schema.statistics WHERE table_schema=@schema_name AND table_name='issues' AND index_name='idx_issues_work_item');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE issues ADD CONSTRAINT fk_issues_work_item FOREIGN KEY (work_item_id) REFERENCES project_work_items(id) ON DELETE SET NULL',
  'SELECT 1') FROM information_schema.referential_constraints WHERE constraint_schema=@schema_name AND constraint_name='fk_issues_work_item');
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


-- Project Health & Intervention (v2.5.0)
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

