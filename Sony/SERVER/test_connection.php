<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Testing Database Connection</h2>";

// Database credentials
$host = 'localhost';
$db   = 'sony_attachment';
$user = 'root';
$pass = '';

// Create connection
$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
    die("<p style='color:red;'>❌ Connection failed: " . $conn->connect_error . "</p>");
}

echo "<p style='color:green;'>✅ Connected to database successfully!</p>";

// Check if supervisor_table exists
$result = $conn->query("SHOW TABLES LIKE 'supervisor_table'");
if ($result->num_rows > 0) {
    echo "<p style='color:green;'>✅ supervisor_table exists</p>";
    
    // Show table structure
    $structure = $conn->query("DESCRIBE supervisor_table");
    echo "<h3>Table Structure:</h3>";
    echo "<table border='1' cellpadding='5'><tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th></tr>";
    while($row = $structure->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['Field'] . "</td>";
        echo "<td>" . $row['Type'] . "</td>";
        echo "<td>" . $row['Null'] . "</td>";
        echo "<td>" . $row['Key'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color:red;'>❌ supervisor_table does not exist</p>";
}

// Close connection
$conn->close();
?>
