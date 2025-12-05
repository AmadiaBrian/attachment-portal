<?php
require_once 'db.php';

echo "<h2>Checking Database References</h2>";

// Check applications
echo "<h3>Available Applications:</h3>";
$result = $conn->query("SELECT id, student_name, status FROM applications LIMIT 10");
if ($result->num_rows > 0) {
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>
            <tr><th>ID</th><th>Student Name</th><th>Status</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['student_name']) . "</td>";
        echo "<td>" . $row['status'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color:red;'>No applications found in the database.</p>";
}

// Check supervisors
echo "<h3>Available Supervisors:</h3>";
$result = $conn->query("SELECT id, name, email FROM supervisors LIMIT 10");
if ($result->num_rows > 0) {
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>
            <tr><th>ID</th><th>Name</th><th>Email</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['name']) . "</td>";
        echo "<td>" . htmlspecialchars($row['email']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color:red;'>No supervisors found in the database.</p>";
}

$conn->close();
?>
