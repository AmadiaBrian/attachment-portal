<?php
session_start();
include 'db.php';

// Ensure user is logged in
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$userId = $_SESSION['user'];

// First, retrieve the user's passport filename to delete the file
$query = $conn->prepare("SELECT passport FROM users WHERE id = ?");
$query->bind_param("i", $userId);
$query->execute();
$query->bind_result($passport);
$query->fetch();
$query->close();

// Delete passport file if it exists
if (!empty($passport)) {
    $passportPath = "uploads/passports/" . $passport;
    if (file_exists($passportPath)) {
        unlink($passportPath); // Delete file
    }
}

// Delete user from database
$delete = $conn->prepare("DELETE FROM users WHERE id = ?");
$delete->bind_param("i", $userId);

if ($delete->execute()) {
    // Clear session and redirect
    session_unset();
    session_destroy();
    header("Location: goodbye.php"); // You can create this page to confirm deletion
    exit();
} else {
    echo "Error deleting account. Please try again.";
}
?>
