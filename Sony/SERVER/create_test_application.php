<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include 'db.php';

// Create a test user if not exists
function create_test_user($conn) {
    $email = 'test_applicant@example.com';
    
    // Check if test user exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        // Create test user
        $name = 'Test Applicant';
        $password = password_hash('test123', PASSWORD_DEFAULT);
        $institution = 'Test University';
        $phone = '1234567890';
        
        $stmt = $conn->prepare("
            INSERT INTO users (name, email, password, institution, phone, role, created_at)
            VALUES (?, ?, ?, ?, ?, 'applicant', NOW())
        ");
        $stmt->bind_param('sssss', $name, $email, $password, $institution, $phone);
        
        if ($stmt->execute()) {
            $user_id = $conn->insert_id;
            echo "<div class='alert alert-success'>✓ Created test user with ID: $user_id</div>";
            return $user_id;
        } else {
            die("<div class='alert alert-danger'>Failed to create test user: " . $conn->error . "</div>");
        }
    } else {
        $user = $result->fetch_assoc();
        echo "<div class='alert alert-info'>✓ Using existing test user with ID: " . $user['id'] . "</div>";
        return $user['id'];
    }
}

// Create test application
function create_test_application($conn, $user_id) {
    // Check if test application exists
    $stmt = $conn->prepare("SELECT id FROM applications WHERE user_id = ? AND status = 'pending'");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        // Create test application
        $course = 'Computer Science';
        $department = 'ICT';
        $start_date = date('Y-m-d', strtotime('+1 week'));
        $end_date = date('Y-m-d', strtotime('+3 months'));
        $message = 'This is a test application for approval testing';
        
        $stmt = $conn->prepare("
            INSERT INTO applications 
            (user_id, course, department, start_date, end_date, message, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())
        ") or die($conn->error);
        
        $stmt->bind_param('isssss', $user_id, $course, $department, $start_date, $end_date, $message);
        
        if ($stmt->execute()) {
            $app_id = $conn->insert_id;
            echo "<div class='alert alert-success'>✓ Created test application with ID: $app_id</div>";
            return $app_id;
        } else {
            die("<div class='alert alert-danger'>Failed to create test application: " . $conn->error . "</div>");
        }
    } else {
        $app = $result->fetch_assoc();
        echo "<div class='alert alert-info'>✓ Using existing test application with ID: " . $app['id'] . "</div>";
        return $app['id'];
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Create Test Application</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-4">
    <div class="container">
        <h1 class="mb-4">Create Test Application</h1>
        <?php
        try {
            $conn->begin_transaction();
            
            // Create test user and application
            $user_id = create_test_user($conn);
            $app_id = create_test_application($conn, $user_id);
            
            $conn->commit();
            
            echo "<div class='alert alert-success mt-4'>✓ Test setup complete! ";
            echo "<a href='test_approval.php' class='btn btn-primary ms-3'>Test Approval Process</a>";
            echo "</div>";
            
        } catch (Exception $e) {
            $conn->rollback();
            echo "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
        }
        ?>
    </div>
</body>
</html>
