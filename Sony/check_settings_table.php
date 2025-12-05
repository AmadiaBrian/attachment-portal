<?php
session_start();
include 'db.php';

// Check admin logged in
if (!isset($_SESSION['admin_user'])) {
    header("Location: admin_login.php");
    exit();
}

echo "<h3>Current Settings Table Structure:</h3>";

// Check if table exists
$result = $conn->query("SHOW TABLES LIKE 'settings'");
if ($result->num_rows === 0) {
    die("❌ Settings table does not exist");
}

// Get table structure
$structure = $conn->query("DESCRIBE settings");
echo "<table border='1' cellpadding='5' cellspacing='0'>";
echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
while ($row = $structure->fetch_assoc()) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($row['Field']) . "</td>";
    echo "<td>" . htmlspecialchars($row['Type']) . "</td>";
    echo "<td>" . htmlspecialchars($row['Null']) . "</td>";
    echo "<td>" . htmlspecialchars($row['Key']) . "</td>";
    echo "<td>" . htmlspecialchars($row['Default'] ?? 'NULL') . "</td>";
    echo "<td>" . htmlspecialchars($row['Extra']) . "</td>";
    echo "</tr>";
}
echo "</table>";

// Show current data
echo "<h3>Current Settings Data:</h3>";
$data = $conn->query("SELECT * FROM settings");
if ($data->num_rows > 0) {
    echo "<table border='1' cellpadding='5' cellspacing='0'>";
    $header = false;
    while ($row = $data->fetch_assoc()) {
        if (!$header) {
            echo "<tr>";
            foreach (array_keys($row) as $key) {
                echo "<th>" . htmlspecialchars($key) . "</th>";
            }
            echo "</tr>";
            $header = true;
        }
        echo "<tr>";
        foreach ($row as $value) {
            echo "<td>" . htmlspecialchars($value) . "</td>";
        }
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "No data in settings table";
}
?>
