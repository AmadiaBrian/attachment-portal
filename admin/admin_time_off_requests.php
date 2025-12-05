<?php
session_start();
require_once '../db.php';

// Include logging functionality
require_once '../logger.php';
app_log_request_start('admin_time_off_requests.php');

// Check if admin is logged in
if (!isset($_SESSION['admin_user'])) {
    header("Location: ../admin_login.php");
    exit();
}

// Handle action (approve/reject/delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $time_off_id = intval($_POST['time_off_id'] ?? 0);
    
    if ($action === 'approve' || $action === 'reject') {
        $status = $action === 'approve' ? 'approved' : 'rejected';
        $update_sql = "UPDATE time_off_requests SET status = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $conn->prepare($update_sql);
        $stmt->bind_param('si', $status, $time_off_id);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = "Time-off request {$status} successfully";
        } else {
            $_SESSION['error'] = "Error updating time-off request: " . $conn->error;
        }
    } elseif ($action === 'delete') {
        $delete_sql = "DELETE FROM time_off_requests WHERE id = ?";
        $stmt = $conn->prepare($delete_sql);
        $stmt->bind_param('i', $time_off_id);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = "Time-off request deleted successfully";
        } else {
            $_SESSION['error'] = "Error deleting time-off request: " . $conn->error;
        }
    }
    
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Get all time-off requests with related information
$sql = "SELECT 
    tor.*, 
    u.name as student_name, 
    u.email as student_email,
    a.course, 
    a.department,
    COALESCE(granted_by.name, 'System') as supervisor_name,
    COALESCE(granted_by.email, '') as supervisor_email,
    COALESCE(granted_by.name, 'System') as granted_by_name,
    DATEDIFF(tor.end_date, tor.start_date) + 1 as days_requested
FROM time_off_requests tor
LEFT JOIN applications a ON tor.application_id = a.id
LEFT JOIN users u ON a.user_id = u.id
LEFT JOIN supervisor_table st ON a.id = st.application_id
LEFT JOIN supervisors s ON st.safety_officer_id = s.id
LEFT JOIN supervisors granted_by ON tor.supervisor_id = granted_by.id
ORDER BY tor.start_date DESC, tor.created_at DESC";

// Debug: Log the query and results
error_log("Time-off requests query: " . $sql);
$result = $conn->query($sql);
error_log("Time-off requests found: " . ($result ? $result->num_rows : 0));

$result = $conn->query($sql);
$time_off_requests = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Time Off Requests - Admin | Sony Sugar Attachment Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <style>
        body {
            background: #f8f9fa;
            color: #333;
        }
        .logo-img {
            display: flex;
            justify-content: center;
            margin-bottom: 1.5rem;
        }
        .logo-img img {
            max-height: 80px;
            width: auto;
        }
        .page-header {
            margin-bottom: 1.5rem;
        }
        .page-title {
            color: #2c3e50;
            font-weight: 600;
        }
        .text-brown {
            color: #8B4513;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        .card-header {
            background: #0d6efd;
            color: white;
            border-radius: 10px 10px 0 0 !important;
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
        }
        .status-approved {
            background: #d4edda;
            color: #155724;
        }
        .status-rejected {
            background: #f8d7da;
            color: #721c24;
        }
        .btn-action {
            width: 30px;
            height: 30px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin: 0 2px;
        }
        .table-responsive {
            border-radius: 0.5rem;
            overflow: hidden;
        }
        .table thead th {
            background: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
        }
        .table tbody tr:hover {
            background-color: rgba(13, 110, 253, 0.05);
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <!-- Logo centered above the header -->
        <div class="logo-img">
            <img src="../sony logo.png" alt="Sony Sugar">
        </div>
        
        <!-- Page Header -->
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col">
                    <h1 class="page-title mb-0 text-brown">Time Off Requests</h1>
                </div>
            </div>
        </div>
        
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php 
                echo $_SESSION['success'];
                unset($_SESSION['success']);
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php 
                echo $_SESSION['error'];
                unset($_SESSION['error']);
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <div class="card mb-4">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="fas fa-calendar-minus me-2"></i>Time Off Requests
                    </h5>
                    <span class="badge bg-white text-primary"><?php echo count($time_off_requests); ?> Total</span>
                </div>
            </div>
            <div class="card-body p-0">
                <?php if (!empty($time_off_requests)): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Student</th>
                                    <th>Course</th>
                                    <th>Department</th>
                                    <th>Time Off Period</th>
                                    <th>Reason</th>
                                    <th>Supervisor</th>
                                    <th>Status</th>
                                    <th>Granted By</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($time_off_requests as $request): 
                                    $statusClass = 'status-' . $request['status'];
                                    $startDate = new DateTime($request['start_date']);
                                    $endDate = new DateTime($request['end_date']);
                                    $now = new DateTime();
                                    $isUpcoming = $startDate > $now;
                                    $isCurrent = $startDate <= $now && $endDate >= $now;
                                    $dateFormat = 'M j, Y g:i A';
                                ?>
                                    <tr class="<?php echo $isCurrent ? 'table-info' : ''; ?>">
                                        <td>
                                            <div class="fw-semibold"><?php echo htmlspecialchars($request['student_name']); ?></div>
                                            <small class="text-muted"><?php echo htmlspecialchars($request['student_email']); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($request['course']); ?></td>
                                        <td><?php echo htmlspecialchars($request['department']); ?></td>
                                        <td>
                                            <div class="d-flex flex-column">
                                                <div class="fw-semibold">
                                                    <?php echo $startDate->format($dateFormat); ?>
                                                    <i class="fas fa-arrow-right mx-1"></i>
                                                    <?php echo $endDate->format($dateFormat); ?>
                                                </div>
                                                <div class="text-muted small">
                                                    <?php 
                                                        $interval = $startDate->diff($endDate);
                                                        $hours = $interval->h + ($interval->days * 24);
                                                        echo $hours . ' hours';
                                                        if ($interval->days > 0) {
                                                            echo ' (' . ($interval->days + 1) . ' days)';
                                                        }
                                                    ?>
                                                </div>
                                                <?php if ($isCurrent): ?>
                                                    <span class="badge bg-info text-dark mt-1">Ongoing</span>
                                                <?php elseif ($isUpcoming): ?>
                                                    <span class="badge bg-warning text-dark mt-1">Upcoming</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary mt-1">Completed</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td><?php echo nl2br(htmlspecialchars($request['reason'])); ?></td>
                                        <td>
                                            <div class="fw-semibold"><?php echo $request['supervisor_name'] !== null ? htmlspecialchars($request['supervisor_name']) : 'N/A'; ?></div>
                                            <small class="text-muted"><?php echo $request['supervisor_email'] !== null ? htmlspecialchars($request['supervisor_email']) : ''; ?></small>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo $statusClass; ?>">
                                                <?php echo ucfirst($request['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($request['granted_by_name'])): ?>
                                                <div class="fw-semibold"><?php echo htmlspecialchars($request['granted_by_name']); ?></div>
                                                <small class="text-muted">
                                                    <?php 
                                                        $created = new DateTime($request['created_at']);
                                                        echo $created->format('M j, Y g:i A');
                                                    ?>
                                                </small>
                                            <?php else: ?>
                                                <span class="text-muted">System</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex">
                                                <?php if ($request['status'] === 'pending'): ?>
                                                    <form method="POST" class="me-1">
                                                        <input type="hidden" name="time_off_id" value="<?php echo $request['id']; ?>">
                                                        <button type="submit" name="action" value="approve" class="btn btn-sm btn-success btn-action" title="Approve">
                                                            <i class="fas fa-check"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="me-1">
                                                        <input type="hidden" name="time_off_id" value="<?php echo $request['id']; ?>">
                                                        <button type="submit" name="action" value="reject" class="btn btn-sm btn-danger btn-action" title="Reject">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <form method="POST" onsubmit="return confirm('Are you sure you want to delete this request?');">
                                                    <input type="hidden" name="time_off_id" value="<?php echo $request['id']; ?>">
                                                    <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger btn-action" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center p-5">
                        <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                        <h4>No Time Off Requests</h4>
                        <p class="text-muted">When time off requests are submitted, they will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>
</html>
