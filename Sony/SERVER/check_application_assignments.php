<?php
require_once 'db.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Application Assignments</h2>";

try {
    // Get all applications with their assigned supervisors
    $query = "SELECT 
                a.id as application_id,
                u.name as student_name,
                a.course,
                a.status,
                a.supervisor_id,
                s.name as supervisor_name
              FROM applications a
              LEFT JOIN users u ON a.user_id = u.id
              LEFT JOIN supervisors s ON a.supervisor_id = s.id
              ORDER BY a.status, a.id";
    
    $result = $conn->query($query);
    
    if ($result->num_rows > 0) {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>
                <tr>
                    <th>App ID</th>
                    <th>Student</th>
                    <th>Course</th>
                    <th>Status</th>
                    <th>Supervisor ID</th>
                    <th>Supervisor Name</th>
                </tr>";
        
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['application_id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['student_name'] ?? 'N/A') . "</td>";
            echo "<td>" . htmlspecialchars($row['course']) . "</td>";
            echo "<td>" . $row['status'] . "</td>";
            echo "<td>" . ($row['supervisor_id'] ?: 'Not assigned') . "</td>";
            echo "<td>" . htmlspecialchars($row['supervisor_name'] ?? 'N/A') . "</td>";
            echo "</tr>";
        }
        
        echo "</table>";
    } else {
        echo "<p>No applications found in the database.</p>";
    }
    
    // Show all supervisors
    echo "<h2>All Supervisors</h2>";
    $supervisors = $conn->query("SELECT id, name, email, course FROM supervisors");
    
    if ($supervisors->num_rows > 0) {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Course</th>
                </tr>";
        
        while ($sup = $supervisors->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $sup['id'] . "</td>";
            echo "<td>" . htmlspecialchars($sup['name']) . "</td>";
            echo "<td>" . htmlspecialchars($sup['email']) . "</td>";
            echo "<td>" . htmlspecialchars($sup['course']) . "</td>";
            echo "</tr>";
        }
        
        echo "</table>";
    } else {
        echo "<p>No supervisors found in the database.</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color:red;'>Error: " . $e->getMessage() . "</p>";
    
    if (isset($conn) && $conn->error) {
        echo "<p>SQL Error: " . $conn->error . "</p>";
    }
}

$conn->close();
?>
