<?php
// Database connection
$host = 'localhost';
$db = 'sony_attachment';
$user = 'root';
$pass = '';

// Create connection
$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to utf8mb4
$conn->set_charset("utf8mb4");

// SQL to drop existing table if exists
$dropTableSQL = "DROP TABLE IF EXISTS `time_off_requests`";

// SQL to create the time_off_requests table
$createTableSQL = "
CREATE TABLE `time_off_requests` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";

// Execute the queries
echo "<h2>Setting up Time-Off System</h2>";

try {
    // Drop existing table
    if ($conn->query($dropTableSQL) === TRUE) {
        echo "<p>✓ Dropped existing time_off_requests table</p>";
    } else {
        throw new Exception("Error dropping table: " . $conn->error);
    }
    
    // Create new table
    if ($conn->query($createTableSQL) === TRUE) {
        echo "<p>✓ Created time_off_requests table successfully</p>";
    } else {
        throw new Exception("Error creating table: " . $conn->error);
    }
    
    // Create log file
    $logFile = 'time_off_debug.log';
    if (file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] Time-off system initialized\n", FILE_APPEND) !== false) {
        echo "<p>✓ Created/Reset log file: $logFile</p>";
    } else {
        throw new Exception("Failed to create log file");
    }
    
    echo "<h3 style='color:green;'>✓ Time-off system setup completed successfully!</h3>";
    
} catch (Exception $e) {
    echo "<p style='color:red;'>Error: " . $e->getMessage() . "</p>";
}

$conn->close();
?>

<h3>Next Steps:</h3>
<ol>
    <li>Test the time-off request form in the supervisor dashboard</li>
    <li>Check the <code>time_off_debug.log</code> file for any errors</li>
    <li>Verify the table structure in your database</li>
</ol>

<p><a href='supervisor_dashboard.php'>Go to Supervisor Dashboard</a></p>
