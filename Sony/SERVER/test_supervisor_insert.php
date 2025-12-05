<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include database connection
require_once 'db.php';

// Function to check if a table exists and has the correct structure
function verifyTableStructure($conn, $tableName, $expectedColumns) {
    if (!$conn->query("SHOW TABLES LIKE '$tableName'")) {
        return "Table '$tableName' does not exist.\n";
    }
    
    $result = $conn->query("DESCRIBE `$tableName`");
    if (!$result) {
        return "Could not describe table '$tableName': " . $conn->error . "\n";
    }
    
    $existingColumns = [];
    while ($row = $result->fetch_assoc()) {
        $existingColumns[$row['Field']] = $row;
    }
    
    $messages = [];
    foreach ($expectedColumns as $column => $expected) {
        if (!isset($existingColumns[$column])) {
            $messages[] = "- Missing column: $column";
            continue;
        }
        
        $actual = $existingColumns[$column];
        $mismatches = [];
        
        foreach ($expected as $key => $value) {
            if ($actual[$key] != $value) {
                $mismatches[] = "$key: expected '$value', got '{$actual[$key]}'";
            }
        }
        
        if (!empty($mismatches)) {
            $messages[] = "- Column '$column' has issues: " . implode('; ', $mismatches);
        }
    }
    
    return empty($messages) ? "Table structure is correct.\n" : "Table structure issues:\n" . implode("\n", $messages) . "\n";
}

// Function to test foreign key constraints
function testForeignKey($conn, $table, $column, $referencedTable, $referencedColumn) {
    $sql = "SELECT 
                TABLE_NAME, COLUMN_NAME, 
                REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM 
                INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE 
                TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = '$table'
                AND COLUMN_NAME = '$column'
                AND REFERENCED_TABLE_NAME = '$referencedTable'
                AND REFERENCED_COLUMN_NAME = '$referencedColumn'";
    
    $result = $conn->query($sql);
    if ($result->num_rows === 0) {
        return "Foreign key constraint missing: $table.$column -> $referencedTable.$referencedColumn\n";
    }
    
    return "Foreign key constraint exists: $table.$column -> $referencedTable.$referencedColumn\n";
}

// Function to test data insertion
function testInsertion($conn, $testData) {
    $conn->begin_transaction();
    
    try {
        // Try to insert test data
        $stmt = $conn->prepare("
            INSERT INTO supervisor_table 
            (user_id, name, email, institution, course, application_id, safety_officer_id, status, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'approved', ?)
        ");
        
        $stmt->bind_param(
            'issssiis',
            $testData['user_id'],
            $testData['name'],
            $testData['email'],
            $testData['institution'],
            $testData['course'],
            $testData['application_id'],
            $testData['safety_officer_id'],
            $testData['notes']
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Insert failed: " . $stmt->error);
        }
        
        $insertId = $conn->insert_id;
        $conn->rollback(); // Rollback the test transaction
        
        return "Test insertion successful (rolled back). Last insert ID: $insertId\n";
        
    } catch (Exception $e) {
        $conn->rollback();
        return "Test insertion failed: " . $e->getMessage() . "\n";
    }
}

// Expected table structure
$expectedStructure = [
    'supervisor_table' => [
        'id' => ['Type' => 'int', 'Null' => 'NO', 'Key' => 'PRI', 'Extra' => 'auto_increment'],
        'user_id' => ['Type' => 'int', 'Null' => 'NO'],
        'name' => ['Type' => 'varchar(255)', 'Null' => 'NO'],
        'email' => ['Type' => 'varchar(255)', 'Null' => 'NO'],
        'institution' => ['Type' => 'varchar(255)', 'Null' => 'NO'],
        'course' => ['Type' => 'varchar(255)', 'Null' => 'NO'],
        'application_id' => ['Type' => 'int', 'Null' => 'NO'],
        'safety_officer_id' => ['Type' => 'int', 'Null' => 'NO'],
        'approval_date' => ['Type' => 'timestamp', 'Null' => 'YES', 'Default' => 'CURRENT_TIMESTAMP'],
        'status' => ['Type' => "enum('pending','approved','rejected')", 'Null' => 'YES', 'Default' => 'pending'],
        'notes' => ['Type' => 'text', 'Null' => 'YES']
    ]
];

// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>Database Connection Test</h2>";
echo "Connected to database: " . $conn->host_info . "<br>";
echo "Server version: " . $conn->server_info . "<br><br>";

// Check table structure
echo "<h2>Table Structure Verification</h2>";
foreach ($expectedStructure as $table => $columns) {
    echo "<h3>Checking $table</h3>";
    echo "<pre>" . verifyTableStructure($conn, $table, $columns) . "</pre>";
}

// Check foreign keys
echo "<h2>Foreign Key Verification</h2>";
echo "<pre>";
echo testForeignKey($conn, 'supervisor_table', 'user_id', 'users', 'id');
echo testForeignKey($conn, 'supervisor_table', 'application_id', 'applications', 'id');
echo testForeignKey($conn, 'supervisor_table', 'safety_officer_id', 'safety_officers', 'id');
echo "</pre>";

// Test data insertion
echo "<h2>Test Data Insertion</h2>";

// Get sample data for testing
$testData = [
    'user_id' => 1,  // Replace with an existing user ID
    'name' => 'Test User',
    'email' => 'test@example.com',
    'institution' => 'Test University',
    'course' => 'Computer Science',
    'application_id' => 1,  // Replace with an existing application ID
    'safety_officer_id' => 1,  // Replace with an existing safety officer ID
    'notes' => 'Test insertion'
];

echo "<h3>Test Data</h3>";
echo "<pre>";
print_r($testData);
echo "</pre>";

echo "<h3>Insertion Test Result</h3>";
echo "<pre>";
echo testInsertion($conn, $testData);
echo "</pre>";

// Check for any triggers that might affect insertion
$result = $conn->query("SHOW TRIGGERS WHERE `Table` = 'supervisor_table'");
if ($result->num_rows > 0) {
    echo "<h3>Triggers on supervisor_table</h3>";
    echo "<pre>";
    while ($row = $result->fetch_assoc()) {
        echo "Trigger: " . $row['Trigger'] . " - " . $row['Timing'] . " " . $row['Event'] . "\n";
    }
    echo "</pre>";
}

// Check for any active locks
$result = $conn->query("SHOW OPEN TABLES WHERE In_use > 0");
if ($result->num_rows > 0) {
    echo "<h3>Locked Tables</h3>";
    echo "<pre>";
    while ($row = $result->fetch_row()) {
        echo $row[0] . " is locked\n";
    }
    echo "</pre>";
}

$conn->close();
?>
