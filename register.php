<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('register.php');

include 'db.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
require 'PHPMailer/src/Exception.php';

$error = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $passwordRaw = $_POST['password'];
    $institution = trim($_POST['institution']);
    $phone = trim($_POST['phone']);
    $role = trim($_POST['role']);

    app_log_event('registration', 'attempt', [
        'email' => $email, 
        'name' => $name, 
        'institution' => $institution, 
        'role' => $role
    ], 'INFO');

    if (!in_array($role, ['attachment', 'internship'])) {
        $error = "Invalid role selected.";
        app_log_event('registration', 'invalid_role', ['role' => $role], 'WARN');
    }

    $passport = $_FILES['passport'];
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
    $maxSize = 2 * 1024 * 1024;

    if (empty($error)) {
        if ($passport['error'] !== UPLOAD_ERR_OK) {
            $error = "Error uploading passport photo.";
            app_log_event('registration', 'passport_upload_error', ['error' => $passport['error']], 'ERROR');
        } elseif (!in_array($passport['type'], $allowedTypes)) {
            $error = "Invalid passport file type.";
            app_log_event('registration', 'invalid_passport_type', ['type' => $passport['type']], 'WARN');
        } elseif ($passport['size'] > $maxSize) {
            $error = "Passport photo exceeds 2MB.";
            app_log_event('registration', 'passport_size_exceeded', ['size' => $passport['size']], 'WARN');
        } else {
            // Check for existing email
            $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                $error = "Email already registered.";
                app_log_event('registration', 'email_already_exists', ['email' => $email], 'WARN');
            } else {
                $ext = pathinfo($passport['name'], PATHINFO_EXTENSION);
                $newFileName = "passport_" . time() . "_" . uniqid() . "." . $ext;
                $uploadDir = "uploads/passports/";
                $uploadPath = $uploadDir . $newFileName;

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                if (move_uploaded_file($passport['tmp_name'], $uploadPath)) {
                    $password = password_hash($passwordRaw, PASSWORD_DEFAULT);
                    $verification_code = rand(100000, 999999); // 6-digit code
                    $is_verified = 0;

                    $sql = "INSERT INTO users (name, email, password, institution, passport, phone, role, verification_code, is_verified) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("ssssssssi", $name, $email, $password, $institution, $newFileName, $phone, $role, $verification_code, $is_verified);

                    if ($stmt->execute()) {
                        $user_id = $conn->insert_id;
                        $_SESSION['pending_user_email'] = $email;

                        app_log_event('registration', 'user_created', [
                            'user_id' => $user_id, 
                            'email' => $email, 
                            'role' => $role
                        ], 'INFO');

                        // Send code via email
                        $mail = new PHPMailer(true);
                        try {
                            $mail->isSMTP();
                            $mail->Host = 'smtp.gmail.com';
                            $mail->SMTPAuth = true;
                            $mail->Username = 'otienobrian029@gmail.com';
                            $mail->Password = 'dwuunoftzkodeome'; // App Password
                            $mail->SMTPSecure = 'tls';
                            $mail->Port = 587;

                            $mail->setFrom('otienobrian029@gmail.com', 'Sony Sugar Portal');
                            $mail->addAddress($email, $name);

                            $mail->isHTML(true);
                            $mail->Subject = 'Your Email Verification Code';
                            $mail->Body = "
                                Hi <b>$name</b>,<br><br>
                                Your verification code is: <b style='font-size: 22px;'>$verification_code</b><br><br>
                                Enter this on the next page to verify your email.<br><br>
                                Regards,<br>Sony Sugar Attachment Portal
                            ";

                            $mail->send();

                            app_log_event('registration', 'verification_email_sent', [
                                'user_id' => $user_id, 
                                'email' => $email
                            ], 'INFO');

                            // Redirect to code entry page
                            header("Location: verify_code.php");
                            exit();
                        } catch (Exception $e) {
                            $error = "❌ Email could not be sent: {$mail->ErrorInfo}";
                            app_log_event('registration', 'email_send_failed', [
                                'user_id' => $user_id, 
                                'email' => $email, 
                                'error' => $mail->ErrorInfo
                            ], 'ERROR');
                        }
                    } else {
                        $error = "Registration failed. Please try again.";
                        app_log_event('registration', 'database_insert_failed', [
                            'email' => $email, 
                            'error' => $stmt->error
                        ], 'ERROR');
                    }
                } else {
                    $error = "Failed to upload passport photo.";
                    app_log_event('registration', 'passport_move_failed', ['email' => $email], 'ERROR');
                }
            }
        }
    }
}

app_log_event('registration', 'page_view', ['method' => $_SERVER['REQUEST_METHOD']], 'INFO');
?>





<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Register - Sony Sugar Attachment Portal</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="assets/bootstrap.min.css">
  <style>
    /* --- Classy CSS as requested --- */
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

    .login-card {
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

    .login-card h3 {
        font-weight: 700;
        color: #1e3c72;
        margin-bottom: 1.75rem;
        text-align: center;
        text-shadow: 0 1px 2px rgba(0,0,0,0.1);
    }

    input.form-control {
        height: 48px;
        font-size: 1rem;
        border-radius: 0.625rem;
        border: 1.8px solid #ced4da;
        transition: border-color 0.3s ease, box-shadow 0.3s ease;
        width: 100%;
    }

    input.form-control:focus {
        border-color: #4ea1ff;
        box-shadow: 0 0 8px #4ea1ff88;
        outline: none;
    }
   input.form-control {
            height: 48px;
            font-size: 1rem;
            border-radius: 0.625rem;
            border: 1.8px solid #ced4da;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        input.form-control:focus {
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

    p.text-center small {
        color: #495057;
    }

    p.text-center small a {
        color: #4ea1ff;
        text-decoration: none;
        font-weight: 600;
        transition: color 0.25s ease;
    }

    p.text-center small a:hover,
    p.text-center small a:focus-visible {
        color: #1e3c72;
        text-decoration: underline;
        outline-offset: 2px;
        outline: 2px solid #1e3c72;
        border-radius: 4px;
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

    @keyframes slideUp {
        from {
            opacity: 0;
            transform: translateY(40px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @media (max-width: 480px) {
        .login-card {
            padding: 2rem 1.5rem 2rem;
        }
        button.btn-primary {
            font-size: 1rem;
            height: 44px;
        }
    }
.logo-img {
    display: flex;
    justify-content: center;
    align-items: center;
    margin-bottom: 1.5rem;
}

.logo-img img {
    max-width: 120px; /* Adjust size as needed */
    height: auto;
    filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
}



  </style>
</head>
<body>
 <div class="login-card">
  <div class="logo-img">
    <img src="sony logo.png" alt="Logo">
  </div>
  <h3>Register Account</h3>
  <?php if (!empty($error)): ?>
    <div class="alert-error"><?php echo $error; ?></div>
  <?php endif; ?>
  <form method="POST" enctype="multipart/form-data">
  <div class="mb-3">
    <input type="text" name="name" class="form-control" placeholder="Full Name" required>
  </div>
  <div class="mb-3">
    <input type="email" name="email" class="form-control" placeholder="Email Address" required>
  </div>
  <div class="mb-3">
  <input type="tel" name="phone" class="form-control" placeholder="Phone Number" required pattern="[0-9+ ]{7,15}" title="Enter a valid phone number">
</div>

  <!-- Add Font Awesome in <head> if not already included -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<div class="mb-4 position-relative">
    <label for="password" class="visually-hidden">Password</label>
    <input
        type="password"
        id="password"
        name="password"
        class="form-control pe-5"
        placeholder="Password"
        required
        autocomplete="current-password"
    />
    <span class="toggle-password" onclick="togglePassword()" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #888;">
        <i class="fa-solid fa-eye" id="eye-icon"></i>
    </span>
</div>
  <div class="mb-3">
    <input type="text" name="institution" class="form-control" placeholder="Institution Name" required>
  </div>

  <!-- Passport Upload -->
  <div class="mb-3">
    <label for="passport" class="form-label">Upload Passport Photo (300x250px)</label>
    <input type="file" name="passport" id="passport" class="form-control" accept="image/png, image/jpeg" required>
    <small class="form-text text-muted">Accepted formats: JPG, JPEG, PNG. Max size: 2MB.</small>
    <div class="mt-3">
      <img id="preview" src="#" alt="Passport Preview" style="max-width:300px; max-height:250px; display:none; border:1px solid #ccc; border-radius:8px;">
    </div>
  </div>

  <div class="mb-3">
  <select name="role" class="form-control" required>
    <option value="">Select Role</option>
    <option value="attachment">Attachment</option>
    <option value="internship">Internship</option>
  </select>
</div>

  <button type="submit" class="btn btn-primary">Create Account</button>
</form>

<!-- JavaScript for live preview -->
<script>
  document.getElementById("passport").addEventListener("change", function () {
    const file = this.files[0];
    if (file) {
      const preview = document.getElementById("preview");
      preview.src = URL.createObjectURL(file);
      preview.style.display = "block";
    }
  });
</script>

  <p class="text-center mt-3 small">
    Already have an account? <a href="login.php">Login here</a>
  </p>
</div>
<script>
function togglePassword() {
    const passwordInput = document.getElementById("password");
    const eyeIcon = document.getElementById("eye-icon");

    if (passwordInput.type === "password") {
        passwordInput.type = "text";
        eyeIcon.classList.remove("fa-eye");
        eyeIcon.classList.add("fa-eye-slash");
    } else {
        passwordInput.type = "password";
        eyeIcon.classList.remove("fa-eye-slash");
        eyeIcon.classList.add("fa-eye");
    }
}
</script>

<?php
app_log_request_end('success');
?>
<?php include 'includes/loading-spinner.php'; ?>
</body>
</html>
