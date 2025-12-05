<?php
require_once 'db.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Testing Time-off Request Insertion</h2>";

try {
    // Start a session for testing
    session_start();
    
    // Set a test supervisor ID (you may need to change this to a valid supervisor ID)
    $_SESSION['supervisor_id'] = 1;
    $supervisor_id = $_SESSION['supervisor_id'];
    
    if (!$supervisor_id) {
        throw new Exception("No supervisor ID in session");
    }
    
    echo "<p>Using supervisor ID: $supervisor_id</p>";
    
    // Get the first application assigned to this supervisor
    $appQuery = $conn->prepare("SELECT id FROM applications WHERE supervisor_id = ? LIMIT 1");
    $appQuery->bind_param('i', $supervisor_id);
    $appQuery->execute();
    $appResult = $appQuery->get_result();
    
    if ($appResult->num_rows === 0) {
        throw new Exception("No applications found for this supervisor");
    }
    
    $appRow = $appResult->fetch_assoc();
    $application_id = $appRow['id'];
    
    echo "<p>Found application ID: $application_id</p>";
    
    // Test data
    $testData = [
        'application_id' => $application_id,
        'supervisor_id' => $supervisor_id,
        'start_date' => date('Y-m-d'),
        'end_date' => date('Y-m-d', strtotime('+1 day')),
        'reason' => 'Test time-off request',
        'status' => 'pending'
    ];
    
    // Insert test record
    $stmt = $conn->prepare("INSERT INTO time_off_requests 
        (application_id, supervisor_id, start_date, end_date, reason, status) 
        VALUES (?, ?, ?, ?, ?, ?)");
        
    $stmt->bind_param('iissss', 
        $testData['application_id'],
        $testData['supervisor_id'],
        $testData['start_date'],
        $testData['end_date'],
        $testData['reason'],
        $testData['status']
    );
    
    if ($stmt->execute()) {
        $lastId = $stmt->insert_id;
        echo "<p style='color:green;'>✓ Successfully inserted test time-off request with ID: $lastId</p>";
        
        // Show the inserted record
        $result = $conn->query("SELECT * FROM time_off_requests WHERE id = $lastId");
        if ($row = $result->fetch_assoc()) {
            echo "<h3>Inserted Record:</h3>";
            echo "<pre>";
            print_r($row);
            echo "</pre>";
        }
        
        // Clean up
        $conn->query("DELETE FROM time_off_requests WHERE id = $lastId");
        echo "<p>Test record has been cleaned up.</p>";
    } else {
        throw new Exception("Failed to insert test record: " . $stmt->error);
    }
    
} catch (Exception $e) {
    echo "<p style='color:red;'>Error: " . $e->getMessage() . "</p>";
    
    // Show any SQL error if available
    if (isset($conn) && $conn->error) {
        echo "<p>SQL Error: " . $conn->error . "</p>";
    }
}

// Show recent time-off requests for debugging
$recent = $conn->query("SELECT * FROM time_off_requests ORDER BY created_at DESC LIMIT 5");
if ($recent->num_rows > 0) {
    echo "<h3>Recent Time-off Requests:</h3>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>
            <tr><th>ID</th><th>Application ID</th><th>Supervisor ID</th><th>Start Date</th><th>End Date</th><th>Status</th></tr>";
    while ($row = $recent->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['application_id'] . "</td>";
        echo "<td>" . $row['supervisor_id'] . "</td>";
        echo "<td>" . $row['start_date'] . "</td>";
        echo "<td>" . $row['end_date'] . "</td>";
        echo "<td>" . $row['status'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No time-off requests found in the database.</p>";
}

$conn->close();
?>
