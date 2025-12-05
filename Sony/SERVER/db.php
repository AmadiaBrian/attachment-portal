<?php
// db.php - Database connection
$host = 'localhost';
$db = 'sony_attachment';
$user = 'root';
$pass = '';

// Create connection
$conn = new mysqli($host, $user, $pass, $db);

// Check for connection error
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set connection charset to UTF-8 to fix � symbols and support full Unicode
$conn->set_charset("utf8mb4");
?>
