<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/project_lifecycle.php';
require __DIR__ . '/includes/project_health.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('dashboard.php');
verify_csrf();
$action = (string)($_POST['action'] ?? '');
$user = require_login($action === 'change_password');

function post_string(string $key, int $max = 5000): string {
    $value = trim((string)($_POST[$key] ?? ''));
    if (mb_strlen($value) > $max) $value = mb_substr($value, 0, $max);
    return $value;
}
function valid_date(string $value): bool { $d=DateTime::createFromFormat('Y-m-d',$value); return $d && $d->format('Y-m-d')===$value; }
function require_project_manager_or_hod(int $projectId): array {
    $actor=require_login(); require_project_access($projectId);
    if (!in_array($actor['role'],['hod','pm'],true) || !can_manage_project($projectId)) throw new RuntimeException('Only the HOD or assigned Project Manager can perform this action.');
    return $actor;
}
function is_project_member(int $projectId, int $userId): bool {
    $st=db()->prepare('SELECT 1 FROM projects p LEFT JOIN project_executives pe ON pe.project_id=p.id WHERE p.id=? AND (p.manager_id=? OR pe.user_id=?)');
    $st->execute([$projectId,$userId,$userId]); return (bool)$st->fetchColumn();
}
function notify_hod(string $type,string $title,string $message,string $targetPage,?int $projectId=null): void {
    $ids=db()->query("SELECT id FROM users WHERE role='hod' AND account_status='active'")->fetchAll(PDO::FETCH_COLUMN);
    foreach($ids as $id) create_notification((int)$id,$projectId,$type,$title,$message,$targetPage);
}
function generate_document_path(int $projectId, string $storedName): string {
    $folder=__DIR__.'/storage/uploads/'.$projectId;
    if(!is_dir($folder)&&!mkdir($folder,0750,true)&&!is_dir($folder)) throw new RuntimeException('Could not create the document storage folder.');
    return $folder.'/'.$storedName;
}

function store_profile_photo(array $upload): string {
    $error = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'The selected photo exceeds the server upload limit. Choose a smaller image.',
            UPLOAD_ERR_FORM_SIZE => 'The selected photo is too large. The maximum size is 2 MB.',
            UPLOAD_ERR_PARTIAL => 'The photo upload was incomplete. Please try again.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server is missing its temporary upload folder.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded photo.',
            UPLOAD_ERR_EXTENSION => 'The server stopped the photo upload.',
        ];
        throw new RuntimeException($messages[$error] ?? 'The photo could not be uploaded. Please try again.');
    }

    $temporaryFile = (string)($upload['tmp_name'] ?? '');
    if ($temporaryFile === '' || !is_uploaded_file($temporaryFile)) {
        throw new RuntimeException('The uploaded photo could not be verified. Please choose the file again.');
    }

    $fileSize = (int)($upload['size'] ?? 0);
    if ($fileSize < 1 || $fileSize > 2 * 1024 * 1024) {
        throw new RuntimeException('Profile pictures must be no larger than 2 MB.');
    }

    $imageInfo = @getimagesize($temporaryFile);
    if ($imageInfo === false) {
        throw new RuntimeException('The selected file is not a valid image.');
    }

    if (!class_exists('finfo')) {
        throw new RuntimeException('Image validation is unavailable on the server. Enable the PHP Fileinfo extension.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($temporaryFile);
    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowedTypes[$mime]) || ($imageInfo['mime'] ?? '') !== $mime) {
        throw new RuntimeException('Use a JPG, PNG or WEBP image. Other file types are not allowed.');
    }

    $width = (int)($imageInfo[0] ?? 0);
    $height = (int)($imageInfo[1] ?? 0);
    if ($width < 1 || $height < 1 || $width > 5000 || $height > 5000 || ($width * $height) > 20000000) {
        throw new RuntimeException('The image dimensions are too large. Choose an image up to 5000 × 5000 pixels.');
    }

    $directory = __DIR__ . '/storage/profile_photos';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('The server could not create the profile photo storage folder.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mime];
    $destination = $directory . '/' . $filename;
    if (!move_uploaded_file($temporaryFile, $destination)) {
        throw new RuntimeException('The server could not save the profile photo. Check folder permissions.');
    }
    @chmod($destination, 0640);
    return $filename;
}

function delete_profile_photo_file(?string $filename): void {
    if (!$filename || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $filename)) return;
    $path = __DIR__ . '/storage/profile_photos/' . $filename;
    if (is_file($path)) @unlink($path);
}

try {
    switch ($action) {
        case 'change_password': {
            $actor=require_login(true);$current=post_string('current_password',255);$new=post_string('new_password',255);$confirm=post_string('confirm_password',255);
            $st=db()->prepare('SELECT password_hash FROM users WHERE id=?');$st->execute([$actor['id']]);$hash=(string)$st->fetchColumn();
            if(!password_verify($current,$hash))throw new RuntimeException('The current password is incorrect.');
            if(strlen($new)<12)throw new RuntimeException('New password must contain at least 12 characters.');
            if($new!==$confirm)throw new RuntimeException('The new password and confirmation do not match.');
            if(password_verify($new,$hash))throw new RuntimeException('Choose a password different from your current password.');
            db()->prepare('UPDATE users SET password_hash=?,must_change_password=0 WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$actor['id']]);
            log_activity('Changed password','User changed their account password.',null,'Settings');flash('success','Password changed successfully.');redirect('dashboard.php');
        }
        case 'update_profile': {
            $actor = require_login();
            $phone = post_string('phone', 40);
            $currentPhotoQuery = db()->prepare('SELECT profile_photo_path FROM users WHERE id = ? LIMIT 1');
            $currentPhotoQuery->execute([(int)$actor['id']]);
            $oldPhoto = $currentPhotoQuery->fetchColumn();
            $newPhoto = null;
            $hasPhotoUpload = isset($_FILES['profile_photo'])
                && (int)($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if ($hasPhotoUpload) {
                $newPhoto = store_profile_photo($_FILES['profile_photo']);
            }

            try {
                if ($newPhoto !== null) {
                    db()->prepare('UPDATE users SET phone = ?, profile_photo_path = ? WHERE id = ?')
                        ->execute([$phone !== '' ? $phone : null, $newPhoto, (int)$actor['id']]);
                } else {
                    db()->prepare('UPDATE users SET phone = ? WHERE id = ?')
                        ->execute([$phone !== '' ? $phone : null, (int)$actor['id']]);
                }
            } catch (Throwable $e) {
                if ($newPhoto !== null) delete_profile_photo_file($newPhoto);
                throw $e;
            }

            if ($newPhoto !== null && is_string($oldPhoto) && $oldPhoto !== '') {
                delete_profile_photo_file($oldPhoto);
            }

            $message = $newPhoto !== null
                ? 'Updated contact details and profile picture.'
                : 'Updated contact details.';
            log_activity('Updated profile', $message, null, 'Settings');
            flash('success', $newPhoto !== null ? 'Profile picture and details saved successfully.' : 'Profile details saved successfully.');
            redirect('settings.php?tab=profile');
        }
        case 'save_preferences': {
            require_role(['hod']);$org=post_string('organisation_name',160);$dept=post_string('default_department',140);$max=(int)($_POST['max_upload_mb']??15);
            if($org===''||$dept==='')throw new RuntimeException('Organisation name and default department are required.');if($max<1||$max>50)throw new RuntimeException('Maximum upload size must be between 1 and 50 MB.');
            db()->beginTransaction();set_setting('organisation_name',$org);set_setting('default_department',$dept);set_setting('max_upload_mb',(string)$max);db()->prepare('UPDATE system_settings SET updated_by=? WHERE setting_key IN (?,?,?)')->execute([$user['id'],'organisation_name','default_department','max_upload_mb']);db()->commit();log_activity('Updated system preferences','Updated workspace settings.',null,'Settings');flash('success','System preferences saved.');redirect('settings.php?tab=system');
        }
        case 'create_project':
        case 'update_project': {
            require_role(['hod','pm']);
            $projectId=(int)($_POST['project_id']??0);$isEdit=$action==='update_project';
            $name=post_string('project_name',220);$code=strtoupper(post_string('project_code',40));$client=post_string('client',190);$description=post_string('description',10000);$scope=post_string('scope_summary',10000);$start=post_string('start_date',10);$end=post_string('end_date',10);$status=post_string('status',30);$priority=post_string('priority',20);
            if($name===''||$code===''||$client===''||!valid_date($start)||!valid_date($end))throw new RuntimeException('Complete all required project fields with valid dates.');if($end<$start)throw new RuntimeException('Target end date must be after the start date.');if(!in_array($status,['Active','Delayed','On Hold','Completed'],true)||!in_array($priority,['High','Medium','Low'],true))throw new RuntimeException('Invalid project status or priority.');
            $pdo=db();
            if($isEdit){if(!$projectId||!can_manage_project($projectId))throw new RuntimeException('You cannot edit this project.');$old=get_project($projectId);if(!$old)throw new RuntimeException('Project not found.');if(!empty($old['timeline_generated_at'])){$start=(string)$old['start_date'];$end=(string)$old['end_date'];}
                if($user['role']==='hod'){$managerId=(int)($_POST['manager_id']??0);$execIds=array_values(array_unique(array_map('intval',(array)($_POST['executive_ids']??[]))));if(!$managerId)throw new RuntimeException('Select a Project Manager.');$st=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='pm' AND account_status='active'");$st->execute([$managerId]);if(!$st->fetchColumn())throw new RuntimeException('Select an active Project Manager.');$pdo->beginTransaction();$pdo->prepare('UPDATE projects SET project_code=?,project_name=?,client=?,description=?,scope_summary=?,manager_id=?,start_date=?,end_date=?,status=?,priority=? WHERE id=?')->execute([$code,$name,$client,$description,$scope,$managerId,$start,$end,$status,$priority,$projectId]);$pdo->prepare('DELETE FROM project_executives WHERE project_id=?')->execute([$projectId]);$insert=$pdo->prepare('INSERT INTO project_executives(project_id,user_id,assigned_by) VALUES(?,?,?)');foreach($execIds as $execId){$st=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='exec' AND account_status='active' AND reporting_manager_id=?");$st->execute([$execId,$managerId]);if(!$st->fetchColumn())throw new RuntimeException('An assigned Project Executive must be active and report to the selected Project Manager.');$insert->execute([$projectId,$execId,$user['id']]);}}
                else {$pdo->prepare('UPDATE projects SET project_code=?,project_name=?,client=?,description=?,scope_summary=?,start_date=?,end_date=?,status=?,priority=? WHERE id=? AND manager_id=?')->execute([$code,$name,$client,$description,$scope,$start,$end,$status,$priority,$projectId,$user['id']]);}
                if($pdo->inTransaction())$pdo->commit();log_activity('Updated project','Updated '.$name.'.',$projectId,'Projects Register');notify_project_team($projectId,'project','Project details updated',$name.' project details were updated.','projects.php',[(int)$user['id']]);flash('success','Project updated successfully.');redirect('projects.php');
            }
            require_role(['hod']);$managerId=(int)($_POST['manager_id']??0);$execIds=array_values(array_unique(array_map('intval',(array)($_POST['executive_ids']??[]))));if(!$managerId)throw new RuntimeException('Select a Project Manager.');$st=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='pm' AND account_status='active'");$st->execute([$managerId]);if(!$st->fetchColumn())throw new RuntimeException('Select an active Project Manager.');
            $pdo->beginTransaction();$pdo->prepare('INSERT INTO projects(project_code,project_name,client,description,scope_summary,manager_id,start_date,end_date,status,priority,progress,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,0,?)')->execute([$code,$name,$client,$description,$scope,$managerId,$start,$end,$status,$priority,$user['id']]);$newId=(int)$pdo->lastInsertId();$insert=$pdo->prepare('INSERT INTO project_executives(project_id,user_id,assigned_by) VALUES(?,?,?)');foreach($execIds as $execId){$st=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='exec' AND account_status='active' AND reporting_manager_id=?");$st->execute([$execId,$managerId]);if(!$st->fetchColumn())throw new RuntimeException('An assigned Project Executive must be active and report to the selected Project Manager.');$insert->execute([$newId,$execId,$user['id']]);}$pdo->commit();log_activity('Created project','Created '.$name.'.',$newId,'Projects Register');notify_project_team($newId,'project','New project assigned',$name.' has been created and assigned to your team.','projects.php',[(int)$user['id']]);flash('success','Project created successfully.');redirect('projects.php');
        }
        case 'delete_project': {
            require_role(['hod']);$projectId=(int)($_POST['project_id']??0);$st=db()->prepare('SELECT id,project_name FROM projects WHERE id=?');$st->execute([$projectId]);$p=$st->fetch();if(!$p)throw new RuntimeException('Project not found.');
            $st=db()->prepare('SELECT relative_path FROM documents WHERE project_id=?');$st->execute([$projectId]);$paths=$st->fetchAll(PDO::FETCH_COLUMN);db()->prepare('DELETE FROM projects WHERE id=?')->execute([$projectId]);foreach($paths as $path){$full=__DIR__.'/'.ltrim($path,'/');if(is_file($full))@unlink($full);}log_activity('Deleted project','Deleted '.$p['project_name'].'.',null,'Projects Register');flash('success','Project and linked records deleted.');redirect('projects.php');
        }
        case 'create_milestone':
        case 'edit_milestone': {
            require_role(['hod','pm']);$projectId=(int)($_POST['project_id']??0);require_project_manager_or_hod($projectId);$milestoneId=(int)($_POST['milestone_id']??0);$name=post_string('milestone_name',220);$desc=post_string('description',10000);$ownerId=(int)($_POST['owner_id']??0);$due=post_string('due_date',10);$weight=(float)($_POST['weight_percent']??10);$status=post_string('status',30);
            if($name===''||!valid_date($due)||$weight<=0||$weight>100)throw new RuntimeException('Enter a milestone name, valid due date and weight between 0 and 100.');if(!in_array($status,['Not Started','In Progress','Submitted','Completed','Delayed','On Hold'],true))throw new RuntimeException('Invalid milestone status.');if($ownerId&&!is_project_member($projectId,$ownerId))throw new RuntimeException('The selected owner is not assigned to this project.');
            if($action==='create_milestone'){$st=db()->prepare('INSERT INTO milestones(project_id,milestone_name,description,owner_id,due_date,weight_percent,status,created_by) VALUES(?,?,?,?,?,?,?,?)');$st->execute([$projectId,$name,$desc,$ownerId?:null,$due,$weight,$status,$user['id']]);$mid=(int)db()->lastInsertId();log_activity('Created milestone','Added '.$name.'.',$projectId,'Milestones');if($ownerId)create_notification($ownerId,$projectId,'milestone','New milestone assigned',$name.' has been assigned to you.','milestones.php');flash('success','Milestone created.');}
            else {$st=db()->prepare('SELECT project_id FROM milestones WHERE id=?');$st->execute([$milestoneId]);$existingProject=(int)$st->fetchColumn();if(!$existingProject||$existingProject!==$projectId)throw new RuntimeException('The selected milestone does not belong to this project.');$st=db()->prepare('UPDATE milestones SET project_id=?,milestone_name=?,description=?,owner_id=?,due_date=?,weight_percent=?,status=? WHERE id=?');$st->execute([$projectId,$name,$desc,$ownerId?:null,$due,$weight,$status,$milestoneId]);log_activity('Updated milestone','Updated '.$name.'.',$projectId,'Milestones');flash('success','Milestone updated.');}redirect('milestones.php');
        }
        case 'update_milestone': {
            require_role(['exec']);$id=(int)($_POST['milestone_id']??0);$st=db()->prepare('SELECT * FROM milestones WHERE id=?');$st->execute([$id]);$m=$st->fetch();if(!$m||(int)$m['owner_id']!==(int)$user['id'])throw new RuntimeException('You can only update milestones assigned to your account.');require_project_access((int)$m['project_id']);$status=post_string('status',30);if(!in_array($status,['In Progress','Submitted','Delayed','On Hold'],true))throw new RuntimeException('Invalid milestone status.');$note=post_string('submission_note',10000);db()->prepare('UPDATE milestones SET status=?,submission_note=?,submitted_at=? WHERE id=?')->execute([$status,$note,$status==='Submitted'?date('Y-m-d H:i:s'):null,$id]);log_activity('Updated milestone status','Updated '.$m['milestone_name'].' to '.$status.'.',(int)$m['project_id'],'Milestones');notify_project_team((int)$m['project_id'],'milestone','Milestone update submitted',$m['milestone_name'].' is now '.$status.'.','milestones.php',[(int)$user['id']]);flash('success',$status==='Submitted'?'Milestone submitted for review.':'Milestone status updated.');redirect('milestones.php');
        }
        case 'approve_milestone': {
            $id=(int)($_POST['milestone_id']??0);$st=db()->prepare('SELECT * FROM milestones WHERE id=?');$st->execute([$id]);$m=$st->fetch();if(!$m||!in_array($m['status'],['Submitted'],true))throw new RuntimeException('Only submitted milestones can be approved.');require_project_manager_or_hod((int)$m['project_id']);db()->prepare("UPDATE milestones SET status='Completed',approved_by=?,approved_at=NOW() WHERE id=?")->execute([$user['id'],$id]);log_activity('Approved milestone','Approved '.$m['milestone_name'].'.',(int)$m['project_id'],'Milestones');if($m['owner_id'])create_notification((int)$m['owner_id'],(int)$m['project_id'],'milestone','Milestone approved',$m['milestone_name'].' has been approved.','milestones.php');
            $timelineGenerated = false;
            if (preg_match('/kick[\s-]?off/i', (string)$m['milestone_name'])) {
                $project = get_project((int)$m['project_id']);
                if ($project && empty($project['timeline_generated_at'])) {
                    generate_default_project_lifecycle((int)$m['project_id'], date('Y-m-d'), (int)$user['id']);
                    $timelineGenerated = true;
                    notify_project_team((int)$m['project_id'],'milestone','Project timeline generated','The approved kick-off milestone triggered the standard project lifecycle and draft Gantt schedule.','progress.php',[(int)$user['id']]);
                }
            }
            flash('success',$timelineGenerated?'Kick-off approved. The project lifecycle and draft Gantt timeline have been generated.':'Milestone approved and marked completed.');redirect($timelineGenerated?'progress.php?project_id='.(int)$m['project_id'].'&view=timeline':'milestones.php');
        }
        case 'generate_project_timeline': {
            $projectId=(int)($_POST['project_id']??0);require_project_manager_or_hod($projectId);
            $kickoffDate=post_string('kickoff_date',10);
            $projectEnd=generate_default_project_lifecycle($projectId,$kickoffDate,(int)$user['id']);
            notify_project_team($projectId,'milestone','Draft project timeline generated','A standard project lifecycle and Gantt schedule were generated from the kick-off date. The HOD must approve the schedule baseline.','progress.php',[(int)$user['id']]);
            flash('success','Project lifecycle generated through '.date_display($projectEnd).'. Review the scope hierarchy and submit it for HOD baseline approval.');
            redirect('progress.php?project_id='.$projectId.'&view=timeline');
        }
        case 'save_project_work_item': {
            $projectId=(int)($_POST['project_id']??0);require_project_manager_or_hod($projectId);
            $itemId=(int)($_POST['work_item_id']??0);$phaseId=(int)($_POST['phase_id']??0);$parentId=(int)($_POST['parent_id']??0);
            $itemType=post_string('item_type',20);$name=post_string('item_name',220);$description=post_string('description',10000);
            $weight=(float)($_POST['weight_percent']??100);$duration=max(1,min(730,(int)($_POST['duration_days']??1)));
            $start=post_string('planned_start_date',10);$ownerId=(int)($_POST['owner_id']??0);$predecessorId=(int)($_POST['predecessor_id']??0);
            if(!in_array($itemType,['scope','task'],true)||$name===''||$weight<=0||$weight>100||!valid_lifecycle_date($start))throw new RuntimeException('Complete the work item name, type, weight and valid planned start date.');
            $phaseQuery=db()->prepare('SELECT ph.id,ph.project_id,ph.planned_start_date,p.kickoff_date FROM project_phases ph JOIN projects p ON p.id=ph.project_id WHERE ph.id=? AND ph.project_id=?');$phaseQuery->execute([$phaseId,$projectId]);$phase=$phaseQuery->fetch();if(!$phase)throw new RuntimeException('The selected phase does not belong to this project.');
            if($itemType==='scope'&&$parentId!==0)throw new RuntimeException('A main scope must be placed directly under a project phase.');
            if($itemType==='task'){$parentQuery=db()->prepare("SELECT id,phase_id FROM project_work_items WHERE id=? AND project_id=? AND item_type='scope'");$parentQuery->execute([$parentId,$projectId]);$parent=$parentQuery->fetch();if(!$parent||(int)$parent['phase_id']!==$phaseId)throw new RuntimeException('A task must belong to a scope in the selected phase.');}
            if($ownerId&&!is_project_member($projectId,$ownerId))throw new RuntimeException('The selected owner is not assigned to this project.');
            $start=lifecycle_normalize_working_day($start);
            if(!empty($phase['kickoff_date']) && $start < lifecycle_next_working_day((string)$phase['kickoff_date'])) throw new RuntimeException('A scheduled task cannot start before the first working day after the completed kick-off.');
            $plannedEnd=lifecycle_add_working_days($start,$duration);
            $pdo=db();$pdo->beginTransaction();
            try {
                if($itemId>0){
                    $currentQuery=$pdo->prepare('SELECT * FROM project_work_items WHERE id=? AND project_id=? FOR UPDATE');$currentQuery->execute([$itemId,$projectId]);$current=$currentQuery->fetch();if(!$current)throw new RuntimeException('The selected scope or task could not be found.');
                    if($current['item_type']!==$itemType||(int)$current['phase_id']!==$phaseId||(int)($current['parent_id']??0)!==$parentId)throw new RuntimeException('The existing hierarchy cannot be changed through this form. Create a new item in the correct location instead.');
                    $pdo->prepare('UPDATE project_work_items SET item_name=?,description=?,owner_id=?,weight_percent=?,duration_days=?,planned_start_date=?,planned_end_date=? WHERE id=?')->execute([$name,$description,$ownerId?:null,$weight,$duration,$start,$plannedEnd,$itemId]);
                    $savedId=$itemId;
                } else {
                    if($itemType==='scope'){$sequenceQuery=$pdo->prepare("SELECT COALESCE(MAX(sequence_no),0)+1 FROM project_work_items WHERE project_id=? AND phase_id=? AND item_type='scope' AND parent_id IS NULL");$sequenceQuery->execute([$projectId,$phaseId]);}
                    else {$sequenceQuery=$pdo->prepare("SELECT COALESCE(MAX(sequence_no),0)+1 FROM project_work_items WHERE project_id=? AND phase_id=? AND item_type='task' AND parent_id=?");$sequenceQuery->execute([$projectId,$phaseId,$parentId]);}
                    $sequence=(int)$sequenceQuery->fetchColumn();
                    $insert=$pdo->prepare("INSERT INTO project_work_items(project_id,phase_id,parent_id,item_type,item_name,description,sequence_no,owner_id,weight_percent,duration_days,planned_start_date,planned_end_date,progress_percent,status,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,0,'Not Started',?)");
                    $insert->execute([$projectId,$phaseId,$parentId?:null,$itemType,$name,$description,$sequence,$ownerId?:null,$weight,$duration,$start,$plannedEnd,$user['id']]);
                    $savedId=(int)$pdo->lastInsertId();
                }
                $pdo->prepare('DELETE FROM project_work_item_dependencies WHERE work_item_id=?')->execute([$savedId]);
                if($itemType==='task'&&$predecessorId>0){
                    if($predecessorId >= $savedId)throw new RuntimeException('Choose an earlier-created task as the predecessor to prevent circular dependencies.');
                    $predecessorQuery=$pdo->prepare("SELECT id FROM project_work_items WHERE id=? AND project_id=? AND item_type='task'");$predecessorQuery->execute([$predecessorId,$projectId]);if(!$predecessorQuery->fetchColumn())throw new RuntimeException('The selected predecessor must be a task in the same project.');
                    $pdo->prepare("INSERT INTO project_work_item_dependencies(work_item_id,predecessor_work_item_id,dependency_type,lag_days) VALUES(?,?,'FS',0)")->execute([$savedId,$predecessorId]);
                }
                recalculate_project_lifecycle_schedule($projectId);calculate_project_lifecycle_progress($projectId);flag_project_schedule_revision($projectId);
                $pdo->commit();
            } catch (Throwable $e) {
                if($pdo->inTransaction())$pdo->rollBack();
                throw $e;
            }
            log_activity($itemId?'Updated project scope item':'Added project scope item',($itemId?'Updated ':'Added ').$name.'.',$projectId,'Progress Tracking');
            flash('success',$itemId?'Scope or task updated. Dependent task dates have been recalculated.':'Scope or task added to the project hierarchy.');
            redirect('progress.php?project_id='.$projectId.'&view=scopes');
        }
        case 'delete_project_work_item': {
            $projectId=(int)($_POST['project_id']??0);require_project_manager_or_hod($projectId);$itemId=(int)($_POST['work_item_id']??0);
            $st=db()->prepare('SELECT item_name FROM project_work_items WHERE id=? AND project_id=?');$st->execute([$itemId,$projectId]);$itemName=$st->fetchColumn();if(!$itemName)throw new RuntimeException('The selected work item could not be found.');
            $childCheck=db()->prepare('SELECT COUNT(*) FROM project_work_items WHERE parent_id=?');$childCheck->execute([$itemId]);if((int)$childCheck->fetchColumn()>0)throw new RuntimeException('Remove the child tasks first before deleting this scope.');
            $historyCheck=db()->prepare('SELECT COUNT(*) FROM project_scope_progress_submissions WHERE work_item_id=?');$historyCheck->execute([$itemId]);if((int)$historyCheck->fetchColumn()>0)throw new RuntimeException('This work item has progress review history and cannot be deleted. Keep the record for audit purposes.');
            $successorCheck=db()->prepare('SELECT COUNT(*) FROM project_work_item_dependencies WHERE predecessor_work_item_id=?');$successorCheck->execute([$itemId]);if((int)$successorCheck->fetchColumn()>0)throw new RuntimeException('This task is a predecessor for another task. Update dependent task links before deleting it.');
            $pdo=db();$pdo->beginTransaction();try{$pdo->prepare('DELETE FROM project_work_items WHERE id=? AND project_id=?')->execute([$itemId,$projectId]);recalculate_project_lifecycle_schedule($projectId);calculate_project_lifecycle_progress($projectId);flag_project_schedule_revision($projectId);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
            log_activity('Deleted project scope item','Deleted '.$itemName.'.',$projectId,'Progress Tracking');flash('success','Work item deleted. The project schedule and progress were recalculated.');redirect('progress.php?project_id='.$projectId.'&view=scopes');
        }
        case 'submit_scope_progress': {
            require_role(['pm','exec']);$projectId=(int)($_POST['project_id']??0);$itemId=(int)($_POST['work_item_id']??0);require_project_access($projectId);
            $completion=(float)($_POST['completion_percent']??-1);$remarks=post_string('remarks',10000);$evidence=post_string('evidence_reference',255);
            if($completion<0||$completion>100||$remarks==='')throw new RuntimeException('Enter a completion value from 0 to 100 and provide progress remarks.');
            $pdo=db();$pdo->beginTransaction();
            $itemQuery=$pdo->prepare("SELECT * FROM project_work_items WHERE id=? AND project_id=? AND item_type='task' FOR UPDATE");$itemQuery->execute([$itemId,$projectId]);$item=$itemQuery->fetch();if(!$item)throw new RuntimeException('Select a task-level work item to submit progress.');
            if($user['role']==='exec'&&(int)$item['owner_id']!==(int)$user['id'])throw new RuntimeException('Project Executives can submit progress only for tasks assigned to them.');
            if($user['role']==='pm'&&!can_manage_project($projectId))throw new RuntimeException('You can only submit progress for projects you manage.');
            if($completion+0.001<(float)$item['progress_percent'])throw new RuntimeException('A new submission cannot reduce the currently approved task completion.');
            $pending=$pdo->prepare("SELECT COUNT(*) FROM project_scope_progress_submissions WHERE work_item_id=? AND status='Pending Review'");$pending->execute([$itemId]);if((int)$pending->fetchColumn()>0)throw new RuntimeException('This task already has a progress submission awaiting review.');
            $pdo->prepare("INSERT INTO project_scope_progress_submissions(project_id,work_item_id,submitted_by,completion_percent,remarks,evidence_reference,status) VALUES(?,?,?,?,?,?,'Pending Review')")->execute([$projectId,$itemId,$user['id'],$completion,$remarks,$evidence?:null]);
            $pdo->commit();
            log_activity('Submitted scope progress',$item['item_name'].' submitted at '.$completion.'%.',$projectId,'Progress Tracking');
            if($user['role']==='exec')notify_project_team($projectId,'review','Task progress awaiting review',$user['full_name'].' submitted progress for '.$item['item_name'].'.','progress.php',[(int)$user['id']]);
            else notify_hod('review','Project Manager progress submission',$user['full_name'].' submitted task progress requiring HOD review.','progress.php',$projectId);
            flash('success','Task progress submitted for review. Approved completion will update the weighted project progress.');redirect('progress.php?project_id='.$projectId.'&view=scopes');
        }
        case 'review_scope_progress': {
            require_role(['hod','pm']);$submissionId=(int)($_POST['submission_id']??0);$decision=post_string('decision',20);$reviewNote=post_string('review_note',2000);
            if(!in_array($decision,['approve','return'],true))throw new RuntimeException('Invalid progress review decision.');
            $pdo=db();$pdo->beginTransaction();
            $st=$pdo->prepare("SELECT s.*,u.role AS submitter_role,w.item_name FROM project_scope_progress_submissions s JOIN users u ON u.id=s.submitted_by JOIN project_work_items w ON w.id=s.work_item_id WHERE s.id=? FOR UPDATE");$st->execute([$submissionId]);$submission=$st->fetch();
            if(!$submission||$submission['status']!=='Pending Review')throw new RuntimeException('This task submission is no longer pending review.');
            require_project_access((int)$submission['project_id']);
            if($user['role']==='pm'&&(!can_manage_project((int)$submission['project_id'])||$submission['submitter_role']!=='exec'))throw new RuntimeException('A Project Manager can review only Project Executive submissions for their own projects.');
            $newProgress=null;
            if($decision==='approve'){
                $pdo->prepare("UPDATE project_work_items SET progress_percent=?,status=?,actual_start_date=CASE WHEN ? > 0 AND actual_start_date IS NULL THEN CURDATE() ELSE actual_start_date END,actual_end_date=CASE WHEN ? >= 100 THEN CURDATE() ELSE actual_end_date END WHERE id=?")->execute([(float)$submission['completion_percent'],(float)$submission['completion_percent']>=100?'Completed':((float)$submission['completion_percent']>0?'In Progress':'Not Started'),(float)$submission['completion_percent'],(float)$submission['completion_percent'],(int)$submission['work_item_id']]);
                $pdo->prepare("UPDATE project_scope_progress_submissions SET status='Approved',reviewer_id=?,review_note=?,reviewed_at=NOW() WHERE id=?")->execute([$user['id'],$reviewNote?:null,$submissionId]);
                // Keep the approved task value, parent roll-ups and project total atomic.
                $newProgress=calculate_project_lifecycle_progress((int)$submission['project_id']);
            } else {
                if($reviewNote==='')$reviewNote='Please clarify the work completed and provide the required supporting evidence.';
                $pdo->prepare("UPDATE project_scope_progress_submissions SET status='Returned',reviewer_id=?,review_note=?,reviewed_at=NOW() WHERE id=?")->execute([$user['id'],$reviewNote,$submissionId]);
            }
            $pdo->commit();
            if($decision==='approve'){log_activity('Approved scope progress','Approved '.$submission['item_name'].' at '.$submission['completion_percent'].'%. Overall project progress is '.$newProgress.'%.',(int)$submission['project_id'],'Progress Tracking');create_notification((int)$submission['submitted_by'],(int)$submission['project_id'],'review','Task progress approved','Your progress submission for '.$submission['item_name'].' was approved.','progress.php');flash('success','Task progress approved. Overall project progress is now '.number_format((float)$newProgress,2).'%.');}
            else {log_activity('Returned scope progress','Returned '.$submission['item_name'].' for clarification.',(int)$submission['project_id'],'Progress Tracking');create_notification((int)$submission['submitted_by'],(int)$submission['project_id'],'review','Task progress returned',$reviewNote,'progress.php');flash('success','Task progress returned to the submitter.');}
            redirect('progress.php?project_id='.(int)$submission['project_id'].'&view=scopes');
        }
        case 'approve_project_schedule': {
            require_role(['hod']);$projectId=(int)($_POST['project_id']??0);require_project_access($projectId);
            $baselineId=create_project_schedule_baseline($projectId,(int)$user['id']);
            log_activity('Approved project schedule baseline','Approved schedule baseline version '.$baselineId.'.',$projectId,'Progress Tracking');
            notify_project_team($projectId,'milestone','Project schedule baseline approved','The HOD approved the project schedule baseline. Subsequent changes will be tracked as forecast revisions.','progress.php',[(int)$user['id']]);
            flash('success','Project schedule baseline approved and saved.');redirect('progress.php?project_id='.$projectId.'&view=timeline');
        }
        case 'create_progress': {
            require_role(['pm','exec']);$projectId=(int)($_POST['project_id']??0);require_project_access($projectId);
            $timelineCheck=db()->prepare('SELECT timeline_generated_at FROM projects WHERE id=?');$timelineCheck->execute([$projectId]);if($timelineCheck->fetchColumn())throw new RuntimeException('This project uses scope-based progress tracking. Submit progress against an assigned task instead.');
            $delta=(float)($_POST['delta_percent']??0);$remarks=post_string('remarks',10000);$evidence=post_string('evidence_reference',255);if($delta<=0||$delta>100||$remarks==='')throw new RuntimeException('Enter a progress change between 0 and 100 and provide remarks.');$st=db()->prepare('INSERT INTO progress_updates(project_id,submitted_by,delta_percent,remarks,evidence_reference,status) VALUES(?,?,?,?,?,?)');$st->execute([$projectId,$user['id'],$delta,$remarks,$evidence?:null,'Pending Review']);$id=(int)db()->lastInsertId();log_activity('Submitted progress update','Submitted a +'.$delta.'% progress update.', $projectId,'Progress Tracking');notify_project_team($projectId,'review','Progress update awaiting review',$user['full_name'].' submitted a progress update for review.','progress.php',[(int)$user['id']]);if($user['role']==='pm')notify_hod('review','Project Manager progress submission','A Project Manager submitted progress which requires HOD review.','progress.php',$projectId);flash('success','Progress update submitted for review.');redirect('progress.php');
        }
        case 'approve_progress':
        case 'return_progress': {
            require_role(['hod','pm']);$id=(int)($_POST['progress_id']??0);$pdo=db();$pdo->beginTransaction();
            $st=$pdo->prepare('SELECT pu.*,u.role AS submitter_role FROM progress_updates pu JOIN users u ON u.id=pu.submitted_by WHERE pu.id=? FOR UPDATE');$st->execute([$id]);$update=$st->fetch();if(!$update||$update['status']!=='Pending Review')throw new RuntimeException('This progress submission is no longer pending review.');require_project_access((int)$update['project_id']);if($user['role']==='pm'){if(!can_manage_project((int)$update['project_id'])||$update['submitter_role']!=='exec')throw new RuntimeException('A Project Manager can only review Executive submissions for their own projects.');}
            if($action==='approve_progress'){$projectCheck=$pdo->prepare('SELECT progress,timeline_generated_at FROM projects WHERE id=? FOR UPDATE');$projectCheck->execute([$update['project_id']]);$projectState=$projectCheck->fetch();if(!empty($projectState['timeline_generated_at']))throw new RuntimeException('This project now uses phase and task-based weighted progress. Legacy percentage updates cannot change its official progress.');$current=(float)$projectState['progress'];$next=$current+(float)$update['delta_percent'];if($next>100.0001)throw new RuntimeException('Approval would increase project progress above 100%. Check the submitted percentage.');$pdo->prepare('UPDATE projects SET progress=? WHERE id=?')->execute([$next,$update['project_id']]);$pdo->prepare("UPDATE progress_updates SET status='Approved',reviewer_id=?,review_note=NULL,reviewed_at=NOW() WHERE id=? AND status='Pending Review'")->execute([$user['id'],$id]);$pdo->commit();log_activity('Approved progress update','Approved a +'.$update['delta_percent'].'% update. Project progress is now '.number_format($next,2).'%.',(int)$update['project_id'],'Progress Tracking');notify_project_team((int)$update['project_id'],'review','Progress update approved','A progress update has been approved. Current project progress: '.number_format($next,2).'%.','progress.php',[(int)$user['id']]);flash('success','Progress approved and project completion updated.');}
            else {$pdo->prepare("UPDATE progress_updates SET status='Returned',reviewer_id=?,review_note=?,reviewed_at=NOW() WHERE id=? AND status='Pending Review'")->execute([$user['id'],'Please review the remarks and resubmit with clarification.',$id]);$pdo->commit();create_notification((int)$update['submitted_by'],(int)$update['project_id'],'review','Progress update returned','Your progress update was returned for clarification.','progress.php');log_activity('Returned progress update','Returned a progress update for clarification.',(int)$update['project_id'],'Progress Tracking');flash('success','Progress update returned to the submitter.');}redirect('progress.php');
        }
        case 'health_open_intervention': {
            require_role(['hod','pm']);
            $exceptionId=(int)($_POST['exception_id']??0);
            $st=db()->prepare('SELECT * FROM project_health_exceptions WHERE id=?');$st->execute([$exceptionId]);$exception=$st->fetch();
            if(!$exception)throw new RuntimeException('The detected exception could not be found.');
            $projectId=(int)$exception['project_id'];require_project_manager_or_hod($projectId);
            if($exception['status']!=='Detected')throw new RuntimeException('This exception has already been reviewed or is no longer available for assessment.');
            $ownerId=(int)($_POST['owner_id']??0);$targetDate=post_string('target_date',10);
            $rootCause=post_string('root_cause',10000);$recoveryPlan=post_string('recovery_plan',10000);
            if(!$ownerId||!is_project_member($projectId,$ownerId))throw new RuntimeException('Select an active member of this project as the recovery owner.');
            if(!valid_date($targetDate)||$targetDate<date('Y-m-d'))throw new RuntimeException('Select a valid target date that is today or later.');
            if($rootCause===''||$recoveryPlan==='')throw new RuntimeException('Record the root cause and recovery plan before opening an intervention.');
            $issueId=$exception['source_type']==='issue'?(int)$exception['source_id']:0;
            $workItemId=(int)($exception['work_item_id']??0);
            $priority=in_array($exception['severity'],['Critical','High'],true)?'High':($exception['severity']==='Low'?'Low':'Medium');
            $actionTitle='Recovery: '.$exception['title'];
            $pdo=db();$pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO project_actions(project_id,issue_id,work_item_id,title,description,expected_outcome,owner_id,priority,status,start_date,due_date,created_by) VALUES(?,?,?,?,?,?,?,?, 'Not Started',CURDATE(),?,?)")
                    ->execute([$projectId,$issueId?:null,$workItemId?:null,$actionTitle,$rootCause,$recoveryPlan,$ownerId,$priority,$targetDate,$user['id']]);
                $actionId=(int)$pdo->lastInsertId();
                $pdo->prepare("UPDATE project_health_exceptions SET status='Intervention Open',owner_id=?,action_id=?,root_cause=?,recovery_plan=?,target_date=?,reviewed_by=?,reviewed_at=NOW(),review_note=NULL WHERE id=? AND status='Detected'")
                    ->execute([$ownerId,$actionId,$rootCause,$recoveryPlan,$targetDate,$user['id'],$exceptionId]);
                $pdo->commit();
            } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
            log_activity('Opened project intervention','Opened recovery intervention for '.$exception['title'].'.',$projectId,'Project Health & Intervention');
            create_notification($ownerId,$projectId,'issue','Recovery action assigned',$actionTitle.' has been assigned to you. Target date: '.$targetDate.'.','project_health.php?view=interventions&project_id='.$projectId);
            notify_project_team($projectId,'issue','Project intervention opened',$exception['title'].' now has an assigned recovery plan.','project_health.php?view=interventions&project_id='.$projectId,[(int)$user['id'],$ownerId]);
            flash('success','Intervention opened and a linked recovery action was assigned.');
            redirect('project_health.php?view=interventions&project_id='.$projectId);
        }
        case 'health_dismiss_exception': {
            require_role(['hod','pm']);
            $exceptionId=(int)($_POST['exception_id']??0);$note=post_string('review_note',2000);
            $st=db()->prepare('SELECT * FROM project_health_exceptions WHERE id=?');$st->execute([$exceptionId]);$exception=$st->fetch();
            if(!$exception)throw new RuntimeException('The detected exception could not be found.');
            $projectId=(int)$exception['project_id'];require_project_manager_or_hod($projectId);
            if($exception['status']!=='Detected')throw new RuntimeException('Only a newly detected exception can be dismissed.');
            if($note==='')throw new RuntimeException('Provide a reason before dismissing the exception.');
            db()->prepare("UPDATE project_health_exceptions SET status='Dismissed',reviewed_by=?,reviewed_at=NOW(),review_note=? WHERE id=? AND status='Detected'")->execute([$user['id'],$note,$exceptionId]);
            log_activity('Dismissed project exception','Dismissed '.$exception['title'].': '.$note,$projectId,'Project Health & Intervention');
            flash('success','Exception dismissed with a review note.');
            redirect('project_health.php?view=history&project_id='.$projectId);
        }
        case 'health_resolve_intervention': {
            require_role(['hod','pm']);
            $exceptionId=(int)($_POST['exception_id']??0);$note=post_string('resolution_note',2000);
            $st=db()->prepare('SELECT * FROM project_health_exceptions WHERE id=?');$st->execute([$exceptionId]);$exception=$st->fetch();
            if(!$exception)throw new RuntimeException('The intervention could not be found.');
            $projectId=(int)$exception['project_id'];require_project_manager_or_hod($projectId);
            // Re-scan immediately. An intervention can only close after its source signal has cleared.
            project_health_run_scan([$projectId]);
            $st=db()->prepare('SELECT * FROM project_health_exceptions WHERE id=?');$st->execute([$exceptionId]);$exception=$st->fetch();
            if(!$exception||$exception['status']!=='Monitoring')throw new RuntimeException('The source condition is still active. Resolve the underlying project exception before closing this intervention.');
            if(!$exception['action_id'])throw new RuntimeException('This intervention has no linked recovery action.');
            $actionCheck=db()->prepare("SELECT status FROM project_actions WHERE id=? AND project_id=?");$actionCheck->execute([(int)$exception['action_id'],$projectId]);
            if($actionCheck->fetchColumn()!=='Completed')throw new RuntimeException('The linked recovery action must be completed and verified before closing this intervention.');
            if($note==='')throw new RuntimeException('Provide a verification note before closing the intervention.');
            db()->prepare("UPDATE project_health_exceptions SET status='Resolved',resolved_by=?,resolved_at=NOW(),review_note=? WHERE id=? AND status='Monitoring'")->execute([$user['id'],$note,$exceptionId]);
            log_activity('Closed project intervention','Verified recovery for '.$exception['title'].': '.$note,$projectId,'Project Health & Intervention');
            notify_project_team($projectId,'issue','Project intervention resolved',$exception['title'].' has been verified as recovered.','project_health.php?view=history&project_id='.$projectId,[(int)$user['id']]);
            flash('success','Intervention closed after the source condition and recovery action were verified.');
            redirect('project_health.php?view=history&project_id='.$projectId);
        }
        case 'pc_create_issue': {
            require_role(['hod','pm','exec']);
            $projectId=(int)($_POST['project_id']??0); require_project_access($projectId);
            $title=post_string('title',220); $description=post_string('description',10000);
            $severity=post_string('severity',20); $impact=post_string('impact_area',20);
            $ownerId=(int)($_POST['owner_id']??0); $due=post_string('due_date',10); $workId=(int)($_POST['work_item_id']??0);
            $validImpacts=['Schedule','Scope','Cost','Quality','Technical','Client','Resource','Other'];
            if($title===''||$description===''||!in_array($severity,['High','Medium','Low'],true)||!in_array($impact,$validImpacts,true)) throw new RuntimeException('Complete the issue title, description, severity and impact area.');
            if($due!==''&&!valid_date($due)) throw new RuntimeException('Enter a valid follow-up due date.');
            if($user['role']==='exec') $ownerId=(int)$user['id'];
            if($ownerId&&!is_project_member($projectId,$ownerId)) throw new RuntimeException('The selected issue owner is not a member of this project.');
            if($workId){$st=db()->prepare("SELECT id FROM project_work_items WHERE id=? AND project_id=? AND item_type='task'");$st->execute([$workId,$projectId]);if(!$st->fetchColumn())throw new RuntimeException('The linked task does not belong to this project.');}
            $st=db()->prepare('INSERT INTO issues(project_id,work_item_id,title,description,severity,impact_area,status,owner_id,reported_by,due_date,next_action) VALUES(?,?,?,?,?,?,\'Open\',?,?,?,?)');
            $st->execute([$projectId,$workId?:null,$title,$description,$severity,$impact,$ownerId?:null,$user['id'],$due?:null,'']);
            $id=(int)db()->lastInsertId();
            $scheduleCheck=db()->prepare('SELECT timeline_generated_at FROM projects WHERE id=?');$scheduleCheck->execute([$projectId]);if($scheduleCheck->fetchColumn())calculate_project_lifecycle_progress($projectId);
            log_activity('Logged project issue','Logged '.$title.' with '.$impact.' impact.',$projectId,'Project Ticket Register');
            notify_project_team($projectId,'issue','New project issue logged',$title.' was reported as '.$severity.' severity with '.$impact.' impact.','project_control.php?tab=issues&project_id='.$projectId,[(int)$user['id']]);
            flash('success','Issue recorded. Assign a clear owner and corrective action to keep it moving.'); redirect('project_control.php?tab=issues&project_id='.$projectId);
        }
        case 'pc_update_issue': {
            require_role(['hod','pm','exec']); $id=(int)($_POST['issue_id']??0); $st=db()->prepare('SELECT * FROM issues WHERE id=?');$st->execute([$id]);$issue=$st->fetch();
            if(!$issue) throw new RuntimeException('Issue not found.'); $projectId=(int)$issue['project_id']; require_project_access($projectId);
            $manager=can_manage_project($projectId); $isOwner=(int)$issue['owner_id']===(int)$user['id']||(int)$issue['reported_by']===(int)$user['id'];
            if(!$manager&&!$isOwner) throw new RuntimeException('You can only update issues you reported or own.');
            if(in_array($issue['status'],['Resolved','Closed'],true)) throw new RuntimeException('A resolved issue cannot be updated.');
            $status=post_string('status',30);$next=post_string('next_action',10000);
            if(!in_array($status,['Open','In Progress','On Hold'],true)) throw new RuntimeException('Invalid issue status.');
            if($manager){$title=post_string('title',220);$description=post_string('description',10000);$severity=post_string('severity',20);$impact=post_string('impact_area',20);$ownerId=(int)($_POST['owner_id']??0);$due=post_string('due_date',10);$workId=(int)($_POST['work_item_id']??0);if($title===''||$description===''||!in_array($severity,['High','Medium','Low'],true)||!in_array($impact,['Schedule','Scope','Cost','Quality','Technical','Client','Resource','Other'],true))throw new RuntimeException('Complete the required issue information.');if($due!==''&&!valid_date($due))throw new RuntimeException('Enter a valid due date.');if($ownerId&&!is_project_member($projectId,$ownerId))throw new RuntimeException('The selected owner is not assigned to this project.');if($workId){$q=db()->prepare("SELECT id FROM project_work_items WHERE id=? AND project_id=? AND item_type='task'");$q->execute([$workId,$projectId]);if(!$q->fetchColumn())throw new RuntimeException('The linked task does not belong to this project.');}db()->prepare('UPDATE issues SET title=?,description=?,severity=?,impact_area=?,work_item_id=?,owner_id=?,due_date=?,status=?,next_action=? WHERE id=?')->execute([$title,$description,$severity,$impact,$workId?:null,$ownerId?:null,$due?:null,$status,$next,$id]);}
            else {db()->prepare('UPDATE issues SET status=?,next_action=? WHERE id=?')->execute([$status,$next,$id]);}
            $scheduleCheck=db()->prepare('SELECT timeline_generated_at FROM projects WHERE id=?');$scheduleCheck->execute([$projectId]);if($scheduleCheck->fetchColumn())calculate_project_lifecycle_progress($projectId);
            log_activity('Updated issue follow-up',$issue['title'].' updated to '.$status.'.',$projectId,'Project Ticket Register'); notify_project_team($projectId,'issue','Issue follow-up updated',$issue['title'].' has a new status or follow-up update.','project_control.php?tab=issues&project_id='.$projectId,[(int)$user['id']]); flash('success','Issue follow-up updated.');redirect('project_control.php?tab=issues&project_id='.$projectId);
        }
        case 'pc_resolve_issue': {
            require_role(['hod','pm']);$id=(int)($_POST['issue_id']??0);$st=db()->prepare('SELECT * FROM issues WHERE id=?');$st->execute([$id]);$issue=$st->fetch();if(!$issue)throw new RuntimeException('Issue not found.');$projectId=(int)$issue['project_id'];require_project_manager_or_hod($projectId);
            $pending=db()->prepare("SELECT COUNT(*) FROM project_actions WHERE issue_id=? AND status NOT IN ('Completed','Cancelled')");$pending->execute([$id]);if((int)$pending->fetchColumn()>0)throw new RuntimeException('Complete or cancel the linked corrective actions before resolving this issue.');
            db()->prepare("UPDATE issues SET status='Resolved',resolved_by=?,resolved_at=NOW() WHERE id=?")->execute([$user['id'],$id]);
            $scheduleCheck=db()->prepare('SELECT timeline_generated_at FROM projects WHERE id=?');$scheduleCheck->execute([$projectId]);if($scheduleCheck->fetchColumn())calculate_project_lifecycle_progress($projectId);
            log_activity('Resolved project issue','Resolved '.$issue['title'].'.',$projectId,'Project Ticket Register');notify_project_team($projectId,'issue','Issue resolved',$issue['title'].' has been resolved after corrective action review.','project_control.php?tab=issues&project_id='.$projectId,[(int)$user['id']]);flash('success','Issue resolved.');redirect('project_control.php?tab=issues&project_id='.$projectId);
        }
        case 'pc_create_action': {
            require_role(['hod','pm']);$projectId=(int)($_POST['project_id']??0);require_project_manager_or_hod($projectId);
            $title=post_string('title',220);$description=post_string('description',10000);$outcome=post_string('expected_outcome',10000);$ownerId=(int)($_POST['owner_id']??0);$issueId=(int)($_POST['issue_id']??0);$workId=(int)($_POST['work_item_id']??0);$priority=post_string('priority',20);$start=post_string('start_date',10);$due=post_string('due_date',10);
            if($title===''||!$ownerId)throw new RuntimeException('Enter an action title and select an accountable owner.');if(!is_project_member($projectId,$ownerId))throw new RuntimeException('The action owner is not assigned to this project.');if(!in_array($priority,['High','Medium','Low'],true))throw new RuntimeException('Select a valid priority.');if($start!==''&&!valid_date($start)||$due!==''&&!valid_date($due))throw new RuntimeException('Enter valid action dates.');if($start!==''&&$due!==''&&$due<$start)throw new RuntimeException('The due date cannot be earlier than the start date.');
            if($issueId){$q=db()->prepare('SELECT id FROM issues WHERE id=? AND project_id=?');$q->execute([$issueId,$projectId]);if(!$q->fetchColumn())throw new RuntimeException('The linked issue does not belong to this project.');}if($workId){$q=db()->prepare("SELECT id FROM project_work_items WHERE id=? AND project_id=? AND item_type='task'");$q->execute([$workId,$projectId]);if(!$q->fetchColumn())throw new RuntimeException('The linked task does not belong to this project.');}
            db()->prepare('INSERT INTO project_actions(project_id,issue_id,work_item_id,title,description,expected_outcome,owner_id,priority,status,start_date,due_date,created_by) VALUES(?,?,?,?,?,?,?,?,\'Not Started\',?,?,?)')->execute([$projectId,$issueId?:null,$workId?:null,$title,$description,$outcome,$ownerId,$priority,$start?:null,$due?:null,$user['id']]);$actionId=(int)db()->lastInsertId();log_activity('Created corrective action','Created '.$title.' assigned to action owner.',$projectId,'Project Ticket Register');notify_project_team($projectId,'issue','Corrective action created',$title.' has been assigned to '.$ownerId.' and added to the action register.','project_control.php?tab=actions&project_id='.$projectId,[(int)$user['id']]);flash('success','Corrective action assigned successfully.');redirect('project_control.php?tab=actions&project_id='.$projectId);
        }
        case 'pc_update_action': {
            require_role(['hod','pm','exec']);$id=(int)($_POST['action_id']??0);$st=db()->prepare('SELECT * FROM project_actions WHERE id=?');$st->execute([$id]);$a=$st->fetch();if(!$a)throw new RuntimeException('Action not found.');$projectId=(int)$a['project_id'];require_project_access($projectId);$manager=can_manage_project($projectId);$isOwner=(int)$a['owner_id']===(int)$user['id'];if(!$manager&&!$isOwner)throw new RuntimeException('Only the action owner or project manager can update this action.');if(in_array($a['status'],['Completed','Cancelled'],true))throw new RuntimeException('This action is already closed.');if($a['status']==='Pending Verification'&&!$manager)throw new RuntimeException('This action is waiting for Project Manager / HOD verification.');
            $status=post_string('status',30);$progress=(float)($_POST['progress_percent']??-1);$note=post_string('update_note',10000);$allowedActionStatuses=['Not Started','In Progress','Blocked','Completed'];if($manager)$allowedActionStatuses[]='Cancelled';if(!in_array($status,$allowedActionStatuses,true)||$progress<0||$progress>100||$note==='')throw new RuntimeException('Enter a valid action status, progress and update note.');
            if($progress+0.001<(float)$a['progress_percent'])throw new RuntimeException('Action progress cannot be reduced. Add an update note explaining the latest work or blocker.');if(!$manager&&$status==='Completed')$status='Pending Verification';if($status==='Completed'&&$progress<100)throw new RuntimeException('Set progress to 100% before completing an action.');if($status==='Pending Verification')$progress=100;if($progress>=99.999&& !in_array($status,['Completed','Pending Verification','Cancelled'],true))throw new RuntimeException('A 100% action must be submitted for verification, completed or cancelled by a manager.');
            $completedAt=$status==='Completed'?date('Y-m-d H:i:s'):null;$verifiedBy=$status==='Completed'&&$manager?(int)$user['id']:null;$verifiedAt=$verifiedBy?date('Y-m-d H:i:s'):null;
            db()->prepare('UPDATE project_actions SET status=?,progress_percent=?,completed_at=?,verified_by=?,verified_at=? WHERE id=?')->execute([$status,$progress,$completedAt,$verifiedBy,$verifiedAt,$id]);db()->prepare('INSERT INTO project_action_updates(action_id,user_id,status,progress_percent,update_note) VALUES(?,?,?,?,?)')->execute([$id,$user['id'],$status,$progress,$note]);
            $healthLink=db()->prepare('SELECT COUNT(*) FROM project_health_exceptions WHERE action_id=?');$healthLink->execute([$id]);$isHealthAction=(int)$healthLink->fetchColumn()>0;
            $actionReturn=$isHealthAction?'project_health.php?view=interventions&project_id='.$projectId:'project_control.php?tab=actions&project_id='.$projectId;
            log_activity('Updated corrective action',$a['title'].' updated to '.$status.' ('.$progress.'%).',$projectId,$isHealthAction?'Project Health & Intervention':'Project Ticket Register');if($status==='Pending Verification'){notify_project_team($projectId,'review','Action completion awaits verification',$user['full_name'].' submitted '.$a['title'].' for completion verification.',$actionReturn,[(int)$user['id']]);}else{notify_project_team($projectId,'issue','Action progress updated',$a['title'].' is now '.$status.'.',$actionReturn,[(int)$user['id']]);}flash('success',$status==='Pending Verification'?'Action completion submitted for verification.':'Action progress updated.');redirect($actionReturn);
        }
        case 'pc_verify_action': {
            require_role(['hod','pm']);$id=(int)($_POST['action_id']??0);$st=db()->prepare('SELECT * FROM project_actions WHERE id=?');$st->execute([$id]);$a=$st->fetch();if(!$a)throw new RuntimeException('Action not found.');$projectId=(int)$a['project_id'];require_project_manager_or_hod($projectId);if($a['status']!=='Pending Verification')throw new RuntimeException('Only actions awaiting verification can be completed.');
            db()->prepare("UPDATE project_actions SET status='Completed',progress_percent=100,completed_at=NOW(),verified_by=?,verified_at=NOW() WHERE id=?")->execute([$user['id'],$id]);db()->prepare("INSERT INTO project_action_updates(action_id,user_id,status,progress_percent,update_note) VALUES(?,?,'Completed',100,'Completion verified by the Project Manager / HOD.')")->execute([$id,$user['id']]);if($a['owner_id'])create_notification((int)$a['owner_id'],$projectId,'issue','Action completion verified',$a['title'].' has been verified as completed.','project_health.php?view=interventions&project_id='.$projectId);log_activity('Verified corrective action','Verified completion of '.$a['title'].'.',$projectId,'Project Health & Intervention');
            $linkedHealth=db()->prepare('SELECT COUNT(*) FROM project_health_exceptions WHERE action_id=?');$linkedHealth->execute([$id]);$isHealth=(int)$linkedHealth->fetchColumn()>0;
            flash('success','Action completion verified. The project health monitor will now check whether the source condition has cleared.');
            redirect($isHealth?'project_health.php?view=interventions&project_id='.$projectId:'project_control.php?tab=actions&project_id='.$projectId);
        }
        case 'pc_create_risk': {
            require_role(['hod','pm','exec']);$projectId=(int)($_POST['project_id']??0);require_project_access($projectId);$title=post_string('title',220);$description=post_string('description',10000);$prob=(int)($_POST['probability']??0);$impact=(int)($_POST['impact']??0);$ownerId=(int)($_POST['owner_id']??0);$review=post_string('review_date',10);$mitigation=post_string('mitigation_plan',10000);$contingency=post_string('contingency_plan',10000);if($title===''||$description===''||$prob<1||$prob>5||$impact<1||$impact>5)throw new RuntimeException('Complete the risk title, description and probability/impact scores from 1 to 5.');if($review!==''&&!valid_date($review))throw new RuntimeException('Enter a valid risk review date.');if($user['role']==='exec')$ownerId=(int)$user['id'];if($ownerId&&!is_project_member($projectId,$ownerId))throw new RuntimeException('The selected risk owner is not assigned to this project.');db()->prepare('INSERT INTO project_risks(project_id,title,description,probability,impact,status,mitigation_plan,contingency_plan,owner_id,review_date,created_by) VALUES(?,?,?,?,?,\'Identified\',?,?,?,?,?)')->execute([$projectId,$title,$description,$prob,$impact,$mitigation,$contingency,$ownerId?:null,$review?:null,$user['id']]);$riskId=(int)db()->lastInsertId();log_activity('Registered project risk','Registered '.$title.' with risk score '.($prob*$impact).'.',$projectId,'Project Ticket Register');notify_project_team($projectId,'issue','New project risk identified',$title.' has been registered for assessment.','project_control.php?tab=risks&project_id='.$projectId,[(int)$user['id']]);flash('success','Project risk registered.');redirect('project_control.php?tab=risks&project_id='.$projectId);
        }
        case 'pc_update_risk': {
            require_role(['hod','pm']);$id=(int)($_POST['risk_id']??0);$st=db()->prepare('SELECT * FROM project_risks WHERE id=?');$st->execute([$id]);$r=$st->fetch();if(!$r)throw new RuntimeException('Risk not found.');$projectId=(int)$r['project_id'];require_project_manager_or_hod($projectId);$title=post_string('title',220);$description=post_string('description',10000);$prob=(int)($_POST['probability']??0);$impact=(int)($_POST['impact']??0);$ownerId=(int)($_POST['owner_id']??0);$review=post_string('review_date',10);$mitigation=post_string('mitigation_plan',10000);$contingency=post_string('contingency_plan',10000);$status=post_string('status',30);if($title===''||$description===''||$prob<1||$prob>5||$impact<1||$impact>5||!in_array($status,['Identified','Under Assessment','Mitigation In Progress','Closed'],true))throw new RuntimeException('Complete the required risk information.');if($review!==''&&!valid_date($review))throw new RuntimeException('Enter a valid review date.');if($ownerId&&!is_project_member($projectId,$ownerId))throw new RuntimeException('The risk owner is not assigned to this project.');db()->prepare('UPDATE project_risks SET title=?,description=?,probability=?,impact=?,status=?,mitigation_plan=?,contingency_plan=?,owner_id=?,review_date=? WHERE id=?')->execute([$title,$description,$prob,$impact,$status,$mitigation,$contingency,$ownerId?:null,$review?:null,$id]);log_activity('Updated project risk','Updated '.$title.'.',$projectId,'Project Ticket Register');flash('success','Risk register entry updated.');redirect('project_control.php?tab=risks&project_id='.$projectId);
        }
        case 'pc_materialise_risk': {
            require_role(['hod','pm']);$id=(int)($_POST['risk_id']??0);$pdo=db();$pdo->beginTransaction();$st=$pdo->prepare('SELECT * FROM project_risks WHERE id=? FOR UPDATE');$st->execute([$id]);$r=$st->fetch();if(!$r)throw new RuntimeException('Risk not found.');$projectId=(int)$r['project_id'];require_project_manager_or_hod($projectId);if($r['status']==='Materialised')throw new RuntimeException('This risk has already been converted into an issue.');$score=(int)$r['probability']*(int)$r['impact'];$severity=$score>=15?'High':($score>=8?'Medium':'Low');$pdo->prepare("INSERT INTO issues(project_id,title,description,severity,impact_area,status,owner_id,reported_by,due_date,next_action) VALUES(?,?,?,?,'Other','Open',?,?,NULL,?)")->execute([$projectId,'Risk materialised: '.$r['title'],$r['description'],$severity,$r['owner_id'],$user['id'],$r['mitigation_plan']]);$issueId=(int)$pdo->lastInsertId();$pdo->prepare("UPDATE project_risks SET status='Materialised',materialised_issue_id=? WHERE id=?")->execute([$issueId,$id]);$pdo->commit();log_activity('Converted risk to issue','Risk '.$r['title'].' materialised as issue #'.$issueId.'.',$projectId,'Project Ticket Register');notify_project_team($projectId,'issue','Project risk materialised',$r['title'].' has materialised and is now tracked as an issue.','project_control.php?tab=issues&project_id='.$projectId,[(int)$user['id']]);flash('success','Risk converted into an issue. The risk record remains linked for traceability.');redirect('project_control.php?tab=issues&project_id='.$projectId);
        }
        case 'pc_create_decision': {
            require_role(['hod','pm']);$projectId=(int)($_POST['project_id']??0);require_project_manager_or_hod($projectId);$title=post_string('title',220);$description=post_string('description',10000);$requestedFrom=post_string('requested_from',190);$ownerId=(int)($_POST['owner_id']??0);$requested=post_string('requested_date',10);$required=post_string('required_by',10);$impact=post_string('impact_if_delayed',10000);if($title===''||$description===''||$requestedFrom===''||!valid_date($requested)||($required!==''&&!valid_date($required))||($required!==''&&$required<$requested))throw new RuntimeException('Complete the decision title, description, requested-from party and valid dates. The required-by date cannot precede the request date.');if($ownerId&&!is_project_member($projectId,$ownerId))throw new RuntimeException('The decision follow-up owner is not assigned to this project.');db()->prepare('INSERT INTO project_decisions(project_id,title,description,requested_from,requested_date,required_by,impact_if_delayed,owner_id,created_by) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$projectId,$title,$description,$requestedFrom,$requested,$required?:null,$impact,$ownerId?:null,$user['id']]);$decisionId=(int)db()->lastInsertId();log_activity('Requested project decision','Recorded decision request '.$title.'.',$projectId,'Project Ticket Register');notify_project_team($projectId,'issue','Project decision recorded',$title.' is awaiting a response from '.$requestedFrom.'.','project_control.php?tab=decisions&project_id='.$projectId,[(int)$user['id']]);flash('success','Decision / dependency recorded.');redirect('project_control.php?tab=decisions&project_id='.$projectId);
        }
        case 'pc_decide_decision': {
            require_role(['hod','pm']);$id=(int)($_POST['decision_id']??0);$st=db()->prepare('SELECT * FROM project_decisions WHERE id=?');$st->execute([$id]);$d=$st->fetch();if(!$d)throw new RuntimeException('Decision record not found.');$projectId=(int)$d['project_id'];require_project_manager_or_hod($projectId);if($d['status']!=='Pending')throw new RuntimeException('This decision has already been updated.');$status=post_string('status',20);$note=post_string('decision_note',10000);if(!in_array($status,['Approved','Rejected','Deferred'],true)||$note==='')throw new RuntimeException('Select a decision outcome and record the decision or reason.');db()->prepare('UPDATE project_decisions SET status=?,decision_note=?,decided_by=?,decided_at=NOW() WHERE id=?')->execute([$status,$note,$user['id'],$id]);log_activity('Recorded project decision',$d['title'].' was '.$status.'.',$projectId,'Project Ticket Register');foreach(array_unique(array_filter([(int)$d['created_by'],(int)$d['owner_id']])) as $recipient){create_notification($recipient,$projectId,'issue','Project decision updated',$d['title'].' was marked '.$status.'.','project_control.php?tab=decisions&project_id='.$projectId);}flash('success','Project decision recorded.');redirect('project_control.php?tab=decisions&project_id='.$projectId);
        }
        case 'pc_log_communication': {
            require_role(['hod','pm','exec']);$projectId=(int)($_POST['project_id']??0);require_project_access($projectId);$channel=post_string('channel',30);$participants=post_string('participants',500);$subject=post_string('subject',220);$outcome=post_string('outcome',10000);$next=post_string('next_action',10000);$ownerId=(int)($_POST['owner_id']??0);$follow=post_string('follow_up_date',10);$issueId=(int)($_POST['issue_id']??0);if(!in_array($channel,['WhatsApp','Phone','Email','Meeting','Face-to-face','Other'],true)||$participants===''||$subject===''||$outcome==='')throw new RuntimeException('Complete the communication channel, participants, subject and outcome.');if($follow!==''&&!valid_date($follow))throw new RuntimeException('Enter a valid follow-up date.');if($next!==''&&$follow==='')throw new RuntimeException('Enter a follow-up date when recording a next action, so it can be monitored.');if($user['role']==='exec')$ownerId=(int)$user['id'];elseif(!$ownerId&&$next!=='')$ownerId=(int)$user['id'];if($ownerId&&!is_project_member($projectId,$ownerId))throw new RuntimeException('The follow-up owner is not assigned to this project.');if($issueId){$q=db()->prepare('SELECT id FROM issues WHERE id=? AND project_id=?');$q->execute([$issueId,$projectId]);if(!$q->fetchColumn())throw new RuntimeException('The linked issue does not belong to this project.');}
            $pdo=db();$pdo->beginTransaction();$pdo->prepare('INSERT INTO project_communications(project_id,issue_id,channel,participants,subject,outcome,next_action,owner_id,follow_up_date,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$projectId,$issueId?:null,$channel,$participants,$subject,$outcome,$next,$ownerId?:null,$follow?:null,$user['id']]);$communicationId=(int)$pdo->lastInsertId();$actionId=0;if($next!==''){$due=$follow?:null;$pdo->prepare('INSERT INTO project_actions(project_id,issue_id,title,description,expected_outcome,owner_id,priority,status,due_date,created_by) VALUES(?,?,?,?,?,? ,\'Medium\',\'Not Started\',?,?)')->execute([$projectId,$issueId?:null,'Follow-up: '.$subject,$outcome,$next,$ownerId?:$user['id'],$due,$user['id']]);$actionId=(int)$pdo->lastInsertId();}
            $pdo->commit();log_activity('Logged project communication',$channel.' communication recorded: '.$subject.'.',$projectId,'Project Ticket Register');if($actionId){notify_project_team($projectId,'issue','Communication and follow-up recorded',$subject.' was logged and a follow-up action was assigned to '.$ownerId.' and added to the action register.','project_control.php?tab=communications&project_id='.$projectId,[(int)$user['id']]);}else{notify_project_team($projectId,'issue','Project communication logged',$subject.' was recorded in the project communication log.','project_control.php?tab=communications&project_id='.$projectId,[(int)$user['id']]);}flash('success',$actionId?'Communication logged and follow-up action created.':'Communication outcome recorded.');redirect('project_control.php?tab=communications&project_id='.$projectId);
        }
        case 'create_issue':
        case 'edit_issue':
        case 'update_issue': {
            $projectId=(int)($_POST['project_id']??0);require_project_access($projectId);$issueId=(int)($_POST['issue_id']??0);
            if($action==='update_issue'){
                require_role(['exec']);$st=db()->prepare('SELECT * FROM issues WHERE id=?');$st->execute([$issueId]);$i=$st->fetch();if(!$i||(int)$i['project_id']!==$projectId)throw new RuntimeException('The selected issue does not belong to this project.');if((int)$i['reported_by']!==(int)$user['id']&&(int)$i['owner_id']!==(int)$user['id'])throw new RuntimeException('You can only update issues that you reported or own.');$status=post_string('status',30);if(!in_array($status,['Open','In Progress','On Hold'],true))throw new RuntimeException('Invalid issue status.');$next=post_string('next_action',10000);db()->prepare('UPDATE issues SET status=?,next_action=? WHERE id=?')->execute([$status,$next,$issueId]);log_activity('Updated issue follow-up','Updated '.$i['title'].'.',$projectId,'Issue & Follow-up');notify_project_team($projectId,'issue','Issue follow-up updated',$i['title'].' has a new follow-up update.','project_control.php?tab=issues',[(int)$user['id']]);flash('success','Issue follow-up updated.');redirect('project_control.php?tab=issues');
            }
            require_role(['hod','pm','exec']);$existingIssue=null;if($action==='edit_issue'){$st=db()->prepare('SELECT * FROM issues WHERE id=?');$st->execute([$issueId]);$existingIssue=$st->fetch();if(!$existingIssue||(int)$existingIssue['project_id']!==$projectId)throw new RuntimeException('The selected issue does not belong to this project.');require_project_manager_or_hod($projectId);}
            $title=post_string('title',220);$description=post_string('description',10000);$severity=post_string('severity',20);$status=post_string('status',30);$ownerId=(int)($_POST['owner_id']??0);$due=post_string('due_date',10);$next=post_string('next_action',10000);if($title===''||$description===''||!in_array($severity,['High','Medium','Low'],true)||!in_array($status,['Open','In Progress','On Hold'],true))throw new RuntimeException('Complete the required issue information.');if($action==='create_issue'&&$user['role']==='exec'&&$status!=='Open')throw new RuntimeException('New issues reported by Project Executives must start as Open.');if($due!==''&&!valid_date($due))throw new RuntimeException('Enter a valid follow-up due date.');if($ownerId&&!is_project_member($projectId,$ownerId))throw new RuntimeException('The selected issue owner is not assigned to this project.');
            if($action==='create_issue'){$st=db()->prepare('INSERT INTO issues(project_id,title,description,severity,status,owner_id,reported_by,due_date,next_action) VALUES(?,?,?,?,?,?,?,?,?)');$st->execute([$projectId,$title,$description,$severity,$status,$ownerId?:null,$user['id'],$due?:null,$next]);$iid=(int)db()->lastInsertId();log_activity('Logged issue','Logged '.$title.'.',$projectId,'Issue & Follow-up');notify_project_team($projectId,'issue','New project issue logged',$title.' was reported as '.$severity.' severity.','project_control.php?tab=issues',[(int)$user['id']]);flash('success','Issue logged successfully.');}
            else {$st=db()->prepare('UPDATE issues SET title=?,description=?,severity=?,status=?,owner_id=?,due_date=?,next_action=? WHERE id=? AND project_id=?');$st->execute([$title,$description,$severity,$status,$ownerId?:null,$due?:null,$next,$issueId,$projectId]);log_activity('Updated issue','Updated '.$title.'.',$projectId,'Issue & Follow-up');flash('success','Issue updated successfully.');}redirect('project_control.php?tab=issues');
        }
        case 'close_issue': {
            require_role(['hod','pm']);$id=(int)($_POST['issue_id']??0);$st=db()->prepare('SELECT * FROM issues WHERE id=?');$st->execute([$id]);$i=$st->fetch();if(!$i)throw new RuntimeException('Issue not found.');require_project_manager_or_hod((int)$i['project_id']);db()->prepare("UPDATE issues SET status='Resolved',resolved_by=?,resolved_at=NOW() WHERE id=?")->execute([$user['id'],$id]);log_activity('Resolved issue','Resolved '.$i['title'].'.',(int)$i['project_id'],'Issue & Follow-up');notify_project_team((int)$i['project_id'],'issue','Issue resolved',$i['title'].' has been marked as resolved.','project_control.php?tab=issues',[(int)$user['id']]);flash('success','Issue marked as resolved.');redirect('project_control.php?tab=issues');
        }
        case 'escalate_issue': {
            require_role(['hod','pm']);$id=(int)($_POST['issue_id']??0);$st=db()->prepare('SELECT * FROM issues WHERE id=?');$st->execute([$id]);$i=$st->fetch();if(!$i)throw new RuntimeException('Issue not found.');require_project_manager_or_hod((int)$i['project_id']);$note='Escalated by '.$user['full_name'].' for HOD review.';db()->prepare('UPDATE issues SET escalated=1,escalation_note=? WHERE id=?')->execute([$note,$id]);notify_hod('issue','Issue escalated for HOD attention',$i['title'].' requires management attention.','project_control.php?tab=issues',(int)$i['project_id']);log_activity('Escalated issue','Escalated '.$i['title'].' to HOD.',(int)$i['project_id'],'Issue & Follow-up');flash('success','Issue escalated to the HOD.');redirect('project_control.php?tab=issues');
        }
        case 'create_document_folder': {
            require_role(['hod','pm','exec']);
            $projectId=(int)($_POST['project_id']??0);
            require_project_access($projectId);
            $parentId=(int)($_POST['parent_id']??0);
            $name=post_string('folder_name',150);
            if($name===''||in_array($name,['.','..'],true)||preg_match('/[\\\/\x00-\x1F]/u',$name)) throw new RuntimeException('Enter a valid folder name. Folder names cannot contain slashes or control characters.');
            $parentValue=null;
            $depth=1;
            if($parentId>0){
                $parentStmt=db()->prepare('SELECT id,project_id,parent_id FROM document_folders WHERE id=? LIMIT 1');
                $parentStmt->execute([$parentId]);
                $parent=$parentStmt->fetch();
                if(!$parent||(int)$parent['project_id']!==$projectId) throw new RuntimeException('The selected parent folder does not belong to this project.');
                $parentValue=$parentId;
                $walk=$parent;
                $guard=0;
                while($walk && $guard++<10){
                    $depth++;
                    $ancestorId=(int)($walk['parent_id']??0);
                    if($ancestorId<=0) break;
                    $walkStmt=db()->prepare('SELECT id,project_id,parent_id FROM document_folders WHERE id=? LIMIT 1');
                    $walkStmt->execute([$ancestorId]);
                    $walk=$walkStmt->fetch()?:null;
                    if($walk && (int)$walk['project_id']!==$projectId) throw new RuntimeException('The folder hierarchy is invalid.');
                }
            }
            if($depth>8) throw new RuntimeException('Folder nesting is limited to 8 levels.');
            $duplicate=db()->prepare('SELECT id FROM document_folders WHERE project_id=? AND parent_id <=> ? AND folder_name=? LIMIT 1');
            $duplicate->execute([$projectId,$parentValue,$name]);
            if($duplicate->fetchColumn()) throw new RuntimeException('A folder with this name already exists at this location.');
            $insert=db()->prepare('INSERT INTO document_folders(project_id,parent_id,folder_name,created_by) VALUES(?,?,?,?)');
            $insert->execute([$projectId,$parentValue,$name,$user['id']]);
            $newId=(int)db()->lastInsertId();
            log_activity('Created document subfolder','Created folder '.$name.'.',$projectId,'Documents & Evidence');
            notify_project_team($projectId,'document','New project document folder created',$name.' was created in the project document repository.','documents.php?project_id='.$projectId.'&folder_id='.$newId,[(int)$user['id']]);
            flash('success','Subfolder created successfully.');
            redirect('documents.php?project_id='.$projectId.'&folder_id='.$newId);
        }
        case 'rename_document_folder': {
            $folderId=(int)($_POST['folder_id']??0);
            $folderStmt=db()->prepare('SELECT * FROM document_folders WHERE id=? LIMIT 1');
            $folderStmt->execute([$folderId]);
            $folder=$folderStmt->fetch();
            if(!$folder) throw new RuntimeException('Folder not found.');
            $projectId=(int)$folder['project_id'];
            require_project_manager_or_hod($projectId);
            $name=post_string('folder_name',150);
            if($name===''||in_array($name,['.','..'],true)||preg_match('/[\\\/\x00-\x1F]/u',$name)) throw new RuntimeException('Enter a valid folder name. Folder names cannot contain slashes or control characters.');
            $parentValue=$folder['parent_id']!==null?(int)$folder['parent_id']:null;
            $duplicate=db()->prepare('SELECT id FROM document_folders WHERE project_id=? AND parent_id <=> ? AND folder_name=? AND id<>? LIMIT 1');
            $duplicate->execute([$projectId,$parentValue,$name,$folderId]);
            if($duplicate->fetchColumn()) throw new RuntimeException('A folder with this name already exists at this location.');
            db()->prepare('UPDATE document_folders SET folder_name=?,updated_at=NOW() WHERE id=?')->execute([$name,$folderId]);
            log_activity('Renamed document folder','Renamed folder '.$folder['folder_name'].' to '.$name.'.',$projectId,'Documents & Evidence');
            flash('success','Folder renamed successfully.');
            redirect('documents.php?project_id='.$projectId.'&folder_id='.(int)($folder['parent_id']??0));
        }
        case 'delete_document_folder': {
            require_role(['hod','pm','exec']);
            $folderId=(int)($_POST['folder_id']??0);
            if($folderId<=0) throw new RuntimeException('Select a valid subfolder to delete.');

            $pdo=db();
            $pdo->beginTransaction();
            // Lock the folder row so a concurrent upload or subfolder creation cannot
            // race with the empty-folder checks while deletion is being processed.
            $folderStmt=$pdo->prepare('SELECT id,project_id,parent_id,folder_name FROM document_folders WHERE id=? LIMIT 1 FOR UPDATE');
            $folderStmt->execute([$folderId]);
            $folder=$folderStmt->fetch();
            if(!$folder) throw new RuntimeException('Subfolder not found. It may already have been deleted.');

            $projectId=(int)$folder['project_id'];
            require_project_access($projectId);

            $docs=$pdo->prepare('SELECT COUNT(*) FROM documents WHERE folder_id=?');
            $docs->execute([$folderId]);
            $documentCount=(int)$docs->fetchColumn();
            $children=$pdo->prepare('SELECT COUNT(*) FROM document_folders WHERE parent_id=?');
            $children->execute([$folderId]);
            $childCount=(int)$children->fetchColumn();
            if($documentCount>0||$childCount>0) {
                throw new RuntimeException('This subfolder cannot be deleted because it contains '.$documentCount.' document(s) and '.$childCount.' child folder(s). Move or remove its contents first.');
            }

            $delete=$pdo->prepare('DELETE FROM document_folders WHERE id=? AND project_id=?');
            $delete->execute([$folderId,$projectId]);
            if($delete->rowCount()!==1) throw new RuntimeException('The subfolder could not be deleted. Refresh the repository and try again.');
            $pdo->commit();

            log_activity('Deleted document subfolder','Deleted empty folder '.$folder['folder_name'].'.',$projectId,'Documents & Evidence');
            flash('success','Empty subfolder "'.$folder['folder_name'].'" deleted successfully.');
            redirect('documents.php?project_id='.$projectId.'&folder_id='.(int)($folder['parent_id']??0));
        }
        case 'upload_document': {
            require_role(['hod','pm','exec']);
            $projectId=(int)($_POST['project_id']??0);
            require_project_access($projectId);
            $folderId=(int)($_POST['folder_id']??0);
            $folderValue=null;
            $folderName='Project root';
            if($folderId>0){
                $folderStmt=db()->prepare('SELECT id,project_id,folder_name FROM document_folders WHERE id=? LIMIT 1');
                $folderStmt->execute([$folderId]);
                $targetFolder=$folderStmt->fetch();
                if(!$targetFolder||(int)$targetFolder['project_id']!==$projectId) throw new RuntimeException('The selected destination subfolder does not belong to this project.');
                $folderValue=$folderId;
                $folderName=(string)$targetFolder['folder_name'];
            }
            if(empty($_FILES['document_file'])||$_FILES['document_file']['error']!==UPLOAD_ERR_OK) throw new RuntimeException('Select a document to upload.');
            $file=$_FILES['document_file'];
            $limit=(int)setting_value('max_upload_mb',(string)app_config('upload_max_mb'))*1024*1024;
            if($file['size']>$limit) throw new RuntimeException('The selected file exceeds the upload size limit.');
            $original=basename((string)$file['name']);
            $ext=strtolower(pathinfo($original,PATHINFO_EXTENSION));
            $allowed=['pdf','doc','docx','xls','xlsx','ppt','pptx','csv','txt','png','jpg','jpeg'];
            if(!in_array($ext,$allowed,true)) throw new RuntimeException('This file type is not allowed.');
            $finfo=new finfo(FILEINFO_MIME_TYPE);
            $mime=$finfo->file($file['tmp_name'])?:'application/octet-stream';
            $mimeAllowed=['application/pdf','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.ms-excel','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/vnd.ms-powerpoint','application/vnd.openxmlformats-officedocument.presentationml.presentation','text/csv','text/plain','image/png','image/jpeg','application/octet-stream'];
            if(!in_array($mime,$mimeAllowed,true)) throw new RuntimeException('The uploaded file content does not match an allowed document type.');
            $display=post_string('display_name',255)?:pathinfo($original,PATHINFO_FILENAME);
            $category=post_string('category',80)?:'Project document';
            $notes=post_string('notes',10000);
            $stored=bin2hex(random_bytes(16)).'.'.$ext;
            $path=generate_document_path($projectId,$stored);
            if(!move_uploaded_file($file['tmp_name'],$path)) throw new RuntimeException('Unable to store the uploaded file.');
            $relative='storage/uploads/'.$projectId.'/'.$stored;
            try{
                $st=db()->prepare('INSERT INTO documents(project_id,folder_id,display_name,original_filename,stored_filename,relative_path,mime_type,file_size,category,notes,uploaded_by) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute([$projectId,$folderValue,$display,$original,$stored,$relative,$mime,(int)$file['size'],$category,$notes,$user['id']]);
            }catch(Throwable $e){@unlink($path);throw $e;}
            $activityMessage='Uploaded '.$display.' to '.$folderName.'.';
            if($notes!=='') $activityMessage.=' Notes: '.$notes;
            log_activity('Uploaded document',mb_substr($activityMessage,0,500),$projectId,'Documents & Evidence');
            $notificationMessage='Document uploaded: '.mb_substr($display,0,140).' in '.$folderName.'.';
            if($notes!=='') $notificationMessage.=' Note from '.mb_substr($user['full_name'],0,60).': '.mb_substr($notes,0,250);
            $notificationMessage=mb_substr($notificationMessage,0,490);
            $targetPage='documents.php?project_id='.$projectId.'&folder_id='.($folderValue??0);
            notify_project_team($projectId,'document','New project document uploaded',$notificationMessage,$targetPage,[(int)$user['id']]);
            flash('success','Document uploaded successfully.');
            redirect($targetPage);
        }
        case 'move_document_to_folder': {
            require_role(['hod','pm']);
            $documentId=(int)($_POST['document_id']??0);
            $documentStmt=db()->prepare('SELECT * FROM documents WHERE id=? LIMIT 1');
            $documentStmt->execute([$documentId]);
            $document=$documentStmt->fetch();
            if(!$document) throw new RuntimeException('Document record not found.');
            $projectId=(int)$document['project_id'];
            require_project_manager_or_hod($projectId);
            $destinationId=(int)($_POST['destination_folder_id']??0);
            $destinationValue=null;
            $destinationName='Project root';
            if($destinationId>0){
                $destinationStmt=db()->prepare('SELECT id,project_id,folder_name FROM document_folders WHERE id=? LIMIT 1');
                $destinationStmt->execute([$destinationId]);
                $destination=$destinationStmt->fetch();
                if(!$destination||(int)$destination['project_id']!==$projectId) throw new RuntimeException('The destination folder does not belong to this project.');
                $destinationValue=$destinationId;
                $destinationName=(string)$destination['folder_name'];
            }
            if((int)($document['folder_id']??0)===$destinationId) throw new RuntimeException('The document is already stored in that folder.');
            db()->prepare('UPDATE documents SET folder_id=? WHERE id=? AND project_id=?')->execute([$destinationValue,$documentId,$projectId]);
            log_activity('Moved project document','Moved '.$document['display_name'].' to '.$destinationName.'.',$projectId,'Documents & Evidence');
            notify_project_team($projectId,'document','Project document moved',$document['display_name'].' was moved to '.$destinationName.'.','documents.php?project_id='.$projectId.'&folder_id='.($destinationValue??0),[(int)$user['id']]);
            flash('success','Document moved to '.$destinationName.'.');
            redirect('documents.php?project_id='.$projectId.'&folder_id='.($destinationValue??0));
        }
        case 'delete_document': {
            require_role(['hod','pm']);$id=(int)($_POST['document_id']??0);$st=db()->prepare('SELECT * FROM documents WHERE id=?');$st->execute([$id]);$d=$st->fetch();if(!$d)throw new RuntimeException('Document record not found.');require_project_manager_or_hod((int)$d['project_id']);db()->prepare('DELETE FROM documents WHERE id=?')->execute([$id]);$path=__DIR__.'/'.ltrim($d['relative_path'],'/');if(is_file($path))@unlink($path);log_activity('Deleted document','Deleted '.$d['display_name'].'.',(int)$d['project_id'],'Documents & Evidence');flash('success','Document record deleted.');redirect('documents.php?project_id='.(int)$d['project_id'].'&folder_id='.(int)($d['folder_id']??0));
        }
        case 'wizard_step1': {
            require_role(['hod']);$state=$_SESSION['staff_wizard']??['id'=>0];$name=post_string('full_name',160);$staffId=strtoupper(post_string('staff_id',50));$email=strtolower(post_string('email',190));$phone=post_string('phone',40);$designation=post_string('designation',140);$department=post_string('department',140);$start=post_string('employment_start_date',10);
            if($name===''||$staffId===''||$email===''||$designation===''||$department==='')throw new RuntimeException('Complete all required staff profile fields.');if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Enter a valid official email address.');if($start!==''&&!valid_date($start))throw new RuntimeException('Enter a valid employment start date.');$id=(int)($state['id']??0);$st=db()->prepare('SELECT id FROM users WHERE LOWER(email)=LOWER(?) AND id<>?');$st->execute([$email,$id]);if($st->fetchColumn())throw new RuntimeException('This email address is already registered.');$st=db()->prepare('SELECT id FROM users WHERE UPPER(staff_id)=UPPER(?) AND id<>?');$st->execute([$staffId,$id]);if($st->fetchColumn())throw new RuntimeException('This Staff ID is already in use.');
            $_SESSION['staff_wizard']=array_merge($state,['full_name'=>$name,'staff_id'=>$staffId,'email'=>$email,'phone'=>$phone,'designation'=>$designation,'department'=>$department,'employment_start_date'=>$start]);redirect('settings.php?wizard=1&step=2'.($id?'&edit='.$id:''));
        }
        case 'wizard_step2': {
            require_role(['hod']);$state=$_SESSION['staff_wizard']??null;if(!$state)throw new RuntimeException('The onboarding session expired. Start again.');$role=post_string('role',10);$managerId=(int)($_POST['reporting_manager_id']??0);$ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['assigned_project_ids']??[])))));if(!in_array($role,['pm','exec'],true))throw new RuntimeException('Select a valid system role.');if($role==='exec'){$st=db()->prepare("SELECT id FROM users WHERE id=? AND role='pm' AND account_status='active'");$st->execute([$managerId]);if(!$st->fetchColumn())throw new RuntimeException('Select an active reporting Project Manager.');if($ids){$holders=implode(',',array_fill(0,count($ids),'?'));$st=db()->prepare("SELECT COUNT(*) FROM projects WHERE id IN ($holders) AND manager_id=?");$st->execute([...$ids,$managerId]);if((int)$st->fetchColumn()!==count($ids))throw new RuntimeException('Executives can only be assigned to projects owned by the selected Project Manager.');}}else{$managerId=0;if($ids){$holders=implode(',',array_fill(0,count($ids),'?'));$st=db()->prepare("SELECT COUNT(*) FROM projects WHERE id IN ($holders)");$st->execute($ids);if((int)$st->fetchColumn()!==count($ids))throw new RuntimeException('One or more selected projects no longer exist.');}}
            $_SESSION['staff_wizard']=array_merge($state,['role'=>$role,'reporting_manager_id'=>$managerId,'assigned_project_ids'=>$ids]);redirect('settings.php?wizard=1&step=3'.(!empty($state['id'])?'&edit='.(int)$state['id']:''));
        }
        case 'wizard_save': {
            require_role(['hod']);$state=$_SESSION['staff_wizard']??null;if(!$state)throw new RuntimeException('The onboarding session expired. Start again.');$id=(int)($state['id']??0);$role=$state['role']??'';if(!in_array($role,['pm','exec'],true))throw new RuntimeException('Invalid staff role.');$accountStatus=post_string('account_status',30);if(!in_array($accountStatus,['active','pending_activation','inactive'],true))throw new RuntimeException('Invalid account status.');$remarks=post_string('admin_remarks',10000);$pdo=db();$pdo->beginTransaction();
            if($id){$st=$pdo->prepare('SELECT * FROM users WHERE id=? FOR UPDATE');$st->execute([$id]);$existing=$st->fetch();if(!$existing||$existing['role']==='hod')throw new RuntimeException('The HOD administrator account cannot be modified here.');if($existing['role']!==$role)throw new RuntimeException('An existing account role cannot be changed here. Create a separate account or reassign the staff responsibilities first.');$passwordHash=$existing['password_hash'];$mustChangePassword=(int)$existing['must_change_password'];$needsTemp=$accountStatus==='active'&&$existing['account_status']!=='active';if($needsTemp){$temp=random_temp_password();$passwordHash=password_hash($temp,PASSWORD_DEFAULT);$mustChangePassword=1;}elseif($accountStatus!=='active'){$temp=null;}
              $pdo->prepare('UPDATE users SET staff_id=?,full_name=?,email=?,phone=?,designation=?,department=?,employment_start_date=?,role=?,reporting_manager_id=?,account_status=?,password_hash=?,must_change_password=?,admin_remarks=? WHERE id=?')->execute([$state['staff_id'],$state['full_name'],$state['email'],$state['phone']?:null,$state['designation'],$state['department'],$state['employment_start_date']?:null,$role,$role==='exec'?(int)$state['reporting_manager_id']:null,$accountStatus,$passwordHash,$mustChangePassword,$remarks,$id]);$userId=$id;
            }else{$temp=$accountStatus==='active'?random_temp_password():null;$passwordHash=password_hash($temp??random_temp_password(),PASSWORD_DEFAULT);$mustChangePassword=1;$pdo->prepare('INSERT INTO users(staff_id,full_name,email,phone,designation,department,employment_start_date,role,reporting_manager_id,account_status,password_hash,must_change_password,admin_remarks,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$state['staff_id'],$state['full_name'],$state['email'],$state['phone']?:null,$state['designation'],$state['department'],$state['employment_start_date']?:null,$role,$role==='exec'?(int)$state['reporting_manager_id']:null,$accountStatus,$passwordHash,$mustChangePassword,$remarks,$user['id']]);$userId=(int)$pdo->lastInsertId();}
            // Apply PM/PE project assignments atomically and avoid leaving projects or staff orphaned.
            $ids=array_values(array_unique(array_map('intval',$state['assigned_project_ids']??[])));
            if($role==='pm'){
                $st=$pdo->prepare('SELECT id FROM projects WHERE manager_id=?');$st->execute([$userId]);$oldIds=array_map('intval',$st->fetchAll(PDO::FETCH_COLUMN));
                $removed=array_values(array_diff($oldIds,$ids));
                foreach($removed as $removedProject){$check=$pdo->prepare('SELECT COUNT(*) FROM project_executives WHERE project_id=?');$check->execute([$removedProject]);if((int)$check->fetchColumn()>0)throw new RuntimeException('A project being removed from this Project Manager still has assigned Executives. Reassign those staff first in User Management.');}
                foreach($ids as $assignedProject){$check=$pdo->prepare('SELECT manager_id FROM projects WHERE id=?');$check->execute([$assignedProject]);$oldManager=$check->fetchColumn();if($oldManager===false)throw new RuntimeException('One of the selected projects no longer exists.');if($oldManager!==null&&(int)$oldManager!==$userId){$count=$pdo->prepare('SELECT COUNT(*) FROM project_executives WHERE project_id=?');$count->execute([$assignedProject]);if((int)$count->fetchColumn()>0)throw new RuntimeException('A selected project belongs to another Project Manager and still has assigned Executives. Reassign those staff first.');}}
                if($removed){$holders=implode(',',array_fill(0,count($removed),'?'));$pdo->prepare("UPDATE projects SET manager_id=NULL WHERE id IN ($holders) AND manager_id=?")->execute([...$removed,$userId]);}
                if($ids){$holders=implode(',',array_fill(0,count($ids),'?'));$pdo->prepare("UPDATE projects SET manager_id=? WHERE id IN ($holders)")->execute([$userId,...$ids]);}
            } else {
                $oldSt=$pdo->prepare('SELECT project_id FROM project_executives WHERE user_id=?');$oldSt->execute([$userId]);$oldIds=array_map('intval',$oldSt->fetchAll(PDO::FETCH_COLUMN));$removed=array_values(array_diff($oldIds,$ids));
                if($removed){$holders=implode(',',array_fill(0,count($removed),'?'));$check=$pdo->prepare("SELECT COUNT(*) FROM milestones WHERE owner_id=? AND project_id IN ($holders) AND status NOT IN ('Completed','On Hold')");$check->execute([$userId,...$removed]);if((int)$check->fetchColumn()>0)throw new RuntimeException('This Executive still owns active milestones in a project being removed. Reassign those milestones before changing project access.');$check=$pdo->prepare("SELECT COUNT(*) FROM issues WHERE owner_id=? AND project_id IN ($holders) AND status NOT IN ('Resolved','Closed')");$check->execute([$userId,...$removed]);if((int)$check->fetchColumn()>0)throw new RuntimeException('This Executive still owns open issues in a project being removed. Reassign those issues before changing project access.');}
                $pdo->prepare('DELETE FROM project_executives WHERE user_id=?')->execute([$userId]);
                if($ids){$insert=$pdo->prepare('INSERT INTO project_executives(project_id,user_id,assigned_by) VALUES(?,?,?)');foreach($ids as $projectId){$st=$pdo->prepare('SELECT id FROM projects WHERE id=? AND manager_id=?');$st->execute([$projectId,(int)$state['reporting_manager_id']]);if(!$st->fetchColumn())throw new RuntimeException('A selected Executive project no longer belongs to the reporting Project Manager.');$insert->execute([$projectId,$userId,$user['id']]);}}
            }
            $pdo->commit();unset($_SESSION['staff_wizard']);log_activity($id?'Updated staff account':'Created staff account',($id?'Updated ':'Created ').$state['full_name'].' as '.role_label($role).'.',null,'Settings');
            if($temp??null){flash('success','Staff account saved. One-time temporary password for '.$state['full_name'].': '.$temp.' — provide this securely to the employee.');}
            else flash('success','Staff account saved with status '.ucwords(str_replace('_',' ',$accountStatus)).'.');
            redirect('settings.php?tab=users');
        }
        case 'reset_staff_password': {
            require_role(['hod']);$staffId=(int)($_POST['staff_id']??0);$st=db()->prepare("SELECT id,full_name,account_status,role FROM users WHERE id=? AND role IN ('pm','exec')");$st->execute([$staffId]);$target=$st->fetch();if(!$target)throw new RuntimeException('Staff account not found.');if($target['account_status']!=='active')throw new RuntimeException('Activate the account before resetting its password.');$temp=random_temp_password();db()->prepare('UPDATE users SET password_hash=?,must_change_password=1 WHERE id=?')->execute([password_hash($temp,PASSWORD_DEFAULT),$staffId]);log_activity('Reset staff password','Generated a new temporary password for '.$target['full_name'].'.',null,'Settings');flash('success','Temporary password for '.$target['full_name'].': '.$temp.' — provide this securely to the employee.');redirect('settings.php?tab=users');
        }
        case 'mark_all_notifications': {
            db()->prepare('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL')->execute([$user['id']]);flash('success','All notifications marked as read.');redirect('dashboard.php');
        }
        case 'open_notification': {
            $id=(int)($_POST['notification_id']??0);$st=db()->prepare('SELECT * FROM notifications WHERE id=? AND user_id=?');$st->execute([$id,$user['id']]);$n=$st->fetch();if(!$n)throw new RuntimeException('Notification not found.');db()->prepare('UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=?')->execute([$id]);$target=(string)$n['target_page'];$allowed=['dashboard.php','projects.php','milestones.php','progress.php','issues.php','project_control.php','documents.php','settings.php'];if(in_array($target,$allowed,true))redirect($target);if(str_starts_with($target,'project_control.php?')){$query=[];parse_str((string)parse_url($target,PHP_URL_QUERY),$query);$controlTab=(string)($query['tab']??'overview');$controlProject=(int)($query['project_id']??0);if(in_array($controlTab,['overview','issues','actions','risks','decisions','communications'],true)&&count(array_diff(array_keys($query),['tab','project_id']))===0&&(!$controlProject||can_access_project($controlProject)))redirect('project_control.php?tab='.$controlTab.($controlProject?'&project_id='.$controlProject:''));}if(str_starts_with($target,'documents.php?')){$query=[];parse_str((string)parse_url($target,PHP_URL_QUERY),$query);$targetProjectId=(int)($query['project_id']??0);$targetFolderId=(int)($query['folder_id']??0);if($targetProjectId>0&&count(array_diff(array_keys($query),['project_id','folder_id']))===0&&can_access_project($targetProjectId)){if($targetFolderId>0){$folderCheck=db()->prepare('SELECT id FROM document_folders WHERE id=? AND project_id=? LIMIT 1');$folderCheck->execute([$targetFolderId,$targetProjectId]);if(!$folderCheck->fetchColumn())$targetFolderId=0;}redirect('documents.php?project_id='.$targetProjectId.'&folder_id='.$targetFolderId);}}redirect('dashboard.php');
        }
        default: throw new RuntimeException('Unknown action.');
    }
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('e-SPRINT action error: '.$e->getMessage());
    flash('error',$e instanceof RuntimeException ? $e->getMessage() : 'The action could not be completed. Check the entered information and try again.');
    $allowedPages=['dashboard.php','projects.php','milestones.php','progress.php','issues.php','project_control.php','documents.php','settings.php','change_password.php'];
    $candidate=(string)($_POST['return_to']??$_SERVER['HTTP_REFERER']??'');
    $path=parse_url($candidate,PHP_URL_PATH);$page=$path?basename($path):'';$query=parse_url($candidate,PHP_URL_QUERY)?:'';
    if(!in_array($page,$allowedPages,true)||($query!==''&&!preg_match('/^[a-zA-Z0-9_\-\.=&%]+$/',$query)))$back='dashboard.php';
    else $back=$page.($query!==''?'?'.$query:'');
    redirect($back);
}
