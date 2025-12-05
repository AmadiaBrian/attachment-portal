<?php
// db.php - Database connection
$host = 'localhost';
$db = 'sony_attachment';
$user = 'root';
$pass = '';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
