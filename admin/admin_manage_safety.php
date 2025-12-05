<?php
session_start();
include "../db.php";

// Include logging functionality
require_once "../logger.php";
app_log_request_start('admin_manage_safety.php');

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
            
        // Get first available supervisor
        $supervisor_query = "SELECT id FROM supervisors LIMIT 1";
        $supervisor_result = mysqli_query($conn, $supervisor_query);
        
        if (!$supervisor_result || mysqli_num_rows($supervisor_result) === 0) {
            throw new Exception("No supervisors available. Please add a supervisor first.");
        }
        
        $supervisor = mysqli_fetch_assoc($supervisor_result);
        $supervisor_id = $supervisor['id'];
        
        // Insert into forwarded_applications table using prepared statement
        $insert_sql = "INSERT INTO forwarded_applications (application_id, supervisor_id, forwarded_at) 
                      VALUES (?, ?, NOW())";
        $stmt_insert = mysqli_prepare($conn, $insert_sql);
        mysqli_stmt_bind_param($stmt_insert, 'ii', $application_id, $supervisor_id);
        
        if (mysqli_stmt_execute($stmt_insert)) {
            // Update application status to 'forwarded' to indicate it's been assigned to safety team
           $update_sql = "UPDATE applications SET status = 'approved' WHERE id = ?";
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Safety Team - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar {
            background: linear-gradient(135deg,rgb(179, 166, 158),rgb(84, 133, 104));
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .sidebar {
            min-height: calc(100vh - 56px);
            background: #fff;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1);
        }
        .sidebar .nav-link {
            color: #333;
            padding: 10px 20px;
            margin: 5px 0;
            border-radius: 5px;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: #e9ecef;
            color: #1e3c72;
            font-weight: 500;
        }
        .sidebar .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 8px;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
        }
        .card-header {
            background: #fff;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
        }
        .table-scroll {
            max-height: 420px;
            overflow: auto;
        }
        .table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            background-color: #f8f9fa;
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        .status-approved { background-color: #d4edda; color: #155724; }
        .status-pending { background-color: #fff3cd; color: #856404; }
        .status-forwarded { background-color: #ffe5b4; color: #8B4513; }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <img src="../sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Admin Panel</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['admin_name'] ?? 'Admin'); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="admin_profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                            <li><a class="dropdown-item" href="admin_dashboard.php"><i class="fas fa-gauge me-2"></i>Dashboard</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-2 p-0 sidebar">
                <div class="d-flex flex-column p-3">
                    <ul class="nav nav-pills flex-column mb-auto">
                        <li class="nav-item">
                            <a href="../admin/" class="nav-link">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="admin_manage_safety.php" class="nav-link active">
                                <i class="fas fa-user-shield"></i> Manage Safety
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="admin_forward.php" class="nav-link">
                                <i class="fas fa-share-square"></i> Forwarding
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="admin_profile.php" class="nav-link">
                                <i class="fas fa-user"></i> Profile
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="mb-0">Manage Safety Team
                        <span class="badge bg-warning text-dark ms-2">Active Period: <?php echo htmlspecialchars($active_period); ?></span>
                    </h2>
                    <a href="../admin/" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i>
                    </a>
                </div>

                <?php if (isset($success)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo $success; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Assign to Safety Team -->
                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <i class="fas fa-user-shield me-2"></i> <strong>Assign to Safety Team</strong>
                    </div>
                    <div class="card-body p-0">
                        <?php if (mysqli_num_rows($result) > 0): ?>
                            <div class="table-responsive table-scroll">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Course</th>
                                            <th>Institution</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        // Debug: Check if we have results
                                        if (mysqli_num_rows($result) === 0) {
                                            echo "<tr><td colspan='6' class='text-center'>No applications found.</td></tr>";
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
                                                    <?php
                                                        $status = strtolower($row['status']);
                                                        if ($status === 'approved') {
                                                            echo '<span class="status-badge status-approved">Approved</span>';
                                                        } elseif ($status === 'pending') {
                                                            echo '<span class="status-badge status-pending">Pending</span>';
                                                        } elseif ($status === 'forwarded') {
                                                            echo '<span class="status-badge status-forwarded">Forwarded</span>';
                                                        } else {
                                                            echo '<span class="badge text-bg-secondary">' . ucfirst($status) . '</span>';
                                                        }
                                                    ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Forward this application to the safety team?');">
                                                            <input type="hidden" name="application_id" value="<?php echo $row['id']; ?>">
                                                            <button type="submit" name="assign_safety" value="1" class="btn btn-sm btn-outline-primary">
                                                                <i class="fas fa-user-shield"></i> Forward
                                                            </button>
                                                        </form>
                                                        <a href="view_application.php?id=<?php echo $row['id']; ?>" 
                                                           class="btn btn-sm btn-outline-secondary ms-1" 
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
                            <div class="p-4 text-center text-muted">
                                <i class="fas fa-inbox fa-2x mb-2"></i>
                                <div>No verified applicants available for assignment to safety team.</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Current Safety Team Members -->
                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <i class="fas fa-users me-2"></i> <strong>Current Safety Team Members</strong>
                    </div>
                    <div class="card-body p-0">
                        <?php
                        $safety_team_sql = "SELECT so.*, u.email 
                                         FROM safety_officers so
                                         JOIN users u ON so.email = u.email
                                         ORDER BY so.name";
                        $safety_team = mysqli_query($conn, $safety_team_sql);
                        
                        if (mysqli_num_rows($safety_team) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-striped mb-0">
                                    <thead class="table-light">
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
                            <div class="p-4 text-center text-muted">
                                <i class="fas fa-user-shield fa-2x mb-2"></i>
                                <div>No safety team members found.</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
