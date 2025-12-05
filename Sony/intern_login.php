<?php
// Start secure session (must be first)
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('intern_login.php');

session_regenerate_id(true);

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Include database connection
require_once 'db.php';

// If user is already logged in, redirect them to dashboard
if (isset($_SESSION['user'])) {
    header("Location: intern.php");
    exit();
}

// Initialize variables
$errors  = [];
$success = '';
$email   = '';
$action  = 'login'; // default tab

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Determine whether we're logging in or registering
    $action = ($_POST['action'] === 'register') ? 'register' : 'login';

    // Common sanitization
    $email    = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';

    app_log_event('intern', $action . '_attempt', [
        'email' => $email,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');

    // Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        app_log_event('intern', $action . '_validation_failed', [
            'email' => $email,
            'reason' => 'invalid_email',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $errors['email'] = "Please enter a valid email address.";
    }

    // Validate password
    if (empty($password)) {
        app_log_event('intern', $action . '_validation_failed', [
            'email' => $email,
            'reason' => 'empty_password',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $errors['password'] = "Password is required.";
    } elseif (strlen($password) < 8) {
        app_log_event('intern', $action . '_validation_failed', [
            'email' => $email,
            'reason' => 'password_too_short',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'WARN');
        $errors['password'] = "Password must be at least 8 characters.";
    }

    if ($action === 'login') {
        // ------------ LOGIN LOGIC ------------
        if (empty($errors)) {
            $stmt = $conn->prepare("SELECT id, password FROM interns WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password'])) {
                    // Credentials correct: log in
                    app_log_event('intern', 'login_success', [
                        'email' => $email,
                        'user_id' => $user['id'],
                        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                    ], 'INFO');
                    $_SESSION['user'] = $user['id'];
                    header("Location: intern.php");
                    exit();
                } else {
                    app_log_event('intern', 'login_failed', [
                        'email' => $email,
                        'reason' => 'invalid_password',
                        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                    ], 'WARN');
                    $errors['general'] = "Invalid email or password.";
                }
            } else {
                app_log_event('intern', 'login_failed', [
                    'email' => $email,
                    'reason' => 'user_not_found',
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'WARN');
                $errors['general'] = "Invalid email or password.";
            }
            $stmt->close();
        }
    } else {
        // ---------- REGISTRATION LOGIC ----------
        $name  = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        // Validate name
        if (empty($name)) {
            app_log_event('intern', 'registration_validation_failed', [
                'email' => $email,
                'reason' => 'empty_name',
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'WARN');
            $errors['name'] = "Full name is required.";
        }

        // Validate phone
        if (empty($phone)) {
            app_log_event('intern', 'registration_validation_failed', [
                'email' => $email,
                'reason' => 'empty_phone',
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ], 'WARN');
            $errors['phone'] = "Phone number is required.";
        }

        // Check if email already exists
        if (empty($errors)) {
            $stmt = $conn->prepare("SELECT id FROM interns WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                app_log_event('intern', 'registration_validation_failed', [
                    'email' => $email,
                    'reason' => 'email_exists',
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'WARN');
                $errors['email'] = "Email already registered.";
            }
            $stmt->close();
        }

        // If no errors, insert new intern
        if (empty($errors)) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO interns (name, email, phone, password) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $name, $email, $phone, $hashed_password);

            if ($stmt->execute()) {
                app_log_event('intern', 'registration_success', [
                    'email' => $email,
                    'name' => $name,
                    'intern_id' => $conn->insert_id,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'INFO');
                $success = "Registration successful! You can now log in.";
                $action  = 'login'; // switch to login tab
                $email   = '';      // clear email field
            } else {
                app_log_event('intern', 'registration_failed', [
                    'email' => $email,
                    'name' => $name,
                    'error' => $conn->error,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ], 'ERROR');
                $errors['general'] = "Registration failed. Please try again.";
            }
            $stmt->close();
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Internship Portal – Login / Register</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Bootstrap CSS + Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #4a6baf;
            --primary-dark: #3a5688;
        }
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        .auth-container {
            max-width: 800px;
            margin: 5rem auto;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }
        .auth-header {
            background-color: var(--primary-color);
            color: white;
            padding: 1.5rem;
            text-align: center;
        }
        .auth-tabs {
            display: flex;
            border-bottom: 1px solid #dee2e6;
        }
        .auth-tab {
            flex: 1;
            text-align: center;
            padding: 1rem;
            cursor: pointer;
            transition: background-color 0.3s;
            background-color: #f1f3f5;
        }
        .auth-tab.active {
            background-color: white;
            font-weight: 600;
            color: var(--primary-dark);
        }
        .auth-tab:not(.active):hover {
            background-color: #e9ecef;
        }
        .auth-body {
            padding: 2rem;
            background-color: white;
        }
        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        .btn-primary:hover {
            background-color: var(--primary-dark);
            border-color: var(--primary-dark);
        }
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(74,107,175,0.25);
        }
        .logo {
            max-width: 150px;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-header">
            <img src="logo.png" alt="Company Logo" class="logo">
            <h2>Internship Application Portal</h2>
        </div>
        <div class="auth-tabs">
            <div id="tabLogin" class="auth-tab <?= $action === 'login' ? 'active' : '' ?>" onclick="switchTab('login')">
                <i class="bi bi-box-arrow-in-right me-2"></i>Login
            </div>
            <div id="tabRegister" class="auth-tab <?= $action === 'register' ? 'active' : '' ?>" onclick="switchTab('register')">
                <i class="bi bi-person-plus me-2"></i>Register
            </div>
        </div>
        <div class="auth-body">
            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>

            <!-- LOGIN FORM -->
            <form id="loginForm" method="POST" action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>"
                  style="display: <?= $action === 'login' ? 'block' : 'none' ?>;">
                <input type="hidden" name="action" value="login">
                <div class="mb-3">
                    <label for="loginEmail" class="form-label">Email address</label>
                    <input type="email"
                           class="form-control <?= isset($errors['email']) && $action==='login' ? 'is-invalid' : '' ?>"
                           id="loginEmail" name="email"
                           value="<?= htmlspecialchars($email) ?>" required>
                    <?php if (isset($errors['email']) && $action==='login'): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['email']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label for="loginPassword" class="form-label">Password</label>
                    <input type="password"
                           class="form-control <?= isset($errors['password']) && $action==='login' ? 'is-invalid' : '' ?>"
                           id="loginPassword" name="password" required>
                    <?php if (isset($errors['password']) && $action==='login'): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['password']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-box-arrow-in-right me-1"></i>Login</button>
                </div>
                <div class="text-center mt-3">
                    <a href="forgot_password.php">Forgot password?</a>
                </div>
            </form>

            <!-- REGISTRATION FORM -->
            <form id="registerForm" method="POST" action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>"
                  style="display: <?= $action === 'register' ? 'block' : 'none' ?>;">
                <input type="hidden" name="action" value="register">
                <div class="mb-3">
                    <label for="registerName" class="form-label">Full Name</label>
                    <input type="text"
                           class="form-control <?= isset($errors['name']) && $action==='register' ? 'is-invalid' : '' ?>"
                           id="registerName" name="name"
                           value="<?= isset($_POST['name']) ? htmlspecialchars($_POST['name']) : '' ?>" required>
                    <?php if (isset($errors['name']) && $action==='register'): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['name']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label for="registerEmail" class="form-label">Email address</label>
                    <input type="email"
                           class="form-control <?= isset($errors['email']) && $action==='register' ? 'is-invalid' : '' ?>"
                           id="registerEmail" name="email"
                           value="<?= htmlspecialchars($email) ?>" required>
                    <?php if (isset($errors['email']) && $action==='register'): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['email']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label for="registerPhone" class="form-label">Phone Number</label>
                    <input type="tel"
                           class="form-control <?= isset($errors['phone']) && $action==='register' ? 'is-invalid' : '' ?>"
                           id="registerPhone" name="phone"
                           value="<?= isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : '' ?>" required>
                    <?php if (isset($errors['phone']) && $action==='register'): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['phone']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label for="registerPassword" class="form-label">Password</label>
                    <input type="password"
                           class="form-control <?= isset($errors['password']) && $action==='register' ? 'is-invalid' : '' ?>"
                           id="registerPassword" name="password" required>
                    <small class="text-muted">Minimum 8 characters</small>
                    <?php if (isset($errors['password']) && $action==='register'): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['password']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Register</button>
                </div>
                <div class="text-center mt-3">
                    Already have an account? <a href="#" onclick="switchTab('login')">Login here</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        function switchTab(tab) {
            if (tab === 'login') {
                document.getElementById('loginForm').style.display = 'block';
                document.getElementById('registerForm').style.display = 'none';
                document.getElementById('tabLogin').classList.add('active');
                document.getElementById('tabRegister').classList.remove('active');
            } else {
                document.getElementById('loginForm').style.display = 'none';
                document.getElementById('registerForm').style.display = 'block';
                document.getElementById('tabLogin').classList.remove('active');
                document.getElementById('tabRegister').classList.add('active');
            }
        }

        // On page load, show correct tab based on PHP $action
        window.onload = function() {
            switchTab("<?= $action ?>");
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<?php
app_log_request_end('success');
?>

</body>
</html>
