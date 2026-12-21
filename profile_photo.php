<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$viewer = require_login(true);

$userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
if (!$userId || $userId < 1) {
    http_response_code(404);
    exit;
}

// Staff may view their own avatar. Only the HOD can view other users' photos.
if ($viewer['role'] !== 'hod' && (int)$viewer['id'] !== (int)$userId) {
    http_response_code(403);
    exit;
}

$stmt = db()->prepare('SELECT profile_photo_path FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$filename = $stmt->fetchColumn();

if (!is_string($filename) || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $filename)) {
    http_response_code(404);
    exit;
}

$directory = realpath(__DIR__ . '/storage/profile_photos');
$filePath = $directory ? realpath($directory . DIRECTORY_SEPARATOR . $filename) : false;
if (!$directory || !$filePath || !is_file($filePath) || strpos($filePath, $directory . DIRECTORY_SEPARATOR) !== 0) {
    http_response_code(404);
    exit;
}

if (!class_exists('finfo')) {
    http_response_code(415);
    exit;
}
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($filePath);
$allowed = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(415);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
header('Content-Disposition: inline; filename="profile-image"');
readfile($filePath);
