<?php
$edit=(int)($_GET['edit']??0);
$modal=(string)($_GET['modal']??'');
$query='tab=issues';
if($edit>0)$query.='&edit='.$edit;
if(in_array($modal,['new','edit','update'],true))$query.='&modal=issue';
if(isset($_GET['project_id'])&&(int)$_GET['project_id']>0)$query.='&project_id='.(int)$_GET['project_id'];
header('Location: project_control.php?'.$query, true, 302);
exit;
