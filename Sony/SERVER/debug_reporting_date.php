<?php
session_start();
require_once 'db.php';

echo "<h2>Debugging Reporting Date Functionality</h2>";

try {
    // 1. Check database connection
    echo "<h3>1. Database Connection Test</h3>";
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    echo "✅ Database connection successful<br>";

    // 2. Check if settings table exists
    echo "<h3>2. Checking Settings Table</h3>";
    $result = $conn->query("SHOW TABLES LIKE 'settings'");
    if ($result->num_rows === 0) {
        echo "❌ Settings table does not exist. Creating it now...<br>";
        $createTable = $conn->query("
            CREATE TABLE IF NOT EXISTS settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                setting_key VARCHAR(50) NOT NULL UNIQUE,
                setting_value TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        if ($createTable) {
            echo "✅ Settings table created successfully<br>";
        } else {
            throw new Exception("Failed to create settings table: " . $conn->error);
        }
    } else {
        echo "✅ Settings table exists<br>";
    }

    // 3. Check current reporting date
    echo "<h3>3. Current Reporting Date</h3>";
    $result = $conn->query("SELECT * FROM settings WHERE setting_key = 'reporting_date'");
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        echo "Current reporting date in database: <strong>" . htmlspecialchars($row['setting_value']) . "</strong><br>";
    } else {
        echo "ℹ️ No reporting date set in database<br>";
    }

    // 4. Test update functionality
    echo "<h3>4. Test Update Functionality</h3>";
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_date'])) {
        $test_date = $_POST['test_date'];
        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('reporting_date', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->bind_param("ss", $test_date, $test_date);
        
        if ($stmt->execute()) {
            echo "✅ Successfully updated reporting date to: <strong>$test_date</strong><br>";
        } else {
            echo "❌ Failed to update reporting date: " . $stmt->error . "<br>";
        }
        $stmt->close();
    }

    // 5. Show test form
    echo "<h3>5. Test Form</h3>";
    echo "<form method='POST' style='background:#f5f5f5; padding:20px; border-radius:5px;'>";
    echo "<label for='test_date'>Test Date: </label>";
    echo "<input type='date' name='test_date' id='test_date' required>";
    echo "<button type='submit' style='margin-left:10px;'>Test Update</button>";
    echo "</form>";

} catch (Exception $e) {
    echo "<div style='color:red;'><strong>ERROR:</strong> " . $e->getMessage() . "</div>";
}

echo "<h3>6. Debug Information</h3>";
echo "PHP Version: " . phpversion() . "<br>";
echo "MySQLi Client Version: " . mysqli_get_client_info() . "<br>";
?>
