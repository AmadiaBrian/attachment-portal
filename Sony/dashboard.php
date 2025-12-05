<?php
// Start secure session
session_start();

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

// Include database connection
require_once 'db.php';
include 'includes/loading-spinner.php';

// Initialize variables
$user_id = $_SESSION['user'];
$user_data = ['name' => 'User', 'email' => '', 'institution' => '', 'passport' => ''];
$applications = [];
$messages = [];
$documents = [];
$recent_docs = []; // Initialize recent documents array
$unread_count = 0;
$error_message = '';

// Fetch user data
try {
    // Get user details
    $stmt = $conn->prepare("SELECT name, email, institution, passport, phone, role FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
    }
    $stmt->close();

    // Get applications
    $stmt = $conn->prepare("SELECT a.*, u.role FROM applications a JOIN users u ON a.user_id = u.id WHERE a.user_id = ? ORDER BY a.created_at DESC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Get messages
    $stmt = $conn->prepare("SELECT * FROM messages WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Get unread message count
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM messages WHERE user_id = ? AND status = 'unread'");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $unread_count = $stmt->get_result()->fetch_assoc()['count'];
    $stmt->close();

    // Get recent documents from general_forms
    $doc_query = "SELECT * FROM general_forms ORDER BY uploaded_at DESC LIMIT 5";
    $doc_result = $conn->query($doc_query);
    if ($doc_result && $doc_result->num_rows > 0) {
        $recent_docs = $doc_result->fetch_all(MYSQLI_ASSOC);
    }

    // Log successful dashboard access
    app_log_event('dashboard', 'access', [
        'user_id' => $user_id,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
} catch (Exception $e) {
    $error_message = "An error occurred while loading your dashboard. Please try again later.";
    app_log_event('dashboard', 'error', [
        'user_id' => $user_id,
        'error' => $e->getMessage(),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'ERROR');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo htmlspecialchars($user_data['name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        /* Sony Sidebar Mobile Styles */
        .sony-sidebar-toggler {
            border: 1px solid rgba(255,255,255,0.2);
        }
        
        /* Sidebar background color */
        #sonySidebarNav {
            background-color: #001a33;
        }
        
        @media (max-width: 767.98px) {
            #sonySidebarNav {
                position: fixed;
                top: 56px; /* Height of navbar */
                left: 0;
                bottom: 0;
                z-index: 1000;
                width: 280px;
                overflow-y: auto;
                box-shadow: 2px 0 5px rgba(0,0,0,0.1);
                transform: translateX(-100%);
                transition: transform 0.3s ease-in-out;
                background-color: #001a33;
            }
            #sonySidebarNav.show {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0 !important;
            }
            
            /* Ensure full height for sidebar content */
            #sonySidebarNav .d-flex {
                height: 100%;
            }
        }
        
        :root {
            --primary-color: #0057a4;
            --primary-dark: #003366;
            --secondary-color: #00264d;
            --accent-color: #ff6b35;
            --success-color: #2ecc71;
            --warning-color: #f39c12;
            --danger-color: #e74c3c;
            --light-bg: #f8f9fa;
            --dark-bg: #343a40;
            --border-radius: 8px;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }

        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #e8f0f8 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #333;
            min-height: 100vh;
        }

        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104));
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .sidebar {
            background: var(--primary-dark);
            min-height: 100vh;
            color: white;
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 0.7rem 1rem;
            margin: 0.2rem 0;
            border-radius: 4px;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
        }
        .sidebar .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 8px;
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 20px;
            transition: var(--transition);
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .welcome-card {
            background: linear-gradient(135deg, #8B5A2B, #A67C52);
            color: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            position: relative;
            overflow: hidden;
        }

        .welcome-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
            transform: rotate(30deg);
            pointer-events: none;
        }

        .welcome-card h2 {
            font-weight: 600;
            margin-bottom: 5px;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.2);
        }

        .welcome-card .text-white-75 {
            opacity: 0.85;
        }

        .wave {
            display: inline-block;
            animation: wave 2s infinite;
            transform-origin: 70% 70%;
        }

        @keyframes wave {
            0% { transform: rotate(0deg); }
            10% { transform: rotate(14deg); }
            20% { transform: rotate(-8deg); }
            30% { transform: rotate(14deg); }
            40% { transform: rotate(-4deg); }
            50% { transform: rotate(10deg); }
            60% { transform: rotate(0deg); }
            100% { transform: rotate(0deg); }
        }

        .profile-photo-container {
            position: relative;
            width: 120px;
            height: 120px;
            margin: 0 auto;
        }

        .profile-online-indicator {
            position: absolute;
            bottom: 10px;
            right: 10px;
            width: 16px;
            height: 16px;
            background-color: #28a745;
            border: 2px solid #fff;
            border-radius: 50%;
            box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.5);
        }

        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            text-transform: capitalize;
        }

        .status-pending { background-color: #fff3cd; color: #856404; }
        .status-approved { background-color: #d4edda; color: #155724; }
        .status-rejected { background-color: #f8d7da; color: #721c24; }
        .status-completed { background-color: #e2e3e5; color: #383d41; }

        .document-card {
            transition: transform 0.2s;
        }

        .document-card:hover {
            transform: translateY(-3px);
        }

        .document-icon {
            font-size: 1.5rem;
            margin-right: 10px;
            color: var(--primary-color);
        }

        .document-meta {
            font-size: 0.85rem;
            color: #6c757d;
        }

        @media (max-width: 768px) {
            .sidebar {
                position: fixed;
                z-index: 1000;
                width: 250px;
                height: 100%;
                left: -250px;
                transition: var(--transition);
            }
            .sidebar.show {
                left: 0;
            }
            .main-content {
                margin-left: 0;
            }
        }

        .profile-photo-sidebar {
            position: relative;
            width: 100px;
            height: 100px;
            margin: 0 auto 15px;
            transition: transform 0.3s ease;
        }

        .profile-photo-sidebar:hover {
            transform: scale(1.05);
        }

        .profile-photo-sidebar img {
            transition: all 0.3s ease;
        }

        .profile-photo-sidebar:hover img {
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .profile-photo-sidebar .position-absolute {
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Mobile sidebar styles */
.sidebar {
    transition: transform 0.3s ease-in-out;
}

.sidebar-toggler {
    display: none; /* Hidden by default on desktop */
    position: fixed;
    top: 15px;
    left: 15px;
    z-index: 1050;
    background: var(--primary-color);
    border: none;
    color: white;
    width: 40px;
    height: 40px;
    border-radius: 4px;
    font-size: 1.5rem;
}

.sidebar-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 1040;
}

/* Show sidebar toggler and adjust layout on mobile */
@media (max-width: 768px) {
    .sidebar-toggler {
        display: block;
    }

    .col-lg-2.sidebar {
        position: fixed;
        left: -250px;
        top: 0;
        bottom: 0;
        z-index: 1050;
        width: 250px;
        overflow-y: auto;
        transition: left 0.3s ease-in-out;
    }

    .col-lg-2.sidebar.show {
        left: 0;
    }

    .sidebar-overlay.show {
        display: block;
    }

    /* Push main content when sidebar is open */
    .col-lg-10.main-content {
        margin-left: 0;
        transition: margin-left 0.3s ease-in-out;
    }

    .col-lg-10.main-content.shifted {
        margin-left: 250px;
    }
}
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <button class="navbar-toggler sony-sidebar-toggler d-md-none me-2" type="button" data-bs-toggle="collapse" data-bs-target="#sonySidebarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <a class="navbar-brand" href="dashboard.php">
                <img src="sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Attachment Portal</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <i class="fas fa-ellipsis-v"></i>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="notificationsDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-bell"></i>
                            <?php if ($unread_count > 0): ?>
                                <span class="badge bg-danger rounded-pill"><?php echo $unread_count; ?></span>
                            <?php endif; ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="notificationsDropdown">
                            <?php if (!empty($messages)): ?>
                                <?php foreach (array_slice($messages, 0, 5) as $message): ?>
                                    <li>
                                        <a class="dropdown-item" href="view_message.php?id=<?php echo $message['id']; ?>">
                                            <div class="d-flex align-items-center">
                                                <div class="flex-shrink-0">
                                                    <i class="fas fa-envelope <?php echo $message['status'] === 'unread' ? 'text-primary' : 'text-muted'; ?>"></i>
                                                </div>
                                                <div class="flex-grow-1 ms-3">
                                                    <div class="fw-bold"><?php echo htmlspecialchars(substr($message['subject'] ?? 'Notification', 0, 30)); ?>...</div>
                                                    <div class="small text-muted"><?php echo date('M d, H:i', strtotime($message['created_at'])); ?></div>
                                                </div>
                                            </div>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <li><a class="dropdown-item" href="#">No new notifications</a></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center" href="messages.php">View all messages</a></li>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php if (!empty($user_data['passport']) && file_exists('uploads/passports/' . $user_data['passport'])): ?>
                                <img src="uploads/passports/<?php echo htmlspecialchars($user_data['passport']); ?>" 
                                     alt="Profile" 
                                     style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover; margin-right: 0.5rem;">
                            <?php else: ?>
                                <div style="width: 32px; height: 32px; border-radius: 50%; background: white; color: var(--primary-color); 
                                     display: flex; align-items: center; justify-content: center; font-weight: bold; margin-right: 0.5rem;">
                                    <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <span class="d-none d-md-inline"><?php echo htmlspecialchars(explode(' ', $user_data['name'])[0]); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                            <li><a class="dropdown-item" href="update_profile.php"><i class="fas fa-user-edit me-2"></i> Update Profile</a></li>
                            <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i> Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 p-0 collapse d-md-block" id="sonySidebarNav">
                <div class="d-flex flex-column p-3 h-100">
                    <!-- User Profile Summary -->
                    <div class="text-center mb-4">
                        <div class="position-relative d-inline-block mb-3">
                            <div class="profile-photo-sidebar">
                                <img src="<?php echo !empty($user_data['passport']) ? 'uploads/passports/' . htmlspecialchars($user_data['passport']) : 'assets/images/default-avatar.png'; ?>" 
                                     alt="Profile Photo" 
                                     class="img-fluid rounded-circle border border-3 border-white shadow"
                                     style="width: 100px; height: 100px; object-fit: cover;">
                                <span class="position-absolute bottom-0 end-0 bg-success rounded-circle p-1 border border-2 border-white">
                                    <i class="fas fa-check text-white" style="font-size: 0.7rem;"></i>
                                </span>
                            </div>
                        </div>
                        <h6 class="mb-1 fw-bold"><?php echo htmlspecialchars($user_data['name']); ?></h6>
                        <p class="text-muted small mb-0" style="color:gold !important;">
    <?php echo htmlspecialchars($user_data['institution'] ?? 'Student'); ?>
</p>

                        <span class="badge bg-primary mt-2"><?php echo ucfirst($user_data['role'] ?? 'user'); ?></span>
                    </div>

                    <ul class="nav nav-pills flex-column mb-auto">
                        <li class="nav-item">
                            <a href="dashboard.php" class="nav-link active">
                                <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                            </a>
                        </li>
                        <li>
                            <a href="update_profile.php" class="nav-link">
                                <i class="fas fa-user-edit me-2"></i> Update Profile
                            </a>
                        </li>
                        <li>
                            <a href="apply.php" class="nav-link">
                                <i class="fas fa-edit me-2"></i> New Application
                            </a>
                        </li>
                        <li>
                            <a href="my_applications.php" class="nav-link">
                                <i class="fas fa-file-alt me-2"></i> My Applications
                                <?php if (!empty($applications)): ?>
                                    <span class="badge bg-primary rounded-pill float-end"><?php echo count($applications); ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li>
                            <a href="documents.php" class="nav-link">
                                <i class="fas fa-file-pdf me-2"></i> Documents
                                <?php if (!empty($recent_docs)): ?>
                                    <span class="badge bg-primary rounded-pill float-end"><?php echo count($recent_docs); ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li>
                            <a href="messages.php" class="nav-link">
                                <i class="fas fa-envelope me-2"></i> Messages
                                <?php if ($unread_count > 0): ?>
                                    <span class="badge bg-danger rounded-pill float-end"><?php echo $unread_count; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li>
                            <a href="calendar.php" class="nav-link">
                                <i class="far fa-calendar-alt me-2"></i> Calendar
                            </a>
                        </li>
                        <li class="mt-3">
                            <a href="settings.php" class="nav-link">
                                <i class="fas fa-cog me-2"></i> Settings
                            </a>
                        </li>
                        <li>
                            <a href="help.php" class="nav-link">
                                <i class="fas fa-question-circle me-2"></i> Help & Support
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 p-4 main-content">
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($error_message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Welcome Card with Profile -->
                <div class="welcome-card mb-4">
                    <div class="row align-items-center">
                        <div class="col-md-2 col-4">
                            <div class="profile-photo-container">
                                <img src="<?php echo !empty($user_data['passport']) ? 'uploads/passports/' . htmlspecialchars($user_data['passport']) : 'assets/images/default-avatar.png'; ?>" 
                                     alt="Profile Photo" class="img-fluid rounded-circle border border-3 border-white shadow-sm" 
                                     style="width: 120px; height: 120px; object-fit: cover;">
                                <div class="profile-online-indicator"></div>
                            </div>
                        </div>
                        <div class="col-md-6 col-8">
                            <h2 class="mb-1">Welcome back, <?php echo htmlspecialchars(explode(' ', $user_data['name'])[0]); ?>! <span class="wave"></span></h2>
                            <p class="mb-0 text-white-75"><?php echo date('l, F j, Y'); ?></p>
                            <p class="mb-0">Here's what's happening with your applications today.</p>
                        </div>
                        <div class="col-md-4 text-md-end mt-3 mt-md-0">
                            <a href="update_profile.php" class="btn btn-outline-light btn-sm me-2" data-bs-toggle="tooltip" title="Update Profile">
                                <i class="fas fa-user-edit"></i>
                            </a>
                            <a href="apply.php" class="btn btn-light">
                                <i class="fas fa-plus me-2"></i> New Application
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Stats Cards -->
                <div class="row mb-4">
                    <div class="col-md-3 col-6 mb-3">
                        <div class="card h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="text-muted mb-1">Applications</h6>
                                        <h3 class="mb-0"><?php echo count($applications); ?></h3>
                                        <small class="text-muted">
                                            <?php 
                                            $pending = array_filter($applications, fn($app) => ($app['status'] ?? '') === 'pending');
                                            echo count($pending) . ' pending';
                                            ?>
                                        </small>
                                    </div>
                                    <div class="bg-primary bg-opacity-10 p-3 rounded">
                                        <i class="fas fa-file-alt text-primary"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6 mb-3">
                        <div class="card h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="text-muted mb-1">Unread Messages</h6>
                                        <h3 class="mb-0"><?php echo $unread_count; ?></h3>
                                        <small class="text-muted"><?php echo count($messages); ?> total</small>
                                    </div>
                                    <div class="bg-warning bg-opacity-10 p-3 rounded">
                                        <i class="fas fa-envelope text-warning"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6 mb-3">
                        <div class="card h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="text-muted mb-1">Documents</h6>
                                        <h3 class="mb-0"><?php echo count($recent_docs); ?></h3>
                                        <small class="text-muted">Available</small>
                                    </div>
                                    <div class="bg-success bg-opacity-10 p-3 rounded">
                                        <i class="fas fa-file-pdf text-success"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Main Content Row -->
                <div class="row">
                    <!-- Recent Applications -->
                    <div class="col-lg-8">
                        <div class="card mb-4">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="fas fa-file-alt me-2"></i>Recent Applications</h5>
                                <a href="my_applications.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0" style="table-layout: fixed;">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 5%;">#</th>
                                                <th style="width: 20%;">Course</th>
                                                <th style="width: 15%;">Department</th>
                                                <th style="width: 12%;">Status</th>
                                                <th style="width: 12%;" class="d-none d-md-table-cell">Start Date</th>
                                                <th style="width: 12%;" class="d-none d-md-table-cell">End Date</th>
                                                <th style="width: 10%;">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!empty($applications)): ?>
                                                <?php 
                                                // Function to get status badge class
                                                function getStatusBadgeClass($status) {
                                                    switch (strtolower($status)) {
                                                        case 'approved':
                                                            return 'success';
                                                        case 'rejected':
                                                            return 'danger';
                                                        case 'pending':
                                                        default:
                                                            return 'warning';
                                                    }
                                                }
                                                ?>
                                                <?php foreach (array_slice($applications, 0, 5) as $index => $application): ?>
                                                    <tr class="application-row" onclick="window.location='application_details.php?id=<?php echo $application['id']; ?>';">
                                                        <td class="align-middle"><?php echo $index + 1; ?></td>
                                                        <td class="text-truncate" title="<?php echo htmlspecialchars($application['course'] ?? 'N/A'); ?>">
                                                            <?php echo htmlspecialchars($application['course'] ?? 'N/A'); ?>
                                                        </td>
                                                        <td class="text-truncate" title="<?php echo htmlspecialchars($application['department'] ?? 'N/A'); ?>">
                                                            <?php echo htmlspecialchars($application['department'] ?? 'N/A'); ?>
                                                        </td>
                                                        <td class="align-middle">
                                                            <span class="badge bg-<?php echo getStatusBadgeClass($application['status'] ?? 'pending'); ?>">
                                                                <?php echo htmlspecialchars(ucfirst($application['status'] ?? 'pending')); ?>
                                                            </span>
                                                        </td>
                                                        <td class="align-middle d-none d-md-table-cell">
                                                            <?php echo !empty($application['start_date']) ? date('M d, Y', strtotime($application['start_date'])) : 'N/A'; ?>
                                                        </td>
                                                        <td class="align-middle d-none d-md-table-cell">
                                                            <?php echo !empty($application['end_date']) ? date('M d, Y', strtotime($application['end_date'])) : 'N/A'; ?>
                                                        </td>
                                                        <td class="align-middle">
                                                            <a href="application_details.php?id=<?php echo $application['id']; ?>" 
                                                               class="btn btn-sm btn-outline-primary" 
                                                               title="View Details"
                                                               onclick="event.stopPropagation();">
                                                                <i class="fas fa-eye"></i>
                                                            </a>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr>
                                                    <td colspan="7" class="text-center py-4">
                                                        <div class="text-muted">
                                                            <i class="fas fa-inbox fa-3x mb-3"></i>
                                                            <p>No applications found</p>
                                                            <a href="apply.php" class="btn btn-primary mt-2">
                                                                <i class="fas fa-plus me-1"></i> Start New Application
                                                            </a>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Sidebar -->
                    <div class="col-lg-4">
                        <!-- Recent Messages -->
                        <div class="card mb-4">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="fas fa-envelope me-2"></i>Recent Messages</h5>
                                <a href="messages.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="list-group list-group-flush">
                                <?php if (!empty($messages)): ?>
                                    <?php foreach (array_slice($messages, 0, 5) as $message): ?>
                                        <a href="view_message.php?id=<?php echo $message['id']; ?>" 
                                           class="list-group-item list-group-item-action border-0 py-3 <?php echo ($message['status'] ?? '') === 'unread' ? 'unread' : ''; ?>">
                                            <div class="d-flex w-100 justify-content-between">
                                                <h6 class="mb-1">
                                                    <?php echo !empty($message['subject']) ? htmlspecialchars($message['subject']) : ''; ?>
                                                    <?php if (($message['status'] ?? '') === 'unread'): ?>
                                                        <span class="badge bg-primary rounded-pill ms-1">New</span>
                                                    <?php endif; ?>
                                                </h6>
                                                <small class="text-muted">
                                                    <?php echo date('M d', strtotime($message['created_at'])); ?>
                                                </small>
                                            </div>
                                            <p class="mb-1 text-muted message-preview">
                                                <?php echo htmlspecialchars(
                                                    strlen($message['message'] ?? '') > 100 
                                                        ? substr($message['message'], 0, 100) . '...' 
                                                        : ($message['message'] ?? 'No content')
                                                ); ?>
                                            </p>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <small class="text-muted">
                                                    <i class="fas fa-user-tie me-1"></i>
                                                    <?php echo htmlspecialchars($message['sender_name'] ?? 'System'); ?>
                                                </small>
                                                <small class="text-muted">
                                                    <?php echo date('M d, H:i', strtotime($message['created_at'])); ?>
                                                </small>
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-4">
                                        <div class="text-muted">
                                            <i class="fas fa-inbox fa-3x mb-3"></i>
                                            <p>No messages yet</p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Recent Documents -->
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="fas fa-file-alt me-2"></i>Recent Documents</h5>
                                <a href="documents.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="list-group list-group-flush">
                                <?php if (!empty($recent_docs)): ?>
                                    <?php foreach ($recent_docs as $doc): 
                                        // Get the full file path
                                        $file_path = 'uploads/' . $doc['file_path'];
                                        // Get file extension for icon
                                        $file_ext = strtolower(pathinfo($doc['file_path'], PATHINFO_EXTENSION));
                                        // Set icon based on file type
                                        $icon = 'file';
                                        $icon_class = 'text-primary';
                                        if (in_array($file_ext, ['pdf'])) {
                                            $icon = 'file-pdf';
                                            $icon_class = 'text-danger';
                                        } elseif (in_array($file_ext, ['doc', 'docx'])) {
                                            $icon = 'file-word';
                                            $icon_class = 'text-primary';
                                        } elseif (in_array($file_ext, ['xls', 'xlsx'])) {
                                            $icon = 'file-excel';
                                            $icon_class = 'text-success';
                                        } elseif (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif'])) {
                                            $icon = 'file-image';
                                            $icon_class = 'text-info';
                                        }
                                    ?>
                                        <a href="download.php?id=<?php echo $doc['id']; ?>" 
                                           class="list-group-item list-group-item-action border-0 py-3 document-card">
                                            <div class="d-flex align-items-center">
                                                <div class="flex-shrink-0">
                                                    <i class="fas fa-<?php echo $icon; ?> fa-2x me-3 <?php echo $icon_class; ?>"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($doc['title']); ?></h6>
                                                    <div class="document-meta">
                                                        <i class="far fa-calendar-alt me-1"></i>
                                                        <?php echo date('M d, Y', strtotime($doc['uploaded_at'])); ?>
                                                        <span class="mx-2">•</span>
                                                        <?php if (file_exists($file_path)): 
                                                            $file_size = filesize($file_path);
                                                            $file_size_formatted = $file_size < 1024 ? 
                                                                $file_size . ' B' : 
                                                                ($file_size < 1048576 ? 
                                                                    round($file_size / 1024, 1) . ' KB' : 
                                                                    round($file_size / 1048576, 1) . ' MB'
                                                                );
                                                        ?>
                                                            <i class="far fa-file me-1"></i> <?php echo $file_size_formatted; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <div class="ms-3">
                                                    <span class="badge bg-light text-dark">
                                                        <i class="fas fa-download me-1"></i> Download
                                                    </span>
                                                </div>
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-4">
                                        <div class="text-muted">
                                            <i class="fas fa-folder-open fa-3x mb-3"></i>
                                            <p>No documents available</p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Bootstrap JS and dependencies -->
                <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Toggle sidebar on mobile
    document.addEventListener('DOMContentLoaded', function() {
        const sidebarToggler = document.querySelector('.sony-sidebar-toggler');
        const sidebar = document.getElementById('sonySidebarNav');
        
        if (sidebarToggler && sidebar) {
            sidebarToggler.addEventListener('click', function() {
                sidebar.classList.toggle('show');
            });
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                if (window.innerWidth < 768 && !sidebar.contains(event.target) && !sidebarToggler.contains(event.target)) {
                    sidebar.classList.remove('show');
                }
            });
        }
    });
    </script>
                <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
                <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
                <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
                
                <script>
                    // Initialize DataTable
                    $(document).ready(function() {
                        $('#applicationsTable').DataTable({
                            responsive: {
                                details: {
                                    type: 'column',
                                    target: -1
                                }
                            },
                            columnDefs: [
                                { responsivePriority: 1, targets: 0 }, // #
                                { responsivePriority: 1, targets: 1 }, // Course
                                { responsivePriority: 1, targets: 2 }, // Department
                                { responsivePriority: 1, targets: 3 }, // Status
                                { 
                                    responsivePriority: 2, 
                                    targets: [4, 5], // Start Date and End Date
                                    visible: false,
                                    className: 'd-none d-md-table-cell'
                                },
                                { responsivePriority: 1, targets: -1 }  // Actions
                            ],
                            order: [[4, 'desc']] // Sort by date by default
                        });
                    });

                    // Function to handle application withdrawal
                    function withdrawApplication(applicationId) {
                        if (confirm('Are you sure you want to withdraw this application? This action cannot be undone.')) {
                            fetch(`withdraw_application.php?id=${applicationId}`, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                }
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    location.reload();
                                } else {
                                    alert(data.message || 'Failed to withdraw application');
                                }
                            })
                            .catch(error => {
                                console.error('Error:', error);
                                alert('An error occurred while processing your request');
                            });
                        }
                    }

                    // Function to handle message reply
                    function replyToMessage(messageId, subject) {
                        window.location.href = `compose_message.php?reply_to=${messageId}&subject=${encodeURIComponent('Re: ' + subject)}`;
                    }

                    // Function to open document preview
                    function previewDocument(docId) {
                        window.open(`view_document.php?id=${docId}`, '_blank');
                    }
                </script>
            </body>
        </html>