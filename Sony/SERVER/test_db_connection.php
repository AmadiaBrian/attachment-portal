<?php
// Test database connection and table creation
require_once 'db.php';

echo "<h2>Testing Database Connection</h2>";

// Test connection
if ($conn->connect_error) {
    die("<p style='color:red;'>Connection failed: " . $conn->connect_error . "</p>");
} else {
    echo "<p style='color:green;'>✓ Successfully connected to database: " . $db . "</p>";
}

// Check if table exists
$table = 'time_off_requests';
$result = $conn->query("SHOW TABLES LIKE '$table'");

if ($result->num_rows > 0) {
    echo "<p style='color:green;'>✓ Table '$table' exists</p>";
    
    // Show table structure
    echo "<h3>Table Structure:</h3>";
    $result = $conn->query("DESCRIBE $table");
    if ($result) {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>
                <tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['Field'] . "</td>";
            echo "<td>" . $row['Type'] . "</td>";
            echo "<td>" . $row['Null'] . "</td>";
            echo "<td>" . $row['Key'] . "</td>";
            echo "<td>" . $row['Default'] . "</td>";
            echo "<td>" . $row['Extra'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // Get a valid application_id
    $appResult = $conn->query("SELECT id FROM applications LIMIT 1");
    if ($appResult->num_rows === 0) {
        die("<p style='color:red;'>No applications found in the database. Please add an application first.</p>");
    }
    
    $appRow = $appResult->fetch_assoc();
    $validAppId = $appRow['id'];
    
    // Test insert with valid application_id
    $testData = [
        'application_id' => $validAppId,
        'supervisor_id' => 1,  // Assuming supervisor with ID 1 exists
        'start_date' => date('Y-m-d'),
        'end_date' => date('Y-m-d', strtotime('+1 day')),
        'reason' => 'Test reason',
        'status' => 'pending'
    ];
    
    echo "<p>Attempting to insert test record with application_id: $validAppId</p>";
    
    $stmt = $conn->prepare("INSERT INTO $table (application_id, supervisor_id, start_date, end_date, reason, status) VALUES (?, ?, ?, ?, ?, ?)");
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
        echo "<p style='color:green;'>✓ Successfully inserted test record with ID: $lastId</p>";
        
        // Clean up
        $conn->query("DELETE FROM $table WHERE id = $lastId");
    } else {
        echo "<p style='color:red;'>✗ Failed to insert test record: " . $stmt->error . "</p>";
    }
    
} else {
    echo "<p style='color:red;'>✗ Table '$table' does not exist</p>";
    
    // Try to create the table
    $sql = "CREATE TABLE IF NOT EXISTS `time_off_requests` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `application_id` int(11) NOT NULL,
        `supervisor_id` int(11) NOT NULL,
        `start_date` date NOT NULL,
        `end_date` date NOT NULL,
        `reason` text NOT NULL,
        `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `application_id` (`application_id`),
        KEY `supervisor_id` (`supervisor_id`),
        CONSTRAINT `time_off_requests_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
        CONSTRAINT `time_off_requests_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `supervisors` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    
    if ($conn->multi_query($sql) === TRUE) {
        echo "<p style='color:green;'>✓ Successfully created table '$table'</p>";
    } else {
        echo "<p style='color:red;'>✗ Failed to create table: " . $conn->error . "</p>";
    }
}

// Close connection
$conn->close();
?>
