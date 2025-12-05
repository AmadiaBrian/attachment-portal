<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include database connection
require_once 'db.php';

echo "<h2>Database Foreign Key Check</h2>";

// Check if tables exist
function tableExists($conn, $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    return $result && $result->num_rows > 0;
}

// Check if foreign key exists
function checkForeignKey($conn, $table, $column, $refTable, $refColumn) {
    $sql = "SELECT 
                TABLE_NAME, COLUMN_NAME, 
                REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM 
                INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE 
                TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = '$table'
                AND COLUMN_NAME = '$column'
                AND REFERENCED_TABLE_NAME = '$refTable'
                AND REFERENCED_COLUMN_NAME = '$refColumn'";
    
    $result = $conn->query($sql);
    return $result && $result->num_rows > 0;
}

// Check if column exists in table
function columnExists($conn, $table, $column) {
    $result = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    return $result && $result->num_rows > 0;
}

// Check required tables
$tables = ['users', 'applications', 'safety_officers', 'supervisor_table'];
echo "<h3>Checking Required Tables</h3>";
foreach ($tables as $table) {
    $exists = tableExists($conn, $table) ? "<span style='color:green'>Exists</span>" : "<span style='color:red'>Missing</span>";
    echo "Table '$table': $exists<br>";
}

// Check supervisor_table structure
echo "<h3>Checking supervisor_table Structure</h3>";
$columns = [
    'id', 'user_id', 'name', 'email', 'institution', 'course', 
    'application_id', 'safety_officer_id', 'approval_date', 'status', 'notes'
];

foreach ($columns as $column) {
    $exists = columnExists($conn, 'supervisor_table', $column) ? "<span style='color:green'>Exists</span>" : "<span style='color:red'>Missing</span>";
    echo "Column '$column': $exists<br>";
}

// Check foreign keys
echo "<h3>Checking Foreign Key Constraints</h3>";
$fks = [
    ['supervisor_table', 'user_id', 'users', 'id'],
    ['supervisor_table', 'application_id', 'applications', 'id'],
    ['supervisor_table', 'safety_officer_id', 'safety_officers', 'id']
];

foreach ($fks as $fk) {
    $exists = checkForeignKey($conn, $fk[0], $fk[1], $fk[2], $fk[3]) ? "<span style='color:green'>Exists</span>" : "<span style='color:red'>Missing</span>";
    echo "FK: {$fk[0]}.{$fk[1]} -> {$fk[2]}.{$fk[3]}: $exists<br>";
}

// Check for sample data in referenced tables
echo "<h3>Checking for Sample Data</h3>";
$tablesToCheck = ['users', 'applications', 'safety_officers'];
foreach ($tablesToCheck as $table) {
    $result = $conn->query("SELECT COUNT(*) as count FROM `$table`");
    $count = $result ? $result->fetch_assoc()['count'] : 0;
    echo "Table '$table' has $count records<br>";
}

// Test data insertion
echo "<h3>Testing Data Insertion</h3>";
$conn->begin_transaction();
try {
    // Get first user
    $user = $conn->query("SELECT id FROM users LIMIT 1")->fetch_assoc();
    // Get first application
    $app = $conn->query("SELECT id FROM applications LIMIT 1")->fetch_assoc();
    // Get first safety officer
    $officer = $conn->query("SELECT id FROM safety_officers LIMIT 1")->fetch_assoc();
    
    if ($user && $app && $officer) {
        $stmt = $conn->prepare("
            INSERT INTO supervisor_table 
            (user_id, name, email, institution, course, application_id, safety_officer_id, status, notes)
            VALUES (?, 'Test User', 'test@example.com', 'Test Institution', 'Test Course', ?, ?, 'approved', 'Test Note')
        ");
        
        $stmt->bind_param('iii', $user['id'], $app['id'], $officer['id']);
        
        if ($stmt->execute()) {
            echo "<div style='color:green'>Test insert successful! (Rolling back transaction...)</div>";
            $conn->rollback();
        } else {
            throw new Exception("Insert failed: " . $stmt->error);
        }
    } else {
        echo "<div style='color:orange'>Not enough sample data to test insertion. Need at least one record in users, applications, and safety_officers tables.</div>";
    }
} catch (Exception $e) {
    $conn->rollback();
    echo "<div style='color:red'>Test insert failed: " . htmlspecialchars($e->getMessage()) . "</div>";
}

// Check for triggers that might affect insertion
$result = $conn->query("SHOW TRIGGERS WHERE `Table` = 'supervisor_table'");
if ($result->num_rows > 0) {
    echo "<h3>Triggers on supervisor_table</h3>";
    while ($row = $result->fetch_assoc()) {
        echo "Trigger: " . htmlspecialchars($row['Trigger']) . " - " . 
             htmlspecialchars($row['Timing']) . " " . 
             htmlspecialchars($row['Event']) . "<br>";
    }
}

// Close connection
$conn->close();
?>
