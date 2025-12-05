<?php
session_start();
require_once 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    echo "Please log in first.";
    exit();
}

$user_id = $_SESSION['user'];

// Check existing messages
$stmt = $conn->prepare("SELECT id, message, status, created_at FROM messages WHERE user_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

echo "<h3>Your Messages (User ID: $user_id)</h3>";

if ($result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Message</th><th>Status</th><th>Created At</th></tr>";
    
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['message']) . "</td>";
        echo "<td>" . $row['status'] . "</td>";
        echo "<td>" . $row['created_at'] . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    echo "<br><strong>You should see delete buttons on your dashboard now!</strong>";
} else {
    echo "<p>No messages found for this user.</p>";
    echo "<p><a href='add_test_message.php'>Add a test message</a></p>";
}

$stmt->close();
$conn->close();

echo "<br><br><a href='dashboard.php'>Go to Dashboard</a> | <a href='intern.php'>Go to Intern Dashboard</a>";
?> 