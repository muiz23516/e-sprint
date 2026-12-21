<?php
require __DIR__.'/includes/bootstrap.php';
$user=require_login();
$id=(int)($_GET['id']??0);
$st=db()->prepare('SELECT * FROM documents WHERE id=?');
$st->execute([$id]);
$d=$st->fetch();
if(!$d){http_response_code(404);exit('Document not found.');}
require_project_access((int)$d['project_id']);
$storageRoot=realpath(__DIR__.'/storage/uploads');
$path=realpath(__DIR__.'/'.ltrim((string)$d['relative_path'],'/'));
if(!$storageRoot||!$path||!str_starts_with($path,$storageRoot.DIRECTORY_SEPARATOR)||!is_file($path)){http_response_code(404);exit('Stored file is missing.');}
$filename=str_replace(["\r","\n","\0"],'',basename((string)$d['original_filename']));
$ascii=preg_replace('/[^A-Za-z0-9._-]/','_', $filename) ?: 'document';
header('Content-Type: '.($d['mime_type']?:'application/octet-stream'));
header('Content-Length: '.filesize($path));
header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8' . "''" . rawurlencode($filename));
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
