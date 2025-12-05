<?php
session_start();
require_once __DIR__ . '/../db.php';

// Check if document ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error'] = 'Invalid document ID';
    header('Location: ../dashbord');
    exit();
}

$doc_id = (int)$_GET['id'];

// Get document details from database
$stmt = $conn->prepare("SELECT * FROM general_forms WHERE id = ?");
$stmt->bind_param("i", $doc_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = 'Document not found';
    header('Location: ../dashbord');
    exit();
}

$document = $result->fetch_assoc();
$file_path = __DIR__ . '/../uploads/' . $document['file_path'];

// Check if file exists
if (!file_exists($file_path)) {
    $_SESSION['error'] = 'File not found on server: ' . basename($file_path);
    header('Location: ../dashbord');
    exit();
}

// Get file info
$file_name = basename($document['file_path']);
$file_size = filesize($file_path);
$file_extension = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));

// Set appropriate content type
$content_types = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'txt' => 'text/plain'
];

$content_type = $content_types[$file_extension] ?? 'application/octet-stream';

// Set headers for download
header('Content-Description: File Transfer');
header('Content-Type: ' . $content_type);
header('Content-Disposition: attachment; filename="' . $file_name . '"');
header('Content-Length: ' . $file_size);
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Expires: 0');

// Store download success in session for the next page load
$_SESSION['download_status'] = 'success';
$_SESSION['download_file'] = $file_name;

// Clear output buffer
if (ob_get_level()) {
    ob_clean();
}

// Read the file and output it to the browser
readfile($file_path);

// Log the download
// You can add logging here if needed

// Don't exit here to allow the redirect to happen after download
// The browser will handle the download first, then the redirect