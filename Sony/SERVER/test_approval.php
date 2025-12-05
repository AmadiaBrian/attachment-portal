<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include 'db.php';

// Test database connection
function test_connection($conn) {
    echo "<h3>Testing Database Connection</h3>";
    if ($conn->connect_error) {
        die("<div class='alert alert-danger'>Connection failed: " . $conn->connect_error . "</div>");
    }
    echo "<div class='alert alert-success'>✓ Connected to database successfully</div>";
}

// Check if tables exist
function check_tables($conn) {
    echo "<h3>Checking Required Tables</h3>";
    $tables = [
        'safety_officers',
        'supervisors',
        'supervisor_table',
        'applications',
        'users',
        'logs'
    ];
    
    foreach ($tables as $table) {
        $result = $conn->query("SHOW TABLES LIKE '$table'");
        if ($result->num_rows > 0) {
            echo "<div class='alert alert-success'>✓ Table '$table' exists</div>";
            
            // Show table structure
            echo "<details><summary>Structure of $table:</summary><pre>";
            $structure = $conn->query("DESCRIBE $table");
            echo "<table class='table table-sm table-bordered'>";
            echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
            while ($row = $structure->fetch_assoc()) {
                echo "<tr>";
                echo "<td>" . $row['Field'] . "</td>";
                echo "<td>" . $row['Type'] . "</td>";
                echo "<td>" . $row['Null'] . "</td>";
                echo "<td>" . $row['Key'] . "</td>";
                echo "<td>" . ($row['Default'] ?? 'NULL') . "</td>";
                echo "<td>" . $row['Extra'] . "</td>";
                echo "</tr>";
            }
            echo "</table></pre></details>";
            
        } else {
            echo "<div class='alert alert-danger'>✗ Table '$table' is missing</div>";
        }
    }
}

// Test approval process
function test_approval($conn) {
    echo "<h3>Testing Approval Process</h3>";
    
    // First, check the structure of the users table
    $result = $conn->query("SHOW COLUMNS FROM users");
    $user_columns = [];
    while ($row = $result->fetch_assoc()) {
        $user_columns[] = $row['Field'];
    }
    
    // Build the SELECT query based on available columns
    $select_columns = "a.*, u.name, u.email";
    if (in_array('institution', $user_columns)) $select_columns .= ", u.institution";
    if (in_array('phone', $user_columns)) $select_columns .= ", u.phone";
    if (in_array('course', $user_columns)) $select_columns .= ", u.course";
    
    // Now get a pending application with user details
    $test_app = $conn->query("
        SELECT $select_columns
        FROM applications a
        JOIN users u ON a.user_id = u.id
        WHERE a.status = 'pending' 
        LIMIT 1
    ") or die($conn->error);
    
    if ($test_app->num_rows === 0) {
        echo "<div class='alert alert-warning'>No pending applications with complete user data found for testing. " . 
             "<a href='create_test_application.php' class='alert-link'>Create a test application first</a>.</div>";
        return;
    }
    
    $test_app = $test_app->fetch_assoc();
    $app_id = $test_app['id'];
    
    // Get a safety officer
    $officer = $conn->query("SELECT * FROM safety_officers LIMIT 1");
    if ($officer->num_rows === 0) {
        // If no safety officers, try to get a supervisor
        $officer = $conn->query("SELECT * FROM supervisors LIMIT 1");
        if ($officer->num_rows === 0) {
            echo "<div class='alert alert-warning'>No safety officers or supervisors found in the system</div>";
            return;
        }
    }
    $officer = $officer->fetch_assoc();
    $officer_id = $officer['id'];
    $officer_type = isset($officer['id']) ? 'safety_officer' : 'supervisor';
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        echo "<h4>Testing approval for application #$app_id</h4>";
        echo "<pre>Application data: " . print_r($test_app, true) . "</pre>";
        
        // Update the insert query to use only available columns
        $insert_columns = "(user_id, name, email, application_id, safety_officer_id, officer_type, status, notes";
        $insert_values = "(?, ?, ?, ?, ?, ?, 'approved', ?";
        $insert_params = [
            $test_app['user_id'],
            $test_app['name'],
            $test_app['email'],
            $app_id,
            $officer_id,
            $officer_type,
            'Test approval note'
        ];
        
        // Add optional fields if they exist in the application data
        if (isset($test_app['institution'])) {
            $insert_columns .= ", institution";
            $insert_values .= ", ?";
            $insert_params[] = $test_app['institution'];
        }
        
        // Don't include phone if it's not in the users table
        if (in_array('phone', $user_columns) && isset($test_app['phone'])) {
            $insert_columns .= ", phone";
            $insert_values .= ", ?";
            $insert_params[] = $test_app['phone'];
        }
        
        if (isset($test_app['course'])) {
            $insert_columns .= ", course";
            $insert_values .= ", ?";
            $insert_params[] = $test_app['course'];
        }
        
        $insert_columns .= ")";
        $insert_values .= ")";
        
        // Prepare and execute the insert query
        $stmt = $conn->prepare("INSERT INTO supervisor_table $insert_columns VALUES $insert_values") or die($conn->error);
        $stmt->bind_param(str_repeat('s', count($insert_params)), ...$insert_params);
        
        if ($stmt->execute()) {
            echo "<div class='alert alert-success'>✓ Successfully inserted into supervisor_table</div>";
            
            // Update application status
            $update = $conn->query("UPDATE applications SET status = 'approved' WHERE id = $app_id");
            if ($update) {
                echo "<div class='alert alert-success'>✓ Successfully updated application status</div>";
                
                // Log the approval
                $log = $conn->prepare("
                    INSERT INTO logs (user_id, action, details, created_at)
                    VALUES (?, 'application_approved', ?, NOW())
                ") or die($conn->error);
                
                $details = "Application #$app_id approved by " . ($officer_type === 'safety_officer' ? 'Safety Officer' : 'Supervisor') . " #$officer_id";
                $log->bind_param('is', $test_app['user_id'], $details);
                $log->execute();
                
                $conn->commit();
                echo "<div class='alert alert-success'>✓ Transaction committed successfully</div>";
                
            } else {
                throw new Exception("Failed to update application: " . $conn->error);
            }
            
        } else {
            throw new Exception("Failed to insert into supervisor_table: " . $stmt->error);
        }
        
    } catch (Exception $e) {
        $conn->rollback();
        echo "<div class='alert alert-danger'>✗ Error: " . $e->getMessage() . "</div>";
        
        // Show the SQL error if available
        if (isset($stmt)) {
            echo "<div class='alert alert-info'>SQL Error: " . $stmt->error . "</div>";
        }
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Approval Process Test</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-4">
    <div class="container">
        <h1 class="mb-4">Approval Process Test</h1>
        <?php
        test_connection($conn);
        check_tables($conn);
        test_approval($conn);
        ?>
    </div>
</body>
</html>
