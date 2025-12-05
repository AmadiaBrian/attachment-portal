<?php
require_once '../db.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Assigning Applications to Supervisors</h2>";

try {
    // Start transaction
    $conn->begin_transaction();
    
    // Get all approved applications that aren't assigned to a supervisor
    $query = "UPDATE applications a 
              INNER JOIN (
                  SELECT s.id as supervisor_id, s.course, 
                         @row_number:=IF(@current_course = s.course, @row_number + 1, 1) as rn,
                         @current_course := s.course
                  FROM supervisors s, (SELECT @row_number:=0, @current_course:='') as t
                  ORDER BY s.course, s.id
              ) s ON a.course = s.course
              SET a.supervisor_id = s.supervisor_id
              WHERE a.status = 'approved' 
              AND a.supervisor_id IS NULL";
    
    $result = $conn->query($query);
    
    if ($result === false) {
        throw new Exception("Error assigning applications: " . $conn->error);
    }
    
    $affected = $conn->affected_rows;
    
    // Commit transaction
    $conn->commit();
    
    echo "<p style='color:green;'>✓ Successfully assigned $affected applications to supervisors.</p>";
    
    // Show the assignments
    echo "<h3>Updated Assignments:</h3>";
    $assignments = $conn->query("
        SELECT a.id as app_id, a.course, a.status, a.supervisor_id, s.name as supervisor_name
        FROM applications a
        LEFT JOIN supervisors s ON a.supervisor_id = s.id
        WHERE a.status = 'approved'
        ORDER BY a.course, a.id
    ");
    
    if ($assignments->num_rows > 0) {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>
                <tr>
                    <th>App ID</th>
                    <th>Course</th>
                    <th>Status</th>
                    <th>Supervisor ID</th>
                    <th>Supervisor Name</th>
                </tr>";
        
        while ($row = $assignments->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['app_id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['course']) . "</td>";
            echo "<td>" . $row['status'] . "</td>";
            echo "<td>" . ($row['supervisor_id'] ?: 'Not assigned') . "</td>";
            echo "<td>" . htmlspecialchars($row['supervisor_name'] ?? 'N/A') . "</td>";
            echo "</tr>";
        }
        
        echo "</table>";
    }
    
} catch (Exception $e) {
    // Rollback transaction on error
    if (isset($conn)) {
        $conn->rollback();
    }
    echo "<p style='color:red;'>Error: " . $e->getMessage() . "</p>";
    
    if (isset($conn) && $conn->error) {
        echo "<p>SQL Error: " . $conn->error . "</p>";
    }
}

$conn->close();

// Add a link to test time-off requests
echo "<p><a href='test_timeoff_insert.php' class='btn btn-primary mt-3'>Test Time-off Request</a></p>";
?>
