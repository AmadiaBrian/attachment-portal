<?php
session_start();
require_once 'db.php';

// Check if supervisor is logged in
if (!isset($_SESSION['supervisor_id'])) {
    die("Please log in as a supervisor first.");
}

$supervisor_id = $_SESSION['supervisor_id'];

echo "<h2>Debugging Time-off Request</h2>";
echo "<h3>POST Data:</h3>";
echo "<pre>";
print_r($_POST);
echo "</pre>";

// Check if we have an application_id in POST
if (isset($_POST['application_id'])) {
    $application_id = intval($_POST['application_id']);
    
    // Check if application exists
    $app_sql = "SELECT a.*, u.name as student_name 
               FROM applications a 
               JOIN users u ON a.user_id = u.id 
               WHERE a.id = ?";
    $stmt = $conn->prepare($app_sql);
    $stmt->bind_param('i', $application_id);
    $stmt->execute();
    $application = $stmt->get_result()->fetch_assoc();
    
    echo "<h3>Application Details:</h3>";
    if ($application) {
        echo "<pre>";
        print_r($application);
        echo "</pre>";
        
        // Check supervisor assignment
        $supervisor_sql = "SELECT * FROM supervisor_table 
                          WHERE application_id = ? AND safety_officer_id = ?";
        $stmt = $conn->prepare($supervisor_sql);
        $stmt->bind_param('ii', $application_id, $supervisor_id);
        $stmt->execute();
        $assignment = $stmt->get_result()->fetch_assoc();
        
        echo "<h3>Supervisor Assignment:</h3>";
        if ($assignment) {
            echo "<pre>";
            print_r($assignment);
            echo "</pre>";
        } else {
            echo "<p>No supervisor assignment found for this application.</p>";
            
            // Show all supervisor assignments for this application
            $all_assign_sql = "SELECT * FROM supervisor_table WHERE application_id = ?";
            $stmt = $conn->prepare($all_assign_sql);
            $stmt->bind_param('i', $application_id);
            $stmt->execute();
            $all_assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            
            if (count($all_assignments) > 0) {
                echo "<h4>All Supervisor Assignments for this Application:</h4>";
                echo "<pre>";
                print_r($all_assignments);
                echo "</pre>";
            }
        }
    } else {
        echo "<p>No application found with ID: $application_id</p>";
    }
}

// Show available applications for this supervisor
$supervisor_apps_sql = "SELECT a.id, a.user_id, u.name, a.course, a.status 
                       FROM applications a
                       JOIN users u ON a.user_id = u.id
                       JOIN supervisor_table st ON a.id = st.application_id
                       WHERE st.safety_officer_id = ?
                       ORDER BY a.id DESC";
$stmt = $conn->prepare($supervisor_apps_sql);
$stmt->bind_param('i', $supervisor_id);
$stmt->execute();
$supervisor_apps = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

echo "<h3>Your Assigned Applications:</h3>";
if (count($supervisor_apps) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Student</th><th>Course</th><th>Status</th><th>Action</th></tr>";
    foreach ($supervisor_apps as $app) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($app['id']) . "</td>";
        echo "<td>" . htmlspecialchars($app['name']) . "</td>";
        echo "<td>" . htmlspecialchars($app['course']) . "</td>";
        echo "<td>" . htmlspecialchars($app['status']) . "</td>";
        echo "<td>
                <form method='POST' style='display:inline;'>
                    <input type='hidden' name='application_id' value='" . $app['id'] . "'>
                    <input type='date' name='start_date' required>
                    <input type='date' name='end_date' required>
                    <input type='text' name='reason' placeholder='Reason' required>
                    <button type='submit' name='test_timeoff' class='btn btn-sm btn-primary'>Test Time-off</button>
                </form>
              </td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No applications assigned to you.</p>";
}
?>

<style>
    table { border-collapse: collapse; margin: 20px 0; }
    th, td { padding: 8px 12px; border: 1px solid #ddd; }
    th { background-color: #f5f5f5; }
    pre { background: #f5f5f5; padding: 10px; border: 1px solid #ddd; }
</style>
