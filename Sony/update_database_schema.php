<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'db.php';

// Function to safely add a column if it doesn't exist
function add_column_if_not_exists($conn, $table, $column, $definition) {
    $check = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    if ($check->num_rows === 0) {
        $sql = "ALTER TABLE `$table` ADD COLUMN `$column` $definition";
        if ($conn->query($sql)) {
            echo "<div class='alert alert-success'>✓ Added column '$column' to table '$table'</div>";
        } else {
            echo "<div class='alert alert-danger'>Failed to add column '$column' to table '$table': " . $conn->error . "</div>";
        }
    } else {
        echo "<div class='alert alert-info'>✓ Column '$column' already exists in table '$table'</div>";
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Update Database Schema</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-4">
    <div class="container">
        <h1 class="mb-4">Update Database Schema</h1>
        <?php
        try {
            $conn->begin_transaction();
            
            // Add created_at to users table if it doesn't exist
            add_column_if_not_exists($conn, 'users', 'created_at', 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
            
            // Add created_at to applications table if it doesn't exist
            add_column_if_not_exists($conn, 'applications', 'created_at', 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
            
            // Add created_at to safety_officers table if it doesn't exist
            add_column_if_not_exists($conn, 'safety_officers', 'created_at', 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
            
            // Add created_at to supervisors table if it doesn't exist
            add_column_if_not_exists($conn, 'supervisors', 'created_at', 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
            
            // Add missing columns to supervisor_table
            add_column_if_not_exists($conn, 'supervisor_table', 'officer_type', "ENUM('safety_officer', 'supervisor') NOT NULL AFTER safety_officer_id");
            
            $conn->commit();
            
            echo "<div class='alert alert-success mt-4'>✓ Database schema update complete! ";
            echo "<a href='create_test_application.php' class='btn btn-primary ms-3'>Create Test Application</a>";
            echo "</div>";
            
        } catch (Exception $e) {
            $conn->rollback();
            echo "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
        }
        ?>
    </div>
</body>
</html>
