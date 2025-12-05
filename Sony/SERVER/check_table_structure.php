<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include database connection
require_once 'db.php';

header('Content-Type: text/plain');

echo "=== Database Connection Test ===\n";
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
echo "✓ Connected to database successfully\n\n";

// Check if time_off_requests table exists
$table_check = $conn->query("SHOW TABLES LIKE 'time_off_requests'");
if ($table_check->num_rows === 0) {
    echo "❌ ERROR: time_off_requests table does not exist!\n";
    
    // Offer to create the table
    echo "\nWould you like to create the time_off_requests table? (y/n): ";
    $handle = fopen("php://stdin", "r");
    $line = trim(fgets($handle));
    
    if (strtolower($line) === 'y') {
        $create_table_sql = "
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        
        if ($conn->query($create_table_sql) === TRUE) {
            echo "✓ time_off_requests table created successfully\n";
        } else {
            echo "❌ Error creating table: " . $conn->error . "\n";
        }
    } else {
        echo "Table not created. Exiting.\n";
        exit(1);
    }
} else {
    echo "✓ time_off_requests table exists\n";
}

// Show table structure
echo "\n=== time_off_requests Table Structure ===\n";
$result = $conn->query("DESCRIBE time_off_requests");
if ($result) {
    echo str_pad("Field", 20) . str_pad("Type", 20) . str_pad("Null", 10) . str_pad("Key", 10) . "Default\n";
    echo str_repeat("-", 70) . "\n";
    while ($row = $result->fetch_assoc()) {
        echo str_pad($row['Field'], 20) . 
             str_pad($row['Type'], 20) . 
             str_pad($row['Null'], 10) . 
             str_pad($row['Key'], 10) . 
             ($row['Default'] ?? 'NULL') . "\n";
    }
}

// Show foreign key constraints
echo "\n=== Foreign Key Constraints ===\n";
$result = $conn->query("
    SELECT 
        TABLE_NAME,COLUMN_NAME,CONSTRAINT_NAME, 
        REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME
    FROM
        INFORMATION_SCHEMA.KEY_COLUMN_USAGE
    WHERE
        REFERENCED_TABLE_SCHEMA = DATABASE() AND
        REFERENCED_TABLE_NAME IS NOT NULL AND
        TABLE_NAME = 'time_off_requests'");

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        echo "• {$row['COLUMN_NAME']} references {$row['REFERENCED_TABLE_NAME']}({$row['REFERENCED_COLUMN_NAME']})\n";
    }
} else {
    echo "No foreign key constraints found\n";
}

// Show some sample data
echo "\n=== Sample Data ===\n";
$result = $conn->query("SELECT * FROM time_off_requests ORDER BY created_at DESC LIMIT 5");
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        echo "ID: {$row['id']}, App ID: {$row['application_id']}, Status: {$row['status']}, Dates: {$row['start_date']} to {$row['end_date']}\n";
    }
} else {
    echo "No records found in time_off_requests table\n";
}

// Check if we can insert a test record (will be rolled back)
try {
    $conn->begin_transaction();
    
    // Try to get a valid application_id and supervisor_id
    $app = $conn->query("SELECT id FROM applications LIMIT 1")->fetch_assoc();
    $supervisor = $conn->query("SELECT id FROM supervisors LIMIT 1")->fetch_assoc();
    
    if (!$app || !$supervisor) {
        throw new Exception("Could not find application or supervisor in database");
    }
    
    $test_data = [
        'application_id' => $app['id'],
        'supervisor_id' => $supervisor['id'],
        'start_date' => date('Y-m-d'),
        'end_date' => date('Y-m-d', strtotime('+1 day')),
        'reason' => 'Test time-off request',
        'status' => 'pending'
    ];
    
    $sql = "INSERT INTO time_off_requests 
            (application_id, supervisor_id, start_date, end_date, reason, status) 
            VALUES (?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    
    $stmt->bind_param('iissss', 
        $test_data['application_id'],
        $test_data['supervisor_id'],
        $test_data['start_date'],
        $test_data['end_date'],
        $test_data['reason'],
        $test_data['status']
    );
    
    $executed = $stmt->execute();
    if (!$executed) {
        throw new Exception('Execute failed: ' . $stmt->error);
    }
    
    echo "\n✓ Test insert successful (rolled back)\n";
    
    $conn->rollback();
    
} catch (Exception $e) {
    $conn->rollback();
    echo "\n❌ Test insert failed: " . $e->getMessage() . "\n";
}

$conn->close();
?>
