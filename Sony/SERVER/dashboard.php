<?php
// Start secure session
session_start();
session_regenerate_id(true);

// Include logging functionality
require_once 'logger.php';
app_log_request_start('dashboard.php');

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
    app_log_event('auth', 'unauthorized_dashboard_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ], 'WARN');
    header("Location: login.php");
    exit();
}

// Log successful dashboard access
app_log_event('dashboard', 'page_access', [
    'user_id' => $_SESSION['user'],
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

// Include database connection with error handling
require_once 'db.php';

// Initialize variables
$user_id = $_SESSION['user'];
$applications = [];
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
    // Set passport paths with proper directory handling
    if (!empty($user_data['passport'])) {
        // Sanitize the filename to prevent directory traversal
        $passportFile = basename($user_data['passport']);
        
        // Define the relative and absolute paths
        $uploadDir = 'uploads/passports/';
        $passportPath = $uploadDir . $passportFile;
        $passportAbsolutePath = __DIR__ . '/' . $uploadDir . $passportFile;
        
        // For Infinity hosting, ensure the path is web-accessible
        $passportPath = ltrim($passportPath, '/');
        
        // Verify the file exists before using it
        if (!file_exists($passportAbsolutePath)) {
            // Fallback to a default image if the file doesn't exist
            $passportPath = 'assets/images/default-avatar.png';
            $passportAbsolutePath = __DIR__ . '/' . $passportPath;
        }
    }

    // Fetch applications with more details
    $app_stmt = $conn->prepare("SELECT id, course, department, start_date, end_date, status, message FROM applications WHERE user_id = ?");
    $app_stmt->bind_param("i", $user_id);
    $app_stmt->execute();
    $applications = $app_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $app_stmt->close();
    // Fetch messages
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
    $doc_stmt = $conn->prepare("SELECT title, file_path, uploaded_at FROM general_forms ORDER BY uploaded_at DESC");
    $doc_stmt->execute();
    $documents = $doc_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $doc_stmt->close();

} catch (Exception $e) {
    // Display user-friendly message
    $error_message = "A system error occurred. Please try again later.";
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Dashboard - Sony Sugar Attachment Portal</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Student attachment application dashboard">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-..." crossorigin="anonymous" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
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
            margin: 1.5rem 0;
        }

        .logo-img img {
            max-width: 150px;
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

        .top-right-btn {
            position: absolute;
            top: auto;
            right: 115px;
            z-index: 1050;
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

        /* New Feature Styles */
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
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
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
            border: 3px solid var(--primary-color);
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
            color: var(--success-color);
            font-weight: 600;
        }

        .timeline-progress .step.completed::after {
            content: '✓';
            margin-left: 0.25rem;
            color: var(--success-color);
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
            margin-bottom: 0.5rem;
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
            font-size: 0.875rem;
            color: #6c757d;
        }

        .calendar-day {
            text-align: center;
            padding: 0.5rem;
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 0.25rem;
            cursor: pointer;
            transition: all 0.2s ease;
            min-height: 2.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .calendar-day:hover {
            background-color: #e9ecef;
            transform: scale(1.05);
        }

        .calendar-day.today {
            background-color: #0d6efd;
            color: white;
            font-weight: 600;
        }

        .calendar-day.other-month {
            color: #adb5bd;
            background: #f8f9fa;
        }

        .event-dot {
            position: absolute;
            bottom: 4px;
            left: 50%;
            transform: translateX(-50%);
            width: 6px;
            height: 6px;
            background-color: #0d6efd;
            border-radius: 50%;
        }

        .calendar-day.today .event-dot {
            background-color: white;
        }

        .upcoming-events {
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid #dee2e6;
        }

        .event-item {
            transition: all 0.2s ease;
            margin-bottom: 0.5rem;
        }

        .event-item:hover {
            background-color: #f8f9fa;
        }

        .event-badge {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 0.5rem;
        }

        .event-badge.event { background-color: #0d6efd; }
        .event-badge.deadline { background-color: #dc3545; }
        .event-badge.meeting { background-color: #198754; }
        .event-badge.review { background-color: #ffc107; }

        /* Status Cards */
        .status-card {
            transition: all 0.3s ease;
            cursor: pointer;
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
        }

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
    <style>
        /* Button hover effects */
        .btn {
            transition: all 0.3s ease-in-out;
        }
        
        .btn:hover {
            transform: translateY(-2px);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        /* Custom button styles */
        .btn-custom {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            border: none;
            color: white;
            font-weight: 600;
            letter-spacing: 0.5px;
        }
        
        .btn-custom:hover {
            background: linear-gradient(135deg, #2e59d9 0%, #1e3a8a 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(78, 115, 223, 0.3);
        }
        
        /* Quick action buttons */
        .quick-action-btn {
            width: 100%;
            height: 100%;
            min-height: 100px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            border: 2px dashed transparent;
            transition: all 0.3s ease;
        }
        
        .quick-action-btn:hover {
            border-color: var(--bs-primary);
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        .quick-action-btn i {
            font-size: 1.75rem;
            margin-bottom: 0.5rem;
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

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .quick-action-btn {
                min-height: 80px;
                padding: 1rem 0.5rem;
            }
            
            .quick-action-btn i {
                font-size: 1.5rem;
            }
            
            .update-btn {
                bottom: 1rem;
                right: 1rem;
                padding: 0.6rem 1.2rem;
                font-size: 0.9rem;
            }
        }
    </style>
    <style>
        /* Calendar Styles */
        .calendar-container {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .calendar-weekdays {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            text-align: center;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        
        .calendar-days {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 4px;
        }
        
        .calendar-day {
            aspect-ratio: 1;
            padding: 0.5rem;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            position: relative;
        }
        
        .calendar-day.empty {
            background-color: #f8f9fa;
            border: none;
        }
        
        .calendar-day.today {
            background-color: #e7f5ff;
            font-weight: bold;
        }
        
        .day-number {
            font-size: 0.9rem;
            margin-bottom: 0.25rem;
        }
        
        .day-events {
            font-size: 0.7rem;
            max-height: 60%;
            overflow: hidden;
        }
        
        .status-card {
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .status-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>


<div class="container py-4 fade-in">
    <?php if (isset($error_message)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error_message) ?></div>
    <?php endif; ?>

    <div class="logo-img">
        <img src="sony logo.png" alt="Sony Sugar Company Logo" class="img-fluid" />
    </div>
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
        <h1 class="dashboard-title h2 mb-0"><i class="bi bi-speedometer2 me-2"></i>My Applications</h1>
        <div class="d-flex gap-2">
            <a href="apply.php" class="btn btn-custom rounded-pill px-4 py-2 mt-2 mt-md-0">
                <i class="bi bi-plus-circle me-2"></i>New Application
            </a>
            <button type="button" 
                    class="btn btn-outline-primary rounded-pill px-4 py-2 mt-2 mt-md-0" 
                    data-bs-toggle="modal" 
                    data-bs-target="#documentModal">
                <i class="bi bi-folder2-open me-2"></i>Available Documents
            </button>
            <button type="button" 
                    class="btn btn-outline-danger rounded-pill px-4 py-2 mt-2 mt-md-0" 
                    data-bs-toggle="modal" 
                    data-bs-target="#deleteAccountModal">
                <i class="bi bi-trash me-2"></i>Delete Account
            </button>
        </div>
    </div>

    <!-- Profile Section -->
    <div class="profile-section text-center">
        <?php if (!empty($passportFile) && file_exists($passportAbsolutePath)): ?>
            <img
                src="<?= htmlspecialchars($passportPath) ?>"
                alt="Passport Photo"
                class="profile-img mb-3"
            />
        <?php else: ?>
            <div class="text-muted mb-3"><i class="bi bi-person-circle fs-1"></i><br>No passport uploaded</div>
        <?php endif; ?>

        <?php if (!empty($user_data['phone'])): ?>
            <div class="mb-4">
                <h5 class="h6 text-muted">Phone Number</h5>
                <p class="fs-5 fw-semibold"><?= htmlspecialchars($user_data['phone']) ?></p>
            </div>
        <?php endif; ?>

        <button
            onclick="window.location.href='update_profile.php'"
            class="btn btn-primary update-btn mt-3"
        >
            <i class="bi bi-pencil-square"></i>
            <span>Update Profile</span>
        </button>

        <!-- Profile Enhancement Section -->
        <div class="row mt-4">
            <div class="col-md-4">
                <div class="profile-stat">
                    <i class="bi bi-file-earmark-text text-primary fs-2"></i>
                    <h6 class="mt-2">Applications</h6>
                    <span class="badge bg-primary"><?= count($applications) ?></span>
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
                    <h6 class="mt-2">Active Periods</h6>
                    <span class="badge bg-info"><?= count(array_filter($applications, fn($app) => $app['status'] === 'approved')) ?></span>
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
                    <button class="btn btn-outline-primary quick-action-btn" onclick="showApplicationStatus()">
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
            <h5 class="dashboard-title mb-0"><i class="bi bi-timeline me-2"></i>Application Progress Timeline</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($applications)): ?>
                <?php foreach ($applications as $app): ?>
                    <div class="timeline-item mb-4">
                        <div class="timeline-header d-flex align-items-center">
                            <div class="timeline-icon me-3">
                                <?php
                                $status = $app['status'];
                                $badgeClass = match($status) {
                                    'approved' => 'badge-approved',
                                    'rejected' => 'badge-rejected',
                                    default => 'badge-pending'
                                };
                                $iconClass = match($status) {
                                    'approved' => 'bi-check-circle-fill text-success',
                                    'rejected' => 'bi-x-circle-fill text-danger',
                                    default => 'bi-clock-fill text-warning'
                                };
                                ?>
                                <i class="bi <?= $iconClass ?> fs-4"></i>
                            </div>
                            <div class="timeline-title">
                                <h6 class="mb-1"><?= htmlspecialchars($app['course']) ?> - <?= htmlspecialchars($app['department']) ?></h6>
                                <small class="text-muted"><?= htmlspecialchars(date('M d, Y', strtotime($app['start_date']))) ?> to <?= htmlspecialchars(date('M d, Y', strtotime($app['end_date']))) ?></small>
                            </div>
                            <div class="ms-auto">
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
                    <p class="mt-2">No applications to display</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Applications Table -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 border-0">
            <h5 class="mb-0 d-flex align-items-center">
                <i class="fas fa-clipboard-list text-primary me-2"></i>
                My Applications
                <span class="badge bg-primary ms-2"><?= count($applications) ?></span>
            </h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Course</th>
                            <th>Department</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($applications)): ?>
                            <?php foreach ($applications as $row): 
                                $status = strtolower($row['status']);
                                $badgeClass = match($status) {
                                    'approved' => 'bg-success',
                                    'rejected' => 'bg-danger',
                                    default => 'bg-warning text-dark'
                                };
                            ?>
                                <tr class="position-relative">
                                    <td class="ps-4 fw-medium">
                                        <i class="fas fa-graduation-cap text-muted me-2"></i>
                                        <?= htmlspecialchars($row['course']) ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border">
                                            <?= htmlspecialchars($row['department']) ?>
                                        </span>
                                    </td>
                                    <td class="text-nowrap">
                                        <i class="far fa-calendar-alt text-muted me-1"></i>
                                        <?= htmlspecialchars(date('M d, Y', strtotime($row['start_date']))) ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <i class="far fa-calendar-alt text-muted me-1"></i>
                                        <?= htmlspecialchars(date('M d, Y', strtotime($row['end_date']))) ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $badgeClass ?> rounded-pill px-3">
                                            <?= ucfirst($status) ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-2">
                                            <?php if ($status === 'approved'): ?>
                                                <a href="generate_confirmation.php?id=<?= $row['id'] ?>" 
                                                   class="btn btn-sm btn-outline-success" 
                                                   target="_blank"
                                                   title="Generate Confirmation Letter">
                                                    <i class="fas fa-file-pdf me-1"></i> Letter
                                                </a>
                                            <?php endif; ?>
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-primary" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#applicationModal<?= $row['id'] ?>"
                                                    title="View Details">
                                                <i class="fas fa-eye me-1"></i> View
                                            </button>
                                            <?php if ($status === 'pending'): ?>
                                                <a href="edit_application.php?id=<?= $row['id'] ?>" 
                                                   class="btn btn-sm btn-outline-warning"
                                                   title="Edit Application">
                                                    <i class="fas fa-edit me-1"></i> Edit
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>

                                <!-- Application Details Modal (Existing modal code remains exactly the same) -->
                                <div class="modal fade" id="applicationModal<?= $row['id'] ?>" tabindex="-1" aria-labelledby="applicationModalLabel<?= $row['id'] ?>" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="applicationModalLabel<?= $row['id'] ?>">
                                                    Application Details
                                                </h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <p><strong>Course:</strong> <?= htmlspecialchars($row['course']) ?></p>
                                                        <p><strong>Department:</strong> <?= htmlspecialchars($row['department']) ?></p>
                                                        <p><strong>Start Date:</strong> <?= htmlspecialchars(date('M d, Y', strtotime($row['start_date']))) ?></p>
                                                        <p><strong>End Date:</strong> <?= htmlspecialchars(date('M d, Y', strtotime($row['end_date']))) ?></p>
                                                        <p><strong>Status:</strong> 
                                                            <span class="badge badge-status <?= $badgeClass ?>">
                                                                <?= ucfirst($status) ?>
                                                            </span>
                                                        </p>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <p><strong>Student Name:</strong> <?= htmlspecialchars($user_data['name']) ?></p>
                                                        <p><strong>Email:</strong> <?= htmlspecialchars($user_data['email']) ?></p>
                                                        <p><strong>Institution:</strong> <?= htmlspecialchars($user_data['institution']) ?></p>
                                                        <p><strong>Phone:</strong> <?= htmlspecialchars($user_data['phone']) ?></p>
                                                    </div>
                                                </div>
                                                <?php if (!empty($row['message'])): ?>
                                                    <div class="mt-3">
                                                        <strong>Additional Message:</strong>
                                                        <p class="mt-2"><?= nl2br(htmlspecialchars($row['message'])) ?></p>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="modal-footer">
                                                <?php if ($status === 'approved'): ?>
                                                    <a href="generate_confirmation.php?id=<?= $row['id'] ?>" 
                                                       class="btn btn-success rounded-pill px-4 py-2" 
                                                       target="_blank">
                                                        <i class="fas fa-file-pdf me-2"></i>Generate Confirmation Letter
                                                    </a>
                                                <?php endif; ?>
                                                <button type="button" class="btn btn-outline-secondary rounded-pill px-4 py-2" data-bs-dismiss="modal">
                                                    <i class="fas fa-times me-2"></i>Close
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-5">
                                    <div class="py-4">
                                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No Applications Found</h5>
                                        <p class="text-muted mb-0">You haven't submitted any applications yet.</p>
                                        <a href="apply.php" class="btn btn-primary mt-3">
                                            <i class="fas fa-plus me-1"></i> New Application
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if (!empty($applications)): ?>
            <div class="card-footer bg-white border-0 pt-0">
                <div class="d-flex justify-content-between align-items-center">
                    <div class="text-muted small">
                        Showing <strong>1</strong> to <strong><?= count($applications) ?></strong> of <strong><?= count($applications) ?></strong> entries
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Admin Messages -->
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
                                    <small class="text-muted">
                                        <i class="bi bi-clock me-1"></i><?= date('M d, Y h:i A', strtotime($msg['created_at'])) ?>
                                    </small>
                                  
                                    <!-- Debug: <?= htmlspecialchars($msg['id']) ?> -->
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

<!-- Delete Account Confirmation Modal -->
<div class="modal fade" id="deleteAccountModal" tabindex="-1" aria-labelledby="deleteAccountModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="deleteAccountModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Confirm Account Deletion
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="lead">Are you sure you want to delete your account?</p>
                <p class="text-muted">This action cannot be undone. All your data will be permanently removed from our system.</p>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="confirmDelete">
                    <label class="form-check-label" for="confirmDelete">
                        I understand that this action is irreversible
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-1"></i>Cancel
                </button>
                <form action="delete_account.php" method="POST" id="deleteAccountForm" class="d-inline">
                    <button type="submit" class="btn btn-danger rounded-pill px-4" id="confirmDeleteBtn" disabled>
                        <i class="bi bi-trash me-1"></i>Delete My Account
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Documents Modal -->
<div class="modal fade" id="documentModal" tabindex="-1" aria-labelledby="documentModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="documentModalLabel">📄 Available Documents</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <?php if (!empty($documents)): ?>
            <?php foreach ($documents as $doc): ?>
                <div class="document-card mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="document-title"><?= htmlspecialchars($doc['title']) ?></div>
                            <small class="text-muted">Uploaded on <?= date('F j, Y', strtotime($doc['uploaded_at'])) ?></small>
                        </div>
                        <?php
                        // Secure file download link
                        $filePath = 'uploads/' . htmlspecialchars($doc['file_path']);
                        $absolutePath = __DIR__ . '/' . ltrim($filePath, '/');
                        
                        // Check if file exists and is within the allowed directory
                        if (file_exists($absolutePath) && strpos(realpath($absolutePath), realpath(__DIR__ . '/uploads/')) === 0) {
                            // Create a secure download link using a download handler
                            $downloadUrl = 'uploads/' . htmlspecialchars($doc['file_path']);
                            ?>
                            <a class="btn btn-sm btn-success" href="<?= htmlspecialchars($downloadUrl) ?>" download>
                                <i class="bi bi-download me-1"></i>Download
                            </a>
                            <?php
                        } else {
                            ?>
                            <button class="btn btn-sm btn-secondary" disabled title="File not available">
                                <i class="bi bi-exclamation-triangle me-1"></i>Unavailable
                            </button>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="alert alert-info">No documents available.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-..." crossorigin="anonymous"></script>
<script>
    // Add any necessary JavaScript here
    document.addEventListener('DOMContentLoaded', function() {
        // Enhance accessibility for interactive elements
        document.querySelectorAll('[tabindex="0"]').forEach(el => {
            el.addEventListener('keypress', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    this.click();
                }
            });
        });

        // Message deletion (AJAX)
        document.querySelectorAll('.delete-message-btn').forEach(btn => {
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

        // Enable/disable delete button based on checkbox
        const confirmCheckbox = document.getElementById('confirmDelete');
        const confirmButton = document.getElementById('confirmDeleteBtn');
        
        if (confirmCheckbox && confirmButton) {
            confirmCheckbox.addEventListener('change', function() {
                confirmButton.disabled = !this.checked;
            });
        }
    });
</script>

<!-- Quick Action Button Functions -->
<script>
    // Application Status Function
    window.showApplicationStatus = function() {
        const applications = <?= json_encode($applications) ?>;
        let statusCounts = { pending: 0, under_review: 0, approved: 0, rejected: 0 };
        
        applications.forEach(app => {
            statusCounts[app.status] = (statusCounts[app.status] || 0) + 1;
        });

        const statusHtml = `
            <div class="modal fade" id="statusModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title"><i class="bi bi-graph-up me-2"></i>Application Status Overview</h5>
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
                                <div class="progress-bar bg-warning" style="width: ${applications.length > 0 ? (statusCounts.pending / applications.length) * 100 : 0}%"></div>
                                <div class="progress-bar bg-info" style="width: ${applications.length > 0 ? ((statusCounts.under_review || 0) / applications.length) * 100 : 0}%"></div>
                                <div class="progress-bar bg-success" style="width: ${applications.length > 0 ? (statusCounts.approved / applications.length) * 100 : 0}%"></div>
                                <div class="progress-bar bg-danger" style="width: ${applications.length > 0 ? (statusCounts.rejected / applications.length) * 100 : 0}%"></div>
                            </div>
                            <p class="text-muted text-center">Total Applications: ${applications.length}</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>`;
        
        document.body.insertAdjacentHTML('beforeend', statusHtml);
        const modal = new bootstrap.Modal(document.getElementById('statusModal'));
        modal.show();
        
        // Clean up after modal is hidden
        document.getElementById('statusModal').addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    };

    // Document Manager Function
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
                                                <a href="uploads/${doc.file_path}" class="btn btn-sm btn-outline-primary w-100" download>
                                                    <i class="bi bi-download me-1"></i>Download
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                `).join('')}
                            </div>
                            ${documents.length === 0 ? '<div class="text-center text-muted py-4"><i class="bi bi-inbox fs-1"></i><p>No documents available</p></div>' : ''}
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>`;
        
        document.body.insertAdjacentHTML('beforeend', documentHtml);
        const modal = new bootstrap.Modal(document.getElementById('documentManagerModal'));
        modal.show();
        
        // Document search functionality
        if (documents.length > 0) {
            document.getElementById('documentSearch').addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase();
                document.querySelectorAll('.document-item').forEach(item => {
                    const title = item.querySelector('.card-title').textContent.toLowerCase();
                    item.style.display = title.includes(searchTerm) ? 'block' : 'none';
                });
            });

            // Document filter functionality
            document.getElementById('documentFilter').addEventListener('change', function() {
                const filterValue = this.value;
                const now = new Date();
                
                document.querySelectorAll('.document-item').forEach(item => {
                    const dateText = item.querySelector('.card-text').textContent;
                    const uploadDate = new Date(dateText.replace('Uploaded: ', ''));
                    const daysDiff = Math.floor((now - uploadDate) / (1000 * 60 * 60 * 24));
                    
                    let showItem = true;
                    if (filterValue === 'recent' && daysDiff > 7) {
                        showItem = false;
                    } else if (filterValue === 'month' && uploadDate.getMonth() !== now.getMonth()) {
                        showItem = false;
                    }
                    
                    item.style.display = showItem ? 'block' : 'none';
                });
            });
        }
        
        // Clean up modal after it's hidden
        document.getElementById('documentManagerModal').addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    };

    // Calendar View Function
    window.showCalendar = function() {
        console.log('Calendar button clicked'); // Debug log
        try {
            const applications = <?= json_encode($applications) ?>;
            console.log('Applications data:', applications); // Debug log
            
            const currentDate = new Date();
            const currentMonth = currentDate.getMonth();
            const currentYear = currentDate.getFullYear();
            
            console.log('Creating calendar modal...'); // Debug log
            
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
                                            ${applications && applications.length > 0 ? applications.map(app => `
                                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <strong>${app.course || 'Internship'}</strong><br>
                                                        <small class="text-muted">${app.department || 'Department'}</small>
                                                    </div>
                                                    <div class="text-end">
                                                        <span class="badge bg-primary">${app.status || 'pending'}</span><br>
                                                        <small>${app.start_date ? new Date(app.start_date).toLocaleDateString() : 'No date'} - ${app.end_date ? new Date(app.end_date).toLocaleDateString() : 'No date'}</small>
                                                    </div>
                                                </li>
                                            `).join('') : '<li class="list-group-item">No applications found</li>'}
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
                </div>`;
            
            // Remove any existing calendar modals
            const existingModal = document.getElementById('calendarModal');
            if (existingModal) {
                existingModal.remove();
            }
            
            document.body.insertAdjacentHTML('beforeend', calendarHtml);
            
            // Initialize the modal
            const modalElement = document.getElementById('calendarModal');
            if (!modalElement) {
                throw new Error('Failed to create calendar modal');
            }
            
            const modal = new bootstrap.Modal(modalElement);
            
            // Show the modal
            modal.show();
            
            // Initialize calendar
            console.log('Rendering calendar...');
            renderCalendar(currentMonth, currentYear);
            
            // Clean up modal after it's hidden
            modalElement.addEventListener('hidden.bs.modal', function() {
                console.log('Calendar modal hidden, removing...');
                this.remove();
            });
            
        } catch (error) {
            console.error('Error in showCalendar:', error);
            alert('Error loading calendar. Please check the console for details.');
        }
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
        document.getElementById('calendarTitle').textContent = 
            new Date(currentCalendarYear, currentCalendarMonth).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
        renderCalendar(currentCalendarMonth, currentCalendarYear);
    }

    function nextMonth() {
        currentCalendarMonth++;
        if (currentCalendarMonth > 11) {
            currentCalendarMonth = 0;
            currentCalendarYear++;
        }
        document.getElementById('calendarTitle').textContent = 
            new Date(currentCalendarYear, currentCalendarMonth).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
        renderCalendar(currentCalendarMonth, currentCalendarYear);
    }
</script>

<!-- Communication Center Function -->
<script>
    // Communication Center Function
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
            </div>`;
        
        document.body.insertAdjacentHTML('beforeend', communicationHtml);
        const modal = new bootstrap.Modal(document.getElementById('communicationModal'));
        modal.show();
        
        // Clean up modal after it's hidden
        document.getElementById('communicationModal').addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    };
</script>

<!-- Add this CSS for the calendar -->
<style>
    .calendar-container {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }
    
    .calendar-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1rem;
    }
    
    .calendar-weekdays {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        text-align: center;
        font-weight: bold;
        margin-bottom: 0.5rem;
    }
    
    .calendar-days {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 4px;
    }
    
    .calendar-day {
        aspect-ratio: 1;
        padding: 0.5rem;
        border: 1px solid #dee2e6;
        border-radius: 4px;
        position: relative;
    }
    
    .calendar-day.empty {
        background-color: #f8f9fa;
        border: none;
    }
    
    .calendar-day.today {
        background-color: #e7f5ff;
        font-weight: bold;
    }
    
    .day-number {
        font-size: 0.9rem;
        margin-bottom: 0.25rem;
    }
    
    .day-events {
        font-size: 0.7rem;
        max-height: 60%;
        overflow: hidden;
    }
    
    .status-card {
        transition: all 0.3s ease;
        cursor: pointer;
    }
    
    .status-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }
</style>
</body>
</html>