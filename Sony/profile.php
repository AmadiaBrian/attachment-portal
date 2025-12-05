<?php
session_start();
require_once 'db.php';

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user'];
$user_data = null;
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $institution = trim($_POST['institution'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        // Basic validation
        if (empty($name) || empty($email)) {
            throw new Exception("Name and email are required fields.");
        }

        // Handle file upload
        $upload_dir = 'uploads/passports/';
        $passport_path = $user_data['passport'] ?? ''; // Keep existing if not updating

        if (isset($_FILES['passport']) && $_FILES['passport']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['passport'];
            $allowed_types = ['image/jpeg', 'image/jpg', 'image/png'];
            $max_size = 2 * 1024 * 1024; // 2MB
            
            // Validate file type
            $file_type = mime_content_type($file['tmp_name']);
            if (!in_array($file_type, $allowed_types)) {
                throw new Exception("Only JPG, JPEG, and PNG files are allowed.");
            }
            
            // Validate file size
            if ($file['size'] > $max_size) {
                throw new Exception("File size must be less than 2MB.");
            }
            
            // Create directory if it doesn't exist
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            // Generate unique filename (matching update_profile.php format)
            $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename = "passport_" . time() . "_" . uniqid() . "." . $file_ext;
            $target_path = $upload_dir . $filename;
            
            // Delete old passport if exists
            if (!empty($user_data['passport']) && file_exists($upload_dir . $user_data['passport'])) {
                @unlink($upload_dir . $user_data['passport']);
            }
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $target_path)) {
                $passport_path = $filename; // Store only the filename
            } else {
                throw new Exception("Failed to upload file. Please try again.");
            }
        }
        
        // Update user data (store only filename, not full path)
        $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, institution = ?, phone = ?, passport = ? WHERE id = ?");
        $stmt->bind_param("sssssi", $name, $email, $institution, $phone, $passport_path, $user_id);
        
        if ($stmt->execute()) {
            $message = '<div class="alert alert-success alert-dismissible fade show" role="alert">
                Profile updated successfully!
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>';
            
            // Refresh user data
            $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $user_data = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } else {
            throw new Exception("Failed to update profile. Please try again.");
        }
        
    } catch (Exception $e) {
        $message = '<div class="alert alert-danger alert-dismissible fade show" role="alert">
            ' . htmlspecialchars($e->getMessage()) . '
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>';
    }
}

// Fetch user data
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_data = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Sony Sugar Attachment Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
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
        }

        .sidebar {
            background: var(--primary-dark);
            min-height: 100vh;
            color: white;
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
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .avatar-initials {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 4rem;
            font-weight: bold;
            border: 4px solid white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .avatar-upload {
            position: relative;
            display: inline-block;
            cursor: pointer;
        }

        .avatar-upload input[type="file"] {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .upload-icon {
            position: absolute;
            bottom: 10px;
            right: 10px;
            background: white;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
            color: var(--primary-color);
            transition: all 0.3s ease;
        }

        .avatar-upload:hover .upload-icon {
            background: var(--primary-color);
            color: white;
            transform: scale(1.1);
        }

        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }

        .btn-primary:hover {
            background-color: var(--primary-dark);
            border-color: var(--primary-dark);
        }

        .nav-pills .nav-link.active {
            background-color: var(--primary-color);
        }

        .profile-details p {
            margin-bottom: 0.5rem;
        }

        .profile-details strong {
            color: var(--primary-dark);
            min-width: 120px;
            display: inline-block;
        }

        @media (max-width: 768px) {
            .user-avatar, .avatar-initials {
                width: 120px;
                height: 120px;
                font-size: 3rem;
            }
        }
        
        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104));
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <img src="sony logo.png" alt="Sony Sugar" height="40">
                <span class="ms-2 d-none d-md-inline">Attachment Portal</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center text-dark" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <?php if (!empty($user_data['passport']) && file_exists('uploads/passports/' . $user_data['passport'])): ?>
                                <img src="uploads/passports/<?php echo htmlspecialchars($user_data['passport']); ?>" 
                                     alt="Profile" 
                                     style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover; margin-right: 0.5rem;">
                            <?php else: ?>
                                <div style="width: 32px; height: 32px; border-radius: 50%; background: var(--primary-color); color: white; 
                                     display: flex; align-items: center; justify-content: center; font-weight: bold; margin-right: 0.5rem;">
                                    <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <span class="d-none d-md-inline"><?= htmlspecialchars($user_data['name'] ?? 'User') ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item active" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                            <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 p-0 sidebar d-none d-lg-block">
                <div class="d-flex flex-column p-3">
                    <div class="d-flex align-items-center mb-4">
                        <?php if (!empty($user_data['passport']) && file_exists('uploads/passports/' . $user_data['passport'])): ?>
                            <img src="uploads/passports/<?php echo htmlspecialchars($user_data['passport']); ?>" 
                                 alt="Profile" 
                                 style="width: 50px; height: 50px; border-radius: 50%; object-fit: cover; margin-right: 0.75rem;">
                        <?php else: ?>
                            <div style="width: 50px; height: 50px; border-radius: 50%; background: var(--primary-color); color: white; 
                                 display: flex; align-items: center; justify-content: center; font-weight: bold; margin-right: 0.75rem; font-size: 1.5rem;">
                                <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <div class="text-white fw-bold"><?= htmlspecialchars($user_data['name'] ?? 'User') ?></div>
                            <small class="text-white-50"><?= htmlspecialchars($user_data['email'] ?? '') ?></small>
                        </div>
                    </div>

                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link text-white" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="profile.php">
                                <i class="fas fa-user me-2"></i> Profile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="messages.php">
                                <i class="fas fa-envelope me-2"></i> Messages
                                <?php if (($user_data['unread_count'] ?? 0) > 0): ?>
                                    <span class="badge bg-danger rounded-pill ms-1"><?= (int)$user_data['unread_count'] ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="my_applications.php">
                                <i class="fas fa-file-alt me-2"></i> My Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="documents.php">
                                <i class="fas fa-file-pdf me-2"></i> Documents
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="calendar.php">
                                <i class="fas fa-calendar-alt me-2"></i> Calendar
                            </a>
                        </li>
                        <li class="nav-item mt-4">
                            <a class="nav-link text-warning" href="logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-lg-10 p-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-4 border-bottom">
                    <h1 class="h3">
                        <i class="fas fa-user-circle text-primary me-2"></i>My Profile
                    </h1>
                </div>

                <?= $message ?>

                <div class="row">
                    <div class="col-md-4">
                        <div class="card mb-4">
                            <div class="card-body text-center">
                                <form id="avatarForm" method="POST" action="profile.php" enctype="multipart/form-data">
                                    <div class="position-relative mx-auto mb-3" style="width: 150px; height: 150px; cursor: pointer;" onclick="document.getElementById('passport').click();">
                                        <?php if (!empty($user_data['passport']) && file_exists('uploads/passports/' . $user_data['passport'])): ?>
                                            <img src="uploads/passports/<?php echo htmlspecialchars($user_data['passport']); ?>" 
                                                 alt="Profile" 
                                                 style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%; border: 4px solid #fff; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);"
                                                 id="profileImage">
                                        <?php else: ?>
                                            <div style="width: 100%; height: 100%; border-radius: 50%; background: var(--primary-color); 
                                                 color: white; display: flex; align-items: center; justify-content: center; 
                                                 font-size: 4rem; font-weight: bold; border: 4px solid #fff; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);">
                                                <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center" 
                                             style="background: rgba(0, 87, 164, 0.7); border-radius: 50%; opacity: 0; transition: all 0.3s ease;">
                                            <i class="fas fa-camera text-white" style="font-size: 2rem;"></i>
                                        </div>
                                        <input type="file" name="passport" id="passport" class="d-none" 
                                               accept="image/jpeg,image/jpg,image/png" 
                                               onchange="document.getElementById('avatarForm').submit();">
                                    </div>
                                    <script>
                                    // Add hover effect for the profile photo
                                    document.addEventListener('DOMContentLoaded', function() {
                                        const container = document.querySelector('.position-relative.mx-auto.mb-3');
                                        if (container) {
                                            container.addEventListener('mouseenter', function() {
                                                this.querySelector('div').style.opacity = '1';
                                            });
                                            container.addEventListener('mouseleave', function() {
                                                this.querySelector('div').style.opacity = '0';
                                            });
                                        }
                                    });
                                    </script>
                                </form>
                                
                                <h5 class="mb-1"><?= htmlspecialchars($user_data['name']) ?></h5>
                                <p class="text-muted mb-3"><?= ucfirst(htmlspecialchars($user_data['role'] ?? 'user')) ?></p>
                                
                                <div class="d-grid">
                                    <button class="btn btn-outline-primary mb-2" data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                                        <i class="fas fa-key me-1"></i> Change Password
                                    </button>
                                    <a href="my_applications.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-file-alt me-1"></i> View Applications
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="fas fa-info-circle me-2 text-primary"></i>Account Information</h6>
                            </div>
                            <div class="card-body">
                                <div class="profile-details">
                                    <p><strong>Member since:</strong> <?= date('M d, Y', strtotime($user_data['created_at'] ?? 'now')) ?></p>
                                    <p>
                                        <strong>Status:</strong> 
                                        <?php if (($user_data['is_verified'] ?? 0) == 1): ?>
                                            <span class="badge bg-success">Verified</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Not Verified</span>
                                        <?php endif; ?>
                                    </p>
                                    <p><strong>Account Type:</strong> <span class="text-capitalize"><?= htmlspecialchars($user_data['role'] ?? 'user') ?></span></p>
                                    <p><strong>Institution:</strong> <?= !empty($user_data['institution']) ? htmlspecialchars($user_data['institution']) : 'Not specified' ?></p>
                                    <p><strong>Phone:</strong> <?= !empty($user_data['phone']) ? htmlspecialchars($user_data['phone']) : 'Not provided' ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6 class="mb-0"><i class="fas fa-edit me-2 text-primary"></i>Edit Profile</h6>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="profile.php" enctype="multipart/form-data">
                                    <div class="row mb-3">
                                        <div class="col-md-6 mb-3">
                                            <label for="name" class="form-label">Full Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="name" name="name" 
                                                   value="<?= htmlspecialchars($user_data['name'] ?? '') ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                                            <input type="email" class="form-control" id="email" name="email" 
                                                   value="<?= htmlspecialchars($user_data['email'] ?? '') ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6 mb-3">
                                            <label for="institution" class="form-label">Institution</label>
                                            <input type="text" class="form-control" id="institution" name="institution"
                                                   value="<?= htmlspecialchars($user_data['institution'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label for="phone" class="form-label">Phone Number</label>
                                            <input type="tel" class="form-control" id="phone" name="phone"
                                                   value="<?= htmlspecialchars($user_data['phone'] ?? '') ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-end mt-4">
                                        <button type="submit" class="btn btn-primary px-4">
                                            <i class="fas fa-save me-1"></i> Save Changes
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Change Password Modal -->
    <div class="modal fade" id="changePasswordModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-key me-2"></i>Change Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="passwordForm" method="POST" action="update_password.php">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="current_password" class="form-label">Current Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="current_password" name="current_password" required>
                                <button class="btn btn-outline-secondary toggle-password" type="button">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="new_password" class="form-label">New Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="new_password" name="new_password" required>
                                <button class="btn btn-outline-secondary toggle-password" type="button">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="form-text">Password must be at least 8 characters long</div>
                        </div>
                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm New Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                <button class="btn btn-outline-secondary toggle-password" type="button">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div id="passwordMatch" class="form-text"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle password visibility
            document.querySelectorAll('.toggle-password').forEach(button => {
                button.addEventListener('click', function() {
                    const input = this.parentElement.querySelector('input');
                    const icon = this.querySelector('i');
                    
                    if (input.type === 'password') {
                        input.type = 'text';
                        icon.classList.remove('fa-eye');
                        icon.classList.add('fa-eye-slash');
                    } else {
                        input.type = 'password';
                        icon.classList.remove('fa-eye-slash');
                        icon.classList.add('fa-eye');
                    }
                });
            });
            
            // Password match validation
            const newPassword = document.getElementById('new_password');
            const confirmPassword = document.getElementById('confirm_password');
            const passwordMatch = document.getElementById('passwordMatch');
            
            if (newPassword && confirmPassword) {
                function validatePassword() {
                    if (newPassword.value !== confirmPassword.value) {
                        passwordMatch.textContent = 'Passwords do not match';
                        passwordMatch.style.color = 'red';
                        return false;
                    } else if (newPassword.value.length > 0 && newPassword.value.length < 8) {
                        passwordMatch.textContent = 'Password must be at least 8 characters';
                        passwordMatch.style.color = 'red';
                        return false;
                    } else {
                        passwordMatch.textContent = 'Passwords match';
                        passwordMatch.style.color = 'green';
                        return true;
                    }
                }
                
                newPassword.addEventListener('input', validatePassword);
                confirmPassword.addEventListener('input', validatePassword);
            }
            
            // Profile image preview
            const passportInput = document.getElementById('passport');
            const profileImage = document.getElementById('profileImage');
            const profileInitials = document.getElementById('profileInitials');
            
            if (passportInput) {
                passportInput.addEventListener('change', function(e) {
                    if (this.files && this.files[0]) {
                        const reader = new FileReader();
                        
                        reader.onload = function(e) {
                            if (profileImage) {
                                profileImage.src = e.target.result;
                            } else if (profileInitials) {
                                profileInitials.style.backgroundImage = `url(${e.target.result})`;
                                profileInitials.style.backgroundSize = 'cover';
                                profileInitials.style.backgroundPosition = 'center';
                                profileInitials.textContent = '';
                            }
                        }
                        
                        reader.readAsDataURL(this.files[0]);
                    }
                });
            }
            
            // Auto-submit form when profile image is selected
            if (document.getElementById('avatarForm') && passportInput) {
                passportInput.addEventListener('change', function() {
                    document.getElementById('avatarForm').submit();
                });
            }
        });



        // Add this code inside your existing DOMContentLoaded event listener in profile.php

// Handle password form submission
const passwordForm = document.getElementById('passwordForm');
if (passwordForm) {
    passwordForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const form = this;
        const formData = new FormData(form);
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalBtnText = submitBtn.innerHTML;
        
        // Clear previous messages and errors
        clearFormMessages(form);
        
        // Show loading state
        submitBtn.disabled = true;
        submitBtn.innerHTML = `
            <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
            Updating...
        `;
        
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            if (data.success) {
                // Show success message
                showAlert('success', data.message || 'Password updated successfully!', form);
                
                // Close modal after a short delay
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('changePasswordModal'));
                    if (modal) modal.hide();
                    
                    if (data.redirect) {
                        window.location.href = data.redirect;
                    }
                }, 1500);
            } else {
                // Handle different types of errors
                if (data.errors) {
                    // Handle field-specific errors
                    Object.entries(data.errors).forEach(([field, message]) => {
                        const input = form.querySelector(`[name="${field}"]`);
                        if (input) {
                            const errorDiv = document.createElement('div');
                            errorDiv.className = 'invalid-feedback d-block';
                            errorDiv.textContent = message;
                            
                            const formGroup = input.closest('.mb-3');
                            if (formGroup) {
                                formGroup.classList.add('has-error');
                                input.classList.add('is-invalid');
                                formGroup.appendChild(errorDiv);
                            }
                        }
                    });
                    
                    // Scroll to first error
                    const firstError = form.querySelector('.is-invalid');
                    if (firstError) {
                        firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        firstError.focus();
                    }
                } else {
                    // Show general error message
                    showAlert('danger', data.message || 'An error occurred. Please try again.', form);
                }
            }
        } catch (error) {
            console.error('Error:', error);
            showAlert('danger', 'An unexpected error occurred. Please try again later.', form);
        } finally {
            // Reset button state
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnText;
        }
    });
    
    // Clear validation on input
    const inputs = passwordForm.querySelectorAll('input');
    inputs.forEach(input => {
        input.addEventListener('input', function() {
            this.classList.remove('is-invalid');
            const formGroup = this.closest('.mb-3');
            if (formGroup) {
                formGroup.classList.remove('has-error');
                const errorDiv = formGroup.querySelector('.invalid-feedback');
                if (errorDiv) {
                    errorDiv.remove();
                }
            }
        });
    });
}

// Helper function to show alerts
function showAlert(type, message, container) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} alert-dismissible fade show mb-4`;
    alertDiv.role = 'alert';
    alertDiv.innerHTML = `
        <div class="d-flex align-items-center">
            <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} me-2"></i>
            <div>${message}</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    `;
    
    // Insert at the beginning of the container
    container.insertBefore(alertDiv, container.firstChild);
    
    // Auto-dismiss after 5 seconds
    setTimeout(() => {
        const alert = new bootstrap.Alert(alertDiv);
        alert.close();
    }, 5000);
}

// Helper function to clear form messages and errors
function clearFormMessages(form) {
    // Remove alerts
    const alerts = form.querySelectorAll('.alert');
    alerts.forEach(alert => alert.remove());
    
    // Clear validation states
    const invalidInputs = form.querySelectorAll('.is-invalid');
    invalidInputs.forEach(input => {
        input.classList.remove('is-invalid');
        const formGroup = input.closest('.mb-3');
        if (formGroup) {
            formGroup.classList.remove('has-error');
            const errorDiv = formGroup.querySelector('.invalid-feedback');
            if (errorDiv) {
                errorDiv.remove();
            }
        }
    });
}

// Add this CSS for better error styling
const errorStyles = `
    .has-error .form-control {
        border-color: #dc3545;
        padding-right: calc(1.5em + 0.75rem);
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right calc(0.375em + 0.1875rem) center;
        background-size: calc(0.75em + 0.375rem) calc(0.75em + 0.375rem);
    }
    
    .has-error .form-control:focus {
        border-color: #dc3545;
        box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25);
    }
    
    .invalid-feedback {
        color: #dc3545;
        font-size: 0.875em;
        margin-top: 0.25rem;
    }
    
    .alert {
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        border: none;
    }
    
    .alert-success {
        background-color: #d1e7dd;
        color: #0f5132;
        border-left: 4px solid #0f5132;
    }
    
    .alert-danger {
        background-color: #f8d7da;
        color: #842029;
        border-left: 4px solid #842029;
    }
    
    .alert-dismissible .btn-close {
        padding: 0.75rem;
        background-size: 0.75rem;
    }
    
    .spinner-border {
        width: 1rem;
        height: 1rem;
        border-width: 0.15em;
    }
`;

// Add styles to the document
const styleElement = document.createElement('style');
styleElement.textContent = errorStyles;
document.head.appendChild(styleElement);
    </script>
</body>
</html>