<?php
session_start();

// Include logging functionality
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
    
    include 'db.php';
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Get application details with proper error handling
        $stmt = $conn->prepare("
            SELECT a.*, u.name, u.email, u.institution, a.course 
            FROM applications a 
            JOIN users u ON a.user_id = u.id 
            WHERE a.id = ?
        ") or die("Prepare failed: " . $conn->error);
        
        $stmt->bind_param('i', $application_id);
        if (!$stmt->execute()) {
            throw new Exception("Error executing query: " . $stmt->error);
        }
        
        $application = $stmt->get_result()->fetch_assoc();
        
        if (!$application) {
            throw new Exception("Application not found");
        }
        
        // Check if application is already in supervisor_table
        $checkStmt = $conn->prepare("SELECT id, status FROM supervisor_table WHERE application_id = ?") 
            or die("Prepare failed: " . $conn->error);
        $checkStmt->bind_param('i', $application_id);
        if (!$checkStmt->execute()) {
            throw new Exception("Error checking existing approval: " . $checkStmt->error);
        }
        
        $existingApproval = $checkStmt->get_result()->fetch_assoc();
        
        if ($existingApproval) {
            // If already approved, just update the application status and return success
            if ($existingApproval['status'] === 'approved') {
                $updateAppStmt = $conn->prepare("UPDATE applications SET status = 'approved' WHERE id = ?");
                $updateAppStmt->bind_param('i', $application_id);
                if ($updateAppStmt->execute()) {
                    $conn->commit();
                    header("Location: safety_dashboard.php?approved=1");
                    exit();
                } else {
                    throw new Exception("Failed to update application status: " . $updateAppStmt->error);
                }
            } else {
                throw new Exception("This application has already been processed with status: " . $existingApproval['status']);
            }
        }
        
        // If we get here, proceed with new approval
        
        // Insert into supervisor_table with all required fields
        $stmt = $conn->prepare("
            INSERT INTO supervisor_table 
            (user_id, name, email, institution, course, application_id, safety_officer_id, status, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'approved', ?)
        ") or die("Prepare failed: " . $conn->error);
        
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
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to insert into supervisor_table: " . $stmt->error);
        }
        
        // Update application status
        $updateStmt = $conn->prepare("UPDATE applications SET status = 'approved' WHERE id = ?") 
            or die("Prepare failed: " . $conn->error);
        
        $updateStmt->bind_param('i', $application_id);
        if (!$updateStmt->execute()) {
            throw new Exception("Failed to update application status: " . $updateStmt->error);
        }
        
        // Commit transaction
        $conn->commit();
        
        // Log the approval
        app_log_event('safety', 'application_approved', [
            'application_id' => $application_id,
            'safety_officer_id' => $safety_officer_id,
            'notes' => $notes
        ]);
        
        // Redirect to prevent form resubmission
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

if (!isset($_SESSION['safety_id'])) {
    header("Location: safety_login.php");
    exit();
}

$safety_officer_id = $_SESSION['safety_id'];

// Log successful safety dashboard access
app_log_event('safety', 'dashboard_access', [
    'safety_user' => $_SESSION['safety_name'],
    'safety_id' => $safety_officer_id,
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

// Auto logout after 30 mins inactivity
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    app_log_event('safety', 'session_timeout', [
        'safety_user' => $_SESSION['safety_name'],
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    session_unset();
    session_destroy();
    header("Location: safety_login.php?timeout=1");
    exit();
}

$_SESSION['last_activity'] = time();

include 'db.php';

// Get filter parameters
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$from_date = $_GET['from_date'] ?? '';
$to_date = $_GET['to_date'] ?? '';

// Build the base query
$sql = "SELECT u.id as user_id, u.name, u.email, u.institution, 
               a.id as application_id, a.course, a.status, a.created_at,
               fa.forwarded_at
        FROM forwarded_applications fa
        JOIN applications a ON fa.application_id = a.id
        JOIN users u ON a.user_id = u.id
        WHERE fa.supervisor_id = $safety_officer_id";

// Add search conditions
$where = [];
$params = [];
$types = '';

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

// Add WHERE conditions if any
if (!empty($where)) {
    $sql .= " AND " . implode(" AND ", $where);
}

// Add sorting
$sql .= " ORDER BY fa.forwarded_at DESC";

// Prepare and execute the query
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$totalApplications = $result->num_rows;

// Calculate application statistics
$pendingApplications = 0;
$approvedApplications = 0;
$rejectedApplications = 0;

if ($result && $result->num_rows > 0) {
    $result->data_seek(0);
    while ($row = $result->fetch_assoc()) {
        switch ($row['status']) {
            case 'pending':
                $pendingApplications++;
                break;
            case 'approved':
                $approvedApplications++;
                break;
            case 'rejected':
                $rejectedApplications++;
                break;
        }
    }
    $result->data_seek(0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Safety Officer Dashboard - Sony Sugar Attachment Portal</title>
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
            max-height: 80px;
            width: auto;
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
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        
        .status-approved {
            background: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }
        
        .status-rejected {
            background: #f8d7da;
            color: #842029;
            border: 1px solid #f5c2c7;
        }
        
        .btn-action {
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border-radius: 50% !important;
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
        
        .table-responsive {
            border-radius: 0.5rem;
            overflow: hidden;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        
        .table thead th {
            background: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            color: #6c757d;
        }
        
        .table tbody tr {
            transition: all 0.2s;
        }
        
        .table tbody tr:hover {
            background-color: #f8f9fa;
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
    </style>
</head>
<body>
<div class="container py-4">
    <!-- Breadcrumb Navigation -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none"><i class="fas fa-home me-1"></i>Home</a></li>
            <li class="breadcrumb-item active">Safety Officer Dashboard</li>
        </ol>
    </nav>
    
    <!-- Logo -->
    <div class="logo-img">
        <img src="sony logo.png" alt="Sony Sugar">
    </div>
    
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-0">Safety Officer Dashboard</h2>
            <p class="text-muted mb-0">Welcome back, <?php echo htmlspecialchars($_SESSION['safety_name'] ?? 'Safety Officer'); ?></p>
        </div>
        <div>
            <a href="logout.php" class="btn btn-outline-secondary">
                <i class="fas fa-sign-out-alt me-1"></i> Logout
            </a>
        </div>
    </div>
    
    <!-- Stats Cards -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Applications</h6>
                            <h3 class="mb-0"><?php echo $totalApplications; ?></h3>
                        </div>
                        <div class="bg-primary bg-opacity-10 p-3 rounded-circle">
                            <i class="fas fa-file-alt text-primary" style="font-size: 1.5rem;"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Pending Review</h6>
                            <h3 class="mb-0"><?php echo $pendingApplications; ?></h3>
                        </div>
                        <div class="bg-warning bg-opacity-10 p-3 rounded-circle">
                            <i class="fas fa-clock text-warning" style="font-size: 1.5rem;"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Approved</h6>
                            <h3 class="mb-0"><?php echo $approvedApplications; ?></h3>
                        </div>
                        <div class="bg-success bg-opacity-10 p-3 rounded-circle">
                            <i class="fas fa-check-circle text-success" style="font-size: 1.5rem;"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Search and Filter Card -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-light">
            <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Search & Filter</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="" class="row g-3">
                <div class="col-md-4">
                    <label for="search" class="form-label">Search</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input type="text" class="form-control" id="search" name="search" 
                               placeholder="Search by name, email, or institution" 
                               value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All Status</option>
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
                        <i class="fas fa-filter me-1"></i> Apply
                    </button>
                </div>
                <?php if (!empty($search) || !empty($status) || !empty($from_date) || !empty($to_date)): ?>
                <div class="col-12">
                    <a href="safety_dashboard.php" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-times me-1"></i> Clear Filters
                    </a>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
    
    <!-- Applications Section -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-dark text-white">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-tasks me-2"></i>Assigned Applications
                        </h5>
                        <div>
                            <button class="btn btn-sm btn-outline-light me-2">
                                <i class="fas fa-sync-alt me-1"></i> Refresh
                            </button>
                            <button class="btn btn-sm btn-outline-light">
                                <i class="fas fa-filter me-1"></i> Filter
                            </button>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if ($totalApplications > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 5%;">#</th>
                                        <th style="width: 25%;">Applicant</th>
                                        <th style="width: 20%;">Institution</th>
                                        <th style="width: 15%;">Course</th>
                                        <th style="width: 10%;">Status</th>
                                        <th style="width: 15%;">Forwarded On</th>
                                        <th style="width: 10%;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $counter = 1;
                                    while ($row = $result->fetch_assoc()): 
                                    ?>
                                        <tr>
                                            <td class="text-center"><?php echo $counter++; ?></td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="ms-2">
                                                        <p class="fw-bold mb-0"><?php echo htmlspecialchars($row['name']); ?></p>
                                                        <p class="text-muted mb-0 small"><?php echo htmlspecialchars($row['email']); ?></p>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($row['institution']); ?></td>
                                            <td><?php echo htmlspecialchars($row['course']); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo strtolower($row['status']); ?>">
                                                    <?php echo ucfirst(htmlspecialchars($row['status'])); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, Y g:i A', strtotime($row['forwarded_at'])); ?></td>
                                            <td>
                                                <div class="d-flex">
                                                    <a href="view_application.php?id=<?php echo $row['user_id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary btn-action"
                                                       title="View Application"
                                                       data-bs-toggle="tooltip">
                                                        <i class="far fa-eye"></i>
                                                    </a>
                                                    <button type="button" 
                                                            class="btn btn-sm btn-outline-success btn-action ms-1"
                                                            title="Approve"
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#approveModal"
                                                            data-application-id="<?php echo $row['application_id']; ?>"
                                                            data-applicant-name="<?php echo htmlspecialchars($row['name']); ?>">
                                                        <i class="far fa-check-circle"></i>
                                                    </button>
                                                    <a href="#" 
                                                       class="btn btn-sm btn-outline-danger btn-action ms-1"
                                                       title="Reject"
                                                       data-bs-toggle="tooltip">
                                                        <i class="far fa-times-circle"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Table Info Bar -->
                        <div class="d-flex justify-content-between align-items-center p-3 bg-light border-top">
                            <div class="text-muted small">
                                Showing <strong>1</strong> to <strong><?php echo $totalApplications; ?></strong> of <strong><?php echo $totalApplications; ?></strong> entries
                            </div>
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled>
                                    <i class="fas fa-chevron-left"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled>
                                    <i class="fas fa-chevron-right"></i>
                                </button>
                            </div>
                        </div>
                        
                    <?php else: ?>
                        <div class="empty-state py-5">
                            <i class="fas fa-inbox"></i>
                            <h4>No Applications Assigned</h4>
                            <p class="mb-4">When applications are assigned to you, they'll appear here.</p>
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

<!-- Approve Application Modal -->
<div class="modal fade" id="approveModal" tabindex="-1" aria-labelledby="approveModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="approveModalLabel">Approve Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="application_id" id="approveApplicationId">
                    <p>You are about to approve the application for <strong id="applicantName"></strong>.</p>
                    <div class="mb-3">
                        <label for="approvalNotes" class="form-label">Notes (Optional):</label>
                        <textarea class="form-control" id="approvalNotes" name="notes" rows="3" 
                                 placeholder="Add any notes about this approval"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="approve_application" class="btn btn-success">
                        <i class="fas fa-check-circle me-1"></i> Confirm Approval
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Enable Bootstrap tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // Handle refresh buttons
    var refreshButtons = document.querySelectorAll('#refreshBtn, #refreshBtn2');
    refreshButtons.forEach(function(btn) {
        btn.addEventListener('click', function() {
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Refreshing...';
            window.location.reload();
        });
    });

    // Handle approve modal
    var approveModal = document.getElementById('approveModal');
    if (approveModal) {
        approveModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            var applicationId = button.getAttribute('data-application-id');
            var applicantName = button.getAttribute('data-applicant-name');
            
            var modalTitle = approveModal.querySelector('.modal-title');
            var applicantNameElement = approveModal.querySelector('#applicantName');
            var applicationIdInput = approveModal.querySelector('#approveApplicationId');
            
            modalTitle.textContent = 'Approve ' + applicantName + "'s Application";
            applicantNameElement.textContent = applicantName;
            applicationIdInput.value = applicationId;
        });
    }

    // Show success message if redirected after approval
    if (window.location.search.includes('approved=1')) {
        // Create a temporary success message
        var alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-success alert-dismissible fade show position-fixed top-0 start-50 translate-middle-x mt-3';
        alertDiv.role = 'alert';
        alertDiv.innerHTML = `
            <i class="fas fa-check-circle me-2"></i>
            Application approved successfully and forwarded to supervisors!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        `;
        document.body.appendChild(alertDiv);
        
        // Remove the success parameter from URL
        const url = new URL(window.location);
        url.searchParams.delete('approved');
        window.history.replaceState({}, '', url);
        
        // Auto-dismiss after 5 seconds
        setTimeout(() => {
            const alert = bootstrap.Alert.getOrCreateInstance(alertDiv);
            alert.close();
        }, 5000);
    }

    // Auto-hide success/error alerts after 5 seconds
    setTimeout(function() {
        var alerts = document.querySelectorAll('.alert');
        alerts.forEach(function(alert) {
            var bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);

    // Auto-refresh page every 5 minutes (300000 ms)
    setTimeout(function() {
        window.location.reload();
    }, 300000);
});
</script>
</body>
</html>
