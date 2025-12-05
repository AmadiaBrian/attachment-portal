<?php
// Start session and include database connection
session_start();
require_once __DIR__ . '/../db.php';

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit();
}

// Initialize variables
$user_id = $_SESSION['user'];
$user_data = ['name' => 'User', 'email' => '', 'passport' => ''];
$applications = [];
$error_message = '';

try {
    // Fetch user data including role
    $user_stmt = $conn->prepare("SELECT name, email, passport, role FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    if ($user_row = $user_result->fetch_assoc()) {
        $user_data = $user_row;
    }
    $user_stmt->close();

    // Fetch user's applications with user details
    $app_stmt = $conn->prepare("
        SELECT a.*, 
               s.name as supervisor_name,
               u.name, u.email, u.phone, u.institution, u.passport, u.role
        FROM applications a
        LEFT JOIN supervisors s ON a.supervisor_id = s.id
        LEFT JOIN users u ON a.user_id = u.id
        WHERE a.user_id = ?
        ORDER BY a.created_at DESC
    ");
    $app_stmt->bind_param("i", $user_id);
    $app_stmt->execute();
    $app_result = $app_stmt->get_result();
    
    while ($app = $app_result->fetch_assoc()) {
        $applications[] = $app;
    }
    $app_stmt->close();

} catch (Exception $e) {
    $error_message = "A system error occurred while loading your applications.";
    error_log("Error in my_applications.php: " . $e->getMessage());
}

// Function to get status badge class
function getStatusBadge($status) {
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
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Applications - Sony Sugar Attachment Portal</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- DataTables CSS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <style>
        :root {
            --primary-color: #0057a4;
            --primary-dark: #003366;
            --light-gray: #f8f9fa;
        }
        body {
            background-color: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        /* Sony Sidebar Styles */
        .sony-sidebar-toggler {
            border: 1px solid rgba(255,255,255,0.2);
            transition: all 0.3s ease;
            margin-right: 0.3rem;
            padding: 0.25rem 0.5rem;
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
        
        @media (max-width: 991.98px) {
            #sonySidebarNav {
                position: fixed;
                top: 56px; /* Height of navbar */
                left: 0;
                bottom: 0;
                z-index: 1000;
                width: 240px; /* Reduced from 280px */
                overflow-y: auto;
                box-shadow: 2px 0 8px rgba(0,0,0,0.15);
                transform: translateX(-100%);
                transition: transform 0.25s ease-in-out;
                background-color: #001a33;
            }
            #sonySidebarNav.show {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0 !important;
            }
            
            /* Compact sidebar items */
            #sonySidebarNav .sidebar {
                height: 100%;
                padding: 0.5rem 0;
            }
            #sonySidebarNav .nav-link {
                padding: 0.5rem 0.75rem;
                margin: 0.1rem 0.5rem;
                font-size: 0.9rem;
            }
            #sonySidebarNav .nav-link i {
                width: 20px;
                font-size: 0.9em;
                margin-right: 6px;
            }
            #sonySidebarNav .user-profile {
                padding: 0.75rem;
            }
            #sonySidebarNav .user-avatar {
                width: 32px;
                height: 32px;
                font-size: 0.9em;
            }
            #sonySidebarNav .user-profile > div {
                margin-left: 0.5rem;
            }
            #sonySidebarNav .user-profile .text-white {
                font-size: 0.9rem;
                line-height: 1.2;
            }
            #sonySidebarNav .user-profile small {
                font-size: 0.7rem;
                display: block;
                margin-top: 2px;
            }

        /* Print-specific styles */
        @media print {
            body * {
                visibility: hidden;
            }
            #printable-application, #printable-application * {
                visibility: visible;
            }
            #printable-application {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                padding: 20px;
            }
            .no-print, .no-print * {
                display: none !important;
            }
            .print-header {
                text-align: center;
                margin-bottom: 20px;
                border-bottom: 2px solid #333;
                padding-bottom: 10px;
            }
            .print-header img {
                max-height: 80px;
                margin-bottom: 10px;
            }
            .print-section {
                margin-bottom: 20px;
                page-break-inside: avoid;
            }
            .print-section h4 {
                border-bottom: 1px solid #ddd;
                padding-bottom: 5px;
                color: var(--primary-color);
            }
            .print-row {
                display: flex;
                margin-bottom: 10px;
            }
            .print-label {
                font-weight: bold;
                width: 40%;
            }
            .print-value {
                width: 60%;
            }
            .print-signature {
                margin-top: 50px;
                border-top: 1px solid #000;
                width: 200px;
                text-align: center;
                padding-top: 5px;
                margin-left: auto;
            }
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
            border-radius: 10px;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            margin-bottom: 1.5rem;
        }
        .application-card {
            transition: transform 0.2s, box-shadow 0.2s;
            margin-bottom: 1rem;
            border-left: 4px solid var(--primary-color);
        }
        .application-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.1) !important;
        }
        .status-badge {
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.35rem 0.75rem;
            border-radius: 50px;
        }
        .application-detail {
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        .some-other-class {
            display: flex;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        /* Add this to your existing styles */
@media print {
    /* Hide everything except the printable content */
    body * {
        visibility: hidden;
    }
    
    #printable-application, 
    #printable-application * {
        visibility: visible;
    }
    
    #printable-application {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
        padding: 20px;
    }
    
    /* Hide navigation and other non-essential elements */
    .no-print, .no-print * {
        display: none !important;
    }
    
    /* Print header styling */
    .print-header {
        text-align: center;
        margin-bottom: 20px;
        border-bottom: 2px solid #333;
        padding-bottom: 10px;
    }
    
    .print-header img {
        max-height: 80px;
        margin-bottom: 10px;
    }
    
    /* Section styling */
    .print-section {
        margin-bottom: 20px;
        page-break-inside: avoid;
    }
    
    .print-section h4 {
        border-bottom: 1px solid #ddd;
        padding-bottom: 5px;
        color: #0057a4; /* Primary color */
    }
    
    /* Form field styling */
    .print-row {
        display: flex;
        margin-bottom: 10px;
    }
    
    .print-label {
        font-weight: bold;
        width: 40%;
    }
    
    .print-value {
        width: 60%;
    }
    
    /* Signature line */
    .print-signature {
        margin-top: 50px;
        border-top: 1px solid #000;
        width: 200px;
        text-align: center;
        padding-top: 5px;
        margin-left: auto;
    }
}
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;">
        <div class="container-fluid">
            <button class="navbar-toggler sony-sidebar-toggler d-md-none me-2" type="button" data-bs-toggle="collapse" data-bs-target="#sonySidebarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <a class="navbar-brand" href="../dashbord">
                <img src="../sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Attachment Portal</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <i class="fas fa-bars"></i>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <?php 
                            $profile_img = '';
                            if (isset($user_data['passport']) && !empty($user_data['passport'])) {
                                $passport_path = '../uploads/passports/' . $user_data['passport'];
                                if (file_exists($passport_path)) {
                                    $profile_img = '<img src="' . htmlspecialchars($passport_path) . '" alt="Profile" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover; margin-right: 0.5rem;">';
                                }
                            }
                            
                            if (empty($profile_img) && !empty($user_data['name'])) {
                                $initials = strtoupper(substr(trim($user_data['name']), 0, 1));
                                $profile_img = '<div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-circle" style="width: 32px; height: 32px; margin-right: 0.5rem;">' . $initials . '</div>';
                            } elseif (empty($profile_img)) {
                                $profile_img = '<i class="fas fa-user-circle" style="font-size: 32px; color: #6c757d; margin-right: 0.5rem;"></i>';
                            }
                            
                            echo $profile_img;
                            ?>
                            <span class="d-none d-md-inline"><?php echo htmlspecialchars(explode(' ', $user_data['name'])[0]); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                            <li><a class="dropdown-item" href="my_applications.php"><i class="fas fa-file-alt me-2"></i> My Applications</a></li>
                            <li><a class="dropdown-item" href="documents.php"><i class="fas fa-file-pdf me-2"></i> Documents</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 col-md-3 p-0 collapse d-md-block" id="sonySidebarNav">
                <div class="user-profile p-3 text-center" style="background: rgba(0,0,0,0.1); border-bottom: 1px solid rgba(255,255,255,0.1);">
                    <div class="position-relative d-inline-block mb-3">
                        <?php if (!empty($user_data['passport'])): 
                            $passport_path = '../uploads/passports/' . $user_data['passport'];
                            if (file_exists($passport_path)): ?>
                                <img src="<?= htmlspecialchars($passport_path) ?>" 
                                     alt="<?= htmlspecialchars($user_data['name']) ?>" 
                                     class="img-fluid rounded-circle border border-3 border-white"
                                     style="width: 100px; height: 100px; object-fit: cover; box-shadow: 0 2px 10px rgba(0,0,0,0.2);">
                            <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center rounded-circle bg-primary text-white" 
                                     style="width: 100px; height: 100px; font-size: 2.5rem; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 10px rgba(0,0,0,0.2);">
                                    <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="d-flex align-items-center justify-content-center rounded-circle bg-primary text-white" 
                                 style="width: 100px; height: 100px; font-size: 2.5rem; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 10px rgba(0,0,0,0.2);">
                                <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="text-center">
                        <h6 class="text-white fw-bold mb-1"><?= htmlspecialchars($user_data['name']) ?></h6>
                        <small class="text-white-50 d-block mb-2"><?= htmlspecialchars($user_data['email']) ?></small>
                        <?php 
                        // Get the role from user data or session
                        $role = '';
                        if (!empty($user_data['role'])) {
                            $role = trim($user_data['role']);
                        } elseif (isset($_SESSION['user_role'])) {
                            $role = trim($_SESSION['user_role']);
                        }
                        
                        // Format the role for display
                        $role_display = 'User'; // Default value
                        if (!empty($role)) {
                            $role_display = ucfirst(strtolower($role));
                        }
                        ?>
                        <span class="badge bg-light text-dark"><?= $role_display ?></span>
                    </div>
                </div>
                <div class="px-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="../dashbord">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="messages.php">
                                <i class="fas fa-envelope"></i> Messages
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="my_applications.php">
                                <i class="fas fa-file-alt"></i> My Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="documents.php">
                                <i class="fas fa-file-pdf"></i> Documents
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="calendar.php">
                                <i class="fas fa-calendar-alt"></i> Calendar
                            </a>
                        </li>
                        <li class="nav-item mt-4">
                            <a class="nav-link text-warning" href="../logout.php">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <main class="col-lg-10 col-md-9 ms-sm-auto p-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-file-alt text-primary me-2"></i>My Applications
                    </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <a href="apply.php" class="btn btn-primary">
                            <i class="fas fa-plus me-1"></i> New Application
                        </a>
                    </div>
                </div>

                <?php if ($error_message): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($error_message) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Applications List -->
                <div class="card">
                    <div class="card-body">
                        <?php if (!empty($applications)): ?>
                            <div class="table-responsive">
                                <table id="applicationsTable" class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Department</th>
                                            <th>Course</th>
                                            <th class="d-none d-md-table-cell">Duration</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; ?>
                                        <?php foreach ($applications as $app): 
                                            $status_class = getStatusBadge($app['status']);
                                            $start_date = date('M j, Y', strtotime($app['start_date']));
                                            $end_date = date('M j, Y', strtotime($app['end_date']));
                                            $created_at = date('M j, Y', strtotime($app['created_at']));
                                        ?>
                                            <tr>
                                                <td><?= $counter++ ?></td>
                                                <td><?= htmlspecialchars($app['department']) ?></td>
                                                <td><?= htmlspecialchars($app['course']) ?></td>
                                                <td class="d-none d-md-table-cell">
                                                    <?php 
                                                    if (!empty($app['start_date']) && !empty($app['end_date'])) {
                                                        $start = new DateTime($app['start_date']);
                                                        $end = new DateTime($app['end_date']);
                                                        $interval = $start->diff($end);
                                                        $months = $interval->y * 12 + $interval->m + ($interval->d > 0 ? 1 : 0);
                                                        echo $months . ' ' . ($months == 1 ? 'month' : 'months');
                                                    } else {
                                                        echo 'N/A';
                                                    }
                                                    ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?= $status_class ?> status-badge">
                                                        <?= ucfirst($app['status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" 
                                                            class="btn btn-sm btn-outline-primary view-application" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#viewApplicationModal"
                                                            data-app='<?= htmlspecialchars(json_encode($app), ENT_QUOTES, 'UTF-8') ?>'>
                                                        <i class="fas fa-eye"></i> View
                                                    </button>
                                                    <?php if ($app['status'] === 'pending'): ?>
                                                        <button type="button" 
                                                                class="btn btn-sm btn-outline-danger cancel-application"
                                                                data-id="<?= $app['id'] ?>">
                                                            <i class="fas fa-times"></i> Cancel
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-file-alt fa-4x text-muted mb-3" style="opacity: 0.5;"></i>
                                <h5 class="text-muted">No Applications Found</h5>
                                <p class="text-muted small">You haven't submitted any applications yet.</p>
                                <a href="apply.php" class="btn btn-primary mt-2">
                                    <i class="fas fa-plus me-1"></i> Create Your First Application
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- View Application Modal -->
    <div class="modal fade" id="viewApplicationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-primary">
                        <i class="fas fa-file-alt me-2"></i>Application Details
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="card border-0">
                        <div class="card-header bg-light py-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-bold">Application Information</h6>
                                <span class="badge rounded-pill bg-${statusClass} px-3 py-2" id="applicationStatusBadge">
                                    <i class="fas fa-check-circle me-1"></i>
                                    ${app.status.charAt(0).toUpperCase() + app.status.slice(1)}
                                </span>
                            </div>
                        </div>
                        <div class="card-body" id="applicationDetails">
                            <!-- Content will be loaded by JavaScript -->
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-top">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i> Close
                    </button>
                    <button type="button" class="btn btn-primary" id="printApplication">
                        <i class="fas fa-print me-1"></i> Print Application
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Print View (Hidden by default) -->
    <div id="printable-application" style="display: none;">
        <div class="print-header">
            <h3>Sony Sugar Company Limited</h3>
            <h4>Attachment/Internship Application</h4>
            <p>Application ID: <span id="print-app-id"></span></p>
        </div>
        
        <div class="print-section">
            <h4>Personal Information</h4>
            <div class="print-row">
                <div class="print-label">Full Name:</div>
                <div class="print-value" id="print-name"></div>
            </div>
            <div class="print-row">
                <div class="print-label">Email:</div>
                <div class="print-value" id="print-email"></div>
            </div>
            <div class="print-row">
                <div class="print-label">Phone:</div>
                <div class="print-value" id="print-phone"></div>
            </div>
            <div class="print-row">
                <div class="print-label">Institution:</div>
                <div class="print-value" id="print-institution"></div>
            </div>
        </div>
        
        <div class="print-section">
            <h4>Application Details</h4>
            <div class="print-row">
                <div class="print-label">Application Type:</div>
                <div class="print-value" id="print-type"></div>
            </div>
            <div class="print-row">
                <div class="print-label">Department:</div>
                <div class="print-value" id="print-department"></div>
            </div>
            <div class="print-row">
                <div class="print-label">Course/Program:</div>
                <div class="print-value" id="print-course"></div>
            </div>
            <div class="print-row">
                <div class="print-label">Start Date:</div>
                <div class="print-value" id="print-start-date"></div>
            </div>
            <div class="print-row">
                <div class="print-label">End Date:</div>
                <div class="print-value" id="print-end-date"></div>
            </div>
            <div class="print-row">
                <div class="print-label">Status:</div>
                <div class="print-value" id="print-status"></div>
            </div>
        </div>
        
        <div class="print-section">
            <h4>Supervisor Details</h4>
            <div class="print-row">
                <div class="print-label">Supervisor:</div>
                <div class="print-value" id="print-supervisor"></div>
            </div>
        </div>
        
        <div class="print-section">
            <div class="print-row">
                <div class="print-label">Application Date:</div>
                <div class="print-value" id="print-created-at"></div>
            </div>
        </div>
        
        <div class="print-signature">
            <p>Applicant's Signature</p>
        </div>
    </div>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- jQuery (required for DataTables) -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- DataTables JS -->
    <script type="text/javascript" src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script type="text/javascript" src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
        $(document).ready(function() {
            // Initialize DataTable
            $('#applicationsTable').DataTable({
                "order": [[0, "desc"]], // Sort by ID descending by default
                "pageLength": 10,
                "responsive": true
            });

            // Handle view application button click
            $(document).on('click', '.view-application', function() {
                const appData = $(this).data('app');
                const app = typeof appData === 'string' ? JSON.parse(appData) : appData;
                
                // Store the application data for printing
                window.currentApp = app;
                
                // Format dates
                const startDate = app.start_date ? new Date(app.start_date).toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric'
                }) : 'Not specified';
                
                const endDate = app.end_date ? new Date(app.end_date).toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'long', 
                    day: 'numeric'
                }) : 'Not specified';
                
                const createdDate = app.created_at ? new Date(app.created_at).toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                }) : 'Not specified';
                
                // Get status badge class and icon
                let statusClass, statusIcon;
                switch((app.status || '').toLowerCase()) {
                    case 'approved':
                        statusClass = 'success';
                        statusIcon = 'check-circle';
                        break;
                    case 'rejected':
                        statusClass = 'danger';
                        statusIcon = 'times-circle';
                        break;
                    default:
                        statusClass = 'warning';
                        statusIcon = 'clock';
                }

                // Update status badge
                const statusBadge = $('#applicationStatusBadge');
                statusBadge.removeClass('bg-success bg-danger bg-warning')
                          .addClass('bg-' + statusClass)
                          .html(`<i class="fas fa-${statusIcon} me-1"></i>${(app.status || '').charAt(0).toUpperCase() + (app.status || '').slice(1)}`);
                
                // Build the HTML content with improved styling
                let html = `
                    <div class="row g-4">
                        <!-- Left Column -->
                        <div class="col-md-6">
                            <div class="info-card p-3 border rounded">
                                <h6 class="text-uppercase text-muted small fw-bold mb-3">
                                    <i class="fas fa-id-card me-2"></i>Application Details
                                </h6>
                                <div class="row g-3">
                                    <div class="col-6">
                                        <p class="mb-1 text-muted small">Application ID</p>
                                        <p class="fw-medium">#${app.id || 'N/A'}</p>
                                    </div>
                                    <div class="col-6">
                                        <p class="mb-1 text-muted small">Application Date</p>
                                        <p class="fw-medium">${createdDate}</p>
                                    </div>
                                    <div class="col-12">
                                        <p class="mb-1 text-muted small">Department</p>
                                        <p class="fw-medium">${app.department || 'N/A'}</p>
                                    </div>
                                    <div class="col-12">
                                        <p class="mb-1 text-muted small">Course/Program</p>
                                        <p class="fw-medium">${app.course || 'N/A'}</p>
                                    </div>
                                </div>
                            </div>

                            <div class="info-card p-3 border rounded mt-3">
                                <h6 class="text-uppercase text-muted small fw-bold mb-3">
                                    <i class="fas fa-calendar-alt me-2"></i>Attachment Period
                                </h6>
                                <div class="d-flex align-items-center">
                                    <div class="text-center me-4">
                                        <p class="mb-1 text-muted small">Start Date</p>
                                        <p class="fw-medium">${startDate}</p>
                                    </div>
                                    <div class="vr mx-3"></div>
                                    <div class="text-center">
                                        <p class="mb-1 text-muted small">End Date</p>
                                        <p class="fw-medium">${endDate}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column -->
                        <div class="col-md-6">
                            <div class="info-card p-3 border rounded h-100">
                                <h6 class="text-uppercase text-muted small fw-bold mb-3">
                                    <i class="fas fa-user-graduate me-2"></i>Student Information
                                </h6>
                                <div class="row g-3">
                                    <div class="col-6">
                                        <p class="mb-1 text-muted small">Full Name</p>
                                        <p class="fw-medium">${app.name || 'N/A'}</p>
                                    </div>
                                    <div class="col-6">
                                        <p class="mb-1 text-muted small">Email</p>
                                        <p class="fw-medium">${app.email || 'N/A'}</p>
                                    </div>
                                    <div class="col-12">
                                        <p class="mb-1 text-muted small">Phone</p>
                                        <p class="fw-medium">${app.phone || 'N/A'}</p>
                                    </div>
                                    <div class="col-12">
                                        <p class="mb-1 text-muted small">Institution</p>
                                        <p class="fw-medium">${app.institution || 'N/A'}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                `;

                // Update modal content
                $('#applicationDetails').html(html);
                
                // Show the modal
                const modal = new bootstrap.Modal(document.getElementById('viewApplicationModal'));
                modal.show();
            });

            // Handle print button
            $('#printApplication').click(function() {
                const app = window.currentApp;
                if (!app || !app.id) {
                    alert('No application selected for printing');
                    return;
                }
                
                // Open print page in a new window/tab
                const printWindow = window.open(`print_application.php?id=${app.id}`, '_blank');
                
                // Focus the new window (might be blocked by popup blockers)
                if (printWindow) {
                    printWindow.focus();
                } else {
                    alert('Pop-up was blocked. Please allow pop-ups for this site and try again.');
                }
            });

            // Handle cancel application
            $(document).on('click', '.cancel-application', function(e) {
                e.stopPropagation(); // Prevent row click event
                
                const button = $(this);
                const appId = button.data('id');
                const row = button.closest('tr');
                
                if (confirm('Are you sure you want to cancel this application? This action cannot be undone.')) {
                    // Show loading state
                    const originalText = button.html();
                    button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Cancelling...');
                    
                    // Send AJAX request to cancel the application
                    $.ajax({
                        url: 'cancel_application.php',
                        type: 'POST',
                        data: { app_id: appId },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                // Show success message
                                const alert = $('<div class="alert alert-success alert-dismissible fade show" role="alert">' +
                                    '<i class="fas fa-check-circle me-2"></i> ' + response.message +
                                    '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
                                    '</div>');
                                
                                // Insert alert at the top of the main content
                                $('.main-content').prepend(alert);
                                
                                // Fade out and remove the row
                                row.fadeOut(400, function() {
                                    row.remove();
                                    // If no more applications, show empty state
                                    if ($('#applicationsTable tbody tr').length === 0) {
                                        window.location.reload();
                                    }
                                });
                            } else {
                                // Show error message
                                const alert = $('<div class="alert alert-danger alert-dismissible fade show" role="alert">' +
                                    '<i class="fas fa-exclamation-circle me-2"></i> ' + (response.message || 'Failed to cancel application') +
                                    '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
                                    '</div>');
                                
                                // Insert alert at the top of the main content
                                $('.main-content').prepend(alert);
                                
                                // Reset button state
                                button.prop('disabled', false).html(originalText);
                            }
                        },
                        error: function(xhr, status, error) {
                            console.error('Error cancelling application:', error);
                            
                            // Show error message
                            const alert = $('<div class="alert alert-danger alert-dismissible fade show" role="alert">' +
                                '<i class="fas fa-exclamation-triangle me-2"></i> An error occurred while cancelling the application. Please try again.' +
                                '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
                                '</div>');
                            
                            // Insert alert at the top of the main content
                            $('.main-content').prepend(alert);
                            
                            // Reset button state
                            button.prop('disabled', false).html(originalText);
                        }
                    });
                    $.post('cancel_application.php', { id: appId })
                        .done(function(response) {
                            const result = JSON.parse(response);
                            if (result.success) {
                                location.reload();
                            } else {
                                alert('Failed to cancel application: ' + (result.message || 'Unknown error'));
                            }
                        })
                        .fail(function() {
                            alert('Error: Could not connect to the server.');
                        });
                }
            });
        });
    </script>
    
    <!-- Footer -->
    <footer class="footer mt-auto py-3 bg-light border-top">
        <div class="container-fluid">
            <div class="row align-items-center">
                <div class="col-md-6 text-center text-md-start">
                    <span class="text-muted">
                        &copy; <?php echo date('Y'); ?> Sony Sugar Company. All rights reserved.
                    </span>
                </div>
                <div class="col-md-6 text-center text-md-end">
                    <a href="#" class="text-muted me-3" data-bs-toggle="modal" data-bs-target="#termsModal">
                        <i class="fas fa-file-contract me-1"></i> Terms of Service
                    </a>
                    <a href="#" class="text-muted" data-bs-toggle="modal" data-bs-target="#privacyModal">
                        <i class="fas fa-shield-alt me-1"></i> Privacy Policy
                    </a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Terms of Service Modal -->
    <div class="modal fade" id="termsModal" tabindex="-1" aria-labelledby="termsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="termsModalLabel">Terms of Service</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <h6>1. Acceptance of Terms</h6>
                    <p>By accessing and using this portal, you accept and agree to be bound by these terms and conditions.</p>
                    
                    <h6>2. User Responsibilities</h6>
                    <p>Users are responsible for maintaining the confidentiality of their account information and for all activities that occur under their account.</p>
                    
                    <h6>3. Data Privacy</h6>
                    <p>We are committed to protecting your privacy. All personal information is handled in accordance with our Privacy Policy.</p>
                    
                    <h6>4. Intellectual Property</h6>
                    <p>All content and materials available on this portal are the property of Sony Sugar Company and are protected by copyright laws.</p>
                    
                    <h6>5. Limitation of Liability</h6>
                    <p>Sony Sugar Company shall not be liable for any indirect, incidental, or consequential damages resulting from the use of this portal.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Privacy Policy Modal -->
    <div class="modal fade" id="privacyModal" tabindex="-1" aria-labelledby="privacyModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="privacyModalLabel">Privacy Policy</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <h6>1. Information We Collect</h6>
                    <p>We collect personal information that you provide when you register, apply, or interact with our services.</p>
                    
                    <h6>2. How We Use Your Information</h6>
                    <p>Your information is used to process applications, communicate with you, and improve our services.</p>
                    
                    <h6>3. Data Security</h6>
                    <p>We implement appropriate security measures to protect against unauthorized access to your personal information.</p>
                    
                    <h6>4. Information Sharing</h6>
                    <p>We do not sell or share your personal information with third parties except as required by law.</p>
                    
                    <h6>5. Your Rights</h6>
                    <p>You have the right to access, correct, or delete your personal information at any time.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
<?php
// Close the database connection
$conn->close();
?>