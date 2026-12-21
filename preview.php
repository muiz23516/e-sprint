<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$id = max(0, (int)($_GET['id'] ?? 0));
$stmt = db()->prepare('SELECT id, project_id, original_filename, relative_path, file_size FROM documents WHERE id=? LIMIT 1');
$stmt->execute([$id]);
$document = $stmt->fetch();
if (!$document) {
    http_response_code(404);
    exit('Document not found.');
}
require_project_access((int)$document['project_id']);

$extension = strtolower(pathinfo((string)$document['original_filename'], PATHINFO_EXTENSION));
$inlineTypes = [
    'pdf' => 'application/pdf',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'txt' => 'text/plain; charset=UTF-8',
    'csv' => 'text/plain; charset=UTF-8',
];
if (!isset($inlineTypes[$extension])) {
    http_response_code(415);
    exit('This file type cannot be displayed in the browser preview. Please download the document.');
}

$storageRoot = realpath(__DIR__ . '/storage/uploads');
$path = realpath(__DIR__ . '/' . ltrim((string)$document['relative_path'], '/'));
if (!$storageRoot || !$path || !str_starts_with($path, $storageRoot . DIRECTORY_SEPARATOR) || !is_file($path)) {
    http_response_code(404);
    exit('Stored file is missing.');
}

$filename = str_replace(["\r", "\n", "\0"], '', basename((string)$document['original_filename']));
$ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'document';
header('Content-Type: ' . $inlineTypes[$extension]);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: private, no-store, max-age=0');
readfile($path);
exit;
