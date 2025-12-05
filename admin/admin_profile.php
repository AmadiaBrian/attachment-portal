<?php
session_start();
require_once '../db.php';

// Include logging functionality
require_once '../logger.php';
app_log_request_start('admin_profile.php');

// Ensure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit();
}

$admin_id = (int)$_SESSION['admin_id'];
$success = '';
$error = '';

// Fetch current admin info
$stmt = $conn->prepare('SELECT name, email, password FROM admins WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $admin_id);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin) {
    die('Admin not found.');
}

// Helper: get current avatar path by convention
function get_admin_avatar_path($admin_id) {
    $matches = glob("uploads/admins/admin_" . (int)$admin_id . "_*.{jpg,jpeg,png,gif}", GLOB_BRACE);
    if (!$matches) return '';
    // Return the most recent by mtime
    usort($matches, function($a, $b){ return filemtime($b) <=> filemtime($a); });
    return $matches[0];
}

$current_avatar = get_admin_avatar_path($admin_id);

// Handle Profile Update (name, email, avatar)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please provide a valid name and email address.';
    } else {
        // Handle file upload if provided
        if (!empty($_FILES['avatar']['name']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['jpg','jpeg','png','gif'];
            $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed)) {
                $error = 'Invalid image type. Allowed: JPG, JPEG, PNG, GIF.';
            } else {
                $dir = 'uploads/admins/';
                if (!is_dir($dir)) { mkdir($dir, 0777, true); }

                // Remove old avatars to keep storage clean
                foreach (glob($dir . 'admin_' . $admin_id . '_*.{jpg,jpeg,png,gif}', GLOB_BRACE) as $old) {
                    @unlink($old);
                }

                $filename = sprintf('admin_%d_%d.%s', $admin_id, time(), $ext);
                $target = $dir . $filename;
                if (!move_uploaded_file($_FILES['avatar']['tmp_name'], $target)) {
                    $error = 'Failed to upload profile picture.';
                } else {
                    $current_avatar = $target; // update display path in this request
                }
            }
        }

        if ($error === '') {
            $stmt = $conn->prepare('UPDATE admins SET name = ?, email = ? WHERE id = ?');
            $stmt->bind_param('ssi', $name, $email, $admin_id);
            if ($stmt->execute()) {
                $_SESSION['admin_user'] = $name; // keep navbar name in sync
                $success = 'Profile updated successfully.';
                // Refresh admin values for display
                $admin['name'] = $name;
                $admin['email'] = $email;
            } else {
                $error = 'Failed to update profile: ' . $conn->error;
            }
            $stmt->close();
        }
    }
}

// Handle Password Change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($new === '' || strlen($new) < 6) {
        $error = 'New password must be at least 6 characters.';
    } elseif ($new !== $confirm) {
        $error = 'New password and confirmation do not match.';
    } else {
        // Get current hash
        $stmt = $conn->prepare('SELECT password FROM admins WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $admin_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($current, $row['password'])) {
            $error = 'Current password is incorrect.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('UPDATE admins SET password = ? WHERE id = ?');
            $stmt->bind_param('si', $hash, $admin_id);
            if ($stmt->execute()) {
                $success = 'Password changed successfully.';
            } else {
                $error = 'Failed to change password: ' . $conn->error;
            }
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <style>
        body { background-color: #f8f9fa; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .navbar { background: linear-gradient(135deg,rgb(179,166,158),rgb(84,133,104)); box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .sidebar { min-height: calc(100vh - 56px); background: #fff; box-shadow: 2px 0 5px rgba(0,0,0,0.1); }
        .sidebar .nav-link { color: #333; padding: 10px 20px; margin: 5px 0; border-radius: 5px; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #e9ecef; color: #1e3c72; font-weight: 500; }
        .sidebar .nav-link i { width: 24px; text-align: center; margin-right: 8px; }
        .card { border: none; border-radius: 10px; box-shadow: 0 0 15px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card-header { background: #fff; border-bottom: 1px solid rgba(0,0,0,0.05); font-weight: 600; }
        .profile-img-container { width: 140px; height: 140px; border-radius: 50%; overflow: hidden; border: 4px solid #f8f9fa; box-shadow: 0 2px 15px rgba(0,0,0,0.1); }
        .profile-img { width: 100%; height: 100%; object-fit: cover; }
        .upload-hint { font-size: 0.9rem; color: #6c757d; }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <img src="../sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Admin Panel</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['admin_user'] ?? 'Admin'); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="admin_profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                            <li><a class="dropdown-item" href="admin_dashboard.php"><i class="fas fa-gauge me-2"></i>Dashboard</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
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
                        <li class="nav-item"><a href="admin_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                        <li class="nav-item"><a href="admin_manage_safety.php" class="nav-link"><i class="fas fa-user-shield"></i> Manage Safety</a></li>
                        <li class="nav-item"><a href="admin_forward.php" class="nav-link"><i class="fas fa-share-square"></i> Forwarding</a></li>
                        <li class="nav-item"><a href="admin_profile.php" class="nav-link active"><i class="fas fa-user"></i> Profile</a></li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-10 p-4">
                <div class="row g-4">
                    <div class="col-lg-5">
                        <div class="card">
                            <div class="card-header"><i class="fas fa-id-badge me-2"></i> Profile Details</div>
                            <div class="card-body">
                                <div class="text-center mb-3">
                                    <div class="profile-img-container mx-auto mb-2">
                                        <?php if ($current_avatar && file_exists($current_avatar)): ?>
                                            <img src="<?php echo htmlspecialchars($current_avatar); ?>" alt="Avatar" class="profile-img">
                                        <?php else: ?>
                                            <div class="d-flex align-items-center justify-content-center bg-light text-muted" style="width:100%;height:100%;">
                                                <i class="fas fa-user fa-3x"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="upload-hint">JPG, JPEG, PNG, GIF • Max ~2MB</div>
                                </div>

                                <form method="POST" enctype="multipart/form-data">
                                    <div class="mb-3">
                                        <label class="form-label">Full Name</label>
                                        <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($admin['name']); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Profile Picture</label>
                                        <input type="file" name="avatar" class="form-control" accept="image/*">
                                    </div>
                                    <button type="submit" name="update_profile" class="btn btn-primary"><i class="fas fa-save me-1"></i> Save Changes</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header"><i class="fas fa-lock me-2"></i> Change Password</div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label class="form-label">Current Password</label>
                                            <input type="password" name="current_password" class="form-control" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">New Password</label>
                                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Confirm New Password</label>
                                            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" name="change_password" class="btn btn-warning"><i class="fas fa-key me-1"></i> Update Password</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <?php if (!empty($success)): ?>
                            <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
                                <?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($error)): ?>
                            <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
                                <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
