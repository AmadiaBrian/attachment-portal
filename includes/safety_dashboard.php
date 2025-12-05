<?php
session_start();
include 'db.php';
require_once 'logger.php';
app_log_request_start('safety_dashboard.php');

// Handle application approval
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_application'])) {
    if (!isset($_SESSION['safety_id'])) {
        die("Unauthorized access");
    }
    
    $application_id = intval($_POST['application_id']);
    $safety_officer_id = $_SESSION['safety_id'];
    $notes = trim($_POST['notes'] ?? '');

    $conn->begin_transaction();
    
    try {
        // Get application details
        $stmt = $conn->prepare("
            SELECT a.*, u.name, u.email, u.institution, a.course, u.id as user_id
            FROM applications a 
            JOIN users u ON a.user_id = u.id 
            WHERE a.id = ?
        ");
        $stmt->bind_param('i', $application_id);
        $stmt->execute();
        $application = $stmt->get_result()->fetch_assoc();
        
        if (!$application) {
            throw new Exception("Application not found");
        }
        
        // Check if already approved
        $checkStmt = $conn->prepare("SELECT id, status FROM supervisor_table WHERE application_id = ?");
        $checkStmt->bind_param('i', $application_id);
        $checkStmt->execute();
        $existingApproval = $checkStmt->get_result()->fetch_assoc();
        
        if ($existingApproval) {
            if ($existingApproval['status'] === 'approved') {
                // If already approved, just redirect with a success message
                // Add a success message to the URL
                if (headers_sent()) {
                    echo "<script>window.location.href='safety_dashboard.php?approved=1';</script>";
                } else {
                    header("Location: safety_dashboard.php?approved=1");
                }
                exit();
            }
            // If status is not approved, continue with the approval process
        }
        
        // Insert into supervisor_table
        $stmt = $conn->prepare("
            INSERT INTO supervisor_table 
            (user_id, name, email, institution, course, application_id, safety_officer_id, approval_date, status, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 'approved', ?)
        ");
        $stmt->bind_param(
            'issssiis',
            $application['user_id'],
            $application['name'],
            $application['email'],
            $application['institution'],
            $application['course'],
            $application_id,
            $safety_officer_id,
            $notes
        );
        $stmt->execute();

        // First, get the safety officer's name
        $safetyStmt = $conn->prepare("SELECT name FROM safety_officers WHERE id = ?");
        $safetyStmt->bind_param("i", $safety_officer_id);
        $safetyStmt->execute();
        $safetyResult = $safetyStmt->get_result()->fetch_assoc();
        $safetyName = $safetyResult['name'] ?? 'Safety Officer';
        
        // Get or create supervisor record for this safety officer
        $supervisorStmt = $conn->prepare("
            SELECT id FROM supervisors WHERE email = ?
        
        ");
        $supervisorEmail = 'safety_' . $safety_officer_id . '@sony.co.ke';
        $supervisorStmt->bind_param("s", $supervisorEmail);
        $supervisorStmt->execute();
        $supervisor = $supervisorStmt->get_result()->fetch_assoc();
        
        if (!$supervisor) {
            // Create a new supervisor record if it doesn't exist
            $supervisorName = $safetyName . ' (Safety)';
            $defaultPassword = password_hash('sony123', PASSWORD_DEFAULT);
            $insertStmt = $conn->prepare("
                INSERT INTO supervisors (name, email, password, course) 
                VALUES (?, ?, ?, 'Safety Department')
            
            ");
            $insertStmt->bind_param("sss", $supervisorName, $supervisorEmail, $defaultPassword);
            $insertStmt->execute();
            $supervisorId = $conn->insert_id;
        } else {
            $supervisorId = $supervisor['id'];
        }
        
        // Forward the application with the correct supervisor ID
        $forwardStmt = $conn->prepare("
            INSERT INTO forwarded_applications (application_id, supervisor_id, forwarded_at)
            VALUES (?, ?, NOW())
        
        ");
        $forwardStmt->bind_param("ii", $application_id, $supervisorId);
        $forwardStmt->execute();

        // Update application status
        $updateStmt = $conn->prepare("UPDATE applications SET status = 'approved' WHERE id = ?");
        $updateStmt->bind_param('i', $application_id);
        $updateStmt->execute();
        
        $conn->commit();
        
        app_log_event('safety', 'application_approved', [
            'application_id' => $application_id,
            'safety_officer_id' => $safety_officer_id,
            'notes' => $notes
        ]);
        
        header("Location: safety_dashboard.php?approved=1");
        exit();
        
    } catch (Exception $e) {
        $conn->rollback();
        $error = "Error approving application: " . $e->getMessage();
        error_log($error);
        app_log_event('safety', 'approval_error', [
            'error' => $e->getMessage(),
            'application_id' => $application_id,
            'safety_officer_id' => $safety_officer_id,
            'trace' => $e->getTraceAsString()
        ], 'ERROR');
        
        die($error);
    }
}

// Session & dashboard setup
if (!isset($_SESSION['safety_id'])) {
    header("Location: safety_login.php");
    exit();
}

// Debug: Show all session data
error_log("Session Data: " . print_r($_SESSION, true));

// Get safety officer details from database
$safety_officer_id = $_SESSION['safety_id'];
$safety_query = "SELECT * FROM safety_officers WHERE id = ?";
$stmt = $conn->prepare($safety_query);
$stmt->bind_param('i', $safety_officer_id);
$stmt->execute();
$safety_officer = $stmt->get_result()->fetch_assoc();

if (!$safety_officer) {
    die("Error: Safety officer not found. Please contact administrator.");
}

$safety_name = $safety_officer['name'] ?? 'Safety Officer';

// Debug: Log safety officer details
error_log("Safety Officer Details: " . print_r($safety_officer, true));

// Get the correct supervisor ID (either from session or from the supervisors table)
$supervisor_id = $safety_officer['id'] ?? $safety_officer_id;

// Debug: Check session data
error_log("Safety Officer ID: " . $safety_officer_id);
error_log("Safety Officer Name: " . $safety_name);

// Auto logout after 30 mins inactivity
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    app_log_event('safety', 'session_timeout', [
        'safety_user' => $safety_name,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    session_unset();
    session_destroy();
    header("Location: safety_login.php?timeout=1");
    exit();
}
$_SESSION['last_activity'] = time();

// Dashboard query (exclude already approved applications)
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$from_date = $_GET['from_date'] ?? '';
$to_date = $_GET['to_date'] ?? '';

$sql = "SELECT 
            u.id as user_id, 
            u.name, 
            u.email, 
            u.institution,
            a.id as application_id, 
            a.course, 
            a.status, 
            a.created_at,
            fa.forwarded_at,
            so.id as supervisor_id,
            so.name as supervisor_name
        FROM applications a
        JOIN users u ON a.user_id = u.id
        LEFT JOIN forwarded_applications fa ON a.id = fa.application_id
        LEFT JOIN safety_officers so ON fa.supervisor_id = so.id
        WHERE a.status = 'approved'
        AND a.id NOT IN (SELECT application_id FROM supervisor_table WHERE status = 'approved')";

$where = [];
$params = [];
$types = '';

// Add supervisor filter if needed
// if ($supervisor_id) {
//     $where[] = "so.id = ?";
//     $params[] = $supervisor_id;
//     $types .= 'i';
// }

// Debug: Log the supervisor ID being used
error_log("Using Supervisor ID: " . $supervisor_id);

if (!empty($search)) {
    $where[] = "(u.name LIKE ? OR u.email LIKE ? OR u.institution LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'sss';
}

if (!empty($status)) {
    $where[] = "a.status = ?";
    $params[] = $status;
    $types .= 's';
}

if (!empty($from_date)) {
    $where[] = "DATE(a.created_at) >= ?";
    $params[] = $from_date;
    $types .= 's';
}

if (!empty($to_date)) {
    $where[] = "DATE(a.created_at) <= ?";
    $params[] = $to_date;
    $types .= 's';
}

if (!empty($where)) {
    $sql .= " AND " . implode(" AND ", $where);
}

$sql .= " ORDER BY fa.forwarded_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
// Execute the query
if (!$stmt->execute()) {
    error_log("Query execution failed: " . $stmt->error);
    die("An error occurred while fetching applications");
}

$result = $stmt->get_result();
$totalApplications = $result->num_rows;

// Debug: Log the SQL query and parameters
error_log("SQL Query: " . $sql);
error_log("Parameters: " . print_r($params, true));
error_log("Number of applications found: " . $totalApplications);

// Debug: Check all applications in the system
$debug_query = "SELECT 
    a.id as app_id, 
    a.status as app_status, 
    u.name as student_name, 
    u.email as student_email,
    fa.id as forwarded_id,
    fa.supervisor_id,
    fa.forwarded_at,
    s.name as supervisor_name
FROM 
    applications a
    LEFT JOIN users u ON a.user_id = u.id
    LEFT JOIN forwarded_applications fa ON a.id = fa.application_id
    LEFT JOIN supervisors s ON fa.supervisor_id = s.id
ORDER BY a.id DESC
LIMIT 10";

$debug_result = $conn->query($debug_query);
if ($debug_result) {
    error_log("Debug - All applications:");
    while ($row = $debug_result->fetch_assoc()) {
        error_log(print_r($row, true));
    }
} else {
    error_log("Debug query failed: " . $conn->error);
}

// Stats
$pendingApplications = 0;
$approvedApplications = 0;
$rejectedApplications = 0;

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        switch ($row['status']) {
            case 'pending': $pendingApplications++; break;
            case 'approved': $approvedApplications++; break;
            case 'rejected': $rejectedApplications++; break;
        }
    }
    $result->data_seek(0);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Safety Officer Dashboard - Sony Sugar Attachment Portal</title>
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
                <img src="sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Safety Officer Panel</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-shield me-1"></i> <?php echo htmlspecialchars($safety_name); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="safety_profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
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
                            <a href="safety_dashboard.php" class="nav-link active">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="safety_profile.php" class="nav-link">
                                <i class="fas fa-user"></i> Profile
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="mb-0">Safety Officer Dashboard</h2>
                    <div class="text-muted">
                        <i class="far fa-calendar-alt me-1"></i>
                        <?php echo date('F j, Y'); ?>
                    </div>
                </div>

                <?php if (isset($_GET['approved']) && $_GET['approved'] == 1): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i> Application has been approved successfully!
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php elseif (isset($_GET['already_approved']) && $_GET['already_approved'] == 1): ?>
                    <div class="alert alert-info alert-dismissible fade show" role="alert">
                        <i class="fas fa-info-circle me-2"></i> This application was already approved.
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Stats Cards -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card stat-card h-100">
                            <div class="card-body text-center">
                                <i class="fas fa-tasks"></i>
                                <h5 class="card-title">Total Applications</h5>
                                <h2 class="mb-0"><?php echo $totalApplications; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card stat-card h-100">
                            <div class="card-body text-center">
                                <i class="fas fa-clock text-warning"></i>
                                <h5 class="card-title">Pending Review</h5>
                                <h2 class="mb-0"><?php echo $pendingApplications; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card stat-card h-100">
                            <div class="card-body text-center">
                                <i class="fas fa-check-circle text-success"></i>
                                <h5 class="card-title">Approved</h5>
                                <h2 class="mb-0"><?php echo $approvedApplications; ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Search and Filter -->
                <div class="card mb-4">
                    <div class="card-header">
                        <i class="fas fa-filter me-2"></i> Search & Filter
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label for="search" class="form-label">Search</label>
                                <input type="text" class="form-control" id="search" name="search" 
                                       value="<?php echo htmlspecialchars($search); ?>" 
                                       placeholder="Search by name, email, or institution">
                            </div>
                            <div class="col-md-3">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="">All Statuses</option>
                                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                    <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="from_date" class="form-label">From Date</label>
                                <input type="date" class="form-control" id="from_date" name="from_date" 
                                       value="<?php echo htmlspecialchars($from_date); ?>">
                            </div>
                            <div class="col-md-2">
                                <label for="to_date" class="form-label">To Date</label>
                                <input type="date" class="form-control" id="to_date" name="to_date" 
                                       value="<?php echo htmlspecialchars($to_date); ?>">
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search me-1"></i> Filter
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Applications Table -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div>
                            <i class="fas fa-list me-2"></i>
                            <strong>Assigned Applications</strong>
                        </div>
                        <div class="text-muted small">
                            Showing <?php echo $totalApplications; ?> entries
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <?php 
                        if ($totalApplications > 0): 
                        ?>
                            <div class="table-responsive table-scroll">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Institution</th>
                                            <th>Course</th>
                                            <th>Status</th>
                                            <th>Date Submitted</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $counter = 1;
                                        while ($row = $result->fetch_assoc()): 
                                            $statusClass = '';
                                            switch (strtolower($row['status'])) {
                                                case 'approved': $statusClass = 'status-approved'; break;
                                                case 'rejected': $statusClass = 'status-rejected'; break;
                                                default: $statusClass = 'status-pending';
                                            }
                                        ?>
                                            <tr>
                                                <td><?php echo $counter++; ?></td>
                                                <td><?php echo htmlspecialchars($row['name']); ?></td>
                                                <td><?php echo htmlspecialchars($row['email']); ?></td>
                                                <td><?php echo htmlspecialchars($row['institution']); ?></td>
                                                <td><?php echo htmlspecialchars($row['course']); ?></td>
                                                <td>
                                                    <span class="status-badge <?php echo $statusClass; ?>">
                                                        <?php echo ucfirst(htmlspecialchars($row['status'])); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo date('M j, Y', strtotime($row['created_at'])); ?></td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <button type="button" class="btn btn-sm btn-outline-primary" 
                                                                data-bs-toggle="modal" data-bs-target="#approveModal"
                                                                data-app-id="<?php echo $row['application_id']; ?>"
                                                                data-app-name="<?php echo htmlspecialchars($row['name']); ?>"
                                                                data-app-course="<?php echo htmlspecialchars($row['course']); ?>">
                                                            <i class="fas fa-check"></i> Approve
                                                        </button>
                                                        <a href="view_application.php?id=<?php echo $row['application_id']; ?>" 
                                                           class="btn btn-sm btn-outline-secondary"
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
                        <?php 
                        else: 
                            ?>
                            <div class="p-4">
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    No applications found matching your criteria.
                                    <div class="small">There are no applications matching your criteria.</div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Approve Application Modal -->
    <div class="modal fade" id="approveModal" tabindex="-1" aria-labelledby="approveModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="safety_dashboard.php">
                    <div class="modal-header">
                        <h5 class="modal-title" id="approveModalLabel">Approve Application</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="application_id" id="approveAppId">
                        <p>You are about to approve the following application:</p>
                        <p><strong>Name:</strong> <span id="approveAppName"></span></p>
                        <p><strong>Course:</strong> <span id="approveAppCourse"></span></p>
                        <div class="mb-3">
                            <label for="approvalNotes" class="form-label">Notes (Optional):</label>
                            <textarea class="form-control" id="approvalNotes" name="notes" rows="3" 
                                     placeholder="Add any notes about this approval"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="approve_application" value="1" class="btn btn-success">
                            <i class="fas fa-check me-1"></i> Confirm Approval
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Initialize the approve modal with application data
        document.addEventListener('DOMContentLoaded', function() {
            const approveModal = document.getElementById('approveModal');
            if (approveModal) {
                approveModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const appId = button.getAttribute('data-app-id');
                    const appName = button.getAttribute('data-app-name');
                    const appCourse = button.getAttribute('data-app-course');
                    
                    document.getElementById('approveAppId').value = appId;
                    document.getElementById('approveAppName').textContent = appName;
                    document.getElementById('approveAppCourse').textContent = appCourse;
                });
            }
        });
    </script>
    <?php include 'includes/loading-spinner.php'; ?>
</body>
</html>
