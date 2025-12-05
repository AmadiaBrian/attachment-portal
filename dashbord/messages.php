<?php
// Start session and include database connection
session_start();

// Include database connection from the root directory
$dbPath = __DIR__ . '/../db.php';
if (!file_exists($dbPath)) {
    die('Database configuration file not found at: ' . $dbPath);
}
require_once $dbPath;

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

// Initialize variables
$user_id = $_SESSION['user'];
$user_data = ['name' => 'User', 'email' => '', 'passport' => ''];
$unread_count = 0;
$messages = [];

try {
    // Fetch user data with passport and role
    $user_stmt = $conn->prepare("SELECT name, email, passport, role FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    if ($user_row = $user_result->fetch_assoc()) {
        $user_data = $user_row;
    }
    $user_stmt->close();

    // Handle message submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {
        $message = trim($_POST['message']);
        if (!empty($message)) {
            $stmt = $conn->prepare("INSERT INTO messages (user_id, message) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $message);
            $stmt->execute();
            $stmt->close();
            
            // Redirect to prevent form resubmission
            header("Location: messages.php");
            exit();
        }
    }

    // Fetch messages
    $msg_stmt = $conn->prepare("
        SELECT m.*, u.name as sender_name 
        FROM messages m
        LEFT JOIN users u ON m.user_id = u.id
        WHERE m.user_id = ?
        ORDER BY m.created_at DESC
    ");
    $msg_stmt->bind_param("i", $user_id);
    $msg_stmt->execute();
    $messages = $msg_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $msg_stmt->close();

    // Count unread messages and mark as read
    $unread_count = 0;
    $unread_ids = [];
    foreach ($messages as $msg) {
        if ($msg['status'] === 'unread') {
            $unread_count++;
            $unread_ids[] = $msg['id'];
        }
    }

    // Mark messages as read
    if (!empty($unread_ids)) {
        $id_list = implode(',', $unread_ids);
        $conn->query("UPDATE messages SET status = 'read' WHERE id IN ($id_list)");
    }

} catch (Exception $e) {
    $error_message = "A system error occurred. Please try again later.";
    error_log("Error in messages.php: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - <?php echo htmlspecialchars($user_data['name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        /* Sony Sidebar Styles */
        .sony-sidebar-toggler {
            border: 1px solid rgba(255,255,255,0.2);
            transition: all 0.3s ease;
        }
        
        /* Sidebar styles */
        #sonySidebarNav {
            background-color: #001a33;
            transition: all 0.3s ease;
            overflow-x: hidden;
        }
        
        /* Compact sidebar */
        .sidebar-compact #sonySidebarNav {
            width: 70px !important;
        }
        
        .sidebar-compact #sonySidebarNav .nav-link {
            text-align: center;
            padding: 0.75rem 0.5rem;
        }
        
        .sidebar-compact #sonySidebarNav .nav-link span {
            display: none;
        }
        
        .sidebar-compact #sonySidebarNav .nav-link i {
            margin-right: 0;
            font-size: 1.2rem;
        }
        
        .sidebar-compact .main-content {
            margin-left: 70px !important;
        }
        
        .sidebar-compact .sidebar-brand-text {
            display: none;
        }
        
        .sidebar-compact .sidebar-logo {
            padding: 0.5rem;
        }
        
        .sidebar-compact .sidebar-logo img {
            width: 40px;
            height: 40px;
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
            --light-bg: #f8f9fa;
            --border-radius: 8px;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        body {
            background-color: var(--light-bg);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        /* Sony Sidebar Mobile Styles - Compact */
        .sony-sidebar-toggler {
            border: 1px solid rgba(255,255,255,0.2);
            margin-right: 0.3rem;
            padding: 0.25rem 0.5rem;
            color: white;
        }

        .sidebar {
            background: linear-gradient(135deg, #0a1a3d, #1a3a6a);
            min-height: 100vh;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease-in-out;
            position: fixed;
            width: 250px;
            z-index: 1000;
            left: -250px;
        }
        
        .sidebar.show {
            left: 0;
        }
        
        @media (min-width: 992px) {
            .sidebar {
                left: 0;
                position: relative;
                width: 100%;
            }
            .main-content {
                margin-left: 0;
            }
        }
        
        .main-content {
            transition: all 0.3s ease-in-out;
            width: 100%;
            margin-left: 0;
        }
        
        @media (min-width: 992px) {
            .main-content {
                margin-left: 250px;
                width: calc(100% - 250px);
            }
            
            .sidebar {
                width: 250px !important;
                position: fixed !important;
                left: 0 !important;
                top: 0;
                bottom: 0;
                z-index: 1030;
            }
            
            body {
                padding-left: 250px;
            }
            
            .navbar {
                padding-left: 250px;
            }
        }
        
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 999;
        }
        
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 0.7rem 1rem;
            margin: 0.2rem 0;
            border-radius: 4px;
            transition: all 0.3s;
        }

        .sidebar .nav-link:hover, 
        .sidebar .nav-link.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
        }

        .sidebar .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 8px;
        }

        /* Profile photo styles */
        .profile-photo-sidebar {
            position: relative;
            width: 40px;
            height: 40px;
            margin-right: 0.75rem;
            transition: transform 0.3s ease;
        }

        .profile-photo-sidebar:hover {
            transform: scale(1.05);
        }

        .profile-photo-sidebar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #fff;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
            transition: all 0.3s ease;
        }

        .profile-photo-sidebar:hover img {
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
        }

        .profile-initials {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            background: linear-gradient(135deg, #ffc107, #ff9800);
            color: #000;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.1rem;
            border: 2px solid #fff;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 20px;
        }

        .card-header {
            background: white;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
            padding: 15px 20px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #ffc107;
            color: #000;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }

        .message-card {
            transition: all 0.2s;
            border-left: 4px solid var(--primary-color);
        }

        .message-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.1) !important;
        }

        .unread {
            background-color: rgba(0, 87, 164, 0.05);
            border-left: 4px solid var(--accent-color);
        }

        .message-time {
            font-size: 0.8rem;
            color: #6c757d;
        }

        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }

        .btn-primary:hover {
            background-color: var(--primary-dark);
            border-color: var(--primary-dark);
        }

        .badge-notification {
            position: absolute;
            top: -5px;
            right: -5px;
            font-size: 0.6rem;
            padding: 0.25em 0.5em;
        }

        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1) !important;
            padding: 0.5rem 1rem !important;
        }

        .navbar.navbar-expand-lg {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;
        }

        body .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;
        }

        .navbar-brand, 
        .navbar-brand:hover,
        .nav-link,
        .nav-link:hover,
        .navbar-toggler,
        .navbar-nav .nav-link {
            color: white !important;
            text-decoration: none !important;
        }

        /* Mobile navbar toggler - only show on small screens */
        .navbar-toggler {
            border-color: rgba(255, 255, 255, 0.5) !important;
            display: none; /* Hide by default */
        }
        
        @media (max-width: 991.98px) {
            .navbar-toggler {
                display: block; /* Only show on small screens */
            }
        }

        .navbar-toggler-icon {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba%28255, 255, 255, 0.8%29' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e") !important;
        }

        .dropdown-menu {
            border: none;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            border-radius: 0.5rem;
        }

        .dropdown-item {
            padding: 0.5rem 1.5rem;
        }

        .dropdown-item:hover {
            background-color: #f8f9fa;
        }

        .dropdown-divider {
            margin: 0.5rem 0;
        }

        .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background-color: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <!-- Mobile hamburger menu (only shows on small screens) -->
            <button class="navbar-toggler sony-sidebar-toggler d-md-none me-2" type="button" data-bs-toggle="collapse" data-bs-target="#sonySidebarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            
          
            <a class="navbar-brand" href="dashboard.php">
                <img src="../sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Attachment Portal</span>
            </a>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php if (!empty($user_data['passport']) && file_exists('../uploads/passports/' . $user_data['passport'])): ?>
                                <img src="../uploads/passports/<?= htmlspecialchars($user_data['passport']) ?>" 
                                     alt="Profile" 
                                     class="nav-profile-photo"
                                     style="width: 36px; height: 36px; border-radius: 50%; object-fit: cover; 
                                            border: 2px solid #fff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
                                            transition: transform 0.2s ease, box-shadow 0.2s ease;">
                            <?php else: ?>
                                <div class="nav-profile-initials" 
                                     style="width: 36px; height: 36px; border-radius: 50%; background: var(--primary-color); 
                                            color: white; display: flex; align-items: center; justify-content: center; 
                                            font-weight: bold; font-size: 16px; border: 2px solid #fff; 
                                            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
                                            transition: transform 0.2s ease, box-shadow 0.2s ease;">
                                    <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <span class="d-none d-md-inline"><?= htmlspecialchars(explode(' ', $user_data['name'])[0]) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                            <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid p-0">
        <!-- Sidebar Overlay (for mobile) -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>
        
        <!-- Sidebar -->
        <div class="sidebar" id="sonySidebarNav">
                <div class="d-flex flex-column p-3">
                    <!-- User Profile Summary -->
                    <div class="d-flex align-items-center mb-4">
                        <div class="profile-photo-sidebar" style="position: relative; width: 60px; height: 60px; margin-right: 15px;">
                            <?php 
                            if (!empty($user_data['passport']) && file_exists('../uploads/passports/' . $user_data['passport'])) {
                                echo '<img src="' . htmlspecialchars('../uploads/passports/' . $user_data['passport']) . '" 
                                     alt="' . htmlspecialchars($user_data['name']) . '" 
                                     style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);">';
                            } else {
                                $initial = strtoupper(substr($user_data['name'], 0, 1));
                                echo '<div style="width: 100%; height: 100%; border-radius: 50%; background: var(--primary-color); 
                                     color: white; display: flex; align-items: center; justify-content: center; 
                                     font-size: 24px; font-weight: bold; border: 3px solid #fff; box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);">' . $initial . '</div>';
                            }
                            ?>
                            <span class="position-absolute bottom-0 end-0 bg-success rounded-circle p-1 border border-2 border-white" style="z-index: 2;">
                                <i class="fas fa-check" style="font-size: 0.6rem;"></i>
                            </span>
                        </div>
                        <div>
                            <div class="text-white fw-bold"><?= htmlspecialchars($user_data['name']) ?></div>
                            <small class="text-white-50"><?= htmlspecialchars($user_data['email']) ?></small>
                        </div>
                    </div>

                    <!-- Main Profile Photo -->
                    <div class="text-center mb-3">
                        <div class="profile-photo-container mx-auto" style="width: 120px; height: 120px; position: relative; margin: 0 auto 1rem;">
                            <div style="width: 100%; height: 100%; position: relative;">
                                <?php if (!empty($user_data['passport']) && file_exists('../uploads/passports/' . $user_data['passport'])): ?>
                                    <img src="../uploads/passports/<?= htmlspecialchars($user_data['passport']) ?>" 
                                         class="profile-photo" 
                                         style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%; border: 4px solid #fff; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
                                                transition: transform 0.3s ease, box-shadow 0.3s ease;">
                                <?php else: ?>
                                    <div style="width: 100%; height: 100%; border-radius: 50%; background: var(--primary-color); 
                                         color: white; display: flex; align-items: center; justify-content: center; 
                                         font-size: 3rem; font-weight: bold; border: 4px solid #fff; 
                                         box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
                                         transition: transform 0.3s ease, box-shadow 0.3s ease;">
                                        <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="profile-photo-hover" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; 
                                     border-radius: 50%; background: rgba(0, 0, 0, 0.4); 
                                     display: flex; align-items: center; justify-content: center;
                                     opacity: 0; transition: opacity 0.3s ease; color: white; font-size: 1.5rem;">
                                    <i class="fas fa-camera"></i>
                                </div>
                            </div>
                            <span class="position-absolute bottom-0 end-0 bg-success rounded-circle p-1 border border-2 border-white" style="z-index: 2;">
                                <i class="fas fa-check" style="font-size: 0.8rem;"></i>
                            </span>
                        </div>
                        <h6 class="mb-1 fw-bold"><?= htmlspecialchars($user_data['name']) ?></h6>
                        <p class="text-muted small mb-0" style="color:gold !important;">
                            <?= htmlspecialchars($user_data['email']) ?>
                        </p>
                        <span class="badge bg-primary mt-2"><?= ucfirst($user_data['role'] ?? 'user') ?></span>
                    </div>

                    <!-- Navigation -->
                    <ul class="nav nav-pills flex-column mb-auto">
                        <li class="nav-item">
                            <a href="../dashbord" class="nav-link" title="Go to Dashboard">
                                <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="update_profile.php" class="nav-link" title="Update your profile information">
                                <i class="fas fa-user-edit me-2"></i> Update Profile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="apply.php" class="nav-link" title="Start a new application">
                                <i class="fas fa-edit me-2"></i> New Application
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="my_applications.php" class="nav-link" title="View your applications">
                                <i class="fas fa-file-alt me-2"></i> My Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="documents.php" class="nav-link" title="View your documents">
                                <i class="fas fa-file-pdf me-2"></i> Documents
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="messages.php" class="nav-link active" title="View your messages" aria-current="page">
                                <i class="fas fa-envelope me-2"></i> Messages
                                <?php if ($unread_count > 0): ?>
                                    <span class="badge bg-danger rounded-pill float-end"><?= $unread_count ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="calendar.php" class="nav-link" title="View calendar">
                                <i class="far fa-calendar-alt me-2"></i> Calendar
                            </a>
                        </li>
                        <li class="mt-3">
                            <a href="settings.php" class="nav-link" title="Account settings">
                                <i class="fas fa-cog me-2"></i> Settings
                            </a>
                        </li>
                        <li>
                            <a href="help.php" class="nav-link" title="Get help and support">
                                <i class="fas fa-question-circle me-2"></i> Help & Support
                            </a>
                        </li>
                        <li class="mt-3">
                            <a href="../logout.php" class="nav-link text-danger" title="Sign out of your account" data-bs-toggle="modal" data-bs-target="#logoutModal">
                                <i class="fas fa-sign-out-alt me-2"></i> Logout
                            </a>
                        </li>
                    </ul>
                    
                    <!-- Logout Confirmation Modal -->
                    <div class="modal fade" id="logoutModal" tabindex="-1" aria-labelledby="logoutModalLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="logoutModalLabel">Confirm Logout</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    Are you sure you want to log out?
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <a href="../logout.php" class="btn btn-danger">Yes, Logout</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="container-fluid p-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-4 border-bottom">
                    <h1 class="h3">
                        <i class="fas fa-envelope text-primary me-2"></i>Messages
                        <?php if ($unread_count > 0): ?>
                            <span class="badge bg-danger ms-2"><?= $unread_count ?> Unread</span>
                        <?php endif; ?>
                    </h1>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newMessageModal">
                        <i class="fas fa-plus me-1"></i> New Message
                    </button>
                </div>

                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($error_message) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Your Messages</h5>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="filterDropdown" data-bs-toggle="dropdown">
                                        <i class="fas fa-filter me-1"></i> Filter
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="?filter=all">All Messages</a></li>
                                        <li><a class="dropdown-item" href="?filter=unread">Unread Only</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <?php if (!empty($messages)): ?>
                                    <div class="messages-container">
                                        <?php foreach ($messages as $message): ?>
                                            <div class="card mb-3 message-card <?= $message['status'] === 'unread' ? 'border-start border-primary border-3' : '' ?>">
                                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <strong><?= htmlspecialchars($message['sender_name']) ?></strong>
                                                        <small class="text-muted ms-2"><?= date('M j, Y g:i A', strtotime($message['created_at'])) ?></small>
                                                    </div>
                                                    <?php if ($message['status'] === 'unread'): ?>
                                                        <span class="badge bg-primary">New</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="card-body">
                                                    <div class="message-content">
                                                        <?= nl2br(htmlspecialchars($message['message'])) ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-5">
                                        <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                                        <h5>No Messages</h5>
                                        <p class="text-muted">You don't have any messages yet.</p>
                                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newMessageModal">
                                            <i class="fas fa-plus me-1"></i> New Message
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Simple Footer -->
    <footer class="bg-light border-top py-3 mt-4">
        <div class="container">
            <div class="text-center text-muted">
                <p class="mb-1">&copy; <?php echo date('Y'); ?> Sony Sugar Company. All rights reserved.</p>
                <p class="small mb-0">
                    <a href="../dashbord" class="text-muted text-decoration-none me-3">Dashboard</a>
                    <a href="messages.php" class="text-muted text-decoration-none me-3">Messages</a>
                    <a href="settings.php" class="text-muted text-decoration-none">Settings</a>
                </p>
            </div>
        </div>
    </footer>

    <!-- New Message Modal -->
    <div class="modal fade" id="newMessageModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-paper-plane me-2"></i>New Message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="messages.php">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="recipient" class="form-label">To</label>
                            <select class="form-select" id="recipient" required>
                                <option value="">Select recipient...</option>
                                <option value="admin">Administrator</option>
                                <option value="support">Support Team</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="subject" class="form-label">Subject</label>
                            <input type="text" class="form-control" id="subject" required>
                        </div>
                        <div class="mb-3">
                            <label for="message" class="form-label">Message</label>
                            <textarea class="form-control" id="message" name="message" rows="5" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Send Message</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Removed message modal as messages are now displayed directly -->

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle sidebar on mobile
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggler = document.querySelector('.navbar-toggler');
            const sidebar = document.getElementById('sonySidebarNav');
            const sidebarOverlay = document.getElementById('sidebarOverlay');
            
            // Toggle sidebar on mobile
            if (sidebarToggler && sidebar) {
                sidebarToggler.addEventListener('click', function(e) {
                    e.stopPropagation();
                    const isOpening = !sidebar.classList.contains('show');
                    sidebar.classList.toggle('show', isOpening);
                    if (sidebarOverlay) {
                        sidebarOverlay.classList.toggle('show', isOpening);
                        document.body.style.overflow = isOpening ? 'hidden' : '';
                    }
                });
                
                // Close sidebar when clicking outside on mobile
                document.addEventListener('click', function(event) {
                    if (window.innerWidth < 992 && !sidebar.contains(event.target) && !sidebarToggler.contains(event.target)) {
                        sidebar.classList.remove('show');
                        if (sidebarOverlay) {
                            sidebarOverlay.classList.remove('show');
                            document.body.style.overflow = '';
                        }
                    }
                });
            }

            // Handle logout modal
            const logoutModal = document.getElementById('logoutModal');
            if (logoutModal) {
                logoutModal.addEventListener('show.bs.modal', function() {
                    if (sidebar && sidebarOverlay) {
                        sidebar.classList.remove('show');
                        sidebarOverlay.classList.remove('show');
                        document.body.style.overflow = '';
                    }
                });
            }

            // Handle logout button in the modal
            const logoutBtn = document.querySelector('#logoutModal .btn-danger');
            if (logoutBtn) {
                logoutBtn.addEventListener('click', function() {
                    window.location.href = 'logout.php';
                });
            }

            // Handle window resize
            function handleResize() {
                if (window.innerWidth >= 992) {
                    // On desktop, ensure mobile sidebar is closed
                    if (sidebar) sidebar.classList.remove('show');
                    if (sidebarOverlay) {
                        sidebarOverlay.classList.remove('show');
                        document.body.style.overflow = '';
                    }
                }
            }

            // Add debounced resize event listener
            let resizeTimer;
            window.addEventListener('resize', function() {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(handleResize, 250);
            });
        });

        // Handle message modal
        const messageModal = document.getElementById('messageModal');
        if (messageModal) {
            messageModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                const message = button.getAttribute('data-message');
                const sender = button.getAttribute('data-sender');
                const time = button.getAttribute('data-time');
                
                const modalTitle = messageModal.querySelector('.modal-title');
                const messageSender = messageModal.querySelector('#messageSender');
                const messageTime = messageModal.querySelector('#messageTime');
                const messageContent = messageModal.querySelector('#messageContent');
                
                if (modalTitle) modalTitle.textContent = 'Message from ' + sender;
                if (messageSender) messageSender.textContent = sender;
                if (messageTime) messageTime.textContent = time;
                if (messageContent) messageContent.textContent = message;
            });
        }

        // Initialize tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });

        // Auto-resize textarea
        const textarea = document.querySelector('textarea');
        if (textarea) {
            textarea.addEventListener('input', function () {
                this.style.height = 'auto';
                this.style.height = (this.scrollHeight) + 'px';
            });
        }

        // Auto-focus message input when modal is shown
        const newMessageModal = document.getElementById('newMessageModal');
        if (newMessageModal) {
            newMessageModal.addEventListener('shown.bs.modal', function () {
                document.getElementById('message').focus();
            });
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>