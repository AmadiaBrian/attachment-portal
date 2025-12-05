<?php
// Test database connection
try {
    $conn = new mysqli('localhost', 'root', '', 'sony_attachment');
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    echo "Database connection successful!<br><br>";
    
    // Check if time_off_requests table exists
    $result = $conn->query("SHOW TABLES LIKE 'time_off_requests'");
    
    if ($result->num_rows > 0) {
        echo "time_off_requests table exists.<br><br>";
        
        // Show table structure
        echo "Table structure:<br>";
        $structure = $conn->query("DESCRIBE time_off_requests");
        echo "<pre>";
        while ($row = $structure->fetch_assoc()) {
            print_r($row);
        }
        echo "</pre>";
        
        // Show any existing data
        $data = $conn->query("SELECT * FROM time_off_requests LIMIT 5");
        if ($data->num_rows > 0) {
            echo "<br>Existing time-off requests:<br>";
            echo "<pre>";
            while ($row = $data->fetch_assoc()) {
                print_r($row);
            }
            echo "</pre>";
        } else {
            echo "No time-off requests found in the database.<br>";
        }
    } else {
        echo "time_off_requests table does NOT exist.<br>";
    }
    
} catch (Exception $e) {
    die("Error: " . $e->getMessage());
}
?>
