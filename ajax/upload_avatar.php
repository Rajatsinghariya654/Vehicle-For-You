<?php
/**
 * ajax/upload_avatar.php
 * Lets a logged-in user upload/replace their profile picture.
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Csrf.php';
Csrf::verify();

if (empty($_SESSION['user_id'])) {
    echo json_encode(['error' => 'not_logged_in', 'message' => 'Please log in.']);
    exit;
}

$file = $_FILES['avatar'] ?? null;

if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Please choose an image to upload.']);
    exit;
}

if ($file['size'] > 3 * 1024 * 1024) {
    echo json_encode(['error' => 'Image must be under 3MB.']);
    exit;
}

if (!is_uploaded_file($file['tmp_name'])) {
    echo json_encode(['error' => 'Upload failed. Please try again.']);
    exit;
}

// Real content-type sniffing (never trust the browser-supplied MIME type)
$allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$realMime = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
if ($finfo) finfo_close($finfo);

if (!$realMime || !isset($allowedMimes[$realMime])) {
    echo json_encode(['error' => 'Please upload a JPG, PNG, or WebP image.']);
    exit;
}
if (@getimagesize($file['tmp_name']) === false) {
    echo json_encode(['error' => 'That file doesn\'t look like a valid image.']);
    exit;
}

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$uploadDir = __DIR__ . '/../assets/uploads/avatars/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$ext = $allowedMimes[$realMime];
$filename = 'user' . $userId . '-' . uniqid() . '.' . $ext;
$dest = $uploadDir . $filename;

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    echo json_encode(['error' => 'Could not save the image. Please try again.']);
    exit;
}
chmod($dest, 0644);

$newPath = 'assets/uploads/avatars/' . $filename;

// Remove the old avatar file (if any) to avoid piling up orphaned uploads
$oldStmt = $pdo->prepare("SELECT profile_pic FROM users WHERE id = :id");
$oldStmt->execute(['id' => $userId]);
$oldPath = $oldStmt->fetchColumn();
if ($oldPath && file_exists(__DIR__ . '/../' . $oldPath)) {
    @unlink(__DIR__ . '/../' . $oldPath);
}

$pdo->prepare("UPDATE users SET profile_pic = :path WHERE id = :id")
    ->execute(['path' => $newPath, 'id' => $userId]);

$_SESSION['user_avatar'] = $newPath;

echo json_encode(['success' => true, 'path' => $newPath]);
