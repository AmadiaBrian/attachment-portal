<?php
// Database update script
require_once 'db.php';
require_once 'logger.php';
app_log_request_start('update_database.php');

// Log database update page access
app_log_event('system', 'database_update_page_access', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

echo "<h2>Database Update Script</h2>";

try {
    // Check if phone column exists in users table
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'phone'");
    if ($result->num_rows === 0) {
        echo "Adding phone column to users table...<br>";
        $conn->query("ALTER TABLE users ADD COLUMN phone VARCHAR(20) AFTER institution");
        echo "✅ Phone column added successfully<br>";
    } else {
        echo "✅ Phone column already exists<br>";
    }

    // Check if passport column exists in users table
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'passport'");
    if ($result->num_rows === 0) {
        echo "Adding passport column to users table...<br>";
        $conn->query("ALTER TABLE users ADD COLUMN passport VARCHAR(255) AFTER phone");
        echo "✅ Passport column added successfully<br>";
    } else {
        echo "✅ Passport column already exists<br>";
    }

    // Check if created_at column exists in users table
    $result = $conn->query("SHOW COLUMNS FROM users LIKE 'created_at'");
    if ($result->num_rows === 0) {
        echo "Adding created_at column to users table...<br>";
        $conn->query("ALTER TABLE users ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER role");
        echo "✅ Created_at column added successfully<br>";
    } else {
        echo "✅ Created_at column already exists<br>";
    }

    // Check if created_at column exists in applications table
    $result = $conn->query("SHOW COLUMNS FROM applications LIKE 'created_at'");
    if ($result->num_rows === 0) {
        echo "Adding created_at column to applications table...<br>";
        $conn->query("ALTER TABLE applications ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER status");
        echo "✅ Created_at column added to applications table<br>";
    } else {
        echo "✅ Created_at column already exists in applications table<br>";
    }

    // Check if messages table exists
    $result = $conn->query("SHOW TABLES LIKE 'messages'");
    if ($result->num_rows === 0) {
        echo "Creating messages table...<br>";
        $conn->query("CREATE TABLE messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT,
            message TEXT,
            status ENUM('unread', 'read') DEFAULT 'unread',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )");
        echo "✅ Messages table created successfully<br>";
    } else {
        echo "✅ Messages table already exists<br>";
    }

    // Check if general_forms table exists
    $result = $conn->query("SHOW TABLES LIKE 'general_forms'");
    if ($result->num_rows === 0) {
        echo "Creating general_forms table...<br>";
        $conn->query("CREATE TABLE general_forms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255),
            file_path VARCHAR(255),
            uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        echo "✅ General_forms table created successfully<br>";
    } else {
        echo "✅ General_forms table already exists<br>";
    }

    echo "<br><strong>Database update completed successfully!</strong><br>";
    echo "<a href='test_db.php'>Click here to test the database</a>";

} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}

$conn->close();
?> 