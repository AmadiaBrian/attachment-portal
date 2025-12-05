<?php
session_start();
include 'db.php';

// Include logging functionality
require_once 'logger.php';
app_log_request_start('admin_login.php');

define('MAX_ADMINS', 4);

if (isset($_SESSION['admin_user'])) {
    app_log_event('admin', 'already_logged_in', [
        'admin_user' => $_SESSION['admin_user'],
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
    header("Location: admin_dashboard.php");
    exit();
}

$error = '';
$success = '';
$showRegisterForm = false;  // <-- Added this variable

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['login'])) {
        // LOGIN PROCESS
        $email = trim($_POST['email']);
        $password = $_POST['password'];

        app_log_event('admin', 'login_attempt', [
            'email' => $email,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);

        $stmt = $conn->prepare("SELECT id, name, password FROM admins WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $admin = $result->fetch_assoc();
            if (password_verify($password, $admin['password'])) {
                session_regenerate_id(true);
                $_SESSION['admin_user'] = $admin['name'];
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['last_activity'] = time();
                
                app_log_event('admin', 'login_success', [
                    'admin_id' => $admin['id'],
                    'admin_name' => $admin['name'],
                    'admin_email' => $email,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ]);
                
                header("Location: admin_dashboard.php");
                exit();
            } else {
                app_log_event('admin', 'login_failed', [
                    'email' => $email,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'reason' => 'invalid_password'
                ], 'WARN');
                $error = "Invalid email or password.";
            }
        } else {
            app_log_event('admin', 'login_failed', [
                'email' => $email,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'reason' => 'user_not_found'
            ], 'WARN');
            $error = "Invalid email or password.";
        }
        $stmt->close();

    } elseif (isset($_POST['register'])) {
        // REGISTRATION PROCESS
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];

        app_log_event('admin', 'registration_attempt', [
            'name' => $name,
            'email' => $email,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);

        // Basic validation
        if (empty($name) || empty($email) || empty($password)) {
            app_log_event('admin', 'registration_validation_failed', [
                'name' => $name,
                'email' => $email,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'reason' => 'empty_fields'
            ], 'WARN');
            $error = "Please fill in all fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            app_log_event('admin', 'registration_validation_failed', [
                'name' => $name,
                'email' => $email,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'reason' => 'invalid_email'
            ], 'WARN');
            $error = "Please enter a valid email address.";
        } else {
            // Check total number of admins
            $countResult = $conn->query("SELECT COUNT(*) as total FROM admins");
            $countRow = $countResult->fetch_assoc();

            if ($countRow['total'] >= MAX_ADMINS) {
                app_log_event('admin', 'registration_failed', [
                    'name' => $name,
                    'email' => $email,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'reason' => 'max_admins_reached'
                ], 'WARN');
                $error = "Maximum number of admins (" . MAX_ADMINS . ") reached. Cannot register more.";
            } else {
                // Check if email already exists
                $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $stmt->store_result();

                if ($stmt->num_rows > 0) {
                    app_log_event('admin', 'registration_failed', [
                        'name' => $name,
                        'email' => $email,
                        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        'reason' => 'email_exists'
                    ], 'WARN');
                    $error = "Email is already registered.";
                } else {
                    // Hash the password
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                    // Insert new admin
                    $insert = $conn->prepare("INSERT INTO admins (name, email, password) VALUES (?, ?, ?)");
                    $insert->bind_param("sss", $name, $email, $passwordHash);

                    if ($insert->execute()) {
                        app_log_event('admin', 'registration_success', [
                            'name' => $name,
                            'email' => $email,
                            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                        ]);
                        $success = "Registration successful! You can now login below.";
                    } else {
                        app_log_event('admin', 'registration_failed', [
                            'name' => $name,
                            'email' => $email,
                            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'reason' => 'database_error'
                        ], 'ERROR');
                        $error = "Something went wrong. Please try again later.";
                    }
                    $insert->close();
                }
                $stmt->close();
            }
        }
        // If error occurred in registration, show registration form
        if ($error) {
            $showRegisterForm = true;
        }
    }
}
?>
<?php include 'includes/loading-spinner.php'; ?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin Login/Register - Sony Sugar Portal</title>
    <link rel="stylesheet" href="../assets/bootstrap.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
    /* Your existing CSS here (unchanged) */
    </style>
</head>
<style>
    /* --- Reset some basics --- */
  body {
    background: 
        linear-gradient(135deg, rgba(14, 43, 47, 0.9) 0%, rgba(29, 92, 75, 0.9) 100%),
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


/* Container for the card */
.card-container {
    width: 400px;
    max-width: 90vw;
    background: #ffffffdd;
    box-shadow: 0 15px 35px rgba(50,50,93,.1), 0 5px 15px rgba(0,0,0,.07);
    border-radius: 12px;
    overflow: hidden;
}

/* Wrapper for forms, with horizontal sliding */
.form-wrapper {
    display: flex;
    width: 200%;
    transition: transform 0.7s cubic-bezier(0.4, 0, 0.2, 1);
}

/* Slide left for register */
.form-wrapper.move-left {
    transform: translateX(-50%);
}

/* Each form card styling */
.form-card {
    width: 50%;
    padding: 2.5rem 3rem;
    box-sizing: border-box;
    background: #ffffffdd;
    display: flex;
    flex-direction: column;
    justify-content: center;
    animation: fadeSlideIn 0.6s ease forwards;
}

/* Headings */
.form-card h3 {
    font-weight: 700;
    color: #222;
    margin-bottom: 2rem;
    text-align: center;
}

/* Inputs full width */
.form-control {
    width: 100% !important;
    padding: 0.75rem 1rem;
    font-size: 1rem;
    border: 1.8px solid #d1d9e6;
    border-radius: 8px;
    transition: border-color 0.3s ease;
}

.form-control:focus {
    border-color: #0d6efd;
    box-shadow: 0 0 6px rgba(13,110,253,0.3);
    outline: none;
}

/* Buttons full width */
.btn-primary, .btn-success {
    width: 100% !important;
    padding: 0.75rem 1rem;
    font-weight: 600;
    font-size: 1.1rem;
    border-radius: 8px;
    border: none;
    cursor: pointer;
    transition: background-color 0.3s ease;
    box-shadow: 0 6px 15px rgba(13,110,253,0.3);
}

.btn-primary {
    background-color: #0d6efd;
    color: white;
}

.btn-primary:hover {
    background-color: #084bd8;
    box-shadow: 0 8px 20px rgba(8,75,216,0.6);
}

.btn-success {
    background-color: #28a745;
    color: white;
    box-shadow: 0 6px 15px rgba(40,167,69,0.3);
}

.btn-success:hover {
    background-color: #1e7e34;
    box-shadow: 0 8px 20px rgba(30,126,52,0.6);
}

/* Margin bottom for input groups */
.mb-3 {
    margin-bottom: 1.5rem;
}

/* Toggle links below forms */
.toggle-btn {
    margin-top: 1.8rem;
    text-align: center;
    color: #0d6efd;
    font-weight: 600;
    cursor: pointer;
    user-select: none;
    transition: color 0.3s ease;
    font-size: 0.95rem;
}

.toggle-btn:hover {
    color: #084bd8;
    text-decoration: underline;
}

/* Alert styling */
.alert {
    margin-bottom: 1rem;
    padding: 0.8rem 1rem;
    border-radius: 6px;
    font-weight: 600;
    animation: fadeIn 0.8s ease forwards;
}

/* Fade & slide in keyframe for forms */
@keyframes fadeSlideIn {
    0% {
        opacity: 0;
        transform: translateX(30px);
    }
    100% {
        opacity: 1;
        transform: translateX(0);
    }
}

/* Fade in for alerts */
@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Responsive */
@media (max-width: 480px) {
    .card-container {
        width: 100%;
        border-radius: 0;
        box-shadow: none;
    }
    .form-wrapper {
        width: 100%;
        flex-direction: column;
    }
    .form-card {
        width: 100%;
        padding: 2rem 1.5rem;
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
<style>
    /* Your existing CSS here (unchanged) */
</style>
<body>

<div class="card-container">
    <!-- Add PHP here to toggle 'move-left' class based on registration error -->
    <div class="form-wrapper <?= $showRegisterForm ? 'move-left' : '' ?>" id="formWrapper">
        <!-- Login Form -->
        <div class="form-card">
            <div class="logo-img">
                <img src="sony logo.png" alt="Logo">
            </div>
            <h3>Admin Login</h3>
            <?php if ($error && !$showRegisterForm): // Only show error here if NOT registration error ?>
                <div style="background-color:#f8d7da; color:#842029; padding:10px; margin-bottom:15px; border-radius:5px; text-align:center; font-weight:bold;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div style="background-color:#d1e7dd; color:#0f5132; padding:10px; margin-bottom:15px; border-radius:5px; text-align:center; font-weight:bold;">
                    <?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <input type="email" name="email" class="form-control" placeholder="Email" required>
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
                <button type="submit" name="login" class="btn btn-primary w-100">Login</button>
            </form>
            <div class="toggle-btn" onclick="showRegister()">Don't have an account? Register</div>
        </div>

        <!-- Register Form -->
        <div class="form-card">
            <div class="logo-img">
                <img src="sony logo.png" alt="Logo">
            </div>
            <h3>Admin Register</h3>

            <?php if ($error && $showRegisterForm): // Show error here only if registration form is visible ?>
                <div style="background-color:#f8d7da; color:#842029; padding:10px; margin-bottom:15px; border-radius:5px; text-align:center; font-weight:bold;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

           <!-- Make sure Font Awesome is included in <head> -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<form method="POST" action="">
    <div class="mb-3">
        <input type="text" name="name" class="form-control" placeholder="Full Name" required>
    </div>
    <div class="mb-3">
        <input type="email" name="email" class="form-control" placeholder="Email" required>
    </div>
    
    <!-- Password field with toggle -->
    <div class="mb-3 position-relative">
        <input 
            type="password" 
            name="password" 
            class="form-control pe-5" 
            placeholder="Password" 
            id="reg-password" 
            required
        >
        <span 
            class="position-absolute" 
            style="right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer;" 
            onclick="toggleRegPassword()"
        >
            <i class="fa-solid fa-eye" id="reg-eye-icon"></i>
        </span>
    </div>

    <button type="submit" name="register" class="btn btn-success w-100">Register</button>
</form>

            <div class="toggle-btn" onclick="showLogin()">Already have an account? Login</div>
        </div>
    </div>
</div>

<script>
    const formWrapper = document.getElementById("formWrapper");

    function showRegister() {
        formWrapper.classList.add("move-left");
    }

    function showLogin() {
        formWrapper.classList.remove("move-left");
    }
</script>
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

<script>
function toggleRegPassword() {
    const input = document.getElementById("reg-password");
    const icon = document.getElementById("reg-eye-icon");

    if (input.type === "password") {
        input.type = "text";
        icon.classList.remove("fa-eye");
        icon.classList.add("fa-eye-slash");
    } else {
        input.type = "password";
        icon.classList.remove("fa-eye-slash");
        icon.classList.add("fa-eye");
    }
}
</script>

</body>
</html>
