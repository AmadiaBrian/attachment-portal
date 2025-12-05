<?php
// Start secure session
session_start();

// Include logging functionality
require_once __DIR__ . '/../logger.php';
app_log_request_start('../dashbord');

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
require_once __DIR__ . '/../db.php';
include __DIR__ . '/../includes/loading-spinner.php';

/**
 * Format a datetime string into a human-readable time difference
 * @param string $datetime The datetime string to format
 * @param bool $full Whether to show all time units or just the largest one
 * @return string Formatted time difference (e.g., "2 hours ago")
 */
function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    // Calculate weeks from days
    $weeks = floor($diff->d / 7);
    $remaining_days = $diff->d % 7;

    $string = array(
        'y' => 'year',
        'm' => 'month',
        'd' => 'day',
        'h' => 'hour',
        'i' => 'minute',
        's' => 'second',
    );
    
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }

    if ($weeks > 0) {
        $string['w'] = $weeks . ' week' . ($weeks > 1 ? 's' : '');
        $string['d'] = $remaining_days . ' day' . ($remaining_days != 1 ? 's' : '');
    }
    
    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}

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
    
    // Get document count from general_forms
    $stmt = $conn->query("SELECT COUNT(*) as total_docs FROM general_forms");
    $doc_count = $stmt->fetch_assoc()['total_docs'];
    $stmt->close();
    $recent_docs = array_fill(0, $doc_count, null); // Create array with count for display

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
        /* Welcome Text Animation */
        .welcome-text {
            color: #f8f9fa;
            text-shadow: 0 1px 2px rgba(0,0,0,0.2);
            font-weight: 600;
            margin: 0;
            position: relative;
            display: inline-block;
        }
        
        .welcome-text .typewriter {
            display: inline-block;
            overflow: hidden;
            white-space: nowrap;
            border-right: 3px solid #fff;
            animation: blink-caret 0.75s step-end infinite;
        }
        
        @keyframes blink-caret {
            from, to { border-color: transparent }
            50% { border-color: #fff; }
        }
        
        .color-cycle {
            color: #f8f9fa; /* Fallback color */
            transition: color 1s ease-in-out;
        }
        
        /* News Ticker Styles */
        .ticker-item {
            display: inline-block;
            padding: 0 20px;
            white-space: nowrap;
            color: #fff;
            line-height: 24px;
        }
        
        .ticker-track {
            display: inline-block;
            white-space: nowrap;
            will-change: transform;
            animation: ticker 20s linear infinite;
        }
        
        .ticker-content {
            overflow: hidden;
            position: relative;
            width: 100%;
        }
        
        .ticker-label {
            font-size: 0.75rem;
            white-space: nowrap;
            flex-shrink: 0;
        }
        
        .date-badge {
            font-size: 0.8rem;
            white-space: nowrap;
        }
        
        .news-ticker-container {
            backdrop-filter: blur(5px);
            border: 1px solid rgba(255,255,255,0.1);
            overflow: hidden;
        }
        
        @keyframes ticker {
            0% {
                transform: translateX(100%);
            }
            100% {
                transform: translateX(-100%);
            }
        }
        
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
            color: goldenrod;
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
                <img src="../sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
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
                            <?php if (!empty($user_data['passport']) && file_exists('../uploads/passports/' . $user_data['passport'])): ?>
                                <img src="../uploads/passports/<?php echo htmlspecialchars($user_data['passport']); ?>" 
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
                            <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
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
                                <img src="<?php echo !empty($user_data['passport']) ? '../uploads/passports/' . htmlspecialchars($user_data['passport']) : 'assets/images/default-avatar.png'; ?>" 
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
                            <a href="../dashbord" class="nav-link active">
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
                <?php 
                    unset($_SESSION['error']); // Clear the error message after displaying
                    endif; 
                ?>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php 
                            echo htmlspecialchars($_SESSION['success']); 
                            unset($_SESSION['success']); // Clear the success message after displaying
                        ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Welcome Card with Profile -->
                <div class="welcome-card mb-4">
                    <div class="row align-items-center">
                        <div class="col-md-2 col-4">
                            <div class="profile-photo-container">
                                <img src="<?php echo !empty($user_data['passport']) ? '../uploads/passports/' . htmlspecialchars($user_data['passport']) : 'assets/images/default-avatar.png'; ?>" 
                                     alt="Profile Photo" class="img-fluid rounded-circle border border-3 border-white shadow-sm" 
                                     style="width: 120px; height: 120px; object-fit: cover;">
                                <div class="profile-online-indicator"></div>
                            </div>
                        </div>
                        <div class="col-md-8 col-12">
                            <div class="d-flex align-items-center mb-2">
                                <h2 class="mb-0 me-2 welcome-text">
                                    <span class="typewriter color-cycle" id="welcomeText"></span>
                                    <span class="wave"></span>
                                </h2>
                                <div class="date-badge bg-primary bg-opacity-25 px-3 py-1 rounded-pill text-white">
                                    <i class="far fa-calendar-alt me-1"></i> <?php echo date('l, F j, Y'); ?>
                                </div>
                            </div>
                            
                            <!-- News Ticker -->
                            <div class="news-ticker-container bg-dark bg-opacity-25 rounded-3 p-2">
                                <div class="d-flex align-items-center">
                                    <div class="ticker-label bg-primary text-white px-3 py-1 rounded-pill me-2 fw-bold">
                                        <i class="fas fa-bullhorn me-1"></i> Updates
                                    </div>
                                    <div class="ticker-content position-relative overflow-hidden" style="height: 24px;">
                                        <div class="ticker-track position-absolute w-100" style="top: 0; left: 0;">
                                            <div class="ticker-item text-white">Here's what's happening with your applications today.</div>
                                            <div class="ticker-item text-white">You have <?php echo count($applications); ?> active applications.</div>
                                            <div class="ticker-item text-white">Application status updates appear here.</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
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
                    <div class="col-md-3 col-6 mb-3">
                        <div class="card h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="text-muted mb-1">Approved</h6>
                                        <h3 class="mb-0">
                                            <?php 
                                                $approved = array_filter($applications, fn($app) => strtolower($app['status'] ?? '') === 'approved');
                                                echo count($approved);
                                            ?>
                                        </h3>
                                        <small class="text-muted">
                                            <?php echo count($applications) > 0 ? 
                                                round((count($approved) / count($applications)) * 100) . '% approval rate' : 
                                                'No applications';
                                            ?>
                                        </small>
                                    </div>
                                    <div class="bg-success bg-opacity-10 p-3 rounded">
                                        <i class="fas fa-check-circle text-success"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Main Content Area -->
                <div class="row">
                    <!-- Main Content - Full Width -->
                    <div class="col-12">
                        <!-- Recent Applications Card -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                                <h5 class="mb-0 fw-bold">
                                    <i class="fas fa-file-alt text-primary me-2"></i>Recent Applications
                                </h5>
                                <a href="my_applications.php" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-list me-1"></i> View All
                                </a>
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
                                                <th style="width: 15%;" class="d-none d-md-table-cell">Period</th>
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
                                                            <?php 
                                                            if (!empty($application['start_date']) && !empty($application['end_date'])) {
                                                                $start = new DateTime($application['start_date']);
                                                                $end = new DateTime($application['end_date']);
                                                                $interval = $start->diff($end);
                                                                $months = $interval->y * 12 + $interval->m + ($interval->d > 0 ? 1 : 0);
                                                                echo $months . ' ' . ($months == 1 ? 'month' : 'months');
                                                            } else {
                                                                echo 'N/A';
                                                            }
                                                            ?>
                                                        </td>
                                                        <td class="align-middle text-nowrap">
                                                            <div class="d-flex align-items-center">
                                                                <a href="application_details.php?id=<?php echo $application['id']; ?>" 
                                                                   class="btn btn-sm btn-outline-primary me-1" 
                                                                   title="View Details"
                                                                   onclick="event.stopPropagation();">
                                                                    <i class="fas fa-eye"></i>
                                                                </a>
                                                                <?php 
                                                                if (!empty($application['document_path'])) {
                                                                    $doc_path = '../uploads/' . basename($application['document_path']);
                                                                    if (file_exists($doc_path)): ?>
                                                                
                                                                    <?php 
                                                                    endif;
                                                                } ?>
                                                                <button class="btn btn-sm btn-outline-warning" 
                                                                        data-bs-toggle="modal" 
                                                                        data-bs-target="#updateDocumentModal" 
                                                                        data-app-id="<?php echo $application['id']; ?>"
                                                                        data-document="<?php echo !empty($application['document_path']) ? '../uploads/' . basename($application['document_path']) : ''; ?>"
                                                                        onclick="event.stopPropagation(); setAppId(<?php echo $application['id']; ?>)">
                                                                    <i class="fas fa-file-pdf"></i>
                                                                </button>
                                                            </div>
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

                        <!-- Recent Messages Card - Moved below and made full width -->
                        <div class="col-12 mt-4">
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                                    <h5 class="mb-0 fw-bold">
                                        <i class="fas fa-envelope text-primary me-2"></i>Recent Messages
                                    </h5>
                                    <a href="messages.php" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-list me-1"></i> View All
                                    </a>
                                </div>
                                <div class="list-group list-group-flush">
                                    <?php if (!empty($messages)): ?>
                                        <div class="row row-cols-1 row-cols-md-2 g-4 p-3">
                                            <?php foreach ($messages as $message): 
                                                // Safely get message data with null coalescing operator
                                                $subject = $message['subject'] ?? '';
                                                $messageId = $message['id'] ?? 0;
                                                $messageText = $message['message'] ?? '';
                                                $createdAt = $message['created_at'] ?? date('Y-m-d H:i:s');
                                                // Get first letter of subject or 'M' for Message if empty
                                                $firstLetter = !empty($subject) ? strtoupper(substr($subject, 0, 1)) : 'M';
                                            ?>
                                                <div class="col">
                                                    <a href="view_message.php?id=<?php echo htmlspecialchars($messageId); ?>" 
                                                       class="list-group-item list-group-item-action border-0 py-3 h-100">
                                                        <div class="d-flex align-items-center">
                                                            <div class="flex-shrink-0">
                                                                <div class="avatar-sm">
                                                                    <span class="avatar-title rounded-circle bg-soft-primary text-primary">
                                                                        <?php echo $firstLetter; ?>
                                                                    </span>
                                                                </div>
                                                            </div>
                                                            <div class="flex-grow-1 ms-3">
                                                                <div class="d-flex justify-content-between align-items-center">
                                                                    <?php if (!empty($subject)): ?>
                                                                        <h6 class="mb-0"><?php echo htmlspecialchars($subject); ?></h6>
                                                                    <?php endif; ?>
                                                                    <small class="text-muted"><?php echo time_elapsed_string($createdAt); ?></small>
                                                                </div>
                                                                <p class="mb-0 text-muted small">
                                                                    <?php echo strip_tags(htmlspecialchars($messageText)); ?>
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </a>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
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

                    </div>

                </div>

                <!-- Bootstrap JS and dependencies -->
                <!-- Footer -->
                <footer class="footer mt-auto py-3 bg-light border-top">
                    <div class="container-fluid">
                        <div class="row align-items-center">
                            <div class="col-md-6 text-center text-md-start">
                                <span class="text-muted">
                                    &copy; <?php echo date('Y'); ?> Student Management System. All rights reserved.
                                </span>
                            </div>
                            <div class="col-md-6 text-center text-md-end">
                                <ul class="list-inline mb-0">
                                    <li class="list-inline-item">
                                        <a href="#" class="text-decoration-none text-muted" data-bs-toggle="modal" data-bs-target="#privacyPolicyModal">
                                            <small>Privacy Policy</small>
                                        </a>
                                    </li>
                                    <li class="list-inline-item">
                                        <span class="text-muted">•</span>
                                    </li>
                                    <li class="list-inline-item">
                                        <a href="#" class="text-decoration-none text-muted" data-bs-toggle="modal" data-bs-target="#termsModal">
                                            <small>Terms of Service</small>
                                        </a>
                                    </li>
                                    <li class="list-inline-item">
                                        <span class="text-muted">•</span>
                                    </li>
                                    <li class="list-inline-item">
                                        <a href="help.php" class="text-decoration-none text-muted">
                                            <small>Help Center</small>
                                        </a>
                                    </li>
                                    <li class="list-inline-item">
                                        <span class="text-muted">•</span>
                                    </li>
                                    <li class="list-inline-item">
                                        <span class="text-muted">
                                            <small>v1.0.0</small>
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </footer>

                <!-- Privacy Policy Modal -->
                <div class="modal fade" id="privacyPolicyModal" tabindex="-1" aria-labelledby="privacyPolicyModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="privacyPolicyModalLabel">Privacy Policy</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p>Your privacy is important to us. This privacy policy explains what personal data we collect and how we use it.</p>
                                <h6>Information We Collect</h6>
                                <p>We collect information that you provide directly to us, such as when you create an account, submit an application, or contact us for support.</p>
                                <h6>How We Use Your Information</h6>
                                <p>We use the information we collect to provide, maintain, and improve our services, process applications, and communicate with you.</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Terms of Service Modal -->
                <div class="modal fade" id="termsModal" tabindex="-1" aria-labelledby="termsModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="termsModalLabel">Terms of Service</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p>By accessing and using this system, you accept and agree to be bound by the terms and conditions set forth below.</p>
                                <h6>User Responsibilities</h6>
                                <p>You are responsible for maintaining the confidentiality of your account and password and for restricting access to your computer.</p>
                                <h6>System Usage</h6>
                                <p>You agree to use this system only for lawful purposes and in accordance with all applicable laws and regulations.</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>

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

                    // Function to set the application ID for document upload
                    function setAppId(appId) {
                        document.getElementById('application_id').value = appId;
                        // Reset the form
                        document.getElementById('documentForm').reset();
                        // Clear previous file name
                        document.getElementById('fileLabel').textContent = 'Choose file...';
                    }

                    // Update file input label when a file is selected
                    document.getElementById('document').addEventListener('change', function(e) {
                        const fileName = e.target.files[0] ? e.target.files[0].name : 'Choose file...';
                        document.getElementById('fileLabel').textContent = fileName;
                    });
                </script>
            </div>
        </div>
    </div>

    <!-- Document Update Modal -->
    <div class="modal fade" id="updateDocumentModal" tabindex="-1" aria-labelledby="updateDocumentModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="documentForm" action="update_document.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="application_id" id="application_id">
                    <div class="modal-header">
                        <h5 class="modal-title" id="updateDocumentModalLabel">View Application Document</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- Current Document Preview -->
                        <div class="mb-4">
                            <h6>Current Document:</h6>
                            <div class="card">
                                <div class="card-body p-2">
                                    <div id="currentDocumentPreview" class="text-center">
                                        <i class="fas fa-file-pdf fa-3x text-danger mb-2"></i>
                                        <p class="mb-0">Loading document preview...</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        
                        
                        <!-- New Document Preview -->
                        
                       
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                       
                </form>
            </div>
        </div>
    </div>

    <script>
        // Typewriter Effect with Color and Rewrite Animation
        document.addEventListener('DOMContentLoaded', function() {
            const welcomeText = document.getElementById('welcomeText');
            const name = '<?php echo htmlspecialchars(explode(" ", $user_data["name"])[0]); ?>';
            const baseText = 'Welcome back, ';
            const fullText = baseText + name + '';
            
            const colors = [
                '#f8f9fa', // white
                '#0d6efd', // blue
                '#198754', // green
                '#ffc107', // yellow
                '#dc3545', // red
                '#6f42c1', // purple
                '#0dcaf0', // cyan
                '#fd7e14'  // orange
            ];
            
            let colorIndex = 0;
            let isTyping = false;
            let currentText = '';
            let currentChar = 0;
            const typeSpeed = 100;   // typing speed in ms
            const pauseBetweenCycles = 20000; // 20 seconds between color changes
            
            // Type text with current color
            function typeText() {
                if (currentChar < fullText.length) {
                    currentText += fullText.charAt(currentChar);
                    welcomeText.textContent = currentText;
                    currentChar++;
                    setTimeout(typeText, typeSpeed);
                } else {
                    isTyping = false;
                    // Start the color change cycle after a delay
                    setTimeout(startNewCycle, pauseBetweenCycles);
                }
            }
            
            // Erase text
            function eraseText() {
                if (currentText.length > 0) {
                    currentText = currentText.slice(0, -1);
                    welcomeText.textContent = currentText;
                    setTimeout(eraseText, typeSpeed / 2); // Faster erase
                } else {
                    // Change color and start typing again
                    colorIndex = (colorIndex + 1) % colors.length;
                    welcomeText.style.color = colors[colorIndex];
                    isTyping = true;
                    currentChar = 0;
                    setTimeout(typeText, typeSpeed);
                }
            }
            
            // Start a new typing cycle with new color
            function startNewCycle() {
                if (!isTyping) {
                    isTyping = true;
                    eraseText();
                }
            }
            
            // Initialize
            function init() {
                welcomeText.style.color = colors[0];
                isTyping = true;
                typeText();
            }
            
            // Start the animation
            init();
            
            // Start the typewriter effect
            typeWriter();
        });
        
        // News Ticker Animation
        document.addEventListener('DOMContentLoaded', function() {
            const tickerItems = document.querySelectorAll('.ticker-item');
            let currentItem = 0;
            
            // Show first item
            if (tickerItems.length > 0) {
                tickerItems[0].classList.add('active');
                
                // Auto-rotate items every 5 seconds
                setInterval(() => {
                    // Fade out current item
                    tickerItems[currentItem].classList.remove('active');
                    
                    // Move to next item
                    currentItem = (currentItem + 1) % tickerItems.length;
                    
                    // Fade in next item
                    setTimeout(() => {
                        tickerItems[currentItem].classList.add('active');
                    }, 500);
                    
                }, 5000);
            }
            
            // Initialize tooltips
            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
        });
        
        // Show current document in modal
        document.getElementById('updateDocumentModal').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const appId = button.getAttribute('data-app-id');
            const documentPath = button.getAttribute('data-document');
            const previewContainer = this.querySelector('#currentDocumentPreview');
            
            // Store application ID in the form
            document.getElementById('application_id').value = appId;
            
            // Show loading state
            previewContainer.innerHTML = `
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2 mb-0">Loading document information...</p>
                </div>`;
            
            // Check if we have a document path
            if (!documentPath) {
                previewContainer.innerHTML = `
                    <div class="alert alert-warning mb-0">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        No document has been uploaded for this application yet.
                        <div class="mt-2 small">
                            <p class="mb-1">Please upload a new document using the form below.</p>
                            <p class="mb-0">Supported format: PDF (max 5MB)</p>
                        </div>
                    </div>`;
            } else {
                // Check if file exists
                fetch(documentPath, { method: 'HEAD' })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(`File not found at: ${documentPath}`);
                        }
                        
                        // File exists, show preview
                        const pdfUrl = documentPath + '#toolbar=0&navpanes=0&scrollbar=0&view=FitH';
                        previewContainer.innerHTML = `
                            <div class="mb-2">
                                <iframe src="${pdfUrl}" style="width: 100%; height: 400px; border: none;"></iframe>
                            </div>
                            <div class="text-center mt-2">
                                <a href="${documentPath}" class="btn btn-sm btn-outline-primary" download>
                                    <i class="fas fa-download me-1"></i> Download Current Document
                                </a>
                            </div>`;
                    })
                    .catch(error => {
                        console.error('Error loading document:', error);
                        previewContainer.innerHTML = `
                            <div class="alert alert-danger mb-0">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                Error loading document: ${error.message}
                                <div class="mt-2 small">
                                    <p class="mb-1">The document could not be found at the expected location.</p>
                                    <p class="mb-0">Technical details: ${documentPath}</p>
                                </div>
                            </div>`;
                    });
            }
            
            // Reset new document preview
            document.getElementById('newDocumentPreviewContainer').style.display = 'none';
            document.getElementById('document').value = '';
            document.getElementById('fileLabel').textContent = 'Choose file...';
        });
        
        // Preview new document when selected
        document.getElementById('document')?.addEventListener('change', function(e) {
            const file = this.files[0];
            const previewContainer = document.getElementById('newDocumentPreview');
            const previewParent = document.getElementById('newDocumentPreviewContainer');
            
            if (file) {
                if (file.type === 'application/pdf') {
                    const fileUrl = URL.createObjectURL(file);
                    previewContainer.innerHTML = `
                        <iframe src="${fileUrl}#toolbar=0&navpanes=0&scrollbar=0&view=FitH" style="width: 100%; height: 300px; border: none;"></iframe>
                        <div class="mt-2">
                            <span class="text-muted">${file.name}</span>
                        </div>
                    `;
                    previewParent.style.display = 'block';
                } else {
                    previewContainer.innerHTML = '<div class="alert alert-warning mb-0">Please select a PDF file</div>';
                    previewParent.style.display = 'block';
                    this.value = ''; // Clear the file input
                }
            } else {
                previewParent.style.display = 'none';
            }
        });

        // Handle document form submission with AJAX
        document.getElementById('documentForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalBtnText = submitBtn.innerHTML;
            
            // Show loading state
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Uploading...';
            
            fetch('update_document.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show success message
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-success alert-dismissible fade show';
                    alert.role = 'alert';
                    alert.innerHTML = `
                        <i class="fas fa-check-circle me-2"></i>
                        ${data.message}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    `;
                    
                    // Insert alert at the top of the main content
                    document.querySelector('.main-content').prepend(alert);
                    
                    // Close the modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('updateDocumentModal'));
                    modal.hide();
                    
                    // Reload the page after a short delay
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    // Show error message
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-danger alert-dismissible fade show';
                    alert.role = 'alert';
                    alert.innerHTML = `
                        <i class="fas fa-exclamation-circle me-2"></i>
                        ${data.message || 'Failed to update document. Please try again.'}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    `;
                    
                    // Insert alert at the top of the modal
                    document.querySelector('#updateDocumentModal .modal-body').prepend(alert);
                    
                    // Re-enable the submit button
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnText;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                
                // Create error alert
                const alert = document.createElement('div');
                alert.className = 'alert alert-danger alert-dismissible fade show';
                alert.role = 'alert';
                alert.innerHTML = `
                    <i class='fas fa-exclamation-triangle me-2'></i>
                    <strong>Upload Error:</strong> ${error.message || 'An unknown error occurred'}
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                `;
                
                // Insert alert at the top of the modal
                document.querySelector('#updateDocumentModal .modal-body').prepend(alert);
                
                // Re-enable the submit button
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnText;
                
                // Scroll to the top of the modal to show the error
                document.querySelector('#updateDocumentModal .modal-body').scrollTop = 0;
            });
        });
    </script>
</body>
</html>