<?php
require __DIR__.'/includes/bootstrap.php';
require __DIR__.'/includes/project_lifecycle.php';
$user=require_login();
$module=(string)($_GET['module']??'overview');
$projects=visible_projects();
$requestedProjectId=(int)($_GET['project_id']??0);
$folderContext=isset($_GET['folder_context'])&&(string)$_GET['folder_context']==='1';
$requestedFolderId=(int)($_GET['folder_id']??0);
if($requestedProjectId>0){
    $projects=array_values(array_filter($projects,static fn($project)=>(int)$project['id']===$requestedProjectId));
    if(!$projects){http_response_code(404);exit('Project not found or access denied.');}
}
$ids=array_map('intval',array_column($projects,'id'));
$in=$ids?implode(',',array_fill(0,count($ids),'?')):'0';
$rows=[];
$filename='esprint-export.csv';

switch($module){
    case 'projects':
        $filename='esprint-projects.csv';
        $rows=[['Project code','Project name','Client','Project manager','Start date','Kick-off date','Target end date','Progress','Schedule status','Priority','Status']];
        foreach($projects as $project){
            $rows[]=[$project['project_code'],$project['project_name'],$project['client'],$project['manager_name'],$project['start_date'],$project['kickoff_date']??'',$project['end_date'],$project['progress'],$project['schedule_status']??'Not Generated',$project['priority'],$project['status']];
        }
        break;

    case 'progress':
        $filename='esprint-project-scope-progress-and-gantt.csv';
        $rows=[[
            'Record type','Project code','Project','Client','Schedule status','Baseline version',
            'Phase','Main scope','Task / deliverable','Parent item','Owner',
            'Planned start','Planned finish','Baseline start','Baseline finish','Actual start','Actual finish',
            'Duration (working days)','Weight within parent (%)','Approved completion (%)','Claimed completion (%)',
            'Status','Predecessor','Submitted by','Submitted at','Submission status','Remarks / evidence'
        ]];
        foreach($projects as $project){
            $projectId=(int)$project['id'];
            $baselineQuery=db()->prepare('SELECT * FROM project_schedule_baselines WHERE project_id=? AND is_current=1 ORDER BY version_no DESC LIMIT 1');
            $baselineQuery->execute([$projectId]);
            $baseline=$baselineQuery->fetch()?:null;
            $baselineItems=[];
            if($baseline){
                $baselineItemQuery=db()->prepare('SELECT * FROM project_schedule_baseline_items WHERE baseline_id=?');
                $baselineItemQuery->execute([(int)$baseline['id']]);
                foreach($baselineItemQuery->fetchAll() as $snapshot){
                    $baselineItems[$snapshot['source_type'].':'.(int)$snapshot['source_id']]=$snapshot;
                }
            }
            $phaseQuery=db()->prepare('SELECT * FROM project_phases WHERE project_id=? ORDER BY sequence_no,id');
            $phaseQuery->execute([$projectId]);
            $phases=$phaseQuery->fetchAll();
            $phaseNames=[];
            foreach($phases as $phase){
                $phaseId=(int)$phase['id'];
                $phaseNames[$phaseId]=$phase['phase_name'];
                $snapshot=$baselineItems['phase:'.$phaseId]??null;
                $rows[]=[
                    'Phase',$project['project_code'],$project['project_name'],$project['client'],$project['schedule_status']??'Not Generated',$baseline['version_no']??'',
                    $phase['phase_name'],'','','','',
                    $phase['planned_start_date'],$phase['planned_end_date'],$snapshot['planned_start_date']??'',$snapshot['planned_end_date']??'',
                    $phase['actual_start_date']??'',$phase['actual_end_date']??'',
                    '',$phase['weight_percent'],$phase['progress_percent'],'',lifecycle_display_status($phase),'','','','',''
                ];
            }

            $itemQuery=db()->prepare("SELECT w.*,u.full_name AS owner_name,d.predecessor_work_item_id,pred.item_name AS predecessor_name FROM project_work_items w LEFT JOIN users u ON u.id=w.owner_id LEFT JOIN project_work_item_dependencies d ON d.work_item_id=w.id LEFT JOIN project_work_items pred ON pred.id=d.predecessor_work_item_id WHERE w.project_id=? ORDER BY w.phase_id,CASE WHEN w.item_type='scope' THEN 0 ELSE 1 END,w.parent_id,w.sequence_no,w.id");
            $itemQuery->execute([$projectId]);
            $items=$itemQuery->fetchAll();
            $scopeNames=[];
            foreach($items as $item){if($item['item_type']==='scope')$scopeNames[(int)$item['id']]=$item['item_name'];}
            foreach($items as $item){
                $itemId=(int)$item['id'];
                $isScope=$item['item_type']==='scope';
                $scopeName=$isScope?$item['item_name']:($scopeNames[(int)$item['parent_id']]??'');
                $snapshot=$baselineItems['work_item:'.$itemId]??null;
                $rows[]=[
                    $isScope?'Main scope':'Task / deliverable',$project['project_code'],$project['project_name'],$project['client'],$project['schedule_status']??'Not Generated',$baseline['version_no']??'',
                    $phaseNames[(int)$item['phase_id']]??'', $isScope?$item['item_name']:$scopeName, $isScope?'':$item['item_name'],
                    $isScope?'':$scopeName,$item['owner_name']??'Unassigned',
                    $item['planned_start_date'],$item['planned_end_date'],$snapshot['planned_start_date']??'',$snapshot['planned_end_date']??'',
                    $item['actual_start_date']??'',$item['actual_end_date']??'',$item['duration_days'],$item['weight_percent'],$item['progress_percent'],'',
                    lifecycle_display_status($item),$item['predecessor_name']??'','','','',''
                ];
            }

            $scopeSubmissionQuery=db()->prepare("SELECT s.*,w.item_name AS task_name,ph.phase_name,u.full_name AS submitter_name FROM project_scope_progress_submissions s JOIN project_work_items w ON w.id=s.work_item_id JOIN project_phases ph ON ph.id=w.phase_id JOIN users u ON u.id=s.submitted_by WHERE s.project_id=? ORDER BY s.submitted_at");
            $scopeSubmissionQuery->execute([$projectId]);
            foreach($scopeSubmissionQuery->fetchAll() as $submission){
                $rows[]=[
                    'Task progress submission',$project['project_code'],$project['project_name'],$project['client'],$project['schedule_status']??'Not Generated',$baseline['version_no']??'',
                    $submission['phase_name'],'',$submission['task_name'],'',$submission['submitter_name'],
                    '','','','','','','','','',$submission['completion_percent'],'','',$submission['submitter_name'],$submission['submitted_at'],
                    $submission['status'],trim($submission['remarks'].($submission['evidence_reference']?' | Evidence: '.$submission['evidence_reference']:''))
                ];
            }

            // Preserve pre-lifecycle progress history in the same export for audit continuity.
            $legacyQuery=db()->prepare('SELECT pu.*,u.full_name AS submitter_name FROM progress_updates pu JOIN users u ON u.id=pu.submitted_by WHERE pu.project_id=? ORDER BY pu.created_at');
            $legacyQuery->execute([$projectId]);
            foreach($legacyQuery->fetchAll() as $legacy){
                $rows[]=[
                    'Legacy progress history',$project['project_code'],$project['project_name'],$project['client'],$project['schedule_status']??'Not Generated',$baseline['version_no']??'',
                    '','','','',$legacy['submitter_name'],
                    '','','','','','','','','',$legacy['delta_percent'],$legacy['status'],'',$legacy['submitter_name'],$legacy['created_at'],$legacy['status'],$legacy['remarks']
                ];
            }
        }
        break;

    case 'documents':
        $filename=$requestedProjectId>0?'esprint-project-documents-'.$requestedProjectId.'.csv':'esprint-documents.csv';
        $rows=[['Document name','Project','Folder','Original file','Category','Notes','Uploaded by','Date','File size']];
        $sql="SELECT d.*,p.project_name,u.full_name,df.folder_name FROM documents d JOIN projects p ON p.id=d.project_id JOIN users u ON u.id=d.uploaded_by LEFT JOIN document_folders df ON df.id=d.folder_id WHERE d.project_id IN ($in)";
        $params=$ids;
        if($folderContext){
            if($requestedProjectId<=0) throw new RuntimeException('Select a project before exporting a specific document folder.');
            if($requestedFolderId>0){$check=db()->prepare('SELECT id FROM document_folders WHERE id=? AND project_id=?');$check->execute([$requestedFolderId,$requestedProjectId]);if(!$check->fetchColumn())throw new RuntimeException('The selected document subfolder was not found.');}
            $sql.=' AND d.folder_id <=> ?';
            $params[]=$requestedFolderId>0?$requestedFolderId:null;
            $filename='esprint-project-'.$requestedProjectId.'-folder-'.$requestedFolderId.'-documents.csv';
        }
        $sql.=' ORDER BY d.created_at DESC,d.id DESC';
        $st=db()->prepare($sql);
        $st->execute($params);
        foreach($st as $r)$rows[]=[$r['display_name'],$r['project_name'],$r['folder_name']?:'Project root',$r['original_filename'],$r['category'],$r['notes'],$r['full_name'],$r['created_at'],$r['file_size']];
        break;

    default:
        $filename='esprint-portfolio-overview.csv';
        $rows=[['Project code','Project','Client','Status','Progress','Project manager','Kick-off date','Target end date','Schedule status']];
        foreach($projects as $project)$rows[]=[$project['project_code'],$project['project_name'],$project['client'],$project['status'],$project['progress'],$project['manager_name'],$project['kickoff_date']??'',$project['end_date'],$project['schedule_status']??'Not Generated'];
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
$out=fopen('php://output','w');
fwrite($out,"\xEF\xBB\xBF");
foreach($rows as $row)fputcsv($out,$row);
fclose($out);
exit;
