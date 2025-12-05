<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include database connection
include 'db.php';

// Function to check if a table exists
function tableExists($conn, $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    return $result->num_rows > 0;
}

// Function to get table structure
function getTableStructure($conn, $table) {
    $structure = [];
    $result = $conn->query("DESCRIBE `$table`");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $structure[] = $row;
        }
    }
    return $structure;
}

// Check if tables exist
$tables = ['supervisor_table', 'users', 'applications', 'safety_officers'];
$tablesExist = [];
$tablesStructure = [];

foreach ($tables as $table) {
    $exists = tableExists($conn, $table);
    $tablesExist[$table] = $exists;
    
    if ($exists) {
        $tablesStructure[$table] = getTableStructure($conn, $table);
    }
}

// Output results
echo "<h2>Table Existence Check</h2>";
foreach ($tablesExist as $table => $exists) {
    echo "<p>Table <strong>$table</strong>: " . ($exists ? '✅ Exists' : '❌ Does not exist') . "</p>";
}

echo "<h2>Table Structures</h2>";
foreach ($tablesStructure as $table => $structure) {
    echo "<h3>Structure of $table</h3>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse; margin-bottom: 20px;'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    
    foreach ($structure as $column) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($column['Field']) . "</td>";
        echo "<td>" . htmlspecialchars($column['Type']) . "</td>";
        echo "<td>" . htmlspecialchars($column['Null']) . "</td>";
        echo "<td>" . htmlspecialchars($column['Key']) . "</td>";
        echo "<td>" . htmlspecialchars($column['Default'] ?? 'NULL') . "</td>";
        echo "<td>" . htmlspecialchars($column['Extra'] ?? '') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Check foreign key constraints
echo "<h2>Foreign Key Constraints</h2>";
if ($tablesExist['supervisor_table']) {
    $result = $conn->query("
        SELECT 
            TABLE_NAME,
            COLUMN_NAME,
            CONSTRAINT_NAME,
            REFERENCED_TABLE_NAME,
            REFERENCED_COLUMN_NAME
        FROM
            INFORMATION_SCHEMA.KEY_COLUMN_USAGE
        WHERE
            TABLE_SCHEMA = DATABASE()
            AND REFERENCED_TABLE_NAME IS NOT NULL
            AND TABLE_NAME = 'supervisor_table';
    ");
    
    if ($result && $result->num_rows > 0) {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
        echo "<tr><th>Column</th><th>References</th><th>Referenced Table</th><th>Referenced Column</th></tr>";
        
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($row['COLUMN_NAME']) . "</td>";
            echo "<td>" . htmlspecialchars($row['CONSTRAINT_NAME']) . "</td>";
            echo "<td>" . htmlspecialchars($row['REFERENCED_TABLE_NAME']) . "</td>";
            echo "<td>" . htmlspecialchars($row['REFERENCED_COLUMN_NAME']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No foreign key constraints found for supervisor_table.</p>";
    }
}

// Close connection
$conn->close();
?>
