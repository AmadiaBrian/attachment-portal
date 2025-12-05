<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('update_profile.php');

include 'db.php';

if (!isset($_SESSION['user'])) {
    app_log_event('profile', 'unauthorized_access', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'WARN');
    header("Location: login.php");
    exit();
}

$userId = $_SESSION['user'];
$error = "";
$success = "";

app_log_event('profile', 'profile_page_access', [
    'user_id' => $userId,
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

// Fetch existing user data including role
$stmt = $conn->prepare("SELECT name, email, institution, passport, phone, role FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$stmt->bind_result($name, $email, $institution, $passport, $phone, $role);
$stmt->fetch();
$stmt->close();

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
                $uploadDir = "uploads/passports/";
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

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>Update Profile - Sony Sugar Attachment Portal</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <style>
    body {
      background:
        linear-gradient(135deg, rgba(9, 29, 31, 0.9) 0%, rgba(11, 79, 63, 0.9) 100%),
        url('sony back.jpg') no-repeat center center fixed;
      background-size: cover;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 1rem;
      color: #222831;
    }

    .profile-card {
      background: #ffffffdd;
      backdrop-filter: saturate(180%) blur(15px);
      max-width: 420px;
      width: 100%;
      padding: 3rem 2.5rem 2.5rem;
      border-radius: 1.25rem;
      box-shadow: 0 20px 45px rgba(0,0,0,0.15);
      border: 1px solid rgba(255,255,255,0.3);
      animation: slideUp 0.7s ease forwards;
      user-select: none;
    }

    .profile-card h3 {
      font-weight: 700;
      color: #1e3c72;
      margin-bottom: 1.75rem;
      text-align: center;
      text-shadow: 0 1px 2px rgba(0,0,0,0.1);
    }

    input.form-control,
    select.form-control {
      height: 48px;
      font-size: 1rem;
      border-radius: 0.625rem;
      border: 1.8px solid #ced4da;
      transition: border-color 0.3s ease, box-shadow 0.3s ease;
      width: 100%;
    }

    input.form-control:focus,
    select.form-control:focus {
      border-color: #4ea1ff;
      box-shadow: 0 0 8px #4ea1ff88;
      outline: none;
    }

    button.btn-primary {
      width: 100%;
      height: 48px;
      font-weight: 700;
      font-size: 1.125rem;
      border-radius: 0.75rem;
      background: linear-gradient(90deg, #1e3c72, #4ea1ff);
      border: none;
      transition: background 0.3s ease, transform 0.2s ease;
      box-shadow: 0 8px 20px rgb(78 161 255 / 0.5);
    }

    button.btn-primary:hover,
    button.btn-primary:focus-visible {
      background: linear-gradient(90deg, #4ea1ff, #1e3c72);
      transform: scale(1.05);
      box-shadow: 0 12px 30px rgb(78 161 255 / 0.7);
      outline-offset: 3px;
      outline: 3px solid #1e3c72;
    }

    .alert-error {
      background-color: #f8d7da;
      color: #842029;
      border-radius: 0.625rem;
      padding: 0.9rem 1rem;
      margin-bottom: 1.5rem;
      text-align: center;
      font-weight: 600;
      box-shadow: 0 0 8px #f5c2c7;
    }

    .alert-success {
      background-color: #d1e7dd;
      color: #0f5132;
      border-radius: 0.625rem;
      padding: 0.9rem 1rem;
      margin-bottom: 1.5rem;
      text-align: center;
      font-weight: 600;
      box-shadow: 0 0 8px #badbcc;
    }

    @keyframes slideUp {
      from { opacity: 0; transform: translateY(40px); }
      to { opacity: 1; transform: translateY(0); }
    }
  </style>
</head>
<body>
  <div class="profile-card">
    <h3>Update Profile</h3>

    <?php if ($error): ?>
      <div class="alert-error"><?= htmlspecialchars($error) ?></div>
    <?php elseif ($success): ?>
      <div class="alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
      <div class="mb-3">
        <input type="text" name="name" class="form-control" placeholder="Full Name" required value="<?= htmlspecialchars($name) ?>">
      </div>
      <div class="mb-3">
        <input type="email" name="email" class="form-control" placeholder="Email Address" required value="<?= htmlspecialchars($email) ?>">
      </div>
      <div class="mb-3">
        <input type="text" name="institution" class="form-control" placeholder="Institution" required value="<?= htmlspecialchars($institution) ?>">
      </div>
      <div class="mb-3">
        <input type="tel" name="phone" class="form-control" placeholder="Phone Number" required value="<?= htmlspecialchars($phone) ?>">
      </div>
      <div class="mb-3">
        <select name="role" class="form-control" required>
          <option value="">Select Role</option>
          <option value="internship" <?= $role === 'internship' ? 'selected' : '' ?>>Internship</option>
          <option value="attachment" <?= $role === 'attachment' ? 'selected' : '' ?>>Attachment</option>
        </select>
      </div>
      <div class="mb-3">
        <label for="passport" class="form-label">Passport Photo (JPEG, PNG | Max 2MB):</label>
        <input type="file" name="passport" id="passport" accept="image/jpeg,image/png" class="form-control" />
        <?php if ($passport): ?>
          <img src="uploads/passports/<?= htmlspecialchars($passport) ?>" alt="Current Passport" style="max-width: 100px; margin-top: 10px; border-radius: 0.5rem; box-shadow: 0 0 8px rgba(0,0,0,0.1);" />
        <?php endif; ?>
      </div>

      <button type="submit" class="btn btn-primary">Update Profile</button>
    </form>
  </div>
</body>
</html>
