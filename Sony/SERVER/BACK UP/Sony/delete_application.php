<?php
session_start();

if (!isset($_SESSION['admin_user'])) {
    header("Location: admin_login.php");
    exit();
}

include 'db.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("Invalid application ID.");
}

$app_id = intval($_GET['id']);

// First, fetch the document and passport filenames to delete the files from the server
$sql = "SELECT document_path, passport FROM applications JOIN users ON applications.user_id = users.id WHERE applications.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $app_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Application not found.");
}

$app = $result->fetch_assoc();

// Delete the application row from database
$deleteSql = "DELETE FROM applications WHERE id = ?";
$deleteStmt = $conn->prepare($deleteSql);
$deleteStmt->bind_param("i", $app_id);

if ($deleteStmt->execute()) {
    // Delete uploaded document file if exists
    if (!empty($app['document_path']) && file_exists('uploads/' . $app['document_path'])) {
        unlink('uploads/' . $app['document_path']);
    }

    // Delete passport file if exists
    if (!empty($app['passport']) && file_exists('uploads/passport/' . $app['passport'])) {
        unlink('uploads/passport/' . $app['passport']);
    }

    header("Location: admin_dashboard.php?deleted=1");
    exit();
} else {
    die("Failed to delete application: " . $conn->error);
}
