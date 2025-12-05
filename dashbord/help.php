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
$user_data = ['name' => 'User', 'email' => '', 'passport' => '', 'role' => ''];

// Fetch user data including role
try {
    $user_stmt = $conn->prepare("SELECT name, email, passport, role FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    if ($user_row = $user_result->fetch_assoc()) {
        $user_data = $user_row;
    }
    $user_stmt->close();
} catch (Exception $e) {
    error_log("Error in help.php: " . $e->getMessage());
}

$page_title = "Help Center - Sony Sugar Attachment Portal";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0057a4;
            --primary-dark: #003366;
            --secondary-color: #00264d;
            --accent-color: #ffc107;
            --light-gray: #f8f9fa;
            --dark-gray: #343a40;
            --border-radius: 8px;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        body {
            background-color: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding-top: 56px;
        }
        .sidebar {
            min-height: calc(100vh - 56px);
            background: #fff;
            box-shadow: 2px 0 5px rgba(0,0,0,0.1);
            position: fixed;
            width: 250px;
            z-index: 1000;
            transition: all 0.3s;
        }
        .main-content {
            margin-left: 250px;
            padding: 20px;
            transition: all 0.3s;
        }
        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104));
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1030;
        }
        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 1.5rem;
        }
        .help-section {
            padding: 2rem 0;
            border-bottom: 1px solid #eee;
        }
        .help-card {
            transition: transform 0.2s;
        }
        .help-card:hover {
            transform: translateY(-5px);
        }
        .profile-photo {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #fff;
        }
        .nav-link {
            color: #333;
            border-radius: 4px;
            margin: 2px 0;
        }
        .nav-link:hover, .nav-link.active {
            background-color: rgba(0, 87, 164, 0.1);
            color: var(--primary-color);
        }
        .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 8px;
        }
        @media (max-width: 991.98px) {
            .sidebar {
                margin-left: -250px;
            }
            .sidebar.show {
                margin-left: 0;
            }
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <button class="navbar-toggler d-md-none me-2" type="button" data-bs-toggle="collapse" data-bs-target="#sonySidebarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <a class="navbar-brand me-auto" href="index.php">
                <img src="../sony logo.png" alt="Sony Sugar" height="30" class="d-inline-block align-top">
                <span class="ms-2 d-none d-md-inline">Attachment Portal</span>
            </a>
            <div class="d-flex align-items-center">
                <div class="dropdown">
                    <a href="#" class="d-flex align-items-center text-white text-decoration-none dropdown-toggle" id="dropdownUser1" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php if (!empty($user_data['passport']) && file_exists('../uploads/passports/' . $user_data['passport'])): ?>
                            <img src="../uploads/passports/<?= htmlspecialchars($user_data['passport']) ?>" alt="Profile" class="rounded-circle me-2" width="32" height="32">
                        <?php else: ?>
                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center me-2" style="width: 32px; height: 32px;">
                                <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <span class="d-none d-md-inline"><?= htmlspecialchars($user_data['name']) ?></span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="dropdownUser1">
                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                        <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i> Settings</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>



<!-- Sidebar -->
<div class="sidebar" id="sonySidebarNav">
    <div class="d-flex flex-column p-3">
        <!-- User Profile -->
        <div class="d-flex align-items-center mb-4">
            <div class="profile-photo-sidebar" style="position: relative; width: 60px; height: 60px; margin-right: 15px;">
                <?php if (!empty($user_data['passport']) && file_exists('../uploads/passports/' . $user_data['passport'])): ?>
                    <img src="../uploads/passports/<?= htmlspecialchars($user_data['passport']) ?>" class="profile-photo" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);">
                <?php else: ?>
                    <div class="d-flex align-items-center justify-content-center bg-primary text-white rounded-circle" style="width: 100%; height: 100%; font-size: 24px; font-weight: bold;">
                        <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                    </div>
                <?php endif; ?>
                <span class="position-absolute bottom-0 end-0 bg-success rounded-circle p-1 border border-2 border-white" style="z-index: 2;">
                    <i class="fas fa-check" style="font-size: 0.6rem;"></i>
                </span>
            </div>
            <div>
                <div class="text-white fw-bold"><?= htmlspecialchars($user_data['name']) ?></div>
                <small class="text-white-50"><?= htmlspecialchars($user_data['email']) ?></small>
                <?php if (!empty($user_data['role'])): ?>
                    <div class="badge bg-light text-dark mt-1"><?= ucfirst($user_data['role']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Navigation -->
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item">
                <a href="index.php" class="nav-link">
                    <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a href="my_applications.php" class="nav-link">
                    <i class="fas fa-file-alt me-2"></i> My Applications
                </a>
            </li>
            <li class="nav-item">
                <a href="messages.php" class="nav-link">
                    <i class="fas fa-envelope me-2"></i> Messages
                </a>
            </li>
            <li class="nav-item">
                <a href="profile.php" class="nav-link">
                    <i class="fas fa-user me-2"></i> Profile
                </a>
            </li>
            <li class="nav-item">
                <a href="help.php" class="nav-link active">
                    <i class="fas fa-question-circle me-2"></i> Help
                </a>
            </li>
        </ul>
    </div>
</div>

<!-- Main Content -->
<div class="main-content">
    <div class="container-fluid p-4">
        <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-4 border-bottom">
            <h1 class="h2">
                <i class="fas fa-question-circle text-primary me-2"></i>Help Center
            </h1>
        </div>

        <div class="row">
                <div class="list-group">
                    <a href="#getting-started" class="list-group-item list-group-item-action">Getting Started</a>
                    <a href="#applications" class="list-group-item list-group-item-action">Applications</a>
                    <a href="#documents" class="list-group-item list-group-item-action">Documents</a>
                    <a href="#messages" class="list-group-item list-group-item-action">Messages</a>
                    <a href="#profile" class="list-group-item list-group-item-action">Profile & Settings</a>
                    <a href="#troubleshooting" class="list-group-item list-group-item-action">Troubleshooting</a>
                    <a href="#contact" class="list-group-item list-group-item-action">Contact Support</a>
                </div>
            </div>
        </div>
        
        <div class="col-lg-9">
            <h1 class="mb-4"><i class="fas fa-question-circle me-2"></i>Help Center</h1>
            
            <!-- Search Bar -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="input-group">
                        <input type="text" class="form-control" placeholder="Search help articles...">
                        <button class="btn btn-primary" type="button">
                            <i class="fas fa-search"></i> Search
                        </button>
                    </div>
                </div>
            </div>

            <!-- Getting Started -->
            <div id="getting-started" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-play-circle me-2"></i>Getting Started</h2>
                <div class="card mb-3">
                    <div class="card-body">
                        <h5>Welcome to Sony Sugar Attachment Portal</h5>
                        <p>This portal is designed to help you manage your internship/attachment applications with Sony Sugar Company. Follow these steps to get started:</p>
                        <ol>
                            <li>Complete your profile with accurate information</li>
                            <li>Submit a new application for internship/attachment</li>
                            <li>Upload required documents</li>
                            <li>Track your application status</li>
                        </ol>
                    </div>
                </div>
            </div>

            <!-- Applications -->
            <div id="applications" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-file-alt me-2"></i>Applications</h2>
                <div class="accordion" id="applicationsAccordion">
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOne">
                                How do I submit a new application?
                            </button>
                        </h3>
                        <div id="collapseOne" class="accordion-collapse collapse show" data-bs-parent="#applicationsAccordion">
                            <div class="accordion-body">
                                <p>To submit a new application:</p>
                                <ol>
                                    <li>Log in to your account</li>
                                    <li>Click on "New Application" in the dashboard</li>
                                    <li>Fill in all required fields</li>
                                    <li>Upload any required documents</li>
                                    <li>Review your information and submit</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTwo">
                                How can I check my application status?
                            </button>
                        </h3>
                        <div id="collapseTwo" class="accordion-collapse collapse" data-bs-parent="#applicationsAccordion">
                            <div class="accordion-body">
                                <p>Your application status is displayed on your dashboard. You can also view detailed status information by clicking on the application in the "My Applications" section.</p>
                                <p>Status indicators include:</p>
                                <ul>
                                    <li><span class="badge bg-secondary">Draft</span> - Application is not yet submitted</li>
                                    <li><span class="badge bg-primary">Submitted</span> - Application is under review</li>
                                    <li><span class="badge bg-warning">In Progress</span> - Application is being processed</li>
                                    <li><span class="badge bg-success">Approved</span> - Application has been approved</li>
                                    <li><span class="badge bg-danger">Rejected</span> - Application was not approved</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Documents -->
            <div id="documents" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-file-upload me-2"></i>Documents</h2>
                <div class="card">
                    <div class="card-body">
                        <h5>Uploading Documents</h5>
                        <p>To upload documents:</p>
                        <ol>
                            <li>Go to the "Documents" section</li>
                            <li>Click "Upload New Document"</li>
                            <li>Select the file from your device</li>
                            <li>Choose the document type</li>
                            <li>Add a description (optional)</li>
                            <li>Click "Upload"</li>
                        </ol>
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle me-2"></i>
                            Accepted file types: PDF, DOC, DOCX, JPG, PNG (Max size: 5MB)
                        </div>
                    </div>
                </div>
            </div>

            <!-- Messages -->
            <div id="messages" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-envelope me-2"></i>Messages</h2>
                <div class="card">
                    <div class="card-body">
                        <h5>Using the Messaging System</h5>
                        <p>The messaging system allows you to communicate with the Sony Sugar team regarding your applications or any inquiries.</p>
                        <p><strong>To view messages:</strong> Click on the "Messages" link in the main navigation</p>
                        <p><strong>To read a message:</strong> Click on the message subject to view its contents</p>
                        <p><strong>To check for new messages:</strong> Look for the notification badge next to the Messages link</p>
                    </div>
                </div>
            </div>

            <!-- Profile & Settings -->
            <div id="profile" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-user-cog me-2"></i>Profile & Settings</h2>
                <div class="card">
                    <div class="card-body">
                        <h5>Updating Your Profile</h5>
                        <p>Keep your profile information up to date to ensure smooth processing of your applications.</p>
                        <p><strong>To update your profile:</strong></p>
                        <ol>
                            <li>Click on your name in the top-right corner</li>
                            <li>Select "Profile" from the dropdown menu</li>
                            <li>Make the necessary changes</li>
                            <li>Click "Save Changes" to update your information</li>
                        </ol>
                    </div>
                </div>
            </div>

            <!-- Troubleshooting -->
            <div id="troubleshooting" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-tools me-2"></i>Troubleshooting</h2>
                <div class="accordion" id="troubleshootingAccordion">
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#troubleOne">
                                I forgot my password
                            </button>
                        </h3>
                        <div id="troubleOne" class="accordion-collapse collapse show" data-bs-parent="#troubleshootingAccordion">
                            <div class="accordion-body">
                                <p>If you've forgotten your password:</p>
                                <ol>
                                    <li>Go to the login page</li>
                                    <li>Click on "Forgot Password"</li>
                                    <li>Enter your registered email address</li>
                                    <li>Check your email for a password reset link</li>
                                    <li>Follow the instructions to create a new password</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#troubleTwo">
                                I'm having trouble uploading documents
                            </button>
                        </h3>
                        <div id="troubleTwo" class="accordion-collapse collapse" data-bs-parent="#troubleshootingAccordion">
                            <div class="accordion-body">
                                <p>If you're experiencing issues with document uploads:</p>
                                <ul>
                                    <li>Ensure the file size is under 5MB</li>
                                    <li>Check that the file type is supported (PDF, DOC, DOCX, JPG, PNG)</li>
                                    <li>Try using a different web browser</li>
                                    <li>Check your internet connection</li>
                                    <li>If the problem persists, contact support</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact Support -->
            <div id="contact" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-headset me-2"></i>Contact Support</h2>
                <div class="card">
                    <div class="card-body">
                        <h5>Need further assistance?</h5>
                        <p>Our support team is here to help you with any questions or issues you may have.</p>
                        
                        <div class="row mt-4">
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <h6><i class="fas fa-envelope me-2"></i>Email Support</h6>
                                    <p class="ms-4">support@sonysugar.co.ke</p>
                                </div>
                                
                                <div class="mb-4">
                                    <h6><i class="fas fa-phone me-2"></i>Phone Support</h6>
                                    <p class="ms-4">+254 20 123 4567</p>
                                    <p class="ms-4 text-muted">Monday - Friday, 8:00 AM - 5:00 PM EAT</p>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <h6><i class="fas fa-map-marker-alt me-2"></i>Visit Us</h6>
                                    <p class="ms-4">
                                        Sony Sugar Company<br>
                                        P.O. Box 107-40401<br>
                                        Awendo, Kenya
                                    </p>
                                </div>
                                
                                <div class="mb-4">
                                    <h6><i class="fas fa-clock me-2"></i>Office Hours</h6>
                                    <p class="ms-4">
                                        Monday - Friday: 8:00 AM - 5:00 PM<br>
                                        Saturday: 9:00 AM - 1:00 PM<br>
                                        Sunday: Closed
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle me-2"></i>
                            For the fastest response, please include your application reference number in all communications.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
        </div>
    </div>
</div>

<!-- Back to top button -->
<button type="button" class="btn btn-primary btn-floating btn-lg rounded-circle" id="btn-back-to-top" style="position: fixed; bottom: 20px; right: 20px; display: none;">
    <i class="fas fa-arrow-up"></i>
</button>

<style>
    /* Footer Styles */
    .main-footer {
        background-color: #fff;
        padding: 1rem 0;
        margin-top: 2rem;
        border-top: 1px solid var(--border-color);
        box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.03);
    }
    
    .footer-content {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
        padding: 0.5rem 0;
    }
    
    .footer-links {
        display: flex;
        gap: 1.25rem;
        flex-wrap: wrap;
    }
    
    .footer-links a {
        color: var(--secondary-color);
        text-decoration: none;
        font-size: 0.85rem;
        transition: all 0.2s ease;
        white-space: nowrap;
    }
    
    .footer-links a:hover {
        color: var(--primary-color);
        transform: translateY(-1px);
    }
    
    .copyright {
        color: var(--secondary-color);
        font-size: 0.85rem;
        margin: 0;
        font-weight: 400;
    }
    
    /* Ensure footer stays at bottom */
    html, body {
        height: 100%;
    }
    
    body {
        display: flex;
        flex-direction: column;
        min-height: 100vh;
    }
    
    .main-content {
        flex: 1 0 auto;
        padding-bottom: 2rem;
    }
    
    /* Responsive adjustments */
    @media (max-width: 768px) {
        .footer-content {
            flex-direction: column;
            text-align: center;
            gap: 0.75rem;
        }
        
        .footer-links {
            justify-content: center;
            gap: 1rem;
            margin-top: 0.5rem;
        }
        
        .main-footer {
            padding: 0.75rem 0;
        }
        
        .copyright {
            order: 2;
            margin-top: 0.5rem;
        }
    }
    
    /* Custom styles for help page */
    .sticky-top {
        top: 20px;
    }
    
    .accordion-button:not(.collapsed) {
        background-color: #f8f9fa;
        color: #0d6efd;
    }
    
    .accordion-button:focus {
        box-shadow: none;
        border-color: rgba(0,0,0,.125);
    }
    
    /* Back to top button */
    #btn-back-to-top {
        position: fixed;
        bottom: 20px;
        right: 20px;
        display: none;
        z-index: 99;
        width: 50px;
        height: 50px;
        padding: 0;
        justify-content: center;
        align-items: center;
    }
    
    /* Responsive adjustments */
    @media (max-width: 991.98px) {
        .sticky-top {
            position: static;
        }
    }
</style>

<script>
    // Back to top button
    let mybutton = document.getElementById("btn-back-to-top");
    if (mybutton) {
        // When the user scrolls down 20px from the top of the document, show the button
        window.onscroll = function () {
            if (document.body.scrollTop > 20 || document.documentElement.scrollTop > 20) {
                mybutton.style.display = "block";
            } else {
                mybutton.style.display = "none";
            }
        };

        // When the user clicks on the button, scroll to the top of the document
        mybutton.addEventListener("click", function() {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        });
    }
</script>

    <!-- Footer -->
    <footer class="footer mt-auto py-3 bg-light border-top">
        <div class="container-fluid">
            <div class="footer-content">
                <p class="copyright">
                    &copy; <?= date('Y') ?> Attachment Management System. All rights reserved.
                </p>
                <div class="footer-links">
                    <a href="#">Privacy Policy</a>
                    <a href="#">Terms of Service</a>
                    <a href="help.php">Help Center</a>
                    <a href="#">Contact Support</a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add active class to current help section in sidebar
        document.addEventListener('DOMContentLoaded', function() {
            const sections = document.querySelectorAll('.help-section');
            const navLinks = document.querySelectorAll('.list-group-item');
            
            window.addEventListener('scroll', function() {
                let current = '';
                sections.forEach(section => {
                    const sectionTop = section.offsetTop;
                    const sectionHeight = section.clientHeight;
                    if (pageYOffset >= (sectionTop - 200)) {
                        current = section.getAttribute('id');
                    }
                });

                navLinks.forEach(link => {
                    link.classList.remove('active');
                    if (link.getAttribute('href') === '#' + current) {
                        link.classList.add('active');
                    }
                });
            });
        });
    </script>
</body>
</html>
