<?php
session_start();
require_once __DIR__ . '/../db.php';

// Check if safety officer is logged in
if (!isset($_SESSION['safety_id'])) {
    header("Location: ../safety_login.php");
    exit();
}

$safety_id = $_SESSION['safety_id'];
$success = '';
$error = '';
$errors = [];

// Get current safety officer data
$stmt = $conn->prepare("SELECT * FROM safety_officers WHERE id = ?");
$stmt->bind_param('i', $safety_id);
$stmt->execute();
$result = $stmt->get_result();
$safety_officer = $result->fetch_assoc();

if (!$safety_officer) {
    die("Safety officer not found");
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    
    // Basic validation
    if (empty($name)) {
        $errors[] = "Name is required";
    }
    
    if (empty($email)) {
        $errors[] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }
    
    // Check if email already exists (excluding current user)
    $checkStmt = $conn->prepare("SELECT id FROM safety_officers WHERE email = ? AND id != ?");
    $checkStmt->bind_param('si', $email, $safety_id);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        $errors[] = "Email already exists";
    }
    
    if (empty($errors)) {
        $updateStmt = $conn->prepare("UPDATE safety_officers SET name = ?, email = ?, phone = ? WHERE id = ?");
        $updateStmt->bind_param('sssi', $name, $email, $phone, $safety_id);
        
        if ($updateStmt->execute()) {
            $success = "Profile updated successfully";
            // Update session
            $_SESSION['safety_name'] = $name;
            $_SESSION['safety_email'] = $email;
            // Refresh the data
            $safety_officer['name'] = $name;
            $safety_officer['email'] = $email;
            $safety_officer['phone'] = $phone;
        } else {
            $error = "Error updating profile: " . $conn->error;
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validate current password
    $checkPassStmt = $conn->prepare("SELECT password FROM safety_officers WHERE id = ?");
    $checkPassStmt->bind_param('i', $safety_id);
    $checkPassStmt->execute();
    $result = $checkPassStmt->get_result();
    $data = $result->fetch_assoc();
    
    if (!password_verify($current_password, $data['password'])) {
        $errors[] = "Current password is incorrect";
    }
    
    if (strlen($new_password) < 8) {
        $errors[] = "New password must be at least 8 characters long";
    }
    
    if ($new_password !== $confirm_password) {
        $errors[] = "New passwords do not match";
    }
    
    if (empty($errors)) {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $updatePassStmt = $conn->prepare("UPDATE safety_officers SET password = ? WHERE id = ?");
        $updatePassStmt->bind_param('si', $hashed_password, $safety_id);
        
        if ($updatePassStmt->execute()) {
            $success = "Password changed successfully";
        } else {
            $error = "Error changing password: " . $conn->error;
        }
    } else {
        $error = implode("<br>", $errors);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Safety Officer</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104));
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .sidebar {
            min-height: calc(100vh - 56px);
            background: #fff;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1);
        }
        .sidebar .nav-link {
            color: #333;
            padding: 10px 20px;
            margin: 5px 0;
            border-radius: 5px;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: #e9ecef;
            color: #1e3c72;
            font-weight: 500;
        }
        .sidebar .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 8px;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
        }
        .card-header {
            background: #fff;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
        }
        .profile-img {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 50%;
            border: 5px solid #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .profile-section {
            position: relative;
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104));
            padding: 2rem;
            border-radius: 10px;
            color: white;
            margin-bottom: 2rem;
        }
        .profile-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.3);
            border-radius: 10px;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <img src="../sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Safety Officer Panel</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-shield me-1"></i> <?php echo htmlspecialchars($safety_officer['name'] ?? 'Safety Officer'); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="../safety"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a></li>
                            <li><a class="dropdown-item" href="safety_profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-2 p-0 sidebar">
                <div class="d-flex flex-column p-3">
                    <ul class="nav nav-pills flex-column mb-auto">
                        <li class="nav-item">
                            <a href="../safety" class="nav-link">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="safety_profile.php" class="nav-link active">
                                <i class="fas fa-user"></i> Profile
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="mb-0">My Profile</h2>
                    <div class="text-muted">
                        <i class="far fa-calendar-alt me-1"></i>
                        <?php echo date('F j, Y'); ?>
                    </div>
                </div>

                <?php if ($success): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo $success; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Profile Header -->
                <div class="profile-section position-relative mb-4">
                    <div class="profile-overlay"></div>
                    <div class="row align-items-center position-relative" style="z-index: 1;">
                        <div class="col-md-2 text-center">
                            <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($safety_officer['name']); ?>&background=random" 
                                 alt="Profile" class="profile-img mb-3">
                        </div>
                        <div class="col-md-10">
                            <h3 class="mb-1"><?php echo htmlspecialchars($safety_officer['name']); ?></h3>
                            <p class="mb-1"><i class="fas fa-envelope me-2"></i> <?php echo htmlspecialchars($safety_officer['email']); ?></p>
                            <?php if (!empty($safety_officer['phone'])): ?>
                                <p class="mb-0"><i class="fas fa-phone me-2"></i> <?php echo htmlspecialchars($safety_officer['phone']); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Update Profile -->
                    <div class="col-md-6">
                        <div class="card h-100">
                            <div class="card-header">
                                <i class="fas fa-user-edit me-2"></i> Update Profile
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <div class="mb-3">
                                        <label for="name" class="form-label">Full Name</label>
                                        <input type="text" class="form-control" id="name" name="name" 
                                               value="<?php echo htmlspecialchars($safety_officer['name']); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="email" class="form-label">Email Address</label>
                                        <input type="email" class="form-control" id="email" name="email" 
                                               value="<?php echo htmlspecialchars($safety_officer['email']); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="phone" class="form-label">Phone Number</label>
                                        <input type="tel" class="form-control" id="phone" name="phone" 
                                               value="<?php echo htmlspecialchars($safety_officer['phone'] ?? ''); ?>">
                                    </div>
                                    <button type="submit" name="update_profile" class="btn btn-primary">
                                        <i class="fas fa-save me-1"></i> Save Changes
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Change Password -->
                    <div class="col-md-6">
                        <div class="card h-100">
                            <div class="card-header">
                                <i class="fas fa-lock me-2"></i> Change Password
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <div class="mb-3">
                                        <label for="current_password" class="form-label">Current Password</label>
                                        <input type="password" class="form-control" id="current_password" 
                                               name="current_password" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="new_password" class="form-label">New Password</label>
                                        <input type="password" class="form-control" id="new_password" 
                                               name="new_password" required minlength="8">
                                        <div class="form-text">Password must be at least 8 characters long.</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                                        <input type="password" class="form-control" id="confirm_password" 
                                               name="confirm_password" required>
                                    </div>
                                    <button type="submit" name="change_password" class="btn btn-primary">
                                        <i class="fas fa-key me-1"></i> Change Password
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add password strength indicator
        document.addEventListener('DOMContentLoaded', function() {
            const passwordInput = document.getElementById('new_password');
            const passwordStrength = document.createElement('div');
            passwordStrength.className = 'form-text';
            passwordInput.parentNode.insertBefore(passwordStrength, passwordInput.nextSibling);

            passwordInput.addEventListener('input', function() {
                const password = this.value;
                let strength = 0;
                
                // Check password strength
                if (password.length >= 8) strength++;
                if (password.match(/[a-z]+/)) strength++;
                if (password.match(/[A-Z]+/)) strength++;
                if (password.match(/[0-9]+/)) strength++;
                if (password.match(/[!@#$%^&*(),.?":{}|<>]+/)) strength++;
                
                // Update strength indicator
                let strengthText = '';
                let strengthClass = '';
                
                switch(strength) {
                    case 0:
                    case 1:
                        strengthText = 'Very Weak';
                        strengthClass = 'text-danger';
                        break;
                    case 2:
                        strengthText = 'Weak';
                        strengthClass = 'text-warning';
                        break;
                    case 3:
                        strengthText = 'Moderate';
                        strengthClass = 'text-info';
                        break;
                    case 4:
                        strengthText = 'Strong';
                        strengthClass = 'text-primary';
                        break;
                    case 5:
                        strengthText = 'Very Strong';
                        strengthClass = 'text-success';
                        break;
                }
                
                passwordStrength.textContent = `Password Strength: `;
                const strengthSpan = document.createElement('span');
                strengthSpan.className = strengthClass;
                strengthSpan.textContent = strengthText;
                passwordStrength.appendChild(strengthSpan);
            });
            
            // Confirm password validation
            const confirmPassword = document.getElementById('confirm_password');
            confirmPassword.addEventListener('input', function() {
                if (this.value !== passwordInput.value) {
                    this.setCustomValidity("Passwords don't match");
                } else {
                    this.setCustomValidity('');
                }
            });
        });
    </script>
    <?php include __DIR__ . '/../includes/loading-spinner.php'; ?>
</body>
</html>
