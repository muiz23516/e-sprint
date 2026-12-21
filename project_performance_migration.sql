-- e-SPRINT v2.4.2: repair approved-baseline phase snapshots.
-- Run after project_lifecycle_migration.sql and project_control_migration.sql.
-- Safe to re-run. Does not delete or recreate existing project/user records.

ALTER TABLE project_work_items
  MODIFY COLUMN status ENUM('Not Started','In Progress','Blocked','Completed','Delayed','On Hold') NOT NULL DEFAULT 'Not Started';

ALTER TABLE project_phases
  MODIFY COLUMN status ENUM('Not Started','In Progress','Blocked','Completed','Delayed','On Hold') NOT NULL DEFAULT 'Not Started';

-- Older databases may have project_schedule_baseline_items without phase_id.
-- Binary metadata comparisons avoid collation conflicts on Laragon/XAMPP installs.
SET @ddl = (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE project_schedule_baseline_items ADD COLUMN phase_id BIGINT UNSIGNED NULL AFTER parent_source_id',
    'SELECT 1')
  FROM information_schema.columns
  WHERE BINARY table_schema = BINARY DATABASE()
    AND BINARY table_name = BINARY 'project_schedule_baseline_items'
    AND BINARY column_name = BINARY 'phase_id'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Populate phase membership for phase snapshot rows.
UPDATE project_schedule_baseline_items
SET phase_id = source_id
WHERE source_type = 'phase' AND phase_id IS NULL;

-- Backfill scope/task rows from the live work-item hierarchy where available.
UPDATE project_schedule_baseline_items baseline_item
JOIN project_work_items work_item
  ON work_item.id = baseline_item.source_id
SET baseline_item.phase_id = work_item.phase_id
WHERE baseline_item.source_type = 'work_item'
  AND baseline_item.phase_id IS NULL;

-- If a task no longer exists in the live hierarchy, recover membership from its
-- retained parent scope snapshot.
UPDATE project_schedule_baseline_items task_snapshot
JOIN project_schedule_baseline_items scope_snapshot
  ON scope_snapshot.baseline_id = task_snapshot.baseline_id
  AND scope_snapshot.source_type = 'work_item'
  AND scope_snapshot.item_type = 'scope'
  AND scope_snapshot.source_id = task_snapshot.parent_source_id
SET task_snapshot.phase_id = scope_snapshot.phase_id
WHERE task_snapshot.source_type = 'work_item'
  AND task_snapshot.item_type = 'task'
  AND task_snapshot.phase_id IS NULL;

SELECT 'e-SPRINT v2.4.2 baseline phase snapshot migration completed.' AS migration_result;
