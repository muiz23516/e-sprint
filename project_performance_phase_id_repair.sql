-- e-SPRINT quick repair: add the missing phase_id column used by dashboard performance calculations.
-- Select the existing e-SPRINT database in phpMyAdmin before running this file.
-- Safe to re-run; no existing project, task, baseline or user records are deleted.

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

UPDATE project_schedule_baseline_items
SET phase_id = source_id
WHERE source_type = 'phase' AND phase_id IS NULL;

UPDATE project_schedule_baseline_items baseline_item
JOIN project_work_items work_item
  ON work_item.id = baseline_item.source_id
SET baseline_item.phase_id = work_item.phase_id
WHERE baseline_item.source_type = 'work_item'
  AND baseline_item.phase_id IS NULL;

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

SELECT 'Missing baseline phase_id column repaired successfully.' AS repair_result;
