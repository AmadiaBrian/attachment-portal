<?php
session_start();
require_once 'db.php'; // Make sure this is the correct path to your database connection

// Get user's passport
$passport = '';
if (isset($_SESSION['user_id'])) {
    $stmt = $conn->prepare("SELECT passport FROM users WHERE id = ?");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $passport = $row['passport'];
    }
    $stmt->close();
}

// Debug info
echo "<h2>Debug Info:</h2>";
echo "<pre>";
echo "Session User ID: " . ($_SESSION['user_id'] ?? 'Not set') . "\n";
echo "Passport from DB: " . ($passport ?: 'Not found') . "\n";
echo "Full path: " . 'uploads/passports/' . $passport . "\n";
echo "File exists: " . (file_exists('uploads/passports/' . $passport) ? 'Yes' : 'No') . "\n";
echo "Is readable: " . (is_readable('uploads/passports/' . $passport) ? 'Yes' : 'No') . "\n";
echo "</pre>";

// Display the image
echo "<h2>Passport Photo:</h2>";
if ($passport && file_exists('uploads/passports/' . $passport)) {
    echo '<img src="uploads/passports/' . htmlspecialchars($passport) . '" style="max-width: 300px; border: 2px solid #ccc;">';
} else {
    echo "<p>No passport photo found or could not be displayed.</p>";
    echo "<p>Using default avatar: <img src='assets/images/default-avatar.png' style='width: 50px;'></p>";
}

// Show directory contents
echo "<h2>Uploads Directory Contents:</h2>";
$files = glob('uploads/passports/*');
echo "<pre>";
if (count($files) > 0) {
    foreach ($files as $file) {
        echo htmlspecialchars(basename($file)) . "\n";
    }
} else {
    echo "No files found in uploads/passports/\n";
}
echo "</pre>";