<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    exit("Access denied.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'])) {
    $userId = (int) $_POST['user_id'];
    $now = date('Y-m-d H:i:s');

    // Soft delete the user
    $stmt = $conn->prepare("UPDATE users SET deleted_at = ? WHERE id = ?");
    $stmt->bind_param("si", $now, $userId);

    if ($stmt->execute()) {
        echo "User account soft-deleted.";
    } else {
        echo "Failed to delete user.";
    }
} else {
    echo "Invalid request.";
}
?>
