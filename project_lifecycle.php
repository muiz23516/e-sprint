<?php
/**
 * e-SPRINT project lifecycle, scope progress and schedule helpers.
 * Working-day calculations exclude Saturdays and Sundays. Public holidays are not
 * excluded in this release; PMs can adjust the generated forecast where needed.
 */

function lifecycle_is_working_day(DateTimeImmutable $date): bool {
    return (int)$date->format('N') <= 5;
}

/** Return a valid working date. The start date counts as day one. */
function lifecycle_add_working_days(string $startDate, int $workingDays): string {
    $date = new DateTimeImmutable($startDate);
    while (!lifecycle_is_working_day($date)) $date = $date->modify('+1 day');
    $remaining = max(1, $workingDays) - 1;
    while ($remaining > 0) {
        $date = $date->modify('+1 day');
        if (lifecycle_is_working_day($date)) $remaining--;
    }
    return $date->format('Y-m-d');
}

/** First working day after an end date, plus any additional working-day lag. */
function lifecycle_normalize_working_day(string $date): string {
    $day = new DateTimeImmutable($date);
    while (!lifecycle_is_working_day($day)) $day = $day->modify('+1 day');
    return $day->format('Y-m-d');
}

function lifecycle_next_working_day(string $endDate, int $lagDays = 0): string {
    $date = (new DateTimeImmutable($endDate))->modify('+1 day');
    while (!lifecycle_is_working_day($date)) $date = $date->modify('+1 day');
    for ($i = 0; $i < max(0, $lagDays); $i++) {
        $date = $date->modify('+1 day');
        while (!lifecycle_is_working_day($date)) $date = $date->modify('+1 day');
    }
    return $date->format('Y-m-d');
}

function lifecycle_default_blueprint(): array {
    return [
        [
            'name' => 'Initiation Phase', 'weight' => 5.00, 'description' => 'Establish the project mandate, stakeholders and initial feasibility.',
            'scopes' => [
                ['name' => 'Project Governance & Mobilisation', 'weight' => 60.00, 'tasks' => [
                    ['name' => 'Confirm approved project charter and governance arrangements', 'days' => 2, 'description' => 'Confirm the approved objectives, high-level scope, governance and success criteria after kick-off.'],
                    ['name' => 'Confirm stakeholder register and communication channels', 'days' => 1, 'description' => 'Validate sponsor, user, delivery-team and stakeholder contacts and communication channels.'],
                    ['name' => 'Circulate kick-off minutes and action register', 'days' => 1, 'description' => 'Record attendance, decisions, action owners and due dates from the completed kick-off.'],
                    ['name' => 'Register project and governance records', 'days' => 1, 'description' => 'Record project details, roles and initial governance records.'],
                ]],
                ['name' => 'Initial Requirements & Feasibility', 'weight' => 40.00, 'tasks' => [
                    ['name' => 'Identify initial business requirements', 'days' => 2, 'description' => 'Capture high-level business needs and expected outcomes.'],
                    ['name' => 'Assess feasibility and constraints', 'days' => 2, 'description' => 'Review operational, technical, financial and delivery constraints.'],
                    ['name' => 'Obtain initiation sign-off', 'days' => 1, 'description' => 'Record approval to proceed to detailed planning.'],
                ]],
            ],
        ],
        [
            'name' => 'Planning Phase', 'weight' => 10.00, 'description' => 'Establish the delivery approach, scope baseline, resources and schedule.',
            'scopes' => [
                ['name' => 'Project Management Planning', 'weight' => 50.00, 'tasks' => [
                    ['name' => 'Prepare project management plan', 'days' => 3, 'description' => 'Define delivery approach, governance, reporting and controls.'],
                    ['name' => 'Develop work breakdown structure and resource plan', 'days' => 2, 'description' => 'Break down the delivery scope and identify resource needs.'],
                    ['name' => 'Prepare risk, quality and communication plans', 'days' => 2, 'description' => 'Define project risk, quality assurance and communication controls.'],
                    ['name' => 'Prepare detailed project schedule and Gantt chart', 'days' => 3, 'description' => 'Review task durations, dependencies, owners and target dates.'],
                ]],
                ['name' => 'Requirements Planning & Baseline', 'weight' => 50.00, 'tasks' => [
                    ['name' => 'Plan requirements workshops', 'days' => 2, 'description' => 'Identify participants, agenda and requirements-gathering methods.'],
                    ['name' => 'Conduct requirements gathering', 'days' => 4, 'description' => 'Collect and document functional and non-functional requirements.'],
                    ['name' => 'Validate and baseline requirements', 'days' => 4, 'description' => 'Review requirements with stakeholders and record approval.'],
                ]],
            ],
        ],
        [
            'name' => 'Analysis & Design Phase', 'weight' => 15.00, 'description' => 'Translate approved requirements into business, functional and technical designs.',
            'scopes' => [
                ['name' => 'Business & System Analysis', 'weight' => 48.00, 'tasks' => [
                    ['name' => 'Analyse business processes and workflows', 'days' => 4, 'description' => 'Document current and target business processes.'],
                    ['name' => 'Prepare functional and non-functional specifications', 'days' => 5, 'description' => 'Define system behaviour, interfaces and quality requirements.'],
                    ['name' => 'Validate analysis with stakeholders', 'days' => 3, 'description' => 'Review the analysis and obtain stakeholder confirmation.'],
                ]],
                ['name' => 'Solution & Technical Design', 'weight' => 52.00, 'tasks' => [
                    ['name' => 'Design system architecture', 'days' => 3, 'description' => 'Define application, infrastructure and integration architecture.'],
                    ['name' => 'Design database and data structures', 'days' => 3, 'description' => 'Prepare the logical and physical data design.'],
                    ['name' => 'Prepare UI/UX and interface designs', 'days' => 3, 'description' => 'Prepare user journeys, screen layouts and interface specifications.'],
                    ['name' => 'Review and approve solution design', 'days' => 4, 'description' => 'Conduct design review and record approval before development.'],
                ]],
            ],
        ],
        [
            'name' => 'Development & Configuration Phase', 'weight' => 30.00, 'description' => 'Build, configure and integrate the approved solution.',
            'scopes' => [
                ['name' => 'Environment & Technical Foundation', 'weight' => 18.00, 'tasks' => [
                    ['name' => 'Prepare development and test environments', 'days' => 4, 'description' => 'Provision development, testing and required deployment environments.'],
                    ['name' => 'Configure application and database foundation', 'days' => 6, 'description' => 'Set up application structure, database and technical foundations.'],
                ]],
                ['name' => 'Application Development & Configuration', 'weight' => 62.00, 'tasks' => [
                    ['name' => 'Develop and configure core modules', 'days' => 20, 'description' => 'Implement the core system functions and configured components.'],
                    ['name' => 'Develop supporting modules and interfaces', 'days' => 10, 'description' => 'Implement supporting functions, reports and user interfaces.'],
                    ['name' => 'Configure roles, access and business rules', 'days' => 5, 'description' => 'Implement access controls, workflows and business rules.'],
                ]],
                ['name' => 'Integration & Technical Documentation', 'weight' => 20.00, 'tasks' => [
                    ['name' => 'Complete system and data integrations', 'days' => 8, 'description' => 'Integrate system components and external interfaces.'],
                    ['name' => 'Prepare technical documentation', 'days' => 7, 'description' => 'Document configuration, architecture and technical operations.'],
                ]],
            ],
        ],
        [
            'name' => 'Testing & User Acceptance Phase', 'weight' => 15.00, 'description' => 'Verify system quality, resolve defects and obtain user acceptance.',
            'scopes' => [
                ['name' => 'Test Planning & Preparation', 'weight' => 17.00, 'tasks' => [
                    ['name' => 'Prepare test strategy, plan and test cases', 'days' => 3, 'description' => 'Define test coverage, scenarios, responsibilities and acceptance criteria.'],
                    ['name' => 'Prepare test data and testing environment', 'days' => 2, 'description' => 'Prepare controlled test data and confirm test readiness.'],
                ]],
                ['name' => 'System Testing & Defect Rectification', 'weight' => 66.00, 'tasks' => [
                    ['name' => 'Conduct system and integration testing', 'days' => 7, 'description' => 'Execute functional, integration and regression tests.'],
                    ['name' => 'Conduct security and performance testing', 'days' => 4, 'description' => 'Verify security controls and performance requirements.'],
                    ['name' => 'Rectify defects and perform retesting', 'days' => 9, 'description' => 'Resolve defects and repeat relevant tests.'],
                ]],
                ['name' => 'User Acceptance Testing', 'weight' => 17.00, 'tasks' => [
                    ['name' => 'Conduct user acceptance testing', 'days' => 4, 'description' => 'Execute user acceptance scenarios with nominated users.'],
                    ['name' => 'Obtain UAT sign-off', 'days' => 1, 'description' => 'Record acceptance decision and outstanding conditions.'],
                ]],
            ],
        ],
        [
            'name' => 'Deployment & Go-Live Phase', 'weight' => 10.00, 'description' => 'Prepare production deployment, migration, training and formal handover.',
            'scopes' => [
                ['name' => 'Deployment Readiness', 'weight' => 33.34, 'tasks' => [
                    ['name' => 'Prepare deployment and rollback plan', 'days' => 2, 'description' => 'Prepare deployment sequence, readiness checklist and rollback approach.'],
                    ['name' => 'Obtain production deployment approval', 'days' => 1, 'description' => 'Confirm operational readiness and authorise deployment.'],
                ]],
                ['name' => 'Data Migration & Production Deployment', 'weight' => 46.66, 'tasks' => [
                    ['name' => 'Perform data migration and validation', 'days' => 3, 'description' => 'Migrate approved data and validate migration results.'],
                    ['name' => 'Deploy solution to production', 'days' => 2, 'description' => 'Release the approved solution into the production environment.'],
                    ['name' => 'Conduct production smoke testing', 'days' => 2, 'description' => 'Verify critical services and production access after deployment.'],
                ]],
                ['name' => 'Go-Live, Training & Handover', 'weight' => 20.00, 'tasks' => [
                    ['name' => 'Conduct user and administrator training', 'days' => 2, 'description' => 'Train users and administrators and record attendance.'],
                    ['name' => 'Confirm go-live and complete handover', 'days' => 3, 'description' => 'Record go-live confirmation and transfer operational deliverables.'],
                ]],
            ],
        ],
        [
            'name' => 'Maintenance & Support Phase', 'weight' => 15.00, 'description' => 'Provide post go-live support, maintenance and operational knowledge transfer.',
            'scopes' => [
                ['name' => 'Hypercare & Early-Life Support', 'weight' => 22.22, 'tasks' => [
                    ['name' => 'Provide hypercare support', 'days' => 10, 'description' => 'Provide intensified support immediately after go-live.'],
                    ['name' => 'Monitor initial system performance and usage', 'days' => 10, 'description' => 'Monitor production performance, adoption and early-life issues.'],
                ]],
                ['name' => 'Maintenance Operations', 'weight' => 55.56, 'tasks' => [
                    ['name' => 'Resolve operational defects and support requests', 'days' => 20, 'description' => 'Address approved defects, incidents and support requests.'],
                    ['name' => 'Perform preventive maintenance and patching', 'days' => 15, 'description' => 'Perform scheduled maintenance, updates and security patching.'],
                    ['name' => 'Review service levels and system performance', 'days' => 15, 'description' => 'Review service performance, availability and support trends.'],
                ]],
                ['name' => 'Maintenance Closure & Knowledge Transfer', 'weight' => 22.22, 'tasks' => [
                    ['name' => 'Complete maintenance review and outstanding actions', 'days' => 10, 'description' => 'Review unresolved matters and confirm transition actions.'],
                    ['name' => 'Complete knowledge transfer and maintenance sign-off', 'days' => 10, 'description' => 'Transfer operational knowledge and record maintenance completion.'],
                ]],
            ],
        ],
    ];
}

function generate_default_project_lifecycle(int $projectId, string $kickoffDate, int $createdBy): string {
    $pdo = db();
    if (!valid_lifecycle_date($kickoffDate)) throw new RuntimeException('Enter a valid project kick-off date.');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT id, project_name, manager_id, timeline_generated_at FROM projects WHERE id=? FOR UPDATE');
        $st->execute([$projectId]);
        $project = $st->fetch();
        if (!$project) throw new RuntimeException('Project not found.');
        if (!empty($project['timeline_generated_at'])) throw new RuntimeException('A project lifecycle has already been generated. Edit the existing phases and tasks instead of generating another copy.');
        $existing = $pdo->prepare('SELECT COUNT(*) FROM project_phases WHERE project_id=?');
        $existing->execute([$projectId]);
        if ((int)$existing->fetchColumn() > 0) throw new RuntimeException('This project already has lifecycle phases.');

        $executiveQuery = $pdo->prepare("SELECT pe.user_id FROM project_executives pe JOIN users u ON u.id=pe.user_id WHERE pe.project_id=? AND u.account_status='active' ORDER BY u.full_name");
        $executiveQuery->execute([$projectId]);
        $executiveIds = array_map('intval', $executiveQuery->fetchAll(PDO::FETCH_COLUMN));
        $managerId = (int)($project['manager_id'] ?? 0);
        $assignees = $executiveIds ?: ($managerId ? [$managerId] : []);
        $assigneeIndex = 0;
        // The kick-off is already complete. Schedule delivery work from the next working day.
        $cursor = lifecycle_next_working_day($kickoffDate);
        $previousTaskId = null;
        $phaseSequence = 0;
        $workSequence = 0;
        $blueprint = lifecycle_default_blueprint();

        foreach ($blueprint as $phaseDef) {
            $phaseSequence++;
            $phaseStart = $cursor;
            $phaseEnd = $cursor;
            $phaseInsert = $pdo->prepare('INSERT INTO project_phases(project_id,phase_name,description,sequence_no,weight_percent,planned_start_date,planned_end_date,status,created_by) VALUES(?,?,?,?,?,?,?,?,?)');
            $phaseInsert->execute([$projectId,$phaseDef['name'],$phaseDef['description'],$phaseSequence,$phaseDef['weight'],$phaseStart,$phaseStart,'Not Started',$createdBy]);
            $phaseId = (int)$pdo->lastInsertId();

            $scopeSequence = 0;
            foreach ($phaseDef['scopes'] as $scopeDef) {
                $scopeSequence++;
                $scopeStart = $cursor;
                $scopeEnd = $cursor;
                $scopeDuration = array_sum(array_map(static fn($task) => (int)$task['days'], $scopeDef['tasks']));
                $scopeInsert = $pdo->prepare('INSERT INTO project_work_items(project_id,phase_id,parent_id,item_type,item_name,description,sequence_no,owner_id,weight_percent,duration_days,planned_start_date,planned_end_date,progress_percent,status,created_by) VALUES(?,?,NULL,?,?,?,?,?,?,?,?,?,0,?,?)');
                $scopeInsert->execute([$projectId,$phaseId,'scope',$scopeDef['name'],'',$scopeSequence,$managerId ?: null,$scopeDef['weight'],$scopeDuration,$scopeStart,$scopeStart,'Not Started',$createdBy]);
                $scopeId = (int)$pdo->lastInsertId();

                $taskTotalDays = max(1, $scopeDuration);
                $taskSequence = 0;
                foreach ($scopeDef['tasks'] as $taskDef) {
                    $taskSequence++;
                    $duration = max(1, (int)$taskDef['days']);
                    $taskStart = lifecycle_add_working_days($cursor, 1);
                    $taskEnd = lifecycle_add_working_days($taskStart, $duration);
                    $ownerId = $assignees ? $assignees[$assigneeIndex % count($assignees)] : null;
                    $assigneeIndex++;
                    $taskWeight = round(($duration / $taskTotalDays) * 100, 2);
                    $workSequence++;
                    $taskInsert = $pdo->prepare('INSERT INTO project_work_items(project_id,phase_id,parent_id,item_type,item_name,description,sequence_no,owner_id,weight_percent,duration_days,planned_start_date,planned_end_date,progress_percent,status,created_by) VALUES(?,?,? ,\'task\',?,?,?,?,?,?,?,?,0,?,?)');
                    $taskInsert->execute([$projectId,$phaseId,$scopeId,$taskDef['name'],$taskDef['description'],$taskSequence,$ownerId,$taskWeight,$duration,$taskStart,$taskEnd,'Not Started',$createdBy]);
                    $taskId = (int)$pdo->lastInsertId();
                    if ($previousTaskId !== null) {
                        $dep = $pdo->prepare('INSERT INTO project_work_item_dependencies(work_item_id,predecessor_work_item_id,dependency_type,lag_days) VALUES(?,?,\'FS\',0)');
                        $dep->execute([$taskId,$previousTaskId]);
                    }
                    $previousTaskId = $taskId;
                    $scopeEnd = $taskEnd;
                    $cursor = lifecycle_next_working_day($taskEnd);
                }
                $scopeUpdate = $pdo->prepare('UPDATE project_work_items SET planned_start_date=?,planned_end_date=? WHERE id=?');
                $scopeUpdate->execute([$scopeStart,$scopeEnd,$scopeId]);
                $phaseEnd = $scopeEnd;
            }
            $phaseUpdate = $pdo->prepare('UPDATE project_phases SET planned_start_date=?,planned_end_date=? WHERE id=?');
            $phaseUpdate->execute([$phaseStart,$phaseEnd,$phaseId]);
        }

        $projectEnd = (new DateTimeImmutable($cursor))->modify('-1 day')->format('Y-m-d');
        // The cursor is the next working day after the final task.
        $lastTask = $pdo->prepare('SELECT MAX(planned_end_date) FROM project_work_items WHERE project_id=? AND item_type=\'task\'');
        $lastTask->execute([$projectId]);
        $projectEnd = (string)$lastTask->fetchColumn();
        $pdo->prepare("UPDATE projects SET start_date=?,end_date=?,kickoff_date=?,kickoff_completed_at=NOW(),timeline_generated_at=NOW(),schedule_status='Pending Approval',progress=0 WHERE id=?")
            ->execute([$kickoffDate,$projectEnd,$kickoffDate,$projectId]);
        $pdo->commit();
        if (function_exists('log_activity')) log_activity('Generated project lifecycle','Generated seven project phases, scope hierarchy and an initial dependent workday schedule.',$projectId,'Progress Tracking');
        return $projectEnd;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function valid_lifecycle_date(string $date): bool {
    $parsed = DateTime::createFromFormat('Y-m-d', $date);
    return $parsed instanceof DateTime && $parsed->format('Y-m-d') === $date;
}

function recalculate_project_lifecycle_schedule(int $projectId): void {
    $pdo = db();
    $st = $pdo->prepare("SELECT w.id,w.phase_id,w.parent_id,w.duration_days,w.planned_start_date,w.planned_end_date,d.predecessor_work_item_id,d.lag_days FROM project_work_items w LEFT JOIN project_work_item_dependencies d ON d.work_item_id=w.id WHERE w.project_id=? AND w.item_type='task' ORDER BY w.id ASC");
    $st->execute([$projectId]);
    $tasks = $st->fetchAll();
    $endById = [];
    $update = $pdo->prepare('UPDATE project_work_items SET planned_start_date=?,planned_end_date=? WHERE id=?');
    foreach ($tasks as $task) {
        $start = lifecycle_normalize_working_day((string)$task['planned_start_date']);
        $predecessorId = (int)($task['predecessor_work_item_id'] ?? 0);
        if ($predecessorId > 0 && isset($endById[$predecessorId])) {
            $earliest = lifecycle_next_working_day($endById[$predecessorId], (int)$task['lag_days']);
            if ($start < $earliest) $start = $earliest;
        }
        $end = lifecycle_add_working_days($start, max(1,(int)$task['duration_days']));
        $update->execute([$start,$end,(int)$task['id']]);
        $endById[(int)$task['id']] = $end;
    }

    $scopeRollup = $pdo->prepare("UPDATE project_work_items s JOIN (SELECT parent_id,MIN(planned_start_date) AS first_date,MAX(planned_end_date) AS last_date FROM project_work_items WHERE project_id=? AND item_type='task' GROUP BY parent_id) t ON t.parent_id=s.id SET s.planned_start_date=t.first_date,s.planned_end_date=t.last_date WHERE s.project_id=? AND s.item_type='scope'");
    $scopeRollup->execute([$projectId,$projectId]);
    $phaseRollup = $pdo->prepare("UPDATE project_phases p JOIN (SELECT phase_id,MIN(planned_start_date) AS first_date,MAX(planned_end_date) AS last_date FROM project_work_items WHERE project_id=? AND item_type='scope' GROUP BY phase_id) s ON s.phase_id=p.id SET p.planned_start_date=s.first_date,p.planned_end_date=s.last_date WHERE p.project_id=?");
    $phaseRollup->execute([$projectId,$projectId]);
    $endQuery = $pdo->prepare('SELECT MAX(planned_end_date) FROM project_phases WHERE project_id=?');
    $endQuery->execute([$projectId]);
    $endDate = $endQuery->fetchColumn();
    if ($endDate) $pdo->prepare('UPDATE projects SET end_date=? WHERE id=?')->execute([$endDate,$projectId]);
}

function calculate_project_lifecycle_progress(int $projectId): float {
    $pdo = db();
    $phaseStmt = $pdo->prepare('SELECT * FROM project_phases WHERE project_id=? ORDER BY sequence_no,id');
    $phaseStmt->execute([$projectId]);
    $phases = $phaseStmt->fetchAll();
    if (!$phases) return 0.0;
    $itemStmt = $pdo->prepare('SELECT * FROM project_work_items WHERE project_id=? ORDER BY sequence_no,id');
    $itemStmt->execute([$projectId]);
    $items = $itemStmt->fetchAll();
    $children = [];
    foreach ($items as $item) $children[$item['parent_id'] === null ? 'phase:'.$item['phase_id'] : 'parent:'.$item['parent_id']][] = $item;
    $blockedStmt = $pdo->prepare("SELECT DISTINCT work_item_id FROM issues WHERE project_id=? AND work_item_id IS NOT NULL AND status NOT IN ('Resolved','Closed')");
    $blockedStmt->execute([$projectId]);
    $blockedTaskIds = array_fill_keys(array_map('intval', $blockedStmt->fetchAll(PDO::FETCH_COLUMN)), true);
    $blockedScopeIds = []; $blockedPhaseIds = [];
    foreach ($items as $item) {
        if ($item['item_type'] === 'task' && isset($blockedTaskIds[(int)$item['id']])) {
            if (!empty($item['parent_id'])) $blockedScopeIds[(int)$item['parent_id']] = true;
            $blockedPhaseIds[(int)$item['phase_id']] = true;
        }
    }

    $calculateNode = function(array $node) use (&$calculateNode, $children, $blockedTaskIds, $blockedScopeIds, $pdo): float {
        $childRows = $children['parent:'.$node['id']] ?? [];
        if (!$childRows) {
            $progress = max(0.0,min(100.0,(float)$node['progress_percent']));
            if (($node['item_type'] ?? '') === 'task') {
                $status = isset($blockedTaskIds[(int)$node['id']]) ? 'Blocked' : ((($node['status'] ?? '') === 'On Hold') ? 'On Hold' : ($progress >= 99.995 ? 'Completed' : ($progress > 0 ? 'In Progress' : 'Not Started')));
                $pdo->prepare('UPDATE project_work_items SET status=? WHERE id=?')->execute([$status,(int)$node['id']]);
            }
            return $progress;
        }
        $weightTotal = 0.0; $weightedProgress = 0.0;
        foreach ($childRows as $child) {
            $weight = max(0.0,(float)$child['weight_percent']);
            $weightTotal += $weight;
            $weightedProgress += $weight * $calculateNode($child);
        }
        $progress = $weightTotal > 0 ? $weightedProgress / $weightTotal : 0.0;
        $status = isset($blockedScopeIds[(int)$node['id']]) ? 'Blocked' : ((($node['status'] ?? '') === 'On Hold') ? 'On Hold' : ($progress >= 99.995 ? 'Completed' : ($progress > 0 ? 'In Progress' : 'Not Started')));
        $pdo->prepare('UPDATE project_work_items SET progress_percent=?,status=? WHERE id=?')->execute([round($progress,2),$status,(int)$node['id']]);
        return $progress;
    };

    $totalWeight = 0.0; $totalProgress = 0.0;
    foreach ($phases as $phase) {
        $roots = $children['phase:'.$phase['id']] ?? [];
        $phaseWeightTotal = 0.0; $phaseWeightedProgress = 0.0;
        foreach ($roots as $root) {
            $weight = max(0.0,(float)$root['weight_percent']);
            $phaseWeightTotal += $weight;
            $phaseWeightedProgress += $weight * $calculateNode($root);
        }
        $phaseProgress = $phaseWeightTotal > 0 ? $phaseWeightedProgress / $phaseWeightTotal : 0.0;
        $phaseStatus = isset($blockedPhaseIds[(int)$phase['id']]) ? 'Blocked' : ((($phase['status'] ?? '') === 'On Hold') ? 'On Hold' : ($phaseProgress >= 99.995 ? 'Completed' : ($phaseProgress > 0 ? 'In Progress' : 'Not Started')));
        $pdo->prepare('UPDATE project_phases SET progress_percent=?,status=? WHERE id=?')->execute([round($phaseProgress,2),$phaseStatus,(int)$phase['id']]);
        $phaseWeight = max(0.0,(float)$phase['weight_percent']);
        $totalWeight += $phaseWeight;
        $totalProgress += $phaseWeight * $phaseProgress;
    }
    // Roll up actual dates from task-level records to their parent scopes and phases.
    $scopeActual = $pdo->prepare("UPDATE project_work_items s JOIN (SELECT parent_id,MIN(actual_start_date) AS first_actual,CASE WHEN SUM(CASE WHEN progress_percent < 99.995 THEN 1 ELSE 0 END)=0 THEN MAX(actual_end_date) ELSE NULL END AS last_actual FROM project_work_items WHERE project_id=? AND item_type='task' GROUP BY parent_id) t ON t.parent_id=s.id SET s.actual_start_date=t.first_actual,s.actual_end_date=t.last_actual WHERE s.project_id=? AND s.item_type='scope'");
    $scopeActual->execute([$projectId,$projectId]);
    $phaseActual = $pdo->prepare("UPDATE project_phases p JOIN (SELECT phase_id,MIN(actual_start_date) AS first_actual,CASE WHEN SUM(CASE WHEN progress_percent < 99.995 THEN 1 ELSE 0 END)=0 THEN MAX(actual_end_date) ELSE NULL END AS last_actual FROM project_work_items WHERE project_id=? AND item_type='task' GROUP BY phase_id) t ON t.phase_id=p.id SET p.actual_start_date=t.first_actual,p.actual_end_date=t.last_actual WHERE p.project_id=?");
    $phaseActual->execute([$projectId,$projectId]);

    $projectProgress = $totalWeight > 0 ? round($totalProgress / $totalWeight,2) : 0.0;
    $pdo->prepare('UPDATE projects SET progress=? WHERE id=?')->execute([$projectProgress,$projectId]);
    return $projectProgress;
}

/** Count Monday-Friday working days inclusively. Public holidays are not excluded. */
function lifecycle_working_days_inclusive(string $startDate, string $endDate): int {
    $start = new DateTimeImmutable($startDate);
    $end = new DateTimeImmutable($endDate);
    if ($end < $start) return 0;
    $count = 0;
    for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
        if (lifecycle_is_working_day($day)) $count++;
    }
    return $count;
}

/** Planned completion for a scheduled task at a reporting date, based on elapsed working days. */
function lifecycle_planned_task_completion(string $startDate, string $endDate, string $asOfDate): float {
    if ($asOfDate < $startDate) return 0.0;
    if ($asOfDate >= $endDate) return 100.0;
    $total = lifecycle_working_days_inclusive($startDate, $endDate);
    if ($total <= 0) return 0.0;
    $elapsedEnd = min($asOfDate, $endDate);
    $elapsed = lifecycle_working_days_inclusive($startDate, $elapsedEnd);
    return round(min(100.0, max(0.0, ($elapsed / $total) * 100.0)), 2);
}

/**
 * Calculate planned project completion from the current approved schedule snapshot.
 * Returns null when no approved baseline exists. Phase membership comes from the
 * approved snapshot; a live-record fallback supports partially upgraded databases.
 */
/**
 * Detect whether the approved-baseline phase snapshot column is available.
 * Older databases may have the lifecycle tables but not the v2.4.0
 * performance migration. Keep the application usable while that migration
 * is pending; the migration is still recommended for immutable historical
 * baseline membership.
 */
function lifecycle_baseline_has_phase_id_column(): bool {
    static $hasColumn = null;
    if ($hasColumn !== null) return $hasColumn;
    $check = db()->query("SELECT COUNT(*) FROM information_schema.columns
        WHERE BINARY table_schema = BINARY DATABASE()
          AND BINARY table_name = BINARY 'project_schedule_baseline_items'
          AND BINARY column_name = BINARY 'phase_id'");
    $hasColumn = ((int)$check->fetchColumn() > 0);
    return $hasColumn;
}

function lifecycle_planned_progress_from_baseline(int $projectId, ?string $asOfDate = null): ?float {
    $baseline = get_current_project_schedule_baseline($projectId);
    if (!$baseline) return null;
    $asOfDate = $asOfDate ?: date('Y-m-d');
    // Do not select phase_id until the performance migration has added it.
    // This avoids a fatal dashboard error on databases that have only had the
    // earlier lifecycle migration applied.
    $phaseSelect = lifecycle_baseline_has_phase_id_column() ? 'phase_id' : 'NULL AS phase_id';
    $st = db()->prepare("SELECT source_type,source_id,parent_source_id,{$phaseSelect},item_type,weight_percent,planned_start_date,planned_end_date FROM project_schedule_baseline_items WHERE baseline_id=? ORDER BY sequence_no,source_id");
    $st->execute([(int)$baseline['id']]);
    $rows = $st->fetchAll();
    if (!$rows) return null;

    $phaseWeights = [];
    $scopeWeights = [];
    $taskRows = [];
    foreach ($rows as $row) {
        if ($row['source_type'] === 'phase') {
            $phaseWeights[(int)$row['source_id']] = (float)$row['weight_percent'];
        } elseif ($row['source_type'] === 'work_item' && $row['item_type'] === 'scope') {
            $scopeWeights[(int)$row['source_id']] = (float)$row['weight_percent'];
        } elseif ($row['source_type'] === 'work_item' && $row['item_type'] === 'task') {
            $taskRows[] = $row;
        }
    }
    if (!$taskRows || !$scopeWeights || !$phaseWeights) return null;

    $scopePhase = [];
    // Baseline phase membership is captured at approval time so later scope edits
    // cannot rewrite the historical plan used for schedule-variance calculations.
    foreach ($rows as $row) {
        if ($row['source_type'] === 'work_item' && $row['item_type'] === 'scope' && !empty($row['phase_id'])) {
            $scopePhase[(int)$row['source_id']] = (int)$row['phase_id'];
        }
    }
    // Backward-compatibility fallback for a database whose baseline migration
    // has not yet been applied. The upgrade migration backfills this field.
    $missingScopeIds = array_values(array_diff(array_keys($scopeWeights), array_keys($scopePhase)));
    if ($missingScopeIds) {
        $placeholders = implode(',', array_fill(0, count($missingScopeIds), '?'));
        $scopeQuery = db()->prepare("SELECT id,phase_id FROM project_work_items WHERE project_id=? AND item_type='scope' AND id IN ($placeholders)");
        $scopeQuery->execute(array_merge([$projectId], $missingScopeIds));
        foreach ($scopeQuery->fetchAll() as $scope) $scopePhase[(int)$scope['id']] = (int)$scope['phase_id'];
    }

    $weighted = 0.0;
    $weightTotal = 0.0;
    foreach ($taskRows as $task) {
        $scopeId = (int)($task['parent_source_id'] ?? 0);
        $phaseId = $scopePhase[$scopeId] ?? 0;
        if (!$phaseId || !isset($phaseWeights[$phaseId], $scopeWeights[$scopeId])) continue;
        $projectWeight = ($phaseWeights[$phaseId] * $scopeWeights[$scopeId] * (float)$task['weight_percent']) / 10000.0;
        if ($projectWeight <= 0) continue;
        $planned = lifecycle_planned_task_completion((string)$task['planned_start_date'], (string)$task['planned_end_date'], $asOfDate);
        $weighted += $projectWeight * $planned;
        $weightTotal += $projectWeight;
    }
    return $weightTotal > 0 ? round($weighted / $weightTotal, 2) : null;
}

/**
 * A compact, consistent project performance snapshot for the dashboard and Progress Tracking.
 * Schedule variance is expressed in percentage points: actual approved progress minus planned progress.
 */
function lifecycle_project_performance_snapshot(int $projectId, ?string $asOfDate = null): array {
    $asOfDate = $asOfDate ?: date('Y-m-d');
    $projectQuery = db()->prepare('SELECT progress,status,schedule_status FROM projects WHERE id=?');
    $projectQuery->execute([$projectId]);
    $project = $projectQuery->fetch() ?: ['progress'=>0,'status'=>'Active','schedule_status'=>'Not Generated'];
    $actual = round((float)$project['progress'], 2);
    $planned = lifecycle_planned_progress_from_baseline($projectId, $asOfDate);
    $variance = $planned === null ? null : round($actual - $planned, 2);

    $counts = db()->prepare("SELECT
        (SELECT COUNT(*) FROM project_work_items w WHERE w.project_id=p.id AND w.item_type='task' AND w.progress_percent<99.995 AND (w.status='Blocked' OR EXISTS (SELECT 1 FROM issues bi WHERE bi.work_item_id=w.id AND bi.status NOT IN ('Resolved','Closed')))) AS blocked_tasks,
        (SELECT COUNT(*) FROM project_work_items w WHERE w.project_id=p.id AND w.item_type='task' AND w.planned_end_date < ? AND w.progress_percent<99.995 AND w.status<>'On Hold') AS overdue_tasks,
        (SELECT COUNT(*) FROM issues i WHERE i.project_id=p.id AND i.status NOT IN ('Resolved','Closed')) AS open_issues,
        (SELECT COUNT(*) FROM issues i WHERE i.project_id=p.id AND i.status NOT IN ('Resolved','Closed') AND i.severity='High') AS high_issues,
        (SELECT COUNT(*) FROM project_actions a WHERE a.project_id=p.id AND a.status NOT IN ('Completed','Cancelled') AND a.due_date IS NOT NULL AND a.due_date < ?) AS overdue_actions,
        (SELECT COUNT(*) FROM project_risks r WHERE r.project_id=p.id AND r.status NOT IN ('Materialised','Closed') AND r.probability*r.impact >= 15) AS critical_risks,
        (SELECT COUNT(*) FROM project_decisions d WHERE d.project_id=p.id AND d.status='Pending' AND d.required_by IS NOT NULL AND d.required_by < ?) AS overdue_decisions
        FROM projects p WHERE p.id=?");
    $counts->execute([$asOfDate, $asOfDate, $asOfDate, $projectId]);
    $row = $counts->fetch() ?: [];
    $metrics = [
        'blocked_tasks'=>(int)($row['blocked_tasks'] ?? 0),
        'overdue_tasks'=>(int)($row['overdue_tasks'] ?? 0),
        'open_issues'=>(int)($row['open_issues'] ?? 0),
        'high_issues'=>(int)($row['high_issues'] ?? 0),
        'overdue_actions'=>(int)($row['overdue_actions'] ?? 0),
        'critical_risks'=>(int)($row['critical_risks'] ?? 0),
        'overdue_decisions'=>(int)($row['overdue_decisions'] ?? 0),
    ];

    if ($metrics['blocked_tasks'] > 0 || $metrics['high_issues'] > 0 || $metrics['overdue_actions'] > 0 || ($variance !== null && $variance <= -10.0)) {
        $health = 'Needs intervention';
    } elseif (($project['status'] ?? '') === 'Completed' || $actual >= 99.995) {
        $health = 'Completed';
    } elseif (($variance !== null && $variance <= -5.0) || $metrics['overdue_tasks'] > 0 || $metrics['critical_risks'] > 0 || $metrics['overdue_decisions'] > 0) {
        $health = 'At risk';
    } elseif ($planned === null) {
        $health = 'Baseline pending';
    } else {
        $health = 'On track';
    }

    return array_merge([
        'actual_progress'=>$actual,
        'planned_progress'=>$planned,
        'schedule_variance'=>$variance,
        'health'=>$health,
        'schedule_status'=>(string)($project['schedule_status'] ?? 'Not Generated'),
    ], $metrics);
}

function lifecycle_display_status(array $row): string {
    $status = (string)($row['status'] ?? 'Not Started');
    if ($status === 'Blocked') return 'Blocked';
    $progress = (float)($row['progress_percent'] ?? 0);
    $endDate = (string)($row['planned_end_date'] ?? '');
    if ($progress < 99.995 && $endDate !== '' && $endDate < date('Y-m-d') && !in_array($status, ['On Hold'], true)) {
        return 'Delayed';
    }
    return $status;
}

function flag_project_schedule_revision(int $projectId): void {
    db()->prepare("UPDATE projects SET schedule_status=CASE WHEN schedule_status='Approved' THEN 'Revisions' ELSE schedule_status END WHERE id=?")->execute([$projectId]);
}

function create_project_schedule_baseline(int $projectId, int $approverId): int {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock the project before reading the version number to serialise concurrent approvals.
        $kickoffQuery = $pdo->prepare('SELECT kickoff_date,schedule_status FROM projects WHERE id=? FOR UPDATE');
        $kickoffQuery->execute([$projectId]);
        $projectSchedule = $kickoffQuery->fetch();
        $kickoffDate = (string)($projectSchedule['kickoff_date'] ?? '');
        if (!$projectSchedule || !in_array($projectSchedule['schedule_status'], ['Pending Approval','Revisions'], true)) throw new RuntimeException('The project schedule is not awaiting approval or revision approval.');
        if ($kickoffDate === '') throw new RuntimeException('Record a completed project kick-off and generate its lifecycle before approving a schedule.');
        $phaseCount = $pdo->prepare('SELECT COUNT(*) FROM project_phases WHERE project_id=?');
        $phaseCount->execute([$projectId]);
        if ((int)$phaseCount->fetchColumn() === 0) throw new RuntimeException('Generate the project lifecycle before approving its schedule.');
        $versionQuery = $pdo->prepare('SELECT COALESCE(MAX(version_no),0)+1 FROM project_schedule_baselines WHERE project_id=?');
        $versionQuery->execute([$projectId]);
        $version = (int)$versionQuery->fetchColumn();
        $pdo->prepare('UPDATE project_schedule_baselines SET is_current=0 WHERE project_id=?')->execute([$projectId]);
        $insertBaseline = $pdo->prepare("INSERT INTO project_schedule_baselines(project_id,version_no,baseline_name,kickoff_date,approved_by,approved_at,created_by,is_current) VALUES(?,?,?, ?,?,NOW(),?,1)");
        $insertBaseline->execute([$projectId,$version,'Approved Project Schedule v'.$version,$kickoffDate ?: null,$approverId,$approverId]);
        $baselineId = (int)$pdo->lastInsertId();

        $phaseQuery = $pdo->prepare('SELECT id,phase_name,sequence_no,weight_percent,planned_start_date,planned_end_date FROM project_phases WHERE project_id=? ORDER BY sequence_no,id');
        $phaseQuery->execute([$projectId]);
        $baselineHasPhaseId = lifecycle_baseline_has_phase_id_column();
        if ($baselineHasPhaseId) {
            $insertSnapshot = $pdo->prepare('INSERT INTO project_schedule_baseline_items(baseline_id,source_type,source_id,parent_source_id,phase_id,item_name,item_type,sequence_no,weight_percent,owner_id,planned_start_date,planned_end_date) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
        } else {
            // Compatibility path for an installation where the performance
            // migration has not yet added phase_id to the baseline snapshot.
            $insertSnapshot = $pdo->prepare('INSERT INTO project_schedule_baseline_items(baseline_id,source_type,source_id,parent_source_id,item_name,item_type,sequence_no,weight_percent,owner_id,planned_start_date,planned_end_date) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
        }
        foreach ($phaseQuery->fetchAll() as $phase) {
            $snapshotValues = [$baselineId,'phase',(int)$phase['id'],null];
            if ($baselineHasPhaseId) $snapshotValues[] = (int)$phase['id'];
            array_push($snapshotValues,$phase['phase_name'],'phase',(int)$phase['sequence_no'],(float)$phase['weight_percent'],null,$phase['planned_start_date'],$phase['planned_end_date']);
            $insertSnapshot->execute($snapshotValues);
        }
        $itemQuery = $pdo->prepare('SELECT id,parent_id,phase_id,item_name,item_type,sequence_no,weight_percent,owner_id,planned_start_date,planned_end_date FROM project_work_items WHERE project_id=? ORDER BY phase_id,sequence_no,id');
        $itemQuery->execute([$projectId]);
        foreach ($itemQuery->fetchAll() as $item) {
            $snapshotValues = [$baselineId,'work_item',(int)$item['id'],$item['parent_id'] ? (int)$item['parent_id'] : null];
            if ($baselineHasPhaseId) $snapshotValues[] = (int)$item['phase_id'];
            array_push($snapshotValues,$item['item_name'],$item['item_type'],(int)$item['sequence_no'],(float)$item['weight_percent'],$item['owner_id'] ? (int)$item['owner_id'] : null,$item['planned_start_date'],$item['planned_end_date']);
            $insertSnapshot->execute($snapshotValues);
        }
        $dependencyQuery = $pdo->prepare('SELECT d.work_item_id,d.predecessor_work_item_id,d.dependency_type,d.lag_days FROM project_work_item_dependencies d JOIN project_work_items w ON w.id=d.work_item_id WHERE w.project_id=?');
        $dependencyQuery->execute([$projectId]);
        $insertDependency = $pdo->prepare('INSERT INTO project_schedule_baseline_dependencies(baseline_id,work_item_source_id,predecessor_source_id,dependency_type,lag_days) VALUES(?,?,?,?,?)');
        foreach ($dependencyQuery->fetchAll() as $dependency) {
            $insertDependency->execute([$baselineId,(int)$dependency['work_item_id'],(int)$dependency['predecessor_work_item_id'],$dependency['dependency_type'],(int)$dependency['lag_days']]);
        }
        $pdo->prepare("UPDATE projects SET schedule_status='Approved' WHERE id=?")->execute([$projectId]);
        $pdo->commit();
        return $baselineId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function get_current_project_schedule_baseline(int $projectId): ?array {
    $st = db()->prepare('SELECT * FROM project_schedule_baselines WHERE project_id=? AND is_current=1 ORDER BY version_no DESC LIMIT 1');
    $st->execute([$projectId]);
    return $st->fetch() ?: null;
}
