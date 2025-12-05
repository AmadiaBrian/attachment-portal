<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

session_start();
include "../db.php";


// Include logging functionality
require_once '../logger.php';
app_log_request_start('supervisor_dashboard.php');

// Ensure supervisor is logged in
if (!isset($_SESSION['supervisor_id'])) {
    header("Location: ../supervisor_login.php");
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];

// Log successful supervisor dashboard access
app_log_event('supervisor', 'dashboard_access', [
    'supervisor_id' => $supervisor_id,
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

// Auto logout after 30 mins inactivity
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    app_log_event('supervisor', 'session_timeout', [
        'supervisor_id' => $supervisor_id,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    session_unset();
    session_destroy();
    header("Location: supervisor_login.php?timeout=1");
    exit();
}

$_SESSION['last_activity'] = time();

// Handle comment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_comment'])) {
        $application_id = intval($_POST['application_id']);
        $comment = trim($_POST['comment']);
        
        if (!empty($comment)) {
            $sql = "INSERT INTO supervisor_comments (application_id, supervisor_id, comment) VALUES (?, ?, ?)";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'iis', $application_id, $supervisor_id, $comment);
            
            if (mysqli_stmt_execute($stmt)) {
                $success = "Comment added successfully!";
            } else {
                $error = "Error adding comment: " . mysqli_error($conn);
            }
        } else {
            $error = "Comment cannot be empty!";
        }
    }
    
    // Handle time-off request actions
    if (isset($_POST['time_off_action'])) {
        $action = $_POST['time_off_action'];
        $time_off_id = intval($_POST['time_off_id']);
        
        if (in_array($action, ['approve', 'reject'])) {
            $status = $action === 'approve' ? 'approved' : 'rejected';
            $update_sql = "UPDATE time_off_requests SET status = ? WHERE id = ? AND supervisor_id = ?";
            $stmt = mysqli_prepare($conn, $update_sql);
            mysqli_stmt_bind_param($stmt, 'sii', $status, $time_off_id, $supervisor_id);
            
            if (mysqli_stmt_execute($stmt)) {
                $success = "Time-off request {$status} successfully";
            } else {
                $error = "Error updating time-off request: " . mysqli_error($conn);
            }
        }
    }
    
    // Handle time-off granting
    if (isset($_POST['grant_time_off'])) {
        $application_id = intval($_POST['application_id']);
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $reason = trim($_POST['reason']);
        
        // Validate dates
        if (strtotime($start_date) >= strtotime($end_date)) {
            $error = "End date must be after start date";
        } elseif (empty($reason)) {
            $error = "Please provide a reason for the time off";
        } else {
            // Insert the time-off record with approved status
            $sql = "INSERT INTO time_off_requests 
                    (application_id, supervisor_id, start_date, end_date, reason, status, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, ?, 'approved', NOW(), NOW())";
            
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'iisss', $application_id, $supervisor_id, $start_date, $end_date, $reason);
            
            if (mysqli_stmt_execute($stmt)) {
                $success = "Time off has been granted successfully";
                
                // Log the action
                app_log_event('supervisor', 'time_off_granted', [
                    'supervisor_id' => $supervisor_id,
                    'application_id' => $application_id,
                    'start_date' => $start_date,
                    'end_date' => $end_date
                ]);

                /** ==============================
                 * SEND EMAIL USING PHPMailer
                 * ============================== */
                require '../PHPMailer/src/Exception.php';
                require '../PHPMailer/src/PHPMailer.php';
                require '../PHPMailer/src/SMTP.php';

                // Get student email + name and supervisor course
                $user_sql = "SELECT u.email, u.name, a.department as supervisor_course 
                             FROM applications a 
                             JOIN users u ON a.user_id = u.id 
                             WHERE a.id = ?";
                $stmt = $conn->prepare($user_sql);
                $stmt->bind_param('i', $application_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $user = $result->fetch_assoc();

                // Format the dates for display
                $formattedStart = date('l, F j, Y', strtotime($start_date));
                $formattedEnd = date('l, F j, Y', strtotime($end_date));
                $expectedBack = date('l, F j, Y', strtotime($end_date . ' +1 day'));
                $supervisor_course = $user['supervisor_course'] ?? 'Supervisor';

                // Send email using PHPMailer
                $mail = new PHPMailer(true);
                try {
                    //Server settings
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';
                    $mail->SMTPAuth = true;
                    $mail->Username = 'otienobrian029@gmail.com';  // Your Gmail
                    $mail->Password = 'dwuunoftzkodeome';          // App Password
                    $mail->SMTPSecure = 'tls';
                    $mail->Port = 587;

                    //Recipients
                    $mail->setFrom('otienobrian029@gmail.com', 'Supervisor Desk');
                    $mail->addAddress($user['email'], $user['name']); // send to student
                    //$mail->addCC('supervisor_email@gmail.com'); // optional
                    //$mail->addBCC('admin_email@gmail.com'); // optional

                    // Content
                    $mail->isHTML(true);
                    $mail->Subject = "Time Off Request Approved";
                    $mail->Body = "
            <h3>Dear {$user['name']},</h3>
            <p>Your time-off request has been <b>approved</b>.</p>
            
            <p><b>Details:</b></p>
            <ul>
                <li><b>Reason:</b> {$reason}</li>
                <li><b>Start Date:</b> {$formattedStart}</li>
                <li><b>End Date:</b> {$formattedEnd}</li>
                <li><b>Expected Back:</b> {$expectedBack} (Morning)</li>
            </ul>

            <p>Please ensure to report back on the expected date without delay.</p>
            
            <p>Best regards,<br>
            Supervisor Desk<br>
            {$supervisor_course} Department</p>
        ";

                    $mail->send();
                } catch (Exception $e) {
                    $error = "Time off added, but email could not be sent. Mailer Error: {$mail->ErrorInfo}";
                }
            } else {
                $error = "Error granting time off: " . mysqli_error($conn);
            }
        }
    }
    
    // Handle applicant clearance
    if (isset($_POST['clear_applicant'])) {
        $application_id = intval($_POST['application_id']);
        
        // Update the application status to cleared
        $update_sql = "UPDATE applications SET status = 'cleared' WHERE id = ?";
        $stmt = mysqli_prepare($conn, $update_sql);
        mysqli_stmt_bind_param($stmt, 'i', $application_id);
        
        if (mysqli_stmt_execute($stmt)) {
            $success = "Applicant cleared successfully";
        } else {
            $error = "Error clearing applicant: " . mysqli_error($conn);
        }
    }
}

// Get active period
$period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
if (!$period_result || $period_result->num_rows === 0) {
    die("Active attachment period not set. Contact admin.");
}
$active_period = $period_result->fetch_assoc()['setting_value'];

// Get supervisor's department, course, and passport
$supervisor_sql = "SELECT department, course, passport FROM supervisors WHERE id = ?";
$stmt = mysqli_prepare($conn, $supervisor_sql);
mysqli_stmt_bind_param($stmt, 'i', $supervisor_id);
mysqli_stmt_execute($stmt);
$supervisor_result = mysqli_stmt_get_result($stmt);
$supervisor = $supervisor_result ? mysqli_fetch_assoc($supervisor_result) : null;
$supervisor_department = $supervisor ? $supervisor['department'] : null;
$supervisor_course = $supervisor ? $supervisor['course'] : null;
$supervisor_passport = $supervisor ? $supervisor['passport'] : null;

// Force supervisor's department and allow only course filtering
$selected_department = $supervisor_department; // Force supervisor's department
$selected_course = $_GET['course'] ?? ''; // Allow course filtering only

// Handle search and filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';

// Build the base query
$sql = "SELECT st.*, a.id as app_id, a.start_date, a.end_date, a.department, a.message, a.course, 
              a.application_period, u.id as user_id, u.name, u.email, u.institution 
        FROM supervisor_table st
        INNER JOIN applications a ON st.application_id = a.id
        INNER JOIN users u ON a.user_id = u.id
        WHERE st.status = 'approved' 
        AND a.application_period = ?";

// Initialize parameters
$params = array($active_period);
$types = "s";

// Add department filter
if (!empty($selected_department)) {
    $sql .= " AND a.department = ?";
    $params[] = $selected_department;
    $types .= "s";
}

// Add course filter
if (!empty($selected_course)) {
    $sql .= " AND a.course = ?";
    $params[] = $selected_course;
    $types .= "s";
}

// Add search condition
if (!empty($search)) {
    $sql .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.institution LIKE ? OR a.department LIKE ? OR a.message LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, array_fill(0, 5, $searchTerm));
    $types .= str_repeat("s", 5);
}

// Add status filter
if (!empty($status)) {
    $sql .= " AND st.status = ?";
    $params[] = $status;
    $types .= "s";
}

// Add date filters
if (!empty($start_date)) {
    $sql .= " AND DATE(a.start_date) >= ?";
    $params[] = $start_date;
    $types .= "s";
}

if (!empty($end_date)) {
    $sql .= " AND DATE(a.end_date) <= ?";
    $params[] = $end_date;
    $types .= "s";
}

// Add sorting
$sql .= " ORDER BY st.approval_date DESC";

// Get unique departments for filter dropdown
$dept_sql = "SELECT DISTINCT department FROM applications WHERE department IS NOT NULL AND department != '' ORDER BY department";
$dept_result = mysqli_query($conn, $dept_sql);
$departments = [];
while ($row = mysqli_fetch_assoc($dept_result)) {
    $departments[] = $row['department'];
}

// Prepare and execute the query with parameter binding
$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$totalApplications = $result ? $result->num_rows : 0;

// Get pending time-off requests for this supervisor's students
$time_off_sql = "SELECT tor.*, u.name as student_name, a.course, a.department
                FROM time_off_requests tor
                JOIN applications a ON tor.application_id = a.id
                JOIN users u ON a.user_id = u.id
                JOIN supervisor_table st ON a.id = st.application_id
                WHERE st.safety_officer_id = ? AND tor.status = 'pending'
                ORDER BY tor.created_at DESC";
$time_off_stmt = mysqli_prepare($conn, $time_off_sql);
mysqli_stmt_bind_param($time_off_stmt, 'i', $supervisor_id);
mysqli_stmt_execute($time_off_stmt);
$time_off_requests = mysqli_stmt_get_result($time_off_stmt);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Supervisor Dashboard - Sony Sugar Attachment Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <style>
        .logo-img {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .logo-img img {
            max-width: 120px;
            height: auto;
            filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
        }
        
        .admin-nav-card {
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.05);
        }
        
        .admin-nav-card .card-header {
            border-radius: 0.5rem 0.5rem 0 0 !important;
            background: linear-gradient(135deg, #0d6efd, #0b5ed7);
        }
        
        .admin-nav-btn {
            transition: all 0.3s ease;
            border-radius: 0.5rem;
            border: 1px solid #e9ecef;
            background: #fff;
            color: #495057;
            text-decoration: none;
        }
        
        .admin-nav-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-color: #0d6efd;
            color: #0d6efd;
        }
        
        .admin-nav-btn i {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }
        
        .admin-nav-btn small {
            display: block;
            font-size: 0.75rem;
            opacity: 0.8;
        }
        
        .enhanced-card {
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.05);
        }
        
        .enhanced-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 25px rgba(0,0,0,0.12);
        }
        
        .status-badge {
            padding: 0.35em 0.65em;
            font-size: 0.75em;
            font-weight: 600;
            line-height: 1;
            text-align: center;
            white-space: nowrap;
            vertical-align: baseline;
            border-radius: 50rem;
        }
        
        .status-approved {
            background: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }
        
        .btn-action {
            width: auto;
            min-width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.25rem 0.5rem;
            margin: 0 2px;
            border-radius: 4px !important;
            white-space: nowrap;
        }
        
        .action-buttons {
            display: flex;
            flex-wrap: nowrap;
            gap: 4px;
            min-width: 250px;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: #6c757d;
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: #dee2e6;
        }
        
        .empty-state h4 {
            margin-bottom: 0.5rem;
            color: #495057;
        }
        
        /* Table container with fixed header and scrollable body */
        .table-scrollable {
            height: 70vh; /* Fixed height for the scrollable area */
            overflow-y: auto;
            margin-bottom: 1rem;
            border: 1px solid #dee2e6;
            border-radius: 0.5rem;
        }
        
        /* Make the table header sticky */
        .table thead th {
            position: sticky;
            top: 0;
            background: #f8f9fa;
            z-index: 1;
        }
        
        /* Remove any conflicting styles */
        .table {
            margin-bottom: 0;
        }
        
        /* Ensure proper spacing for table cells */
        .table td, .table th {
            padding: 0.75rem;
            white-space: nowrap;
        }
        
        /* Keep the action column width */
        .table td:last-child {
            min-width: 300px;
            width: 300px;
        }
        
        /* Reset default table styles */
        .table {
            width: 100%;
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        /* Make the table header sticky */
        .table thead th {
            position: sticky;
            top: 0;
            background: #f8f9fa;
            z-index: 10;
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            color: #6c757d;
            padding: 0.75rem;
            vertical-align: middle;
        }
        
        /* Style table cells */
        .table td {
            padding: 0.75rem;
            vertical-align: middle;
            white-space: nowrap;
            border-top: 1px solid #dee2e6;
        }
        
        /* Hover effect for rows */
        .table tbody tr:hover {
            background-color: #f8f9fa;
        }
        
        /* Fix for the action column */
        .table td:last-child {
            min-width: 300px;
            width: 300px;
        }
        
        /* Remove the old scrollable styles */
        .table-scrollable {
            position: static;
            width: auto;
            overflow: visible;
        }
        
        .breadcrumb {
            background-color: #f8f9fa;
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            margin-bottom: 1.5rem;
        }
        
        .breadcrumb-item a {
            text-decoration: none;
            color: #0d6efd;
        }
        
        .breadcrumb-item.active {
            color: #6c757d;
        }
        
        .container {
            max-width: 98%;
            padding-right: 15px;
            padding-left: 15px;
            margin-right: auto;
            margin-left: auto;
        }
        
        .card-body {
            padding: 1.25rem;
            overflow-x: auto;
        }
        
        .table thead th {
            position: sticky;
            top: 0;
            background: #f8f9fa;
            z-index: 10;
            white-space: nowrap;
        }
        
        .table tbody tr {
            white-space: nowrap;
        }
        
        .btn-group {
            flex-wrap: nowrap;
            white-space: nowrap;
        }
        
        /* Action buttons container */
        .action-cell {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        /* Form and buttons inside action cell */
        .action-cell .btn,
        .action-cell form {
            width: 100%;
            margin: 0;
        }
        
        /* Style the input group in the comment form */
        .action-cell .input-group {
            width: 100%;
            margin-bottom: 0;
        }
        
        /* Make sure the comment input takes available space */
        .action-cell .form-control {
            flex: 1;
            min-width: 0; /* Allow the input to shrink below its default width */
        }
        
        /* Ensure buttons have consistent height and alignment */
        .action-cell .btn-sm {
            padding: 0.25rem 0.5rem;
            white-space: nowrap;
            text-align: left;
        }
        
        /* Make the table container scrollable */
        .table-container {
            position: relative;
            max-height: 70vh; /* Adjust this value based on your needs */
            overflow-y: auto;
            margin-bottom: 1rem;
        }
        
        /* Make the table header sticky */
        .table thead th {
            position: sticky;
            top: 0;
            background: #f8f9fa;
            z-index: 10;
            box-shadow: 0 2px 2px -1px rgba(0, 0, 0, 0.1);
        }
        
        /* Ensure the table takes full width */
        .table {
            width: 100%;
            margin-bottom: 0;
        }
        
        .text-brown {
            color: #8B4513 !important; /* Brown color */
        }
        
        .header-logo {
            transition: transform 0.3s ease;
        }

        .header-logo:hover {
            transform: scale(1.05);
        }
    </style>
</head>
<body>
<div class="container py-4">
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
    
    <!-- Page Header -->
    <div class="page-header mb-4">
        <!-- Logo centered above the header -->
        <div class="logo-img">
            <img src="../sony logo.png" alt="Sony Sugar">
        </div>
        
        <div class="row align-items-center">
            <div class="col">
                <div class="d-flex align-items-center">
                    <div class="me-3">
                        
                    </div>
                    <div>
                        <h1 class="page-title mb-0 text-brown">Supervisor Dashboard</h1>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0">
                                <li class="breadcrumb-item"><a href="#">Home</a></li>
                                <li class="breadcrumb-item active" aria-current="page">Dashboard</li>
                            </ol>
                        </nav>
                    </div>
                </div>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="dropdown">
                    <button class="btn btn-outline-primary dropdown-toggle" type="button" id="profileDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php if (!empty($supervisor['passport']) && file_exists($supervisor['passport'])): ?>
                            <img src="<?php echo htmlspecialchars($supervisor['passport']); ?>" alt="Profile" class="rounded-circle me-1" style="width: 32px; height: 32px; object-fit: cover;">
                        <?php else: ?>
                            <i class="fas fa-user me-1"></i>
                        <?php endif; ?>
                        My Account
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdown">
                        <li><a class="dropdown-item" href="supervisor_profile.php"><i class="fas fa-user-edit me-2"></i>Edit Profile</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Welcome Card -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body p-4">
            <div class="row align-items-center">
                <div class="col-auto">
                    <span class="avatar avatar-lg bg-primary text-white rounded-circle">
                        <?php 
                        $name = htmlspecialchars($_SESSION['supervisor_name'] ?? 'Supervisor');
                        $initials = '';
                        $nameParts = explode(' ', $name);
                        foreach ($nameParts as $part) {
                            $initials .= strtoupper(substr($part, 0, 1));
                            if (strlen($initials) >= 2) break;
                        }
                        echo $initials;
                        ?>
                    </span>
                </div>
                <div class="col">
                    <h2 class="mb-1">Welcome back, <span class="text-danger"><?php echo $name; ?></span></h2>
                    <div class="text-muted">
                        <i class="far fa-calendar-alt me-1"></i> 
                        <?php 
                        $now = new DateTime();
                        echo $now->format('l, F j, Y'); 
                        ?>
                    </div>
                </div>
                <div class="col-auto">
                    <div class="d-flex">
                        <div class="me-4 text-center">
                            <div class="h3 mb-0"><?php echo $totalApplications; ?></div>
                            <div class="text-muted">Total Applications</div>
                        </div>
                        <div class="text-center">
                            <div class="h3 mb-0">
                                <?php 
                                $pendingCount = 0;
                                if ($result) {
                                    $pendingCount = mysqli_num_rows($time_off_requests);
                                }
                                echo $pendingCount; 
                                ?>
                            </div>
                            <div class="text-muted">Pending Approvals</div>
                        </div>
                    </div>
                </div>
                <div class="col text-end">
                    <div class="btn-group" role="group" aria-label="Quick actions">
                        <a href="supervisor_applications.php" class="btn btn-primary">
                            <i class="fas fa-file-alt me-2"></i>Course Applications
                        </a>
                        <a href="supervisor_profile.php" class="btn btn-outline-secondary">
                            <i class="fas fa-user me-2"></i>Profile
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Pending Time-off Requests -->
    <?php if ($time_off_requests->num_rows > 0): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-warning">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0">
                        <i class="fas fa-clock me-2"></i>Pending Time-off Requests
                        <span class="badge bg-white text-warning"><?php echo $time_off_requests->num_rows; ?> Pending</span>
                    </h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Student</th>
                                    <th>Course</th>
                                    <th>Department</th>
                                    <th>Requested Period</th>
                                    <th>Reason</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($request = $time_off_requests->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($request['student_name']); ?></td>
                                    <td><?php echo htmlspecialchars($request['course']); ?></td>
                                    <td><?php echo htmlspecialchars($request['department']); ?></td>
                                    <td>
                                        <?php 
                                            echo date('M j, Y', strtotime($request['start_date'])); 
                                            echo ' to ';
                                            echo date('M j, Y', strtotime($request['end_date']));
                                        ?>
                                    </td>
                                    <td><?php echo nl2br(htmlspecialchars($request['reason'])); ?></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="time_off_id" value="<?php echo $request['id']; ?>">
                                            <button type="submit" name="time_off_action" value="approve" class="btn btn-sm btn-success me-1">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                            <button type="submit" name="time_off_action" value="reject" class="btn btn-sm btn-danger">
                                                <i class="fas fa-times"></i> Reject
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Assigned Applications -->
    <div class="row">
        <div class="col-12">
            <div class="card enhanced-card mb-4">
                <div class="card-header bg-primary text-white">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-tasks me-2"></i>Assigned Applications
                        </h5>
                        <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#filtersCollapse" aria-expanded="false" aria-controls="filtersCollapse">
                            <i class="fas fa-filter me-1"></i> Filters
                        </button>
                    </div>
                </div>
                <div class="collapse show" id="filtersCollapse">
                    <div class="card-body border-bottom">
                        <!-- Department and Course Filters -->
                        <form method="GET" action="" class="mb-3">
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label for="department" class="form-label">Department</label>
                                 
                                </div><div class="col-md-5">
    <label for="department" class="form-label">Department</label>
    <input type="text" 
           class="form-control bg-light" 
           id="department" 
           value="<?php echo htmlspecialchars($supervisor_department); ?>" 
           readonly>
    <input type="hidden" name="department" value="<?php echo htmlspecialchars($supervisor_department); ?>">
</div>
                                <div class="col-md-5">
                                    <label for="course" class="form-label">Course</label>
                                    <select class="form-select" id="course" name="course" onchange="this.form.submit()">
                                        <option value="">All Courses</option>
                                        <?php 
                                        if (!empty($selected_department)) {
                                            $course_sql = "SELECT DISTINCT course FROM applications 
                                                         WHERE department = ? AND course IS NOT NULL AND course != '' 
                                                         ORDER BY course";
                                            $stmt = mysqli_prepare($conn, $course_sql);
                                            mysqli_stmt_bind_param($stmt, 's', $selected_department);
                                            mysqli_stmt_execute($stmt);
                                            $course_result = mysqli_stmt_get_result($stmt);
                                            
                                            $has_default = false;
                                            while ($course = mysqli_fetch_assoc($course_result)): 
                                                $is_default = ($course['course'] === $supervisor_course && !isset($_GET['course']));
                                                $is_selected = $is_default || $course['course'] === $selected_course;
                                                $has_default = $has_default || $is_default;
                                        ?>
                                            <option value="<?php echo htmlspecialchars($course['course']); ?>" <?php echo $is_selected ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($course['course']); ?>
                                                <?php if ($is_default && !$has_default) echo ' (My Course)'; ?>
                                            </option>
                                        <?php 
                                            endwhile;
                                        }
                                        ?>
                                    </select>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <a href="?" class="btn btn-outline-secondary w-100">Reset Filters</a>
                                </div>
                            </div>
                            <!-- Preserve other GET parameters -->
                            <?php 
                            $preserve_params = ['search', 'status', 'start_date', 'end_date'];
                            foreach ($preserve_params as $param) {
                                if (!empty($_GET[$param])) {
                                    echo '<input type="hidden" name="' . htmlspecialchars($param) . '" value="' . htmlspecialchars($_GET[$param]) . '">';
                                }
                            }
                            ?>
                        </form>
                        
                        <!-- Existing search and other filters -->
                        <form method="GET" action="" class="row g-3">
                            <div class="col-md-3">
                                <label for="search" class="form-label">Search</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="search" name="search" placeholder="Search by name, email, or institution..." value="<?php echo htmlspecialchars($search); ?>">
                                    <button class="btn btn-outline-secondary" type="submit">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <label for="department" class="form-label">Department</label>
                                <select class="form-select" id="department" name="department">
                                    <option value="">All Departments</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?php echo htmlspecialchars($dept); ?>" <?php echo $department === $dept ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($dept); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="">All Statuses</option>
                                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                    <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="start_date" class="form-label">From Date</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                            </div>
                            <div class="col-md-2">
                                <label for="end_date" class="form-label">To Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary me-2">
                                    <i class="fas fa-filter me-1"></i> Apply
                                </button>
                                <a href="?" class="btn btn-outline-secondary" title="Reset Filters">
                                    <i class="fas fa-sync-alt"></i>
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if ($totalApplications > 0): ?>
                        <div class="table-scrollable">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Applicant</th>
                                        <th>Institution</th>
                                        <th>Course</th>
                                        <th>Department</th>
                                        <th>Approved On</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $counter = 1;
                                    while ($row = mysqli_fetch_assoc($result)): 
                                        $statusClass = strtolower($row['status']) === 'approved' ? 'status-approved' : '';
                                    ?>
                                        <tr>
                                            <td><?php echo $counter++; ?></td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="ms-3">
                                                        <p class="fw-bold mb-1"><?php echo htmlspecialchars($row['name']); ?></p>
                                                        <small class="text-muted d-block"><?php echo htmlspecialchars($row['email']); ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($row['institution']); ?></td>
                                            <td><?php echo htmlspecialchars($row['course']); ?></td>
                                            <td><?php echo !empty($row['department']) ? htmlspecialchars($row['department']) : 'N/A'; ?></td>
                                            <td><?php echo !empty($row['approval_date']) ? date('M j, Y', strtotime($row['approval_date'])) : 'N/A'; ?></td>
                                            <td>
                                                <span class="status-badge <?php echo $statusClass; ?>">
                                                    <?php echo ucfirst($row['status']); ?>
                                                </span>
                                            </td>
                                            <td class="action-cell">
                                                <!-- Comment Form -->
                                                <form method="POST" class="mb-2">
                                                    <input type="hidden" name="application_id" value="<?php echo $row['application_id']; ?>">
                                                    <div class="input-group input-group-sm">
                                                        <input type="text" name="comment" class="form-control form-control-sm" placeholder="Add comment..." required>
                                                        <button type="submit" name="add_comment" class="btn btn-primary btn-sm">
                                                            <i class="fas fa-comment"></i>
                                                        </button>
                                                    </div>
                                                </form>
                                                
                                                <!-- View Comments Button -->
                                                <a href="view_supervisor_comments.php?id=<?php echo $row['application_id']; ?>" 
                                                   class="btn btn-sm btn-outline-info">
                                                    <i class="fas fa-comments me-1"></i> View Comments
                                                </a>
                                                
                                                <!-- Grant Time-off Button -->
                                                <button type="button" class="btn btn-sm btn-outline-success w-100 mb-2" 
                                                        data-bs-toggle="modal" data-bs-target="#grantTimeOffModal"
                                                        data-app-id="<?php echo $row['application_id']; ?>"
                                                        data-student-name="<?php echo htmlspecialchars($row['name']); ?>">
                                                    <i class="fas fa-calendar-check me-1"></i> Grant Time Off
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center p-3 bg-light border-top">
                            <div class="text-muted small">
                                Showing <strong>1</strong> to <strong><?php echo $totalApplications; ?></strong> of <strong><?php echo $totalApplications; ?></strong> entries
                            </div>
                        </div>
                        
                    <?php else: ?>
                        <div class="empty-state py-5">
                            <i class="fas fa-inbox"></i>
                            <h4>No Applications Assigned</h4>
                            <p class="mb-4">When applications are approved and assigned to you, they'll appear here.</p>
                            <button type="button" class="btn btn-primary" id="refreshBtn2">
                                <i class="fas fa-sync-alt me-2"></i>Refresh
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Grant Time-off Modal -->
<div class="modal fade" id="grantTimeOffModal" tabindex="-1" aria-labelledby="grantTimeOffModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="grantTimeOffModalLabel">Grant Time Off</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="grantTimeOffForm" method="POST">
                <div class="modal-body">
                    <input type="hidden" name="application_id" id="grant_application_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Applicant</label>
                        <input type="text" class="form-control" id="student_name_display" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label for="start_date" class="form-label">Start Date</label>
                        <input type="date" class="form-control" id="start_date" name="start_date" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="end_date" class="form-label">End Date</label>
                        <input type="date" class="form-control" id="end_date" name="end_date" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="reason" class="form-label">Reason</label>
                        <textarea class="form-control" id="reason" name="reason" rows="3" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="grant_time_off" class="btn btn-success">
                        <i class="fas fa-calendar-check me-1"></i> Grant Time Off
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Grant Time-off Modal
document.getElementById('grantTimeOffModal').addEventListener('show.bs.modal', function (event) {
    var button = event.relatedTarget;
    var applicationId = button.getAttribute('data-app-id');
    var studentName = button.getAttribute('data-student-name');
    
    var modalTitle = this.querySelector('.modal-title');
    var modalBodyInput = this.querySelector('#grant_application_id');
    var studentNameInput = this.querySelector('#student_name_display');
    
    modalTitle.textContent = 'Grant Time Off';
    studentNameInput.value = studentName;
    modalBodyInput.value = applicationId;
    
    // Set default dates (today and tomorrow)
    var today = new Date();
    var tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    
    this.querySelector('#start_date').valueAsDate = today;
    this.querySelector('#end_date').valueAsDate = tomorrow;
});
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Enable tooltips
var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
    return new bootstrap.Tooltip(tooltipTriggerEl);
});

// Auto-close Bootstrap alerts after 5 seconds
setTimeout(function () {
    var alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        var bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 5000);

// Ensure End Date >= Start Date
document.getElementById("startDate").addEventListener("change", function() {
    document.getElementById("endDate").setAttribute("min", this.value);
});
</script>

<script>
// Auto-submit form when filter values change
document.addEventListener('DOMContentLoaded', function() {
    // Auto-submit department and status dropdowns when changed
    const autoSubmitElements = ['department', 'status'];
    autoSubmitElements.forEach(function(elementId) {
        const element = document.getElementById(elementId);
        if (element) {
            element.addEventListener('change', function() {
                this.form.submit();
            });
        }
    });

    // Date range validation
    const startDateInput = document.getElementById('start_date');
    const endDateInput = document.getElementById('end_date');
    
    if (startDateInput && endDateInput) {
        startDateInput.addEventListener('change', function() {
            if (endDateInput.value && this.value > endDateInput.value) {
                endDateInput.value = this.value;
            }
        });
        
        endDateInput.addEventListener('change', function() {
            if (startDateInput.value && this.value < startDateInput.value) {
                this.value = startDateInput.value;
            }
        });
    }
});

</script>
<script>
// Function to load courses based on selected department
function loadCourses(department, courseSelect) {
    fetch(`get_courses.php?department=${encodeURIComponent(department)}`)
        .then(response => response.json())
        .then(courses => {
            courseSelect.innerHTML = '<option value="">All Courses</option>';
            courses.forEach(course => {
                const option = document.createElement('option');
                option.value = course;
                option.textContent = course;
                if (course === '<?php echo $supervisor_course; ?>') {
                    option.textContent += ' (My Course)';
                }
                courseSelect.appendChild(option);
            });
            courseSelect.disabled = false;
            
            // Reselect previously selected course if it exists in the new list
            const selectedCourse = '<?php echo $selected_course; ?>';
            if (selectedCourse) {
                const options = courseSelect.options;
                for (let i = 0; i < options.length; i++) {
                    if (options[i].value === selectedCourse) {
                        options[i].selected = true;
                        break;
                    }
                }
            }
        })
        .catch(error => {
            console.error('No Courses Found:', error);
            courseSelect.innerHTML = '<option value="">No Courses Found</option>';
            courseSelect.disabled = false;
        });
}

// Initialize the course dropdown when the page loads
document.addEventListener('DOMContentLoaded', function() {
    const departmentSelect = document.getElementById('department');
    const courseSelect = document.getElementById('course');
    
    if (departmentSelect && courseSelect) {
        // Load courses for the initially selected department
        const initialDept = departmentSelect.value;
        if (initialDept) {
            loadCourses(initialDept, courseSelect);
        } else {
            courseSelect.disabled = true;
        }
        
        // Handle department change
        departmentSelect.addEventListener('change', function() {
            const department = this.value;
            courseSelect.innerHTML = '<option value="">Loading courses...</option>';
            courseSelect.disabled = true;
            
            if (department) {
                loadCourses(department, courseSelect);
            } else {
                courseSelect.innerHTML = '<option value="">Select Department First</option>';
                courseSelect.disabled = false;
            }
        });
    }
});
</script>
</body>
</html>
