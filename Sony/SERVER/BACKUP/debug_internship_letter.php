<?php
session_start();
require_once 'db.php';

echo "<h2>Internship Confirmation Letter Debug</h2>";

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    echo "<p style='color: red;'>❌ User not logged in</p>";
    exit();
}

echo "<p style='color: green;'>✅ User logged in (ID: " . $_SESSION['user'] . ")</p>";

// Get application ID from URL
$app_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$debug = isset($_GET['debug']) ? true : false;

echo "<p>Application ID: " . $app_id . "</p>";

if (!$app_id) {
    echo "<p style='color: red;'>❌ Invalid application ID</p>";
    exit();
}

try {
    // Check if internship_applications table exists
    $check_table = $conn->query("SHOW TABLES LIKE 'internship_applications'");
    if ($check_table->num_rows === 0) {
        echo "<p style='color: red;'>❌ Table 'internship_applications' does not exist</p>";
        echo "<p>Available tables:</p>";
        $tables = $conn->query("SHOW TABLES");
        while ($table = $tables->fetch_array()) {
            echo "- " . $table[0] . "<br>";
        }
        exit();
    }
    echo "<p style='color: green;'>✅ Table 'internship_applications' exists</p>";

    // Check table structure
    echo "<h3>Table Structure:</h3>";
    $structure = $conn->query("DESCRIBE internship_applications");
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $structure->fetch_assoc()) {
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

    // Check if application exists
    $check_app = $conn->prepare("SELECT COUNT(*) as count FROM internship_applications WHERE id = ?");
    $check_app->bind_param("i", $app_id);
    $check_app->execute();
    $app_count = $check_app->get_result()->fetch_assoc()['count'];
    
    if ($app_count == 0) {
        echo "<p style='color: red;'>❌ Application ID $app_id does not exist in internship_applications table</p>";
        
        // Show sample applications
        echo "<h3>Sample Applications:</h3>";
        $sample_apps = $conn->query("SELECT id, user_id, course, department, status FROM internship_applications LIMIT 5");
        if ($sample_apps->num_rows > 0) {
            echo "<table border='1' style='border-collapse: collapse;'>";
            echo "<tr><th>ID</th><th>User ID</th><th>Course</th><th>Department</th><th>Status</th></tr>";
            while ($row = $sample_apps->fetch_assoc()) {
                echo "<tr>";
                echo "<td>" . $row['id'] . "</td>";
                echo "<td>" . $row['user_id'] . "</td>";
                echo "<td>" . $row['course'] . "</td>";
                echo "<td>" . $row['department'] . "</td>";
                echo "<td>" . $row['status'] . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        } else {
            echo "<p>No applications found in the table.</p>";
        }
        exit();
    }
    echo "<p style='color: green;'>✅ Application ID $app_id exists</p>";

    // Check if user has access to this application
    $check_access = $conn->prepare("SELECT COUNT(*) as count FROM internship_applications WHERE id = ? AND user_id = ?");
    $check_access->bind_param("ii", $app_id, $_SESSION['user']);
    $check_access->execute();
    $access_count = $check_access->get_result()->fetch_assoc()['count'];
    
    if ($access_count == 0) {
        echo "<p style='color: red;'>❌ User does not have access to this application</p>";
        exit();
    }
    echo "<p style='color: green;'>✅ User has access to this application</p>";

    // Fetch application details
    $stmt = $conn->prepare("
        SELECT 
            a.id as app_id,
            a.course,
            a.department,
            a.start_date,
            a.end_date,
            a.status,
            a.message,
            u.name,
            u.email,
            u.institution,
            u.phone
        FROM internship_applications a
        JOIN users u ON a.user_id = u.id
        WHERE a.id = ? AND a.user_id = ?
    ");
    
    $stmt->bind_param("ii", $app_id, $_SESSION['user']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if (!$result || $result->num_rows === 0) {
        echo "<p style='color: red;'>❌ Failed to fetch application details</p>";
        exit();
    }
    
    $application = $result->fetch_assoc();
    $stmt->close();
    
    echo "<p style='color: green;'>✅ Application details fetched successfully</p>";
    
    // Display application data
    echo "<h3>Application Data:</h3>";
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr><th>Field</th><th>Value</th></tr>";
    foreach ($application as $key => $value) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($key) . "</td>";
        echo "<td>" . htmlspecialchars($value) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check if application is approved
    if (strtolower($application['status']) !== 'approved') {
        echo "<p style='color: red;'>❌ Application status is '" . $application['status'] . "', not 'approved'</p>";
        exit();
    }
    echo "<p style='color: green;'>✅ Application is approved</p>";
    
    // Test date functions
    echo "<h3>Date Tests:</h3>";
    try {
        $start_date = date('F j, Y', strtotime($application['start_date']));
        echo "<p>✅ Start date formatted: " . $start_date . "</p>";
    } catch (Exception $e) {
        echo "<p style='color: red;'>❌ Start date error: " . $e->getMessage() . "</p>";
    }
    
    try {
        $end_date = date('F j, Y', strtotime($application['end_date']));
        echo "<p>✅ End date formatted: " . $end_date . "</p>";
    } catch (Exception $e) {
        echo "<p style='color: red;'>❌ End date error: " . $e->getMessage() . "</p>";
    }
    
    try {
        $duration = date_diff(date_create($application['start_date']), date_create($application['end_date']))->format('%a days');
        echo "<p>✅ Duration calculated: " . $duration . "</p>";
    } catch (Exception $e) {
        echo "<p style='color: red;'>❌ Duration calculation error: " . $e->getMessage() . "</p>";
    }
    
    echo "<h3>✅ All tests passed! The letter should generate successfully.</h3>";
    echo "<p><a href='generate_intern_confirmation.php?id=" . $app_id . "' target='_blank'>Generate Letter</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
    echo "<p>Error details: " . $e->getTraceAsString() . "</p>";
}

$conn->close();
?> 