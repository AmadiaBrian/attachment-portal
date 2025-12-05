<?php
session_start();
require_once 'db.php';

// Ensure supervisor is logged in
if (!isset($_SESSION['supervisor_id'])) {
    header("Location: supervisor_login.php");
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];
$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $department = trim($_POST['department']);
    
    // Handle file upload
    $passport = '';
    if (isset($_FILES['passport']) && $_FILES['passport']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = 'uploads/supervisors/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $fileExt = strtolower(pathinfo($_FILES['passport']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png'];
        
        if (in_array($fileExt, $allowed)) {
            $fileName = 'supervisor_' . $supervisor_id . '_' . time() . '.' . $fileExt;
            $targetPath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['passport']['tmp_name'], $targetPath)) {
                $passport = $targetPath;
                
                // Delete old passport if exists
                $stmt = $conn->prepare("SELECT passport FROM supervisors WHERE id = ?");
                $stmt->bind_param('i', $supervisor_id);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    if (!empty($row['passport']) && file_exists($row['passport'])) {
                        unlink($row['passport']);
                    }
                }
            } else {
                $error = 'Failed to upload passport photo. Please try again.';
            }
        } else {
            $error = 'Invalid file type. Only JPG, JPEG, and PNG files are allowed.';
        }
    }
    
    if (empty($error)) {
        // Update supervisor details
        if (!empty($passport)) {
            $stmt = $conn->prepare("UPDATE supervisors SET name = ?, email = ?, phone = ?, department = ?, passport = ? WHERE id = ?");
            $stmt->bind_param('sssssi', $name, $email, $phone, $department, $passport, $supervisor_id);
        } else {
            $stmt = $conn->prepare("UPDATE supervisors SET name = ?, email = ?, phone = ?, department = ? WHERE id = ?");
            $stmt->bind_param('ssssi', $name, $email, $phone, $department, $supervisor_id);
        }
        
        if ($stmt->execute()) {
            $_SESSION['supervisor_name'] = $name;
            $success = 'Profile updated successfully!';
        } else {
            $error = 'Failed to update profile: ' . $conn->error;
        }
    }
}

// Get current supervisor data
$stmt = $conn->prepare("SELECT * FROM supervisors WHERE id = ?");
$stmt->bind_param('i', $supervisor_id);
$stmt->execute();
$supervisor = $stmt->get_result()->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Profile - Supervisor Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .profile-img-container {
            width: 200px;
            height: 200px;
            border-radius: 50%;
            overflow: hidden;
            margin: 0 auto 20px;
            border: 5px solid #f8f9fa;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.1);
        }
        .profile-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .upload-btn-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            width: 100%;
            text-align: center;
            margin-bottom: 20px;
        }
        .upload-btn {
            border: 2px dashed #dee2e6;
            color: #6c757d;
            background-color: #f8f9fa;
            padding: 10px 20px;
            border-radius: 5px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .upload-btn:hover {
            border-color: #0d6efd;
            color: #0d6efd;
            background-color: #f1f8ff;
        }
        .upload-btn i {
            font-size: 24px;
            display: block;
            margin-bottom: 5px;
        }
        .upload-btn-wrapper input[type=file] {
            font-size: 100px;
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        .preview-img {
            max-width: 100%;
            max-height: 200px;
            margin-top: 15px;
            display: none;
            border-radius: 5px;
            border: 1px solid #dee2e6;
        }
        .card {
            border: none;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.05);
        }
        .card-header {
            background-color: #0d6efd;
            color: white;
            font-weight: 600;
            border-bottom: none;
        }
        .btn-primary {
            background-color: #0d6efd;
            border: none;
            padding: 8px 20px;
        }
        .btn-primary:hover {
            background-color: #0b5ed7;
        }
    </style>
</head>
<body style="background-color: #f8f9fa;">
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card">
                    <div class="card-header text-center py-3">
                        <h4 class="mb-0">Update Your Profile</h4>
                    </div>
                    <div class="card-body p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" enctype="multipart/form-data" id="profileForm">
                            <div class="text-center mb-4">
                                <div class="profile-img-container">
                                    <?php if (!empty($supervisor['passport']) && file_exists($supervisor['passport'])): ?>
                                        <img src="<?php echo htmlspecialchars($supervisor['passport']); ?>" alt="Profile Photo" class="profile-img" id="profileImage">
                                    <?php else: ?>
                                        <div class="profile-img bg-light d-flex align-items-center justify-content-center">
                                            <i class="fas fa-user-tie fa-5x text-muted"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="upload-btn-wrapper">
                                    <div class="upload-btn">
                                        <i class="fas fa-camera"></i>
                                        <span>Change Profile Photo</span>
                                    </div>
                                    <input type="file" name="passport" id="passport" accept="image/*" onchange="previewImage(this)">
                                </div>
                                <small class="text-muted d-block">JPG, JPEG, or PNG. Max 2MB</small>
                                <img id="imagePreview" class="preview-img mx-auto d-block" alt="Preview">
                            </div>
                            
                            <div class="mb-3">
                                <label for="name" class="form-label">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($supervisor['name']); ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($supervisor['email']); ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($supervisor['phone'] ?? ''); ?>">
                            </div>
                            
                            <div class="mb-4">
                                <label for="department" class="form-label">Department</label>
                                <input type="text" class="form-control" id="department" name="department" value="<?php echo htmlspecialchars($supervisor['department'] ?? ''); ?>">
                            </div>
                            
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <a href="supervisor_dashboard.php" class="btn btn-outline-secondary me-md-2">
                                    <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
                                </a>
                                <a href="supervisor_applications.php" class="btn btn-outline-primary me-md-2">
                                    <i class="fas fa-file-alt me-1"></i> Course Applications
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i> Save Changes
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            const profileImg = document.getElementById('profileImage');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    if (profileImg) {
                        profileImg.src = e.target.result;
                    } else {
                        preview.src = e.target.result;
                        preview.style.display = 'block';
                    }
                }
                
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        // Show file name when selected
        document.getElementById('passport').addEventListener('change', function() {
            const fileName = this.files[0]?.name || 'No file chosen';
            document.querySelector('.upload-btn span').textContent = fileName;
        });
    </script>
</body>
</html>
