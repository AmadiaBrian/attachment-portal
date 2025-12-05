<?php
// Database connection
$conn = new mysqli('localhost', 'root', '', 'sony_attachment');

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if messages table exists
$table_check = $conn->query("SHOW TABLES LIKE 'messages'");
if ($table_check->num_rows == 0) {
    // Create messages table if it doesn't exist
    $sql = "CREATE TABLE `messages` (
        `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `user_id` int(11) NOT NULL,
        `message` text NOT NULL,
        `subject` varchar(255) DEFAULT NULL,
        `status` enum('unread','read') DEFAULT 'unread',
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    
    if ($conn->query($sql) === TRUE) {
        echo "Messages table created successfully\n";
    } else {
        echo "Error creating table: " . $conn->error . "\n";
    }
} else {
    echo "Messages table already exists. Checking structure...\n";
    
    // Check if subject column exists
    $result = $conn->query("SHOW COLUMNS FROM `messages` LIKE 'subject'");
    if ($result->num_rows == 0) {
        // Add subject column if it doesn't exist
        $sql = "ALTER TABLE `messages` ADD COLUMN `subject` varchar(255) DEFAULT NULL AFTER `message`";
        if ($conn->query($sql) === TRUE) {
            echo "Added 'subject' column to messages table\n";
        } else {
            echo "Error adding column: " . $conn->error . "\n";
        }
    } else {
        echo "'subject' column already exists\n";
    }
    
    // Check for foreign key constraint
    $result = $conn->query("
        SELECT * FROM information_schema.TABLE_CONSTRAINTS 
        WHERE TABLE_SCHEMA = 'sony_attachment' 
        AND TABLE_NAME = 'messages' 
        AND CONSTRAINT_TYPE = 'FOREIGN KEY'
    ");
    
    if ($result->num_rows == 0) {
        // Add foreign key constraint if it doesn't exist
        $sql = "ALTER TABLE `messages` 
                ADD CONSTRAINT `fk_user_id` 
                FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) 
                ON DELETE CASCADE";
        if ($conn->query($sql) === TRUE) {
            echo "Added foreign key constraint\n";
        } else {
            echo "Error adding foreign key: " . $conn->error . "\n";
        }
    } else {
        echo "Foreign key constraint already exists\n";
    }
}

echo "Messages table check complete.\n";
$conn->close();
?>
