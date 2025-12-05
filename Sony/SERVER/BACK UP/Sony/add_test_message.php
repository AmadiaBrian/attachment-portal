<?php
session_start();
require_once 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    echo "Please log in first.";
    exit();
}

$user_id = $_SESSION['user'];

// Add a test message
$stmt = $conn->prepare("INSERT INTO messages (user_id, message, status) VALUES (?, ?, 'unread')");
$test_message = "This is a test message to demonstrate the delete functionality. You can delete this message using the red trash button.";
$stmt->bind_param("is", $user_id, $test_message);

if ($stmt->execute()) {
    echo "Test message added successfully!<br>";
    echo "Go back to your dashboard to see the delete button.<br>";
    echo "<a href='dashboard.php'>Go to Dashboard</a> | <a href='intern.php'>Go to Intern Dashboard</a>";
} else {
    echo "Error adding test message: " . $stmt->error;
}

$stmt->close();
$conn->close();
?> 