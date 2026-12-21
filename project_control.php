<?php
declare(strict_types=1);

/** Return active people who should be aware of a project-control event. */
function pc_alert_recipients(int $projectId, ?int $ownerId = null): array {
    $ids = [];
    if ($ownerId) $ids[] = $ownerId;
    $st = db()->prepare('SELECT manager_id FROM projects WHERE id=?');
    $st->execute([$projectId]);
    $managerId = (int)($st->fetchColumn() ?: 0);
    if ($managerId > 0) $ids[] = $managerId;
    $hod = db()->query("SELECT id FROM users WHERE role='hod' AND account_status='active'")->fetchAll(PDO::FETCH_COLUMN);
    $ids = array_values(array_unique(array_filter(array_merge($ids, array_map('intval', $hod)), static fn($id) => $id > 0)));
    return $ids;
}

/** Insert a notification only once per entity, recipient, alert code and day. */
function pc_send_alert(int $projectId, string $entityType, int $entityId, ?int $ownerId, string $alertCode, string $title, string $message, string $tab): void {
    $insert = db()->prepare('INSERT IGNORE INTO project_control_alert_log(project_id,entity_type,entity_id,recipient_id,alert_code,alert_date) VALUES(?,?,?,?,?,CURDATE())');
    foreach (pc_alert_recipients($projectId, $ownerId) as $recipientId) {
        $insert->execute([$projectId, $entityType, $entityId, $recipientId, $alertCode]);
        if ($insert->rowCount() > 0) {
            create_notification($recipientId, $projectId, 'issue', $title, $message, 'project_control.php?tab='.$tab.'&project_id='.$projectId);
        }
    }
}

/**
 * Legacy ticket-register alert scan. It runs when the supporting Project Ticket Register is opened and can also
 * be called from cron/project_control_daily.php. Unique daily alert rows prevent
 * duplicate notifications from repeated page refreshes.
 */
function pc_run_daily_alert_scan(bool $allProjects = false): array {
    $today = new DateTimeImmutable('today');
    $soon = $today->modify('+3 days')->format('Y-m-d');
    $todayText = $today->format('Y-m-d');
    $projects = $allProjects
        ? db()->query("SELECT id FROM projects WHERE status <> 'Completed'")->fetchAll()
        : visible_projects();
    $counts = ['issues'=>0,'actions'=>0,'risks'=>0,'decisions'=>0];

    foreach ($projects as $project) {
        $pid = (int)$project['id'];
        $q = db()->prepare("SELECT id,title,owner_id,due_date FROM issues WHERE project_id=? AND status NOT IN ('Resolved','Closed') AND due_date IS NOT NULL AND due_date <= ?");
        $q->execute([$pid, $soon]);
        foreach ($q->fetchAll() as $row) {
            $due = (string)$row['due_date'];
            $code = $due < $todayText ? 'overdue' : ($due === $todayText ? 'due_today' : 'due_soon');
            $label = $code === 'overdue' ? 'Issue follow-up overdue' : ($code === 'due_today' ? 'Issue follow-up due today' : 'Issue follow-up due soon');
            pc_send_alert($pid,'issue',(int)$row['id'],(int)($row['owner_id']??0) ?: null,$code,$label,$row['title'].' requires follow-up by '.$due.'. Update the next action or record the resolution.','issues');
            $counts['issues']++;
        }

        $q = db()->prepare("SELECT id,title,owner_id,due_date FROM project_actions WHERE project_id=? AND status NOT IN ('Completed','Cancelled') AND due_date IS NOT NULL AND due_date <= ?");
        $q->execute([$pid,$soon]);
        foreach ($q->fetchAll() as $row) {
            $due = (string)$row['due_date'];
            $code = $due < $todayText ? 'overdue' : ($due === $todayText ? 'due_today' : 'due_soon');
            $label = $code === 'overdue' ? 'Overdue action' : ($code === 'due_today' ? 'Action due today' : 'Action due soon');
            pc_send_alert($pid,'action',(int)$row['id'],(int)($row['owner_id']??0) ?: null,$code,$label,$row['title'].' is due '.$due.'. Update its progress or record a revised forecast.','actions');
            $counts['actions']++;
        }

        $q = db()->prepare("SELECT id,title,owner_id,review_date FROM project_risks WHERE project_id=? AND status NOT IN ('Materialised','Closed') AND review_date IS NOT NULL AND review_date <= ?");
        $q->execute([$pid, $soon]);
        foreach ($q->fetchAll() as $row) {
            $due = (string)$row['review_date'];
            $code = $due < $todayText ? 'review_overdue' : ($due === $todayText ? 'review_due_today' : 'review_due_soon');
            $label = $due < $todayText ? 'Risk review overdue' : ($due === $todayText ? 'Risk review due today' : 'Risk review due soon');
            pc_send_alert($pid,'risk',(int)$row['id'],(int)($row['owner_id']??0) ?: null,$code,$label,$row['title'].' is scheduled for review on '.$due.'. Reassess probability, impact and mitigation.','risks');
            $counts['risks']++;
        }

        $q = db()->prepare("SELECT id,title,owner_id,required_by FROM project_decisions WHERE project_id=? AND status='Pending' AND required_by IS NOT NULL AND required_by <= ?");
        $q->execute([$pid, $soon]);
        foreach ($q->fetchAll() as $row) {
            $due = (string)$row['required_by'];
            $code = $due < $todayText ? 'decision_overdue' : ($due === $todayText ? 'decision_due_today' : 'decision_due_soon');
            $label = $due < $todayText ? 'Decision deadline passed' : ($due === $todayText ? 'Decision due today' : 'Decision due soon');
            pc_send_alert($pid,'decision',(int)$row['id'],(int)($row['owner_id']??0) ?: null,$code,$label,$row['title'].' requires a response by '.$due.'. Follow up with the decision maker.','decisions');
            $counts['decisions']++;
        }
    }
    return $counts;
}

function pc_priority_class(string $priority): string {
    return match($priority) {'High'=>'severity-high','Medium'=>'severity-medium',default=>'severity-low'};
}

function pc_format_date(?string $date): string {
    return $date ? date_display($date) : 'Not set';
}
