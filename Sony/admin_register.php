<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('admin_register.php');

include 'db.php'; // your database connection

$error = '';
$success = '';

app_log_event('admin', 'admin_register_page_access', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    app_log_event('admin', 'admin_register_attempt', [
        'email' => $email,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');

    // Basic validation
    if (empty($name) || empty($email) || empty($password)) {
        app_log_event('admin', 'admin_register_validation_failed', [
            'email' => $email,
            'reason' => 'empty_fields',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        app_log_event('admin', 'admin_register_validation_failed', [
            'email' => $email,
            'reason' => 'invalid_email',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $error = "Please enter a valid email address.";
    } else {
        // Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            app_log_event('admin', 'admin_register_email_exists', [
                'email' => $email,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'WARN');
            $error = "Email is already registered.";
        } else {
            // Hash the password
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Insert new admin
            $insert = $conn->prepare("INSERT INTO admins (name, email, password) VALUES (?, ?, ?)");
            $insert->bind_param("sss", $name, $email, $passwordHash);

            if ($insert->execute()) {
                app_log_event('admin', 'admin_register_success', [
                    'email' => $email,
                    'admin_id' => $conn->insert_id,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'INFO');
                $success = "Registration successful! You can now <a href='index.php'>login</a>.";
            } else {
                app_log_event('admin', 'admin_register_failed', [
                    'email' => $email,
                    'error' => $conn->error,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'ERROR');
                $error = "Something went wrong. Please try again later.";
            }
        }
        $stmt->close();
    }
}

app_log_request_end('success');
?>
<?php include 'includes/loading-spinner.php'; ?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Admin Registration - Sony Sugar Portal</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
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

    .register-card {
      background: #ffffffdd;
      backdrop-filter: saturate(180%) blur(15px);
      max-width: 500px;
      width: 100%;
      padding: 3rem 2.5rem 2.5rem;
      border-radius: 1.25rem;
      box-shadow: 0 20px 45px rgba(0,0,0,0.15);
      border: 1px solid rgba(255,255,255,0.3);
      animation: slideUp 0.7s ease forwards;
      user-select: none;
    }

    .register-card h3 {
      font-weight: 700;
      color: #1e3c72;
      margin-bottom: 1.75rem;
      text-align: center;
      text-shadow: 0 1px 2px rgba(0,0,0,0.1);
    }

    .form-control {
      height: 48px;
      font-size: 1rem;
      border-radius: 0.625rem;
      border: 1.8px solid #ced4da;
      transition: border-color 0.3s ease, box-shadow 0.3s ease;
      width: 100%;
    }

    .form-control:focus {
      border-color: #4ea1ff;
      box-shadow: 0 0 8px #4ea1ff88;
      outline: none;
    }

    .btn-primary {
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

    .btn-primary:hover,
    .btn-primary:focus-visible {
      background: linear-gradient(90deg, #4ea1ff, #1e3c72);
      transform: scale(1.05);
      box-shadow: 0 12px 30px rgb(78 161 255 / 0.7);
      outline-offset: 3px;
      outline: 3px solid #1e3c72;
    }

    .text-center small {
      color: #495057;
    }

    .text-center small a {
      color: #4ea1ff;
      text-decoration: none;
      font-weight: 600;
      transition: color 0.25s ease;
    }

    .text-center small a:hover,
    .text-center small a:focus-visible {
      color: #1e3c72;
      text-decoration: underline;
      outline-offset: 2px;
      outline: 2px solid #1e3c72;
      border-radius: 4px;
    }

    .alert {
      border-radius: 0.625rem;
      padding: 0.9rem 1rem;
      margin-bottom: 1.5rem;
      text-align: center;
      font-weight: 600;
    }

    .alert-danger {
      background-color: #f8d7da;
      color: #842029;
      box-shadow: 0 0 8px #f5c2c7;
    }

    .alert-success {
      background-color: #d1e7dd;
      color: #0f5132;
      box-shadow: 0 0 8px #a3cfbb;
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
      .register-card {
        padding: 2rem 1.5rem 2rem;
      }
      .btn-primary {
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
      max-width: 120px;
      height: auto;
      filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
    }

    .password-field {
      position: relative;
    }

    .password-toggle {
      position: absolute;
      right: 15px;
      top: 50%;
      transform: translateY(-50%);
      cursor: pointer;
      color: #888;
    }

    .password-requirements {
      font-size: 0.85rem;
      color: #6c757d;
      margin-top: 0.5rem;
      padding-left: 0.5rem;
    }
  </style>
</head>
<body>
  <div class="register-card">
    <div class="logo-img">
      <img src="sony logo.png" alt="Sony Sugar Logo">
    </div>
    <h3>Admin Registration</h3>
    
    <?php if ($error): ?>
      <div class="alert alert-danger">
        <?php echo htmlspecialchars($error); ?>
      </div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="alert alert-success">
        <?php echo htmlspecialchars($success); ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="">
      <div class="mb-3">
        <label for="name" class="form-label">Full Name</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fas fa-user"></i></span>
          <input type="text" class="form-control" id="name" name="name" required>
        </div>
      </div>

      <div class="mb-3">
        <label for="email" class="form-label">Email address</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fas fa-envelope"></i></span>
          <input type="email" class="form-control" id="email" name="email" required>
        </div>
      </div>

      <div class="mb-3">
        <label for="password" class="form-label">Password</label>
        <div class="password-field">
          <div class="input-group">
            <span class="input-group-text"><i class="fas fa-lock"></i></span>
            <input type="password" class="form-control" id="password" name="password" required>
            <i class="fas fa-eye password-toggle" id="togglePassword"></i>
          </div>
          <div class="password-requirements">
            Must be at least 8 characters long
          </div>
        </div>
      </div>

      <div class="mb-4">
        <label for="confirm_password" class="form-label">Confirm Password</label>
        <div class="password-field">
          <div class="input-group">
            <span class="input-group-text"><i class="fas fa-lock"></i></span>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
            <i class="fas fa-eye password-toggle" id="toggleConfirmPassword"></i>
          </div>
        </div>
      </div>

      <button type="submit" name="register" class="btn btn-primary mb-3">
        <i class="fas fa-user-plus me-2"></i> Register
      </button>
    </form>

    <div class="text-center mt-4">
      <p class="mb-2">
        Already have an account? 
        <a href="admin_login.php" class="text-decoration-none fw-bold">
          Login here
        </a>
      </p>
      <p class="mb-0">
        <a href="login.php" class="text-decoration-none">
          <i class="fas fa-arrow-left me-1"></i> Back to Main Login
        </a>
      </p>
    </div>
  </div>

  <script>
    // Toggle password visibility
    function setupPasswordToggle(fieldId, iconId) {
      const toggle = document.querySelector(iconId);
      const password = document.querySelector(fieldId);
      
      if (toggle && password) {
        toggle.addEventListener('click', function() {
          const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
          password.setAttribute('type', type);
          this.classList.toggle('fa-eye-slash');
        });
      }
    }

    // Initialize password toggles
    document.addEventListener('DOMContentLoaded', function() {
      setupPasswordToggle('#password', '#togglePassword');
      setupPasswordToggle('#confirm_password', '#toggleConfirmPassword');
    });
  </script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
