<?php
// Start session and include database connection
session_start();
require_once 'db.php';

// Include logging functionality
require_once 'logger.php';
app_log_request_start('download.php');

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    app_log_event('auth', 'unauthorized_download_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ], 'WARN');
    header("Location: login.php");
    exit();
}

// Log download attempt
app_log_event('download', 'download_attempt', [
    'user_id' => $_SESSION['user'],
    'file' => $_GET['file'] ?? 'unknown',
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

// Check if file parameter exists
if (!isset($_GET['file']) || !isset($_GET['token'])) {
    header('HTTP/1.0 400 Bad Request');
    die('Invalid request. Missing file or token parameter.');
}

// Sanitize the filename
$filename = basename($_GET['file']);
$token = $_GET['token'];

// Verify the token to prevent unauthorized downloads
$expectedToken = md5('sony_salt_' . $filename);
if (!hash_equals($expectedToken, $token)) {
    header('HTTP/1.0 403 Forbidden');
    die('Invalid token. Access denied.');
}

// Define the base upload directory
$uploadDir = __DIR__ . '/uploads/';
$filePath = $uploadDir . $filename;

// Security check: Ensure the file exists and is within the upload directory
if (!file_exists($filePath) || !is_file($filePath)) {
    header('HTTP/1.0 404 Not Found');
    die('File not found.');
}

// Additional security check to prevent directory traversal
$realBase = realpath($uploadDir);
$realPath = realpath($filePath);

if ($realPath === false || strpos($realPath, $realBase . DIRECTORY_SEPARATOR) !== 0) {
    header('HTTP/1.0 403 Forbidden');
    die('Access denied. Invalid file path.');
}

// Get file info
$fileSize = filesize($filePath);
$mimeType = mime_content_type($filePath);

// Set appropriate headers for download
header('Content-Description: File Transfer');
header('Content-Type: ' . $mimeType);
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . $fileSize);
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Expires: 0');

// Clear output buffer and send the file
ob_clean();
flush();
readfile($filePath);
exit;
?>
