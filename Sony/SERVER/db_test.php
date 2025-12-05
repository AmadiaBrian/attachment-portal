<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database connection test
$host = 'localhost';
$db = 'sony_attachment';
$user = 'root';
$pass = '';

try {
    // Test connection
    $conn = new mysqli($host, $user, $pass, $db);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    echo "<h3>✅ Database connection successful!</h3>";
    
    // Check if supervisor_table exists
    $result = $conn->query("SHOW TABLES LIKE 'supervisor_table'");
    if ($result->num_rows > 0) {
        echo "<h3>✅ supervisor_table exists</h3>";
        
        // Show table structure
        echo "<h4>Table Structure:</h4>";
        $structure = $conn->query("DESCRIBE supervisor_table");
        echo "<table border='1' cellpadding='5'>";
        echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
        while($row = $structure->fetch_assoc()) {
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
    } else {
        echo "<h3>❌ supervisor_table does not exist</h3>";
        
        // Try to create the table
        echo "<h4>Attempting to create supervisor_table...</h4>";
        $create_sql = file_get_contents('create_supervisor_table.sql');
        if ($conn->multi_query($create_sql)) {
            echo "<p>✅ supervisor_table created successfully!</p>";
        } else {
            echo "<p>❌ Error creating table: " . $conn->error . "</p>";
        }
    }
    
    // Show any existing data in supervisor_table
    $data = $conn->query("SELECT * FROM supervisor_table");
    if ($data && $data->num_rows > 0) {
        echo "<h4>Existing Data in supervisor_table:</h4>";
        echo "<table border='1' cellpadding='5'><tr>";
        // Header
        $fields = $data->fetch_fields();
        foreach ($fields as $field) {
            echo "<th>" . $field->name . "</th>";
        }
        echo "</tr>";
        
        // Data
        $data->data_seek(0);
        while($row = $data->fetch_row()) {
            echo "<tr>";
            foreach($row as $value) {
                echo "<td>" . htmlspecialchars($value) . "&nbsp;</td>";
            }
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No data found in supervisor_table</p>";
    }
    
    // Show foreign key constraints
    $fks = $conn->query("
        SELECT 
            TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, 
            REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
        FROM 
            INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
        WHERE 
            REFERENCED_TABLE_SCHEMA = '$db' AND 
            REFERENCED_TABLE_NAME IS NOT NULL AND
            TABLE_NAME = 'supervisor_table'
    ");
    
    if ($fks && $fks->num_rows > 0) {
        echo "<h4>Foreign Key Constraints:</h4>";
        echo "<table border='1' cellpadding='5'>";
        echo "<tr><th>Table</th><th>Column</th><th>References</th><th>Referenced Column</th></tr>";
        while($fk = $fks->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $fk['TABLE_NAME'] . "</td>";
            echo "<td>" . $fk['COLUMN_NAME'] . "</td>";
            echo "<td>" . $fk['REFERENCED_TABLE_NAME'] . "</td>";
            echo "<td>" . $fk['REFERENCED_COLUMN_NAME'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
} catch (Exception $e) {
    die("<h3>❌ Error: " . $e->getMessage() . "</h3>");
}
?>
