<?php
declare(strict_types=1);

/**
 * Project Health & Intervention monitoring.
 * Exceptions are inferred from existing project records; managers decide
 * whether a detected exception warrants a formal intervention.
 */
function ph_notify_exception(array $exception): void {
    $projectId = (int)$exception['project_id'];
    $stmt = db()->prepare('SELECT manager_id, project_code, project_name FROM projects WHERE id=?');
    $stmt->execute([$projectId]);
    $project = $stmt->fetch();
    if (!$project) return;

    $recipients = [(int)($project['manager_id'] ?? 0), (int)($exception['owner_id'] ?? 0)];
    $hodIds = db()->query("SELECT id FROM users WHERE role='hod' AND account_status='active'")->fetchAll(PDO::FETCH_COLUMN);
    $recipients = array_values(array_unique(array_filter(array_merge($recipients, array_map('intval', $hodIds)))));
    foreach ($recipients as $recipientId) {
        create_notification(
            $recipientId,
            $projectId,
            'issue',
            'Project exception detected',
            $project['project_code'].' · '.$exception['title'],
            'project_health.php?view=detected&project_id='.$projectId
        );
    }
}

function ph_upsert_exception(array $item): bool {
    $check = db()->prepare('SELECT id,status FROM project_health_exceptions WHERE project_id=? AND exception_key=? LIMIT 1');
    $check->execute([(int)$item['project_id'], (string)$item['exception_key']]);
    $existing = $check->fetch();

    $sql = "INSERT INTO project_health_exceptions
        (project_id,exception_key,source_type,source_id,work_item_id,title,details,severity,status,owner_id,first_detected_at,last_seen_at)
        VALUES (?,?,?,?,?,?,?,?, 'Detected', ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
          source_type=VALUES(source_type), source_id=VALUES(source_id), work_item_id=VALUES(work_item_id),
          title=VALUES(title), details=VALUES(details), severity=VALUES(severity), owner_id=VALUES(owner_id),
          resolved_by=CASE WHEN status='Resolved' THEN NULL ELSE resolved_by END,
          resolved_at=CASE WHEN status='Resolved' THEN NULL ELSE resolved_at END,
          review_note=CASE WHEN status='Resolved' THEN NULL ELSE review_note END,
          status=CASE WHEN status='Resolved' THEN 'Detected' WHEN status='Monitoring' THEN 'Intervention Open' ELSE status END,
          last_seen_at=NOW()";
    $stmt = db()->prepare($sql);
    $stmt->execute([
        (int)$item['project_id'], (string)$item['exception_key'], (string)$item['source_type'],
        !empty($item['source_id']) ? (int)$item['source_id'] : null,
        !empty($item['work_item_id']) ? (int)$item['work_item_id'] : null,
        (string)$item['title'], (string)$item['details'], (string)$item['severity'],
        !empty($item['owner_id']) ? (int)$item['owner_id'] : null,
    ]);

    $isNew = !$existing || (($existing['status'] ?? '') === 'Resolved');
    if ($isNew) ph_notify_exception($item);
    return $isNew;
}

/** Scan the supplied accessible project IDs. Safe to run on page load or via CLI. */
function project_health_run_scan(array $projectIds): array {
    $projectIds = array_values(array_unique(array_filter(array_map('intval', $projectIds), static fn($id) => $id > 0)));
    $result = ['projects_scanned'=>0,'exceptions_new'=>0,'exceptions_cleared'=>0];
    if (!$projectIds) return $result;

    $today = date('Y-m-d');
    foreach ($projectIds as $projectId) {
        $scanStarted = date('Y-m-d H:i:s');
        $projectQuery = db()->prepare('SELECT id,project_code,project_name,status FROM projects WHERE id=?');
        $projectQuery->execute([$projectId]);
        $project = $projectQuery->fetch();
        if (!$project) continue;
        $result['projects_scanned']++;

        // 1. Task-level blockers and overdue work.
        $tasks = db()->prepare("SELECT w.id,w.item_name,w.owner_id,w.status,w.progress_percent,w.planned_end_date,
                    ph.phase_name,sc.item_name AS scope_name,
                    (SELECT i.title FROM issues i WHERE i.work_item_id=w.id AND i.status NOT IN ('Resolved','Closed') ORDER BY FIELD(i.severity,'High','Medium','Low'),i.created_at DESC LIMIT 1) AS open_issue_title
                FROM project_work_items w
                JOIN project_phases ph ON ph.id=w.phase_id
                LEFT JOIN project_work_items sc ON sc.id=w.parent_id AND sc.item_type='scope'
                WHERE w.project_id=? AND w.item_type='task'");
        $tasks->execute([$projectId]);
        foreach ($tasks->fetchAll() as $task) {
            $workId = (int)$task['id'];
            $context = trim((string)$task['phase_name'].' · '.(string)($task['scope_name'] ?? ''));
            if ((float)$task['progress_percent'] < 99.995 && ($task['status'] === 'Blocked' || !empty($task['open_issue_title']))) {
                $details = 'Task: '.$task['item_name'].'. '.$context.'. ';
                $details .= !empty($task['open_issue_title']) ? 'Linked unresolved ticket: '.$task['open_issue_title'].'.' : 'The task is marked as blocked in Progress Tracking.';
                $result['exceptions_new'] += ph_upsert_exception([
                    'project_id'=>$projectId,'exception_key'=>'blocked_task:'.$workId,'source_type'=>'task','source_id'=>$workId,
                    'work_item_id'=>$workId,'title'=>'Blocked task: '.$task['item_name'],'details'=>$details,
                    'severity'=>'High','owner_id'=>$task['owner_id']
                ]) ? 1 : 0;
            }
            if ($task['planned_end_date'] < $today && (float)$task['progress_percent'] < 99.995 && $task['status'] !== 'On Hold') {
                $days = (int)((new DateTimeImmutable($today))->diff(new DateTimeImmutable($task['planned_end_date']))->days);
                $result['exceptions_new'] += ph_upsert_exception([
                    'project_id'=>$projectId,'exception_key'=>'overdue_task:'.$workId,'source_type'=>'task','source_id'=>$workId,
                    'work_item_id'=>$workId,'title'=>'Overdue task: '.$task['item_name'],
                    'details'=>$context.'. Planned finish: '.$task['planned_end_date'].'. '.$days.' calendar day(s) overdue; approved completion is '.number_format((float)$task['progress_percent'],1).'%.',
                    'severity'=>$days >= 7 ? 'High' : 'Medium','owner_id'=>$task['owner_id']
                ]) ? 1 : 0;
            }
        }

        // 2. Missed milestones.
        $milestones = db()->prepare("SELECT id,milestone_name,owner_id,due_date,status FROM milestones WHERE project_id=? AND status NOT IN ('Completed','On Hold') AND due_date < ?");
        $milestones->execute([$projectId,$today]);
        foreach ($milestones->fetchAll() as $milestone) {
            $days = (int)((new DateTimeImmutable($today))->diff(new DateTimeImmutable($milestone['due_date']))->days);
            $result['exceptions_new'] += ph_upsert_exception([
                'project_id'=>$projectId,'exception_key'=>'overdue_milestone:'.(int)$milestone['id'],'source_type'=>'milestone','source_id'=>(int)$milestone['id'],
                'title'=>'Overdue milestone: '.$milestone['milestone_name'],
                'details'=>'Milestone due '.$milestone['due_date'].' is '.$days.' calendar day(s) overdue. Current status: '.$milestone['status'].'.',
                'severity'=>$days >= 7 ? 'High' : 'Medium','owner_id'=>$milestone['owner_id']
            ]) ? 1 : 0;
        }

        // 3. Approved-baseline performance variance.
        try {
            $snapshot = lifecycle_project_performance_snapshot($projectId, $today);
            $variance = $snapshot['schedule_variance'] ?? null;
            if ($variance !== null && (float)$variance <= -5.0) {
                $result['exceptions_new'] += ph_upsert_exception([
                    'project_id'=>$projectId,'exception_key'=>'schedule_variance','source_type'=>'project','source_id'=>$projectId,
                    'title'=>'Project is behind its approved schedule',
                    'details'=>'Planned completion: '.number_format((float)$snapshot['planned_progress'],1).'%. Approved actual completion: '.number_format((float)$snapshot['actual_progress'],1).'%. Variance: '.number_format((float)$variance,1).' percentage points.',
                    'severity'=>(float)$variance <= -15.0 ? 'Critical' : ((float)$variance <= -10.0 ? 'High' : 'Medium'),'owner_id'=>null
                ]) ? 1 : 0;
            }
        } catch (Throwable $e) {
            error_log('Project Health performance scan failed for project '.$projectId.': '.$e->getMessage());
        }

        // 4. Corrective actions that are already overdue (exclude actions created by this intervention module).
        $actions = db()->prepare("SELECT a.id,a.title,a.owner_id,a.due_date FROM project_actions a
            LEFT JOIN project_health_exceptions he ON he.action_id=a.id
            WHERE a.project_id=? AND a.status NOT IN ('Completed','Cancelled') AND a.due_date IS NOT NULL AND a.due_date < ? AND he.id IS NULL");
        $actions->execute([$projectId,$today]);
        foreach ($actions->fetchAll() as $action) {
            $result['exceptions_new'] += ph_upsert_exception([
                'project_id'=>$projectId,'exception_key'=>'overdue_action:'.(int)$action['id'],'source_type'=>'action','source_id'=>(int)$action['id'],
                'title'=>'Overdue corrective action: '.$action['title'],'details'=>'The action due '.$action['due_date'].' has not been completed.',
                'severity'=>'High','owner_id'=>$action['owner_id']
            ]) ? 1 : 0;
        }

        // 5. Progress submissions waiting for review for more than two days.
        $reviews = db()->prepare("SELECT s.id,s.work_item_id,s.submitted_by,s.submitted_at,w.item_name,u.full_name
            FROM project_scope_progress_submissions s
            JOIN project_work_items w ON w.id=s.work_item_id
            JOIN users u ON u.id=s.submitted_by
            WHERE s.project_id=? AND s.status='Pending Review' AND s.submitted_at < DATE_SUB(NOW(), INTERVAL 2 DAY)");
        $reviews->execute([$projectId]);
        foreach ($reviews->fetchAll() as $review) {
            $result['exceptions_new'] += ph_upsert_exception([
                'project_id'=>$projectId,'exception_key'=>'stale_review:'.(int)$review['id'],'source_type'=>'submission','source_id'=>(int)$review['id'],
                'work_item_id'=>(int)$review['work_item_id'],'title'=>'Progress review waiting: '.$review['item_name'],
                'details'=>'Submitted by '.$review['full_name'].' on '.date_display(substr($review['submitted_at'],0,10)).'. The submission has been waiting for review for more than two days.',
                'severity'=>'Medium','owner_id'=>(int)$review['submitted_by']
            ]) ? 1 : 0;
        }

        // 6. High-severity tickets not already represented by a task blocker.
        $issues = db()->prepare("SELECT id,title,owner_id,severity FROM issues WHERE project_id=? AND work_item_id IS NULL AND severity='High' AND status NOT IN ('Resolved','Closed')");
        $issues->execute([$projectId]);
        foreach ($issues->fetchAll() as $issue) {
            $result['exceptions_new'] += ph_upsert_exception([
                'project_id'=>$projectId,'exception_key'=>'high_issue:'.(int)$issue['id'],'source_type'=>'issue','source_id'=>(int)$issue['id'],
                'title'=>'High-severity project issue: '.$issue['title'],'details'=>'An unresolved high-severity issue requires project manager assessment.',
                'severity'=>'High','owner_id'=>$issue['owner_id']
            ]) ? 1 : 0;
        }

        // 7. Critical risks and overdue external decisions.
        $risks = db()->prepare("SELECT id,title,owner_id,probability,impact FROM project_risks WHERE project_id=? AND status NOT IN ('Materialised','Closed') AND probability*impact >= 15");
        $risks->execute([$projectId]);
        foreach ($risks->fetchAll() as $risk) {
            $score = (int)$risk['probability'] * (int)$risk['impact'];
            $result['exceptions_new'] += ph_upsert_exception([
                'project_id'=>$projectId,'exception_key'=>'critical_risk:'.(int)$risk['id'],'source_type'=>'risk','source_id'=>(int)$risk['id'],
                'title'=>'Critical risk: '.$risk['title'],'details'=>'Current risk score is '.$score.'/25 (probability '.$risk['probability'].' × impact '.$risk['impact'].').',
                'severity'=>'Critical','owner_id'=>$risk['owner_id']
            ]) ? 1 : 0;
        }
        $decisions = db()->prepare("SELECT id,title,owner_id,requested_from,required_by FROM project_decisions WHERE project_id=? AND status='Pending' AND required_by IS NOT NULL AND required_by < ?");
        $decisions->execute([$projectId,$today]);
        foreach ($decisions->fetchAll() as $decision) {
            $result['exceptions_new'] += ph_upsert_exception([
                'project_id'=>$projectId,'exception_key'=>'overdue_decision:'.(int)$decision['id'],'source_type'=>'decision','source_id'=>(int)$decision['id'],
                'title'=>'Overdue decision: '.$decision['title'],'details'=>'Awaiting response from '.$decision['requested_from'].'. Required by '.$decision['required_by'].'.',
                'severity'=>'Medium','owner_id'=>$decision['owner_id']
            ]) ? 1 : 0;
        }

        // Clear unreviewed detections automatically when the source condition has disappeared.
        $clear = db()->prepare("UPDATE project_health_exceptions SET status='Resolved',resolved_at=NOW(),review_note='Automatically cleared: the source condition is no longer detected.'
            WHERE project_id=? AND status='Detected' AND last_seen_at < ?");
        $clear->execute([$projectId,$scanStarted]);
        $result['exceptions_cleared'] += $clear->rowCount();

        // Once the source condition clears, an open intervention moves to Monitoring.
        // A manager must still confirm the recovery after its corrective action is verified.
        db()->prepare("UPDATE project_health_exceptions SET status='Monitoring'
            WHERE project_id=? AND status='Intervention Open' AND last_seen_at < ?")->execute([$projectId,$scanStarted]);
    }
    return $result;
}

function ph_severity_class(string $severity): string {
    return match ($severity) {'Critical'=>'ph-severity-critical','High'=>'ph-severity-high','Medium'=>'ph-severity-medium',default=>'ph-severity-low'};
}

function ph_status_label(string $status): string {
    return match ($status) {
        'Detected'=>'Detected','Intervention Open'=>'Intervention open','Monitoring'=>'Monitoring recovery','Resolved'=>'Resolved','Dismissed'=>'Dismissed',default=>$status
    };
}
