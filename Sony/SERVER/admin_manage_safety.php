<?php
session_start();
include "db.php";

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// Get active period
$active_period = '';
$period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
if (!$period_result || $period_result->num_rows === 0) {
    die("Active attachment period not set. Contact admin.");
}
$active_period = $period_result->fetch_assoc()['setting_value'];

// Handle assignment to safety team
if (isset($_POST['assign_safety'])) {
    // Debug: Log the entire POST data
    error_log("POST data: " . print_r($_POST, true));
    
    // Check if application_id is set
    if (!isset($_POST['application_id']) || empty($_POST['application_id'])) {
        $error = "Error: Application ID is missing. Please try again.";
        error_log("Application ID missing in POST data: " . print_r($_POST, true));
    } else {
        // Sanitize and validate input
        $application_id = intval($_POST['application_id']);
        $admin_id = intval($_SESSION['admin_id']);
    
    // Start transaction
    mysqli_begin_transaction($conn);
    
    try {
        // Get the application details using prepared statement
        $app_query = "SELECT a.id, a.status, u.name, u.email, a.user_id, a.application_period 
                     FROM applications a 
                     JOIN users u ON a.user_id = u.id 
                     WHERE a.id = ? AND a.status = 'approved' 
                     AND a.application_period = ?
                     LIMIT 1";
        $stmt_app = mysqli_prepare($conn, $app_query);
        mysqli_stmt_bind_param($stmt_app, 'is', $application_id, $active_period);
        mysqli_stmt_execute($stmt_app);
        $app_result = mysqli_stmt_get_result($stmt_app);
        
        if (mysqli_num_rows($app_result) === 0) {
            throw new Exception("No approved application found with ID: $application_id for the active period");
        }
        
        $app_data = mysqli_fetch_assoc($app_result);
        $application_id = $app_data['id'];
        
        // Check if already forwarded using prepared statement
        $check_forwarded = "SELECT id FROM forwarded_applications 
                          WHERE application_id = ? 
                          LIMIT 1";
        $stmt_check = mysqli_prepare($conn, $check_forwarded);
        mysqli_stmt_bind_param($stmt_check, 'i', $application_id);
        mysqli_stmt_execute($stmt_check);
        $forwarded_result = mysqli_stmt_get_result($stmt_check);
        
        if (mysqli_num_rows($forwarded_result) > 0) {
            throw new Exception("This application has already been forwarded to the safety team.");
        }
            
        // Insert into forwarded_applications table using prepared statement
        $insert_sql = "INSERT INTO forwarded_applications (application_id, supervisor_id, forwarded_at) 
                      VALUES (?, ?, NOW())";
        $stmt_insert = mysqli_prepare($conn, $insert_sql);
        mysqli_stmt_bind_param($stmt_insert, 'ii', $application_id, $admin_id);
        
        if (mysqli_stmt_execute($stmt_insert)) {
            // Update application status to 'forwarded' to indicate it's been assigned to safety team
            $update_sql = "UPDATE applications SET status = 'forwarded' WHERE id = ?";
            $stmt_update = mysqli_prepare($conn, $update_sql);
            mysqli_stmt_bind_param($stmt_update, 'i', $application_id);
            
            if (mysqli_stmt_execute($stmt_update)) {
                // Commit the transaction
                mysqli_commit($conn);
                $success = "Application has been successfully forwarded to the safety team!";
            } else {
                throw new Exception("Error updating application status: " . mysqli_error($conn));
            }
        } else {
            throw new Exception("Error forwarding application: " . mysqli_error($conn));
        }
    } catch (Exception $e) {
        // Rollback the transaction on error
        mysqli_rollback($conn);
        $error = $e->getMessage();
    }
}
} // Close the else block for application_id check

// Get all approved applicants who haven't been forwarded to safety team
$sql = "SELECT a.*, u.name, u.email, u.institution, u.passport, a.phone_number
        FROM applications a 
        JOIN users u ON a.user_id = u.id
        WHERE a.status = 'approved' 
        AND a.application_period = ?
        AND NOT EXISTS (
            SELECT 1 FROM forwarded_applications fa 
            WHERE fa.application_id = a.id
        )
        ORDER BY a.id DESC";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 's', $active_period);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// Log any SQL errors for debugging
if (!$result) {
    error_log("SQL Error: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Safety Team - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            padding: 20px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        .card {
            margin-bottom: 20px;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        .card-header {
            background-color: #1e3c72;
            color: white;
            font-weight: bold;
        }
        .btn-primary {
            background-color: #1e3c72;
            border: none;
        }
        .btn-primary:hover {
            background-color: #142a50;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Manage Safety Team</h2>
            <a href="admin_dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>

        <?php if (isset($success)): ?>
            <div class="alert alert-success">
                <?php echo $success; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <i class="fas fa-user-shield"></i> Assign to Safety Team
            </div>
            <div class="card-body">
                <?php if (mysqli_num_rows($result) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Course</th>
                                    <th>University</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                // Debug: Check if we have results
                                if (mysqli_num_rows($result) === 0) {
                                    echo "<tr><td colspan='5' class='text-center'>No applications found.</td></tr>";
                                }
                                while ($row = mysqli_fetch_assoc($result)): 
                                    // Debug: Log the row data
                                    error_log("Row data: " . print_r($row, true));
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['email']); ?></td>
                                        <td><?php echo htmlspecialchars($row['course']); ?></td>
                                        <td><?php echo htmlspecialchars($row['institution']); ?></td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <form method="POST" style="display:inline;" onsubmit="return confirm('Forward this application to the safety team?');">
                                                    <input type="hidden" name="application_id" value="<?php echo $row['id']; ?>">
                                                    <button type="submit" name="assign_safety" value="1" class="btn btn-primary btn-sm">
                                                        <i class="fas fa-user-shield"></i> Forward to Safety
                                                    </button>
                                                </form>
                                                <a href="view_application.php?id=<?php echo $row['id']; ?>" 
                                                   class="btn btn-info btn-sm ms-1" 
                                                   title="View Application"
                                                   target="_blank">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info">
                        No verified applicants available for assignment to safety team.
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <i class="fas fa-users"></i> Current Safety Team Members
            </div>
            <div class="card-body">
                <?php
                $safety_team_sql = "SELECT so.*, u.email 
                                 FROM safety_officers so
                                 JOIN users u ON so.email = u.email
                                 ORDER BY so.name";
                $safety_team = mysqli_query($conn, $safety_team_sql);
                
                if (mysqli_num_rows($safety_team) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($officer = mysqli_fetch_assoc($safety_team)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($officer['name']); ?></td>
                                        <td><?php echo htmlspecialchars($officer['email']); ?></td>
                                        <td>
                                            <span class="badge bg-success">Active</span>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning">
                        No safety team members found.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
