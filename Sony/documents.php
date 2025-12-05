<?php
// Start session and include database connection
session_start();
require_once 'db.php';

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
$forms = [];
$success_message = '';
$error_message = '';

try {
    // Fetch user data
    $user_stmt = $conn->prepare("SELECT name, email, passport FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    if ($user_row = $user_result->fetch_assoc()) {
        $user_data = $user_row;
        // Debug output (remove after testing)
        error_log("User Data: " . print_r($user_data, true));
        if (!empty($user_data['passport'])) {
            $passport_path = 'uploads/passports/' . $user_data['passport'];
            error_log("Looking for passport at: " . realpath($passport_path));
            error_log("File exists: " . (file_exists($passport_path) ? 'Yes' : 'No'));
        }
    }
    $user_stmt->close();

    // Fetch general forms
    $forms_stmt = $conn->query("
        SELECT id, title, file_path, uploaded_at 
        FROM general_forms 
        ORDER BY uploaded_at DESC
    ");
    
    while ($form = $forms_stmt->fetch_assoc()) {
        $forms[] = $form;
    }
    $forms_stmt->close();

} catch (Exception $e) {
    $error_message = "A system error occurred while loading the forms.";
    error_log("Error in documents.php: " . $e->getMessage());
}

// Function to format file size
function formatSizeUnits($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } elseif ($bytes > 1) {
        return $bytes . ' bytes';
    } elseif ($bytes == 1) {
        return '1 byte';
    } else {
        return '0 bytes';
    }
}

// Function to get file extension
function getFileExtension($filename) {
    return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
}

// Function to get file icon
function getFileIcon($filename) {
    $extension = getFileExtension($filename);
    $icon = 'file';
    $color = '#6c757d';
    
    switch ($extension) {
        case 'pdf':
            $icon = 'file-pdf';
            $color = '#e74c3c';
            break;
        case 'doc':
        case 'docx':
            $icon = 'file-word';
            $color = '#2c3e50';
            break;
        case 'xls':
        case 'xlsx':
            $icon = 'file-excel';
            $color = '#27ae60';
            break;
        case 'ppt':
        case 'pptx':
            $icon = 'file-powerpoint';
            $color = '#e67e22';
            break;
        case 'jpg':
        case 'jpeg':
        case 'png':
        case 'gif':
            $icon = 'file-image';
            $color = '#3498db';
            break;
    }
    
    return ['icon' => $icon, 'color' => $color];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documents - <?php echo htmlspecialchars($user_data['name']); ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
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
        .sidebar {
            background: linear-gradient(135deg, #0a1a3d, #1a3a6a);
            min-height: 100vh;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease-in-out;
            width: 250px;
            z-index: 1000;
            left: -250px;
            top: 0;
            position: fixed;
            bottom: 0;
            overflow-y: auto;
            color: white;
        }
        
        .sidebar.show {
            left: 0;
        }
        
        .main-content {
            transition: all 0.3s ease-in-out;
            width: 100%;
            flex: 1;
            min-height: calc(100vh - 56px);
            margin-top: 56px;
        }
        
        @media (min-width: 992px) {
            .sidebar {
                left: 0 !important;
                position: fixed !important;
            }
            
            .main-content {
                margin-left: 250px;
                width: calc(100% - 250px);
            }
            
            .navbar {
                padding-left: 250px;
            }
        }
        
        /* Ensure the navbar stays on top */
        .navbar {
            position: fixed;
            top: 0;
            right: 0;
            left: 0;
            z-index: 1030;
            background: linear-gradient(135deg, #0a1a3d, #1a3a6a) !important;
            padding: 0.5rem 1rem;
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
            padding: 0.5rem 1rem;
            border-radius: 0.25rem;
            margin: 0.25rem 0;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
        }
        .sidebar .nav-link i {
            width: 20px;
            margin-right: 10px;
            text-align: center;
        }
        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .navbar-brand {
            font-weight: 600;
            color: white !important;
        }
        .nav-link {
            color: rgba(255, 255, 255, 0.8) !important;
        }
        .nav-link:hover {
            color: white !important;
        }
        .user-profile {
            padding: 1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            margin-bottom: 1.5rem;
        }
        .document-card {
            transition: transform 0.2s, box-shadow 0.2s;
            height: 100%;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            overflow: hidden;
        }
        .document-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.1) !important;
        }
        .file-preview {
            width: 100%;
            height: 150px;
            background: var(--light-gray);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
            position: relative;
            overflow: hidden;
        }
        .file-preview i {
            font-size: 3rem;
            color: #6c757d;
        }
        .file-type-badge {
            position: absolute;
            top: 0.5rem;
            right: 0.5rem;
            font-size: 0.7rem;
            font-weight: 600;
            padding: 0.2rem 0.5rem;
            border-radius: 3px;
            background: #ffc107;
            color: #000;
        }
        .document-title {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--primary-dark);
        }
        .document-meta {
            font-size: 0.8rem;
            color: #6c757d;
        }
        .btn-download {
            background: var(--primary-color);
            color: white;
            border: none;
            width: 100%;
            margin-top: 1rem;
        }
        .btn-download:hover {
            background: var(--primary-dark);
            color: white;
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
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <button class="navbar-toggler me-2 d-lg-none" type="button" id="sidebarToggle" aria-label="Toggle sidebar">
                <span class="navbar-toggler-icon"></span>
            </button>
            <a class="navbar-brand" href="dashboard.php">
                <img src="sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Attachment Portal</span>
            </a>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <?php 
                            $passport_path = 'uploads/passports/' . ($user_data['passport'] ?? '');
                            if (!empty($user_data['passport']) && file_exists($passport_path)): 
                            ?>
                                <img src="<?= htmlspecialchars($passport_path) ?>" 
                                     alt="Profile" 
                                     style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover; margin-right: 0.5rem;">
                            <?php else: ?>
                                <div style="width: 32px; height: 32px; border-radius: 50%; background: white; color: var(--primary-color); 
                                     display: flex; align-items: center; justify-content: center; font-weight: bold; margin-right: 0.5rem;">
                                    <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <span class="d-none d-md-inline"><?= htmlspecialchars(explode(' ', $user_data['name'] ?? 'User')[0]) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                            <li><a class="dropdown-item" href="my_applications.php"><i class="fas fa-file-alt me-2"></i> My Applications</a></li>
                            <li><a class="dropdown-item" href="documents.php"><i class="fas fa-file-pdf me-2"></i> Documents</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid p-0">
        <!-- Sidebar Overlay (for mobile) -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>
        
        <div class="d-flex">
            <!-- Sidebar -->
            <div class="sidebar" id="sonySidebarNav">
                <div class="user-profile">
                    <?php if (!empty($user_data['passport'])): 
                        $passport_path = 'uploads/passports/' . $user_data['passport'];
                        if (file_exists($passport_path)): ?>
                            <img src="<?= htmlspecialchars($passport_path) ?>" alt="<?= htmlspecialchars($user_data['name']) ?>" class="user-avatar">
                        <?php else: ?>
                            <div class="user-avatar">
                                <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="user-avatar">
                            <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                        </div>
                    <?php endif; ?>
                    <div>
                        <div class="text-white fw-bold"><?= htmlspecialchars($user_data['name']) ?></div>
                        <small class="text-white-50"><?= htmlspecialchars($user_data['email']) ?></small>
                    </div>
                </div>
                <div class="px-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="messages.php">
                                <i class="fas fa-envelope"></i> Messages
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_applications.php">
                                <i class="fas fa-file-alt"></i> My Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="documents.php">
                                <i class="fas fa-file-pdf"></i> Documents
                            </a>
                        </li>
                     
                        <li class="nav-item">
                            <a class="nav-link" href="calendar.php">
                                <i class="fas fa-calendar-alt"></i> Calendar
                            </a>
                        </li>
                        <li class="nav-item mt-4">
                            <a class="nav-link text-warning" href="logout.php">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="container-fluid p-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-file-alt text-primary me-2"></i>Documents
                    </h1>

                <?php if ($success_message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($success_message) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error_message): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($error_message) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Documents List -->
                <div class="card">
                    <div class="card-body">
                        <?php if (!empty($forms)): ?>
                            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
                                <?php foreach ($forms as $form): 
                                    $file_icon = getFileIcon($form['file_path']);
                                    $file_extension = getFileExtension($form['file_path']);
                                    $file_path = 'uploads/' . $form['file_path'];
                                    $upload_date = date('M j, Y', strtotime($form['uploaded_at']));
                                    $file_size = file_exists($file_path) ? formatSizeUnits(filesize($file_path)) : 'N/A';
                                ?>
                                    <div class="col">
                                        <div class="card document-card h-100">
                                            <div class="file-preview">
                                                <?php if (in_array($file_extension, ['jpg', 'jpeg', 'png', 'gif'])): ?>
                                                    <img src="<?= htmlspecialchars($file_path) ?>" alt="<?= htmlspecialchars($form['title']) ?>" class="img-fluid" style="max-height: 100%; object-fit: contain;">
                                                <?php else: ?>
                                                    <i class="fas fa-<?= $file_icon['icon'] ?>" style="color: <?= $file_icon['color'] ?>; font-size: 4rem;"></i>
                                                <?php endif; ?>
                                                <span class="file-type-badge"><?= strtoupper($file_extension) ?></span>
                                            </div>
                                            <div class="card-body">
                                                <h5 class="card-title document-title"><?= htmlspecialchars($form['title']) ?></h5>
                                                <div class="document-meta mb-2">
                                                    <div><i class="far fa-calendar-alt"></i> <?= $upload_date ?></div>
                                                    <div><i class="fas fa-file"></i> <?= $file_size ?></div>
                                                </div>
                                                <a href="<?= htmlspecialchars($file_path) ?>" 
                                                   class="btn btn-download" 
                                                   download="<?= htmlspecialchars($form['title'] . '.' . $file_extension) ?>">
                                                    <i class="fas fa-download me-1"></i> Download
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-folder-open fa-4x text-muted mb-3" style="opacity: 0.5;"></i>
                                <h5 class="text-muted">No documents available</h5>
                                <p class="text-muted small">There are no documents to display at this time.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div><!-- /.main-content -->
        </div><!-- /.d-flex -->
    </div><!-- /.container-fluid -->

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- jQuery (required for DataTables) -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <script>
        // Toggle sidebar on mobile
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('sonySidebarNav');
            const sidebarToggle = document.getElementById('sidebarToggle');
            const sidebarOverlay = document.getElementById('sidebarOverlay');
            
            function toggleSidebar() {
                sidebar.classList.toggle('show');
                if (window.innerWidth < 992) {
                    document.body.style.overflow = sidebar.classList.contains('show') ? 'hidden' : '';
                    sidebarOverlay.style.display = sidebar.classList.contains('show') ? 'block' : 'none';
                }
            }
            
            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    toggleSidebar();
                });
            }
            
            if (sidebarOverlay) {
                sidebarOverlay.addEventListener('click', toggleSidebar);
            }
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(e) {
                if (window.innerWidth < 992 && !sidebar.contains(e.target) && !sidebarToggle.contains(e.target)) {
                    sidebar.classList.remove('show');
                    sidebarOverlay.style.display = 'none';
                    document.body.style.overflow = '';
                }
            });
            
            // Handle window resize
            window.addEventListener('resize', function() {
                if (window.innerWidth >= 992) {
                    sidebar.classList.remove('show');
                    sidebarOverlay.style.display = 'none';
                    document.body.style.overflow = '';
                }
            });
            
            // Initialize any other required JavaScript
            $(document).ready(function() {
                // Add any custom JavaScript here
            });
        });
    </script>
</body>
</html>
<?php
// Close the database connection
$conn->close();
?>