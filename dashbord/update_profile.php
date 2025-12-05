<?php
session_start();
require_once __DIR__ . '/../logger.php';
app_log_request_start('update_profile.php');

include __DIR__ . '/../db.php';

if (!isset($_SESSION['user'])) {
    app_log_event('profile', 'unauthorized_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    header("Location: ../login.php");
    exit();
}

$userId = $_SESSION['user'];
$error = "";
$success = "";

// Set page title
$page_title = "Update Profile - Sony Sugar Attachment Portal";

// Include the header
include __DIR__ . '/../includes/header.php';

// Fetch existing user data including role for the form
$stmt = $conn->prepare("SELECT name, email, institution, passport, phone, role FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$stmt->bind_result($name, $email, $institution, $passport, $phone, $role);
$stmt->fetch();
$stmt->close();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nameNew = trim($_POST['name']);
    $emailNew = trim($_POST['email']);
    $institutionNew = trim($_POST['institution']);
    $phoneNew = trim($_POST['phone']);
    $roleNew = trim($_POST['role']);

    app_log_event('profile', 'profile_update_attempt', [
        'user_id' => $userId,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');

    // Validate input
    if (empty($nameNew) || empty($emailNew) || empty($institutionNew) || empty($phoneNew) || empty($roleNew)) {
        app_log_event('profile', 'profile_update_validation_failed', [
            'user_id' => $userId,
            'reason' => 'empty_fields',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $error = "Please fill all required fields.";
    } elseif (!in_array($roleNew, ['internship', 'attachment'])) {
        app_log_event('profile', 'profile_update_validation_failed', [
            'user_id' => $userId,
            'reason' => 'invalid_role',
            'role' => $roleNew,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $error = "Invalid role selected.";
    } else {
        $newPassportName = $passport;

        if (isset($_FILES['passport']) && $_FILES['passport']['error'] !== UPLOAD_ERR_NO_FILE) {
            $passportFile = $_FILES['passport'];
            $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
            $maxSize = 2 * 1024 * 1024;

            if ($passportFile['error'] !== UPLOAD_ERR_OK) {
                $error = "Error uploading passport photo.";
            } elseif (!in_array($passportFile['type'], $allowedTypes)) {
                $error = "Invalid passport file type. Only JPG, JPEG, PNG allowed.";
            } elseif ($passportFile['size'] > $maxSize) {
                $error = "Passport photo exceeds 2MB size limit.";
            } else {
                $ext = pathinfo($passportFile['name'], PATHINFO_EXTENSION);
                $newFileName = "passport_" . time() . "_" . uniqid() . "." . $ext;
                $uploadDir = "../uploads/passports/";
                $uploadPath = $uploadDir . $newFileName;

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                if (move_uploaded_file($passportFile['tmp_name'], $uploadPath)) {
                    if ($passport && file_exists($uploadDir . $passport)) {
                        unlink($uploadDir . $passport);
                    }
                    $newPassportName = $newFileName;
                } else {
                    $error = "Failed to upload passport photo.";
                }
            }
        }

        if (!$error && $emailNew !== $email) {
            $check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $check->bind_param("si", $emailNew, $userId);
            $check->execute();
            $check->store_result();
            if ($check->num_rows > 0) {
                app_log_event('profile', 'profile_update_email_conflict', [
                    'user_id' => $userId,
                    'new_email' => $emailNew,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'WARN');
                $error = "Email is already taken by another user.";
            }
            $check->close();
        }

        if (!$error) {
            $update = $conn->prepare("UPDATE users SET name = ?, email = ?, institution = ?, passport = ?, phone = ?, role = ? WHERE id = ?");
            $update->bind_param("ssssssi", $nameNew, $emailNew, $institutionNew, $newPassportName, $phoneNew, $roleNew, $userId);

            if ($update->execute()) {
                app_log_event('profile', 'profile_update_success', [
                    'user_id' => $userId,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'INFO');
                $success = "Profile updated successfully.";
                $name = $nameNew;
                $email = $emailNew;
                $institution = $institutionNew;
                $passport = $newPassportName;
                $phone = $phoneNew;
                $role = $roleNew;
            } else {
                app_log_event('profile', 'profile_update_failed', [
                    'user_id' => $userId,
                    'error' => $conn->error,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'ERROR');
                $error = "Failed to update profile. Please try again.";
            }
            $update->close();
        }
    }
}

app_log_request_end('success');
?>

<!-- Main Content -->
<div class="container-fluid">
    <div class="row">
       <!-- Sidebar -->
<div class="col-md-3 col-lg-2 p-0 sidebar">
    <div class="d-flex flex-column p-3 h-100">
        <!-- User Profile Summary -->
        <div class="text-center mb-4">
            <div class="profile-photo-container" style="width: 100px; height: 100px; margin: 0 auto 1rem; position: relative;">
                <img src="<?php echo !empty($passport) ? '../uploads/passports/' . htmlspecialchars($passport) : 'https://ui-avatars.com/api/?name=' . urlencode($name) . '&background=random&color=fff&size=200'; ?>" 
                     class="profile-photo" 
                     style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);">
                <div class="profile-photo-hover" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border-radius: 50%; background: rgba(0, 0, 0, 0.3); opacity: 0; transition: opacity 0.3s ease; display: flex; align-items: center; justify-content: center; color: white;">
                    <i class="fas fa-camera"></i>
                </div>
            </div>
            <h6 class="mb-1"><?php echo htmlspecialchars($name); ?></h6>
            <p class="institution-text small mb-0"><?php echo htmlspecialchars($institution ?? 'Student'); ?></p>
            <span class="badge bg-primary mt-2"><?php echo ucfirst($role ?? 'user'); ?></span>
        </div>

        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item">
                <a href="../dashbord" class="nav-link">
                    <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                </a>
            </li>
            <li>
                <a href="update_profile.php" class="nav-link active">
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
                </a>
            </li>
        </ul>
    </div>
</div>

<!-- Independent Sidebar Styling -->
<style>
.sidebar {
    background: var(--primary-dark, #2c3e50); /* fallback if CSS var missing */
    min-height: 100vh;
    color: #fff;
    padding-top: 1rem;
    position: sticky; /* stays fixed while scrolling */
    top: 0;
}

.sidebar .nav-link {
    display: flex;
    align-items: center;
    color: rgba(255, 255, 255, 0.8);
    padding: 0.7rem 1rem;
    margin: 0.2rem 0;
    border-radius: 4px;
    font-size: 0.95rem;
    font-weight: 500;
    text-decoration: none;
    transition: all 0.3s ease;
}

.sidebar .nav-link:hover,
.sidebar .nav-link.active {
    background: rgba(255, 255, 255, 0.1);
    color: #fff;
}

.sidebar .nav-link i {
    width: 24px;
    text-align: center;
    margin-right: 8px;
    font-size: 1.1rem;
}

/* Institution line golden */
.sidebar .institution-text {
    color: gold;
    font-weight: 500;
}
</style>

        <!-- Main Content Area -->
        <div class="col-md-9 col-lg-10 p-4 main-content">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-user-edit me-2"></i>Update Profile</h2>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="name" class="form-label">Full Name</label>
                                <input type="text" class="form-control" id="name" name="name" 
                                       value="<?php echo htmlspecialchars($name); ?>" required>
                                <div class="invalid-feedback">
                                    Please provide your full name.
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?php echo htmlspecialchars($email); ?>" required>
                                <div class="invalid-feedback">
                                    Please provide a valid email address.
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="institution" class="form-label">Institution</label>
                                <input type="text" class="form-control" id="institution" name="institution" 
                                       value="<?php echo htmlspecialchars($institution); ?>" required>
                                <div class="invalid-feedback">
                                    Please provide your institution.
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="phone" class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="phone" name="phone" 
                                       value="<?php echo htmlspecialchars($phone); ?>" required>
                                <div class="invalid-feedback">
                                    Please provide your phone number.
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="role" class="form-label">Program Type</label>
                                <select class="form-select" id="role" name="role" required>
                                    <option value="" disabled>Select program type</option>
                                    <option value="internship" <?php echo ($role === 'internship') ? 'selected' : ''; ?>>Internship</option>
                                    <option value="attachment" <?php echo ($role === 'attachment') ? 'selected' : ''; ?>>Attachment</option>
                                </select>
                                <div class="invalid-feedback">
                                    Please select a program type.
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="passport" class="form-label">Passport Photo</label>
                                <input type="file" class="form-control" id="passport" name="passport" accept="image/*">
                                <small class="text-muted">Leave blank to keep current photo</small>
                                <?php if (!empty($passport)): ?>
                                    <div class="mt-2">
                                        <img src="../uploads/passports/<?php echo htmlspecialchars($passport); ?>" 
                                             alt="Current Passport" class="img-thumbnail mt-2" style="max-height: 150px;">
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-4">
                            <a href="../dashbord" class="btn btn-outline-secondary me-md-2">
                                <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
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

<?php include __DIR__ . '/../includes/footer.php'; ?>

<!-- Form Validation Script -->
<script>
// Form validation
(function () {
    'use strict'
    var forms = document.querySelectorAll('.needs-validation')
    Array.prototype.slice.call(forms).forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault()
                event.stopPropagation()
            }
            form.classList.add('was-validated')
        }, false)
    })
})()
</script>

</body>
</html>
