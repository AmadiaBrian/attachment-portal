<?php
require_once 'db.php';
require_once 'logger.php';
app_log_request_start('fix_database.php');

// Log database fix page access
app_log_event('system', 'database_fix_page_access', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

echo "<h1>Database Fix Script</h1>";
echo "<p>This script will fix any missing database columns and add sample data.</p>";

try {
    // Check and add missing columns to users table
    $columns_to_check = [
        'name' => 'VARCHAR(100)',
        'email' => 'VARCHAR(100)',
        'institution' => 'VARCHAR(255)',
        'phone' => 'VARCHAR(20)',
        'passport' => 'VARCHAR(255)',
        'created_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP'
    ];
    
    echo "<h2>Checking users table...</h2>";
    foreach ($columns_to_check as $column => $definition) {
        $check_sql = "SHOW COLUMNS FROM users LIKE '$column'";
        $result = $conn->query($check_sql);
        
        if ($result->num_rows === 0) {
            $add_sql = "ALTER TABLE users ADD COLUMN $column $definition";
            if ($conn->query($add_sql)) {
                echo "✅ Added column '$column' to users table<br>";
            } else {
                echo "❌ Failed to add column '$column': " . $conn->error . "<br>";
            }
        } else {
            echo "✅ Column '$column' already exists<br>";
        }
    }
    
    // Check and add missing columns to applications table
    $app_columns = [
        'message' => 'TEXT',
        'created_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP'
    ];
    
    echo "<h2>Checking applications table...</h2>";
    foreach ($app_columns as $column => $definition) {
        $check_sql = "SHOW COLUMNS FROM applications LIKE '$column'";
        $result = $conn->query($check_sql);
        
        if ($result->num_rows === 0) {
            $add_sql = "ALTER TABLE applications ADD COLUMN $column $definition";
            if ($conn->query($add_sql)) {
                echo "✅ Added column '$column' to applications table<br>";
            } else {
                echo "❌ Failed to add column '$column': " . $conn->error . "<br>";
            }
        } else {
            echo "✅ Column '$column' already exists<br>";
        }
    }
    
    // Check if tables exist
    $tables_to_check = ['messages', 'general_forms'];
    
    echo "<h2>Checking required tables...</h2>";
    foreach ($tables_to_check as $table) {
        $check_sql = "SHOW TABLES LIKE '$table'";
        $result = $conn->query($check_sql);
        
        if ($result->num_rows === 0) {
            echo "❌ Table '$table' does not exist. Creating...<br>";
            
            if ($table === 'messages') {
                $create_sql = "CREATE TABLE messages (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT,
                    message TEXT,
                    status ENUM('unread', 'read') DEFAULT 'unread',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (user_id) REFERENCES users(id)
                )";
            } elseif ($table === 'general_forms') {
                $create_sql = "CREATE TABLE general_forms (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(255),
                    file_path VARCHAR(255),
                    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )";
            }
            
            if ($conn->query($create_sql)) {
                echo "✅ Created table '$table'<br>";
            } else {
                echo "❌ Failed to create table '$table': " . $conn->error . "<br>";
            }
        } else {
            echo "✅ Table '$table' already exists<br>";
        }
    }
    
    // Add sample data if tables are empty
    echo "<h2>Checking for sample data...</h2>";
    
    // Check users table
    $user_count = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];
    if ($user_count == 0) {
        echo "📝 Adding sample user...<br>";
        $sample_user = "INSERT INTO users (name, email, institution, phone, password, role) VALUES 
                       ('John Doe', 'john.doe@example.com', 'University of Nairobi', '+254700123456', '" . password_hash('password123', PASSWORD_DEFAULT) . "', 'applicant')";
        if ($conn->query($sample_user)) {
            echo "✅ Added sample user<br>";
        }
    } else {
        echo "✅ Users table has $user_count records<br>";
    }
    
    // Check applications table
    $app_count = $conn->query("SELECT COUNT(*) as count FROM applications")->fetch_assoc()['count'];
    if ($app_count == 0) {
        echo "📝 Adding sample application...<br>";
        $user_id = $conn->query("SELECT id FROM users LIMIT 1")->fetch_assoc()['id'];
        if ($user_id) {
            $sample_app = "INSERT INTO applications (user_id, course, department, start_date, end_date, status, message) VALUES 
                          ($user_id, 'Computer Science', 'IT Department', '2024-01-15', '2024-04-15', 'approved', 'Sample approved application')";
            if ($conn->query($sample_app)) {
                echo "✅ Added sample application<br>";
            }
        }
    } else {
        echo "✅ Applications table has $app_count records<br>";
    }
    
    // Check messages table
    $msg_count = $conn->query("SELECT COUNT(*) as count FROM messages")->fetch_assoc()['count'];
    if ($msg_count == 0) {
        echo "📝 Adding sample message...<br>";
        $user_id = $conn->query("SELECT id FROM users LIMIT 1")->fetch_assoc()['id'];
        if ($user_id) {
            $sample_msg = "INSERT INTO messages (user_id, message, status) VALUES 
                          ($user_id, 'Your application has been approved. Welcome to Sony Sugar Company!', 'unread')";
            if ($conn->query($sample_msg)) {
                echo "✅ Added sample message<br>";
            }
        }
    } else {
        echo "✅ Messages table has $msg_count records<br>";
    }
    
    echo "<h2>✅ Database fix completed!</h2>";
    echo "<p><a href='dashboard.php'>Go to Dashboard</a></p>";
    
} catch (Exception $e) {
    echo "<h2>❌ Error occurred:</h2>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
}

$conn->close();
?> 