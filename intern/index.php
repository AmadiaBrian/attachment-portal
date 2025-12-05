<?php
session_start();
session_regenerate_id(true);

// Security headers (optional but recommended)
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
	header("Location: ../login.php");
	exit();
}

// Include database connection from the root directory
$dbPath = __DIR__ . '/../db.php';
if (!file_exists($dbPath)) {
    die('Database configuration file not found at: ' . $dbPath);
}
require_once $dbPath;

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to utf8mb4 for full Unicode support
$conn->set_charset('utf8mb4');

$user_id = $_SESSION['user'];
$internships = [];
$messages = [];
$user_data = ['passport' => '', 'phone' => '', 'name' => '', 'email' => '', 'institution' => ''];
$passportPath = '';
$passportAbsolutePath = '';

try {
	// Fetch user data with all required fields
	$user_stmt = $conn->prepare("SELECT passport, phone, name, email, institution FROM users WHERE id = ?");
	$user_stmt->bind_param("i", $user_id);
	$user_stmt->execute();
	$user_result = $user_stmt->get_result();
	$user_data = $user_result->fetch_assoc() ?: $user_data;
	$user_stmt->close();

	// Set passport paths
	if (!empty($user_data['passport'])) {
		$passportFile = basename($user_data['passport']);
		$passportPath = '../uploads/passports/' . $passportFile;
		$passportAbsolutePath = __DIR__ . '/../uploads/passports/' . $passportFile;
	}

	// Fetch internship applications with more details
	$app_stmt = $conn->prepare("SELECT id, course AS company, department AS position, start_date, end_date, status, attachment_pdf FROM internship_applications WHERE user_id = ?");
	if (!$app_stmt) {
		die("Prepare failed: " . $conn->error);
	}

	$app_stmt->bind_param("i", $user_id);

	if (!$app_stmt->execute()) {
		die("Execute failed: " . $app_stmt->error);
	}

	$result = $app_stmt->get_result();
	if ($result === false) {
		die("get_result failed");
	}

	$internships = $result->fetch_all(MYSQLI_ASSOC);
	$app_stmt->close();

	// Fetch messages (include ID for delete)
	$msg_stmt = $conn->prepare("SELECT id, message, status, created_at FROM messages WHERE user_id = ? ORDER BY created_at DESC");
	$msg_stmt->bind_param("i", $user_id);
	$msg_stmt->execute();
	$messages = $msg_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
	$msg_stmt->close();

	// Mark unread messages as read
	if (!empty($messages)) {
		$update_stmt = $conn->prepare("UPDATE messages SET status = 'read' WHERE user_id = ? AND status = 'unread'");
		$update_stmt->bind_param("i", $user_id);
		$update_stmt->execute();
		$update_stmt->close();
	}

	// Fetch documents for modal
	$documents = [];
	if ($conn) {
		$doc_stmt = $conn->prepare("SELECT title, file_path, uploaded_at FROM general_forms ORDER BY uploaded_at DESC");
		if ($doc_stmt) {
			$doc_stmt->execute();
			$result = $doc_stmt->get_result();
			if ($result) {
				$documents = $result->fetch_all(MYSQLI_ASSOC);
			}
			$doc_stmt->close();
		}
	}

} catch (Exception $e) {
	$error_message = "A system error occurred. Please try again later.";
}

// Don't close the connection here as it's needed for the rest of the page
// $conn->close();
?>


<!-- Later in your HTML part -->

<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error_message) ?></div>
<?php endif; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Dashboard - Internship Portal</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Student internship dashboard">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
    <style>
        <?php include 'dashboard-style.css'; ?>
        
        /* New Feature Styles for Intern Dashboard */
        .profile-stat {
            text-align: center;
            padding: 1rem;
            border-radius: 0.5rem;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            transition: all 0.3s ease;
        }

        .profile-stat:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .quick-action-btn {
            transition: all 0.3s ease;
            border-radius: 0.5rem;
            padding: 1rem 0.75rem;
            font-weight: 500;
        }

        .quick-action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }

        .bg-gradient-primary {
            background: linear-gradient(135deg, #0057a4 0%, #003366 100%);
        }

        .timeline-item {
            border-left: 3px solid #e9ecef;
            padding-left: 1.5rem;
            position: relative;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -0.75rem;
            top: 0.5rem;
            width: 1.5rem;
            height: 1.5rem;
            background: #fff;
            border: 3px solid #0057a4;
            border-radius: 50%;
        }

        .timeline-icon {
            width: 3rem;
            height: 3rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
            border-radius: 50%;
        }

        .timeline-progress .step {
            font-size: 0.75rem;
            color: #6c757d;
            position: relative;
        }

        .timeline-progress .step.completed {
            color: #28a745;
            font-weight: 600;
        }

        .timeline-progress .step.completed::after {
            content: '✓';
            margin-left: 0.25rem;
            color: #28a745;
        }

        .progress {
            border-radius: 1rem;
            background-color: #e9ecef;
        }

        .progress-bar {
            border-radius: 1rem;
            transition: width 0.6s ease;
        }

        /* Calendar Styles */
        .calendar-container {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 0.5rem;
        }

        .calendar-weekdays {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 0.25rem;
        }

        .calendar-week {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 0.25rem;
        }

        .calendar-day-header {
            text-align: center;
            font-weight: 600;
            padding: 0.5rem;
            background: #0057a4;
            color: white;
            border-radius: 0.25rem;
            font-size: 0.875rem;
        }

        .calendar-day {
            text-align: center;
            padding: 0.5rem;
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 0.25rem;
            cursor: pointer;
            transition: all 0.2s ease;
            min-height: 2.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .calendar-day:hover {
            background: #e9ecef;
            transform: scale(1.05);
        }

        /* Status Cards */
        .status-card {
            transition: all 0.3s ease;
            border-radius: 0.5rem;
        }

        .status-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        /* Message Items */
        .message-item {
            transition: all 0.2s ease;
        }

        .message-item:hover {
            background: #f8f9fa;
            transform: translateX(5px);
        }

        /* Document Grid */
        .document-item .card {
            transition: all 0.3s ease;
        }

        .document-item .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        /* Enhanced Mobile Responsiveness */
        @media (max-width: 767.98px) {
            html, body {
                width: 100%;
                overflow-x: hidden;
                -webkit-text-size-adjust: 100%;
                -ms-text-size-adjust: 100%;
            }
            
            .container {
                max-width: 100%;
                width: 100%;
                margin: 0;
                padding: 0 8px;
                box-sizing: border-box;
            }
            
            .table-responsive {
                width: 100%;
                margin-bottom: 15px;
                overflow-y: hidden;
                -ms-overflow-style: -ms-autohiding-scrollbar;
                -webkit-overflow-scrolling: touch;
            }
            
            .card {
                margin: 8px 0;
                border-radius: 0;
                border-left: none;
                border-right: none;
            }
            
            .card-header {
                padding: 12px 8px;
            }
            
            .btn, .btn-custom {
                display: block;
                width: 100%;
                margin: 5px 0;
                white-space: normal;
                padding: 8px 12px;
            }
            
            .action-buttons .btn {
                margin: 5px 0;
            }
            
            .profile-section {
                margin: 8px 0;
                padding: 12px 8px;
            }
            
            .profile-img {
                width: 80px;
                height: 80px;
            }
        }
        
        /* Desktop Styles */
        @media (min-width: 768px) {
            .container {
                max-width: 1350px;
                margin: 0 auto;
                padding: 0 15px;
            }
            
            .card {
                margin: 20px 0;
                border-radius: 8px;
                border: 1px solid #e9ecef;
            }
            
            .card-header {
                padding: 1rem 1.25rem;
            }
            
            .btn, .btn-custom {
                display: inline-block;
                width: auto;
                margin: 0 5px 10px 0;
                white-space: nowrap;
                padding: 0.5rem 1rem;
            }
            
            .action-buttons .btn {
                margin: 0 5px 5px 0;
            }
            
            .profile-section {
                margin: 20px 0;
                padding: 20px;
            }
            
            .profile-img {
                width: 120px;
                height: 120px;
            }
            
            .table-responsive {
                overflow-x: visible;
                -webkit-overflow-scrolling: auto;
            }
            
            .custom-table {
                width: 100%;
                table-layout: auto;
            }
        }
            
            .profile-stat, .quick-action-btn {
                margin-bottom: 1rem;
            }
            
            .timeline-item {
                padding-left: 1rem;
            }
            
            .timeline-steps {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .timeline-steps .step {
                text-align: center;
                font-size: 0.8rem;
            }
            
            .table-responsive {
                border: 0;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            
            .custom-table {
                min-width: 100%;
                width: max-content;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .action-buttons .btn {
                width: 100%;
                margin: 0.2rem 0;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            
            .profile-section {
                padding: 1rem;
            }
            
            .profile-img {
                width: 100px;
                height: 100px;
            }
            
            .card {
                margin-bottom: 1rem;
            }
            
            .card-header {
                padding: 0.75rem 1rem;
            }
            
            .btn-custom, .btn {
                padding: 0.5rem 0.75rem;
                font-size: 0.875rem;
            }
            
            .dashboard-title {
                font-size: 1.25rem;
            }
        }
        
        @media (max-width: 576px) {
            .logo-img img { 
                max-width: 100px; 
            }
            
            .profile-section {
                padding: 0.75rem;
                margin-bottom: 1rem;
            }
            
            .profile-stat {
                padding: 0.75rem 0.5rem;
            }
            
            .profile-stat i {
                font-size: 1.5rem !important;
            }
            
            .btn-custom, .btn {
                font-size: 0.8rem;
                padding: 0.4rem 0.6rem;
            }
            
            .table td, .table th {
                padding: 0.5rem;
                font-size: 0.85rem;
            }
            
            .modal-dialog {
                margin: 0.5rem;
            }
            
            .custom-table thead { 
                display: none; 
            }
            
            .custom-table, .custom-table tbody, .custom-table tr, .custom-table td { 
                display: block; 
                width: 100%; 
            }
            
            .custom-table tr { 
                background: #fff; 
                border: 1px solid #e9ecef; 
                border-radius: 8px; 
                margin-bottom: 1rem; 
                padding: 0.5rem; 
            }
            
            .custom-table td { 
                text-align: right;
                padding-left: 50%;
                position: relative;
                border-bottom: 1px solid #eee;
            }
            
            .custom-table td:last-child { 
                border-bottom: none; 
            }
            
            .custom-table td::before { 
                content: attr(data-label); 
                position: absolute; 
                left: 0.75rem; 
                top: 0.5rem; 
                width: calc(50% - 1rem); 
                text-align: left; 
                font-weight: 600; 
                color: #6c757d; 
            }
        }
    </style>
</head>
<style>
            .logo-img {
    display: flex;
    justify-content: center;
    align-items: center;
    margin-bottom: 1.5rem;
}

.logo-img img {
    max-width: 120px; /* Adjust size as needed */
    height: auto;
    filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
}
</style>
<style>
        /* Base button styles */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-weight: 500;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            transition: all 0.2s ease-in-out;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .btn-sm {
            padding: 0.25rem 0.75rem;
            font-size: 0.875rem;
        }

        .btn-lg {
            padding: 0.75rem 1.5rem;
            font-size: 1.1rem;
        }

        /* Primary button */
        .btn-primary {
            background: linear-gradient(135deg, #0d6efd, #0b5ed7);
            border: none;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #0b5ed7, #0a58ca);
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(13, 110, 253, 0.2);
        }

        /* Secondary button */
        .btn-outline-secondary {
            border: 1px solid #dee2e6;
            color: #6c757d;
        }

        .btn-outline-secondary:hover {
            background-color: #f8f9fa;
            color: #6c757d;
            border-color: #dee2e6;
        }

        /* Success button */
        .btn-outline-success {
            color: #198754;
            border: 1px solid #198754;
        }

        .btn-outline-success:hover {
            background-color: #198754;
            color: white;
        }

        /* Danger button */
        .btn-outline-danger {
            color: #dc3545;
            border: 1px solid #dc3545;
        }

        .btn-outline-danger:hover {
            background-color: #dc3545;
            color: white;
        }

        /* Quick action buttons */
        .quick-action-btn {
            height: 120px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 1.5rem 0.5rem;
            border: 2px dashed #dee2e6;
            transition: all 0.3s ease;
            background-color: #f8f9fa;
        }

        .quick-action-btn i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            display: block;
        }

        .quick-action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-color: #0d6efd;
            background-color: #f1f8ff;
        }

        /* Custom button */
        .btn-custom {
            background: linear-gradient(135deg, #6c757d, #5a6268);
            color: white;
            border: none;
        }

        .btn-custom:hover {
            background: linear-gradient(135deg, #5a6268, #495057);
            color: white;
            transform: translateY(-1px);
        }

        /* Update profile button */
        .update-btn {
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 1.25rem;
            border-radius: 0.5rem;
            font-weight: 500;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .update-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
        }

        .update-btn i {
            font-size: 1rem;
            margin-right: 0.5rem;
        }

        .update-btn span {
            display: inline !important;
        }
</style>
<body>
<div class="container py-4 fade-in">
    

    <div class="logo-img">
        <img src="../sony logo.png" alt="Sony Sugar Company Logo" class="img-fluid" />
    </div>

    <!-- Delete Account Button with Confirmation Modal -->
    <div class="d-flex justify-content-end mb-4">
        <button type="button" class="btn btn-outline-danger d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#deleteAccountModal">
            <i class="fas fa-user-slash"></i>
            <span>Delete My Account</span>
        </button>
    </div>

    <!-- Delete Account Confirmation Modal -->
    <div class="modal fade" id="deleteAccountModal" tabindex="-1" aria-labelledby="deleteAccountModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="deleteAccountModalLabel">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Confirm Account Deletion
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-column align-items-center text-center p-3">
                        <div class="bg-danger bg-opacity-10 rounded-circle p-3 mb-3">
                            <i class="fas fa-exclamation-circle text-danger" style="font-size: 2.5rem;"></i>
                        </div>
                        <h5 class="fw-bold mb-2">Are you sure?</h5>
                        <p class="text-muted mb-4">
                            This action cannot be undone. All your data will be permanently deleted, including:
                        </p>
                        <ul class="text-start text-muted w-100 mb-4">
                            <li>Your profile information</li>
                            <li>All internship applications</li>
                            <li>Submitted documents and files</li>
                            <li>Account settings and preferences</li>
                        </ul>
                        <p class="text-danger fw-bold">
                            <i class="fas fa-exclamation-circle me-2"></i>
                            This action is irreversible!
                        </p>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <form action="delete_account.php" method="POST" class="w-100">
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-danger btn-lg py-2 fw-bold">
                                <i class="fas fa-trash-alt me-2"></i>
                                Yes, Delete My Account Permanently
                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times me-2"></i>
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
        <h1 class="dashboard-title h2 mb-0"><i class="bi bi-speedometer2 me-2"></i>My Internships</h1>
        <div class="d-flex gap-2">
            <a href="intern_aply.php" class="btn btn-custom mt-2 mt-md-0"><i class="bi bi-plus-circle me-1"></i>New Internship Application</a>
            <button type="button" 
                    class="btn btn-custom mt-2 mt-md-0" 
                    data-bs-toggle="modal" 
                    data-bs-target="#documentModal">
                📄 Available Documents
            </button>
        </div>
    </div>

    <div class="profile-section text-center">
        <?php if (!empty($passportFile) && file_exists($passportAbsolutePath)): ?>
            <img src="<?= htmlspecialchars($passportPath) ?>" alt="Passport Photo" class="profile-img mb-3" />
        <?php else: ?>
            <div class="text-muted mb-3"><i class="bi bi-person-circle fs-1"></i><br>No passport uploaded</div>
        <?php endif; ?>

        <?php if (!empty($user_data['phone'])): ?>
            <div class="mb-4">
                <h5 class="h6 text-muted">Phone Number</h5>
                <p class="fs-5 fw-semibold"><?= htmlspecialchars($user_data['phone']) ?></p>
            </div>
        <?php endif; ?>

        <button onclick="window.location.href='update_profile.php'" class="btn btn-primary update-btn mt-3">
            <i class="bi bi-pencil-square"></i>
            <span>Update Profile</span>
        </button>
    </div>

    <!-- Profile Enhancement Section -->
    <div class="profile-section text-center mt-4">
        <div class="row">
            <div class="col-md-4">
                <div class="profile-stat">
                    <i class="bi bi-briefcase text-primary fs-2"></i>
                    <h6 class="mt-2">Internships</h6>
                    <span class="badge bg-primary"><?= count($internships) ?></span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="profile-stat">
                    <i class="bi bi-chat-dots text-success fs-2"></i>
                    <h6 class="mt-2">Messages</h6>
                    <span class="badge bg-success"><?= count($messages) ?></span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="profile-stat">
                    <i class="bi bi-calendar-check text-info fs-2"></i>
                    <h6 class="mt-2">Active Internships</h6>
                    <span class="badge bg-info"><?= count(array_filter($internships, fn($intern) => $intern['status'] === 'approved')) ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions Panel -->
    <div class="card mb-4">
        <div class="card-header bg-gradient-primary text-white">
            <h5 class="mb-0"><i class="bi bi-lightning-charge me-2"></i>Quick Actions</h5>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3 col-sm-6">
                    <button class="btn btn-outline-primary quick-action-btn" onclick="showInternshipStatus()">
                        <i class="bi bi-graph-up me-2"></i>Status Overview
                    </button>
                </div>
                <div class="col-md-3 col-sm-6">
                    <button class="btn btn-outline-success quick-action-btn" onclick="showDocumentManager()">
                        <i class="bi bi-folder2-open me-2"></i>Document Manager
                    </button>
                </div>
                <div class="col-md-3 col-sm-6">
                    <button class="btn btn-outline-info quick-action-btn" onclick="showCalendar()">
                        <i class="bi bi-calendar3 me-2"></i>Calendar View
                    </button>
                </div>
                <div class="col-md-3 col-sm-6">
                    <button class="btn btn-outline-warning quick-action-btn" onclick="showCommunicationCenter()">
                        <i class="bi bi-chat-square-text me-2"></i>Messages
                    </button>
                </div>
            </div>
        </div>
    </div>

    

    <!-- Application Status Timeline -->
    <div class="card mb-4">
        <div class="card-header bg-white">
            <h5 class="dashboard-title mb-0"><i class="bi bi-timeline me-2"></i>Internship Progress Timeline</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($internships)): ?>
                <?php foreach ($internships as $internship): ?>
                    <div class="timeline-item mb-4">
                        <div class="timeline-header d-flex align-items-center">
                            <div class="timeline-icon me-3">
                                <?php
                                $status = strtolower($internship['status']);
                                $iconClass = match($status) {
                                    'approved' => 'bi-check-circle-fill text-success',
                                    'rejected' => 'bi-x-circle-fill text-danger',
                                    default => 'bi-clock-fill text-warning'
                                };
                                ?>
                                <i class="bi <?= $iconClass ?> fs-4"></i>
                            </div>
                            <div class="timeline-title">
                                <h6 class="mb-1"><?= htmlspecialchars($internship['company']) ?> - <?= htmlspecialchars($internship['position']) ?></h6>
                                <small class="text-muted"><?= htmlspecialchars(date('M d, Y', strtotime($internship['start_date']))) ?> to <?= htmlspecialchars(date('M d, Y', strtotime($internship['end_date']))) ?></small>
                            </div>
                            <div class="ms-auto">
                                <?php
                                $badgeClass = match($status) {
                                    'approved' => 'badge-approved',
                                    'rejected' => 'badge-rejected',
                                    default => 'badge-pending'
                                };
                                ?>
                                <span class="badge badge-status <?= $badgeClass ?>">
                                    <?= ucfirst($status) ?>
                                </span>
                            </div>
                        </div>
                        <div class="timeline-progress mt-3">
                            <div class="progress" style="height: 8px;">
                                <?php
                                $progress = match($status) {
                                    'approved' => 100,
                                    'rejected' => 100,
                                    'under_review' => 75,
                                    'pending' => 25,
                                    default => 0
                                };
                                ?>
                                <div class="progress-bar bg-<?= $status === 'approved' ? 'success' : ($status === 'rejected' ? 'danger' : 'warning') ?>" 
                                     style="width: <?= $progress ?>%"></div>
                            </div>
                            <div class="status-badges d-flex flex-wrap gap-2 mt-2">
                                <span class="badge <?= $progress >= 25 ? 'bg-primary' : 'bg-secondary' ?>">Submitted</span>
                                <span class="badge <?= $progress >= 50 ? 'bg-info' : 'bg-secondary' ?>">Under Review</span>
                                <span class="badge <?= $progress >= 75 ? 'bg-warning' : 'bg-secondary' ?>">Processing</span>
                                <span class="badge <?= $progress >= 100 ? ($status === 'approved' ? 'bg-success' : 'bg-danger') : 'bg-secondary' ?>">
                                    <?= $status === 'approved' ? 'Approved' : ($status === 'rejected' ? 'Rejected' : 'Pending') ?>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-center text-muted py-4">
                    <i class="bi bi-inbox fs-1"></i>
                    <p class="mt-2">No internships to display</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Internships Table -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 border-0">
            <h5 class="mb-0 d-flex align-items-center">
                <i class="fas fa-clipboard-list text-primary me-2"></i>
                My Internship Applications
                <?php if (!empty($internships)): ?>
                    <span class="badge bg-primary ms-2"><?= count($internships) ?></span>
                <?php endif; ?>
            </h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">#</th>
                            <th>Company</th>
                            <th>Position</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($internships)): ?>
                            <?php foreach ($internships as $index => $row): 
                                $status = strtolower($row['status']);
                                $badgeClass = match($status) {
                                    'approved' => 'bg-success',
                                    'rejected' => 'bg-danger',
                                    'under_review' => 'bg-info',
                                    default => 'bg-warning text-dark'
                                };
                            ?>
                                <tr class="position-relative">
                                    <td class="ps-4 fw-medium"><?= $index + 1 ?></td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <i class="fas fa-building me-2 text-muted"></i>
                                            <?= htmlspecialchars($row['company']) ?>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($row['position']) ?></td>
                                    <td><?= date('M d, Y', strtotime($row['start_date'])) ?></td>
                                    <td><?= date('M d, Y', strtotime($row['end_date'])) ?></td>
                                    <td class="text-center">
                                        <span class="badge <?= $badgeClass ?> rounded-pill px-3">
                                            <?= ucwords(str_replace('_', ' ', $status)) ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-2">
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-primary" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#internshipModal<?= $row['id'] ?>"
                                                    title="View Details">
                                                <i class="fas fa-eye me-1"></i> View
                                            </button>
                                            <?php if ($status === 'approved' && !empty($row['attachment_pdf'])): ?>
                                                <a href="generate_intern_confirmation.php?id=<?= $row['id'] ?>" 
                                                   class="btn btn-sm btn-outline-success"
                                                   title="Download Confirmation">
                                                    <i class="fas fa-download me-1"></i> Confirmation
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                
                                <!-- Details Modal -->
                                <div class="modal fade" id="internshipModal<?= $row['id'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header bg-light">
                                                <h5 class="modal-title">
                                                    <i class="fas fa-info-circle text-primary me-2"></i>
                                                    Internship Details
                                                </h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="row g-4">
                                                    <div class="col-md-6">
                                                        <div class="bg-light p-3 rounded mb-3">
                                                            <h6 class="text-muted mb-3">
                                                                <i class="fas fa-building me-2"></i>Company Details
                                                            </h6>
                                                            <p class="mb-2">
                                                                <strong>Company:</strong> 
                                                                <span class="float-end"><?= htmlspecialchars($row['company']) ?></span>
                                                            </p>
                                                            <p class="mb-2">
                                                                <strong>Position:</strong> 
                                                                <span class="float-end"><?= htmlspecialchars($row['position']) ?></span>
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="bg-light p-3 rounded mb-3">
                                                            <h6 class="text-muted mb-3">
                                                                <i class="far fa-calendar-alt me-2"></i>Duration
                                                            </h6>
                                                            <p class="mb-2">
                                                                <strong>Start Date:</strong> 
                                                                <span class="float-end"><?= date('F d, Y', strtotime($row['start_date'])) ?></span>
                                                            </p>
                                                            <p class="mb-0">
                                                                <strong>End Date:</strong> 
                                                                <span class="float-end"><?= date('F d, Y', strtotime($row['end_date'])) ?></span>
                                                            </p>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <div class="bg-light p-3 rounded mb-3">
                                                    <h6 class="text-muted mb-3">
                                                        <i class="fas fa-info-circle me-2"></i>Status Information
                                                    </h6>
                                                    <div class="d-flex align-items-center justify-content-between">
                                                        <div>
                                                            <span class="badge <?= $badgeClass ?> rounded-pill px-3 py-2">
                                                                <?= ucwords(str_replace('_', ' ', $status)) ?>
                                                            </span>
                                                        </div>
                                                        <?php if ($status === 'approved' && !empty($row['attachment_pdf'])): ?>
                                                            <a href="generate_intern_confirmation.php?id=<?= $row['id'] ?>" 
                                                               class="btn btn-success">
                                                                <i class="fas fa-download me-2"></i>Download Confirmation Letter
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                    <i class="fas fa-times me-1"></i> Close
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-5">
                                    <div class="py-4">
                                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No Internships Found</h5>
                                        <p class="text-muted mb-0">You haven't applied for any internships yet.</p>
                                        <a href="intern_aply.php" class="btn btn-primary mt-3">
                                            <i class="fas fa-plus me-1"></i> Apply Now
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if (!empty($internships)): ?>
            <div class="card-footer bg-white border-0 pt-0">
                <div class="d-flex justify-content-between align-items-center">
                    <div class="text-muted small">
                        Showing <strong>1</strong> to <strong><?= count($internships) ?></strong> of <strong><?= count($internships) ?></strong> entries
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <div class="card">
        <div class="card-header bg-white">
            <h2 class="dashboard-title h5 mb-0"><i class="bi bi-chat-dots me-2"></i>Messages from Admin</h2>
        </div>
        <div class="card-body p-0">
            <?php if (!empty($messages)): ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($messages as $msg): ?>
                        <li class="list-group-item <?= $msg['status'] === 'unread' ? 'fw-bold' : '' ?>" data-message-id="<?= (int)$msg['id'] ?>">
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="me-3"><?= htmlspecialchars($msg['message']) ?></div>
                                <div class="d-flex align-items-center flex-shrink-0">
                                    <small class="text-muted"><i class="bi bi-clock me-1"></i><?= date('M d, Y h:i A', strtotime($msg['created_at'])) ?></small>
                                   
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="text-muted p-4 text-center">You have no messages yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
	document.addEventListener('DOMContentLoaded', function() {
		document.querySelectorAll('.delete-message-btn').forEach(function(btn) {
			btn.addEventListener('click', async function() {
				if (!confirm('Delete this message?')) return;
				let id = this.getAttribute('data-message-id');
				console.log('Button data-message-id:', id);
				console.log('Button element:', this);
				if (!id) {
					const li = this.closest('li[data-message-id]');
					if (li) id = li.getAttribute('data-message-id');
					console.log('Fallback li data-message-id:', id);
				}
				if (!id) {
					alert('Missing message ID. Please refresh the page and try again.');
					return;
				}
				console.log('Sending delete request for message ID:', id);
				try {
					const res = await fetch('delete_message.php', {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: new URLSearchParams({ message_id: id })
					});
					const data = await res.json();
					console.log('Delete response:', data);
					if (data && data.success) {
						const li = this.closest('li');
						if (li) li.remove();
					} else {
						alert(data && data.message ? data.message : 'Failed to delete message');
					}
				} catch (e) {
					console.error('Delete error:', e);
					alert('Network error. Please try again.');
				}
			});
		});
	});
</script>
<style>
        :root {
            --primary-color: #0057a4;
            --primary-dark: #003366;
            --secondary-color: #00264d;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
        }

        body {
            background: #f8f9fa;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            line-height: 1.6;
        }

        .dashboard-title {
            font-weight: 600;
            color: var(--secondary-color);
        }

        .btn-custom {
            background-color: var(--primary-color);
            color: #fff;
            transition: all 0.3s ease;
            border: none;
            padding: 0.5rem 1.25rem;
        }

        .btn-custom:hover, .btn-custom:focus {
            background-color: var(--primary-dark);
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .btn-success {
            background-color: var(--success-color);
            border-color: var(--success-color);
        }

        .btn-success:hover {
            background-color: #218838;
            border-color: #1e7e34;
        }

        .custom-table th {
            background-color: var(--primary-dark);
            color: #fff;
            text-align: center;
            vertical-align: middle;
        }

        .custom-table td {
            vertical-align: middle;
        }

        .badge-status {
            padding: 0.5rem 0.75rem;
            font-size: 0.8rem;
            border-radius: 20px;
            font-weight: 500;
            text-transform: capitalize;
        }

        .badge-pending {
            background-color: var(--warning-color);
            color: #212529;
        }

        .badge-approved {
            background-color: var(--success-color);
            color: #fff;
        }

        .badge-rejected {
            background-color: var(--danger-color);
            color: #fff;
        }

        .fade-in {
            animation: fadeIn 0.7s ease-in-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .list-group-item {
            border-left: 5px solid var(--primary-color);
            transition: all 0.2s ease;
        }

        .list-group-item:hover {
            background-color: #f8f9fa;
        }

        .list-group-item.fw-bold {
            background-color: #e9f5ff;
        }

        .card {
            border: none;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            border-radius: 0.5rem;
            overflow: hidden;
            margin-bottom: 1.5rem;
        }

        .card-header {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .logo-img {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .logo-img img {
            max-width: 120px; /* Adjust size as needed */
            height: auto;
            filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
        }

        .profile-section {
            background: #fff;
            border-radius: 0.5rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .profile-img {
            width: 120px;
            height: 120px;
            object-fit: cover;
            border-radius: 50%;
            box-shadow: 0 0 12px rgba(0, 0, 0, 0.1);
            border: 3px solid #fff;
        }

        .update-btn {
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 1.25rem;
            border-radius: 0.5rem;
            font-weight: 500;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .update-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
        }

        .update-btn i {
            font-size: 1rem;
            margin-right: 0.5rem;
        }

        .update-btn span {
            display: inline !important;
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .document-card {
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 1rem;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
        }

        .document-title {
            font-weight: 600;
        }

        @media (max-width: 768px) {
            .table-responsive {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            
            .d-flex.justify-content-between {
                flex-direction: column;
                gap: 1rem;
            }
            
            .btn-custom {
                width: 100%;
            }

            .action-buttons {
                flex-direction: column;
            }
        }

        /* Extra-small devices: stack table rows elegantly */
        @media (max-width: 576px) {
            .logo-img img { max-width: 110px; }
            .dashboard-title { font-size: 1.25rem; }
            .profile-section { padding: 1.0rem; }
            .custom-table thead { display: none; }
            .custom-table, .custom-table tbody, .custom-table tr, .custom-table td { display: block; width: 100%; }
            .custom-table tr { background: #fff; border: 1px solid #e9ecef; border-radius: 8px; margin-bottom: 1rem; padding: 0.5rem 0.5rem; }
            .custom-table td { text-align: right; padding-left: 50%; position: relative; border: none; border-bottom: 1px dashed #eee; }
            .custom-table td:last-child { border-bottom: none; }
            .custom-table td::before { content: attr(data-label); position: absolute; left: 0.75rem; top: 0.5rem; width: calc(50% - 1rem); text-align: left; font-weight: 600; color: #6c757d; }
            .action-buttons .btn { width: 100%; }
        }
    </style>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php
include '../db.php';

$sql = "SELECT title, file_path, uploaded_at FROM general_forms ORDER BY uploaded_at DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Available Documents</title>

    <!-- Bootstrap CSS & JS -->
   
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <style>
        body {
            padding: 1rem;
            background-color: #f5f5f5;
        }

        .document-card {
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 1rem;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
        }

        .document-title {
            font-weight: 600;
        }

        .top-right-btn {
            position: absolute;
            top: auto;
            right: 115px;
            z-index: 1050;
        }
    </style>
</head>
<body>


</div>

<!-- ✅ Modal -->
<div class="modal fade" id="documentModal" tabindex="-1" aria-labelledby="documentModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="documentModalLabel">📄 Available Documents</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="document-card mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="document-title"><?= htmlspecialchars($row['title']) ?></div>
                            <small class="text-muted">Uploaded on <?= date('F j, Y', strtotime($row['uploaded_at'])) ?></small>
                        </div>
                        <a class="btn btn-sm btn-success" href="../uploads/<?= htmlspecialchars($row['file_path']) ?>" download>
                            Download
                        </a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="alert alert-info">No documents available.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
    // New Feature Functions for Intern Dashboard
    window.showInternshipStatus = function() {
        const internships = <?= json_encode($internships) ?>;
        let statusCounts = { pending: 0, under_review: 0, approved: 0, rejected: 0 };
        
        internships.forEach(intern => {
            statusCounts[intern.status] = (statusCounts[intern.status] || 0) + 1;
        });

        const statusHtml = `
            <div class="modal fade" id="statusModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title"><i class="bi bi-graph-up me-2"></i>Internship Status Overview</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row text-center mb-4">
                                <div class="col-md-3">
                                    <div class="status-card bg-warning text-dark p-3 rounded">
                                        <h3>${statusCounts.pending}</h3>
                                        <p class="mb-0">Pending</p>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="status-card bg-info text-white p-3 rounded">
                                        <h3>${statusCounts.under_review || 0}</h3>
                                        <p class="mb-0">Under Review</p>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="status-card bg-success text-white p-3 rounded">
                                        <h3>${statusCounts.approved}</h3>
                                        <p class="mb-0">Approved</p>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="status-card bg-danger text-white p-3 rounded">
                                        <h3>${statusCounts.rejected}</h3>
                                        <p class="mb-0">Rejected</p>
                                    </div>
                                </div>
                            </div>
                            <div class="progress mb-3" style="height: 25px;">
                                <div class="progress-bar bg-warning" style="width: ${internships.length > 0 ? (statusCounts.pending / internships.length) * 100 : 0}%"></div>
                                <div class="progress-bar bg-info" style="width: ${internships.length > 0 ? (statusCounts.under_review / internships.length) * 100 : 0}%"></div>
                                <div class="progress-bar bg-success" style="width: ${internships.length > 0 ? (statusCounts.approved / internships.length) * 100 : 0}%"></div>
                                <div class="progress-bar bg-danger" style="width: ${internships.length > 0 ? (statusCounts.rejected / internships.length) * 100 : 0}%"></div>
                            </div>
                            <p class="text-muted text-center">Total Internships: ${internships.length}</p>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        document.body.insertAdjacentHTML('beforeend', statusHtml);
        const modal = new bootstrap.Modal(document.getElementById('statusModal'));
        modal.show();
        
        // Clean up modal after it's hidden
        document.getElementById('statusModal').addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    };

    window.showDocumentManager = function() {
        const documents = <?= json_encode($documents ?? []) ?>;
        const documentHtml = `
            <div class="modal fade" id="documentManagerModal" tabindex="-1">
                <div class="modal-dialog modal-xl">
                    <div class="modal-content">
                        <div class="modal-header bg-success text-white">
                            <h5 class="modal-title"><i class="bi bi-folder2-open me-2"></i>Document Manager</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                                        <input type="text" class="form-control" id="documentSearch" placeholder="Search documents...">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <select class="form-select" id="documentFilter">
                                        <option value="">All Documents</option>
                                        <option value="recent">Recent (Last 7 days)</option>
                                        <option value="month">This Month</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row" id="documentGrid">
                                ${documents.map(doc => `
                                    <div class="col-md-6 col-lg-4 mb-3 document-item">
                                        <div class="card h-100">
                                            <div class="card-body text-center">
                                                <i class="bi bi-file-earmark-text text-primary fs-1 mb-3"></i>
                                                <h6 class="card-title">${doc.title}</h6>
                                                <p class="card-text text-muted small">Uploaded: ${new Date(doc.uploaded_at).toLocaleDateString()}</p>
                                            </div>
                                            <div class="card-footer bg-transparent">
                                                <a href="uploads/${doc.file_path}" class="btn btn-sm btn-outline-primary" download>
                                                    <i class="bi bi-download me-1"></i>Download
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                `).join('')}
                            </div>
                            ${documents.length === 0 ? '<div class="text-center text-muted py-4"><i class="bi bi-inbox fs-1"></i><p>No documents available</p></div>' : ''}
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        document.body.insertAdjacentHTML('beforeend', documentHtml);
        const modal = new bootstrap.Modal(document.getElementById('documentManagerModal'));
        modal.show();
        
        // Document search functionality
        document.getElementById('documentSearch').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            document.querySelectorAll('.document-item').forEach(item => {
                const title = item.querySelector('.card-title').textContent.toLowerCase();
                item.style.display = title.includes(searchTerm) ? 'block' : 'none';
            });
        });
        
        // Clean up modal after it's hidden
        document.getElementById('documentManagerModal').addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    };

    window.showCalendar = function() {
        const internships = <?= json_encode($internships) ?>;
        const currentDate = new Date();
        const currentMonth = currentDate.getMonth();
        const currentYear = currentDate.getFullYear();
        
        const calendarHtml = `
            <div class="modal fade" id="calendarModal" tabindex="-1">
                <div class="modal-dialog modal-xl">
                    <div class="modal-content">
                        <div class="modal-header bg-info text-white">
                            <h5 class="modal-title"><i class="bi bi-calendar3 me-2"></i>Internship Calendar</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <h6>Important Dates</h6>
                                    <ul class="list-group">
                                        ${internships.map(intern => `
                                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                                <div>
                                                    <strong>${intern.company}</strong><br>
                                                    <small class="text-muted">${intern.position}</small>
                                                </div>
                                                <div class="text-end">
                                                    <span class="badge bg-primary">${intern.status}</span><br>
                                                    <small>${new Date(intern.start_date).toLocaleDateString()} - ${new Date(intern.end_date).toLocaleDateString()}</small>
                                                </div>
                                            </li>
                                        `).join('')}
                                    </ul>
                                </div>
                                <div class="col-md-6">
                                    <h6>Calendar View</h6>
                                    <div class="calendar-container">
                                        <div class="calendar-header d-flex justify-content-between align-items-center mb-3">
                                            <button class="btn btn-sm btn-outline-secondary" onclick="previousMonth()">
                                                <i class="bi bi-chevron-left"></i>
                                            </button>
                                            <h6 class="mb-0" id="calendarTitle">${new Date(currentYear, currentMonth).toLocaleDateString('en-US', { month: 'long', year: 'numeric' })}</h6>
                                            <button class="btn btn-sm btn-outline-secondary" onclick="nextMonth()">
                                                <i class="bi bi-chevron-right"></i>
                                            </button>
                                        </div>
                                        <div class="calendar-grid" id="calendarGrid">
                                            <!-- Calendar will be populated by JavaScript -->
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        document.body.insertAdjacentHTML('beforeend', calendarHtml);
        const modal = new bootstrap.Modal(document.getElementById('calendarModal'));
        modal.show();
        
        // Initialize calendar
        renderCalendar(currentMonth, currentYear);
        
        // Clean up modal after it's hidden
        document.getElementById('calendarModal').addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    };

    window.showCommunicationCenter = function() {
        const messages = <?= json_encode($messages) ?>;
        const communicationHtml = `
            <div class="modal fade" id="communicationModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header bg-warning text-dark">
                            <h5 class="modal-title"><i class="bi bi-chat-square-text me-2"></i>Communication Center</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <h6>Message Statistics</h6>
                                    <div class="row text-center">
                                        <div class="col-6">
                                            <div class="bg-primary text-white p-3 rounded">
                                                <h4>${messages.length}</h4>
                                                <small>Total Messages</small>
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <div class="bg-success text-white p-3 rounded">
                                                <h4>${messages.filter(m => m.status === 'read').length}</h4>
                                                <small>Read</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <h6>Quick Actions</h6>
                                    <div class="d-grid gap-2">
                                        <button class="btn btn-outline-primary btn-sm" onclick="composeMessage()">
                                            <i class="bi bi-pencil-square me-1"></i>Compose Message
                                        </button>
                                        <button class="btn btn-outline-info btn-sm" onclick="exportMessages()">
                                            <i class="bi bi-download me-1"></i>Export Messages
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="messages-list">
                                <h6>Recent Messages</h6>
                                ${messages.length > 0 ? messages.map(msg => `
                                    <div class="message-item p-3 border rounded mb-2 ${msg.status === 'unread' ? 'bg-light' : ''}">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div class="flex-grow-1">
                                                <p class="mb-1">${msg.message}</p>
                                                <small class="text-muted">
                                                    <i class="bi bi-clock me-1"></i>${new Date(msg.created_at).toLocaleString()}
                                                </small>
                                            </div>
                                            <span class="badge bg-${msg.status === 'unread' ? 'warning' : 'success'}">${msg.status}</span>
                                        </div>
                                    </div>
                                `).join('') : '<p class="text-muted text-center">No messages available</p>'}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        document.body.insertAdjacentHTML('beforeend', communicationHtml);
        const modal = new bootstrap.Modal(document.getElementById('communicationModal'));
        modal.show();
        
        // Clean up modal after it's hidden
        document.getElementById('communicationModal').addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    };

    // Calendar helper functions
    let currentCalendarMonth = new Date().getMonth();
    let currentCalendarYear = new Date().getFullYear();

    function renderCalendar(month, year) {
        const firstDay = new Date(year, month, 1);
        const lastDay = new Date(year, month + 1, 0);
        const startDate = new Date(firstDay);
        startDate.setDate(startDate.getDate() - firstDay.getDay());
        
        const calendarGrid = document.getElementById('calendarGrid');
        if (!calendarGrid) return;
        
        let calendarHTML = `
            <div class="calendar-weekdays d-flex mb-2">
                <div class="calendar-day-header">Sun</div>
                <div class="calendar-day-header">Mon</div>
                <div class="calendar-day-header">Tue</div>
                <div class="calendar-day-header">Wed</div>
                <div class="calendar-day-header">Thu</div>
                <div class="calendar-day-header">Fri</div>
                <div class="calendar-day-header">Sat</div>
            </div>
        `;
        
        for (let week = 0; week < 6; week++) {
            calendarHTML += '<div class="calendar-week d-flex">';
            for (let day = 0; day < 7; day++) {
                const currentDate = new Date(startDate);
                currentDate.setDate(startDate.getDate() + (week * 7) + day);
                
                const isCurrentMonth = currentDate.getMonth() === month;
                const isToday = currentDate.toDateString() === new Date().toDateString();
                
                calendarHTML += `
                    <div class="calendar-day ${isCurrentMonth ? '' : 'text-muted'} ${isToday ? 'bg-primary text-white' : ''}">
                        ${currentDate.getDate()}
                    </div>
                `;
            }
            calendarHTML += '</div>';
        }
        
        calendarGrid.innerHTML = calendarHTML;
    }

    function previousMonth() {
        currentCalendarMonth--;
        if (currentCalendarMonth < 0) {
            currentCalendarMonth = 11;
            currentCalendarYear--;
        }
        document.getElementById('calendarTitle').textContent = new Date(currentCalendarYear, currentCalendarMonth).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
        renderCalendar(currentCalendarMonth, currentCalendarYear);
    }

    function nextMonth() {
        currentCalendarMonth++;
        if (currentCalendarMonth > 11) {
            currentCalendarMonth = 0;
            currentCalendarYear++;
        }
        document.getElementById('calendarTitle').textContent = new Date(currentCalendarYear, currentCalendarMonth).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
        renderCalendar(currentCalendarMonth, currentCalendarYear);
    }

    // Helper functions for communication center
    window.composeMessage = function() {
        alert('Message composition feature coming soon!');
    };

    window.exportMessages = function() {
        const messages = <?= json_encode($messages) ?>;
        const csvContent = "data:text/csv;charset=utf-8," + 
            "Date,Message,Status\n" +
            messages.map(msg => 
                `${new Date(msg.created_at).toLocaleDateString()},"${msg.message}",${msg.status}`
            ).join("\n");
        
        const encodedUri = encodeURI(csvContent);
        const link = document.createElement("a");
        link.setAttribute("href", encodedUri);
        link.setAttribute("download", "internship_messages_export.csv");
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    };
</script>

</body>
</html> 