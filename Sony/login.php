<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

require_once __DIR__ . '/logger.php';
app_log_request_start('login.php');

include 'db.php';

$loginError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL);
    $password = trim($_POST['password']);

    if (!$email || !$password) {
        $loginError = "Please enter a valid email and password.";
        app_log_event('auth', 'login_validation_failed', ['email' => $email], 'WARN');
    } else {
        $sql = "SELECT * FROM users WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();

            if (!password_verify($password, $user['password'])) {
                $loginError = "Invalid email or password.";
                app_log_event('auth', 'login_password_mismatch', ['email' => $email, 'user_id' => $user['id']], 'WARN');
            } elseif ($user['is_verified'] == 0) {
                // Block unverified user
                $_SESSION['pending_user_email'] = $email;
                app_log_event('auth', 'login_unverified_user', ['email' => $email, 'user_id' => $user['id']], 'WARN');
                header("Location: verify_code.php");
                exit();
            } else {
                // Success: verified and password matched
                session_regenerate_id(true);
                $_SESSION['user'] = $user['id'];
                $_SESSION['role'] = $user['role'];

                app_log_event('auth', 'login_success', [
                    'email' => $email, 
                    'user_id' => $user['id'], 
                    'role' => $user['role']
                ], 'INFO');

                $role = strtolower($user['role']);
                switch ($role) {
                    case 'admin':
                    case 'attachment':
                        header("Location: dashboard.php");
                        break;
                    case 'intern':
                    case 'internship':
                        header("Location: intern.php");
                        break;
                    default:
                        header("Location: dashboard.php");
                        break;
                }
                exit();
            }
        } else {
            $loginError = "Invalid email or password.";
            app_log_event('auth', 'login_user_not_found', ['email' => $email], 'WARN');
        }
    }
}

app_log_event('auth', 'login_page_view', ['method' => $_SERVER['REQUEST_METHOD']], 'INFO');
?>


<!DOCTYPE html>
<html lang="en" >
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Login - Sony Sugar Attachment Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        /* Base */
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
    /* Performance optimizations */
    will-change: auto;
    contain: layout style paint;
}

        /* Card */
        .login-card {
            background: #ffffffdd;
            backdrop-filter: saturate(180%) blur(15px);
            max-width: 420px;
            width: 100%;
            padding: 3rem 2.5rem 2.5rem;
            border-radius: 1.25rem;
            box-shadow: 0 20px 45px rgba(0,0,0,0.15);
            border: 1px solid rgba(255 255 255 / 0.3);
            animation: slideUp 0.7s ease forwards;
            user-select: none;
            /* Performance optimizations */
            will-change: transform, opacity;
            transform: translateZ(0);
            contain: layout style paint;
        }

        .login-card h3 {
            font-weight: 700;
            color: #1e3c72;
            margin-bottom: 1.75rem;
            text-align: center;
            text-shadow: 0 1px 2px rgba(0,0,0,0.1);
        }

        /* Form inputs */
        input.form-control {
            height: 48px;
            font-size: 1rem;
            border-radius: 0.625rem;
            border: 1.8px solid #ced4da;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
            /* Performance optimization */
            will-change: border-color, box-shadow;
        }

        input.form-control:focus {
            border-color: #4ea1ff;
            box-shadow: 0 0 8px #4ea1ff88;
            outline: none;
            transform: translateZ(0);
        }

        /* Password toggle button */
        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            padding: 4px;
            border-radius: 4px;
            transition: color 0.2s ease, background-color 0.2s ease;
            z-index: 10;
        }

        .password-toggle:hover {
            color: #4ea1ff;
            background-color: rgba(78, 161, 255, 0.1);
        }

        .password-toggle:focus {
            outline: 2px solid #4ea1ff;
            outline-offset: 2px;
        }

        /* Button */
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
            user-select: none;
            /* Performance optimization */
            will-change: transform, background;
            position: relative;
            overflow: hidden;
        }

        button.btn-primary:hover,
        button.btn-primary:focus-visible {
            background: linear-gradient(90deg, #4ea1ff, #1e3c72);
            transform: scale(1.05) translateZ(0);
            box-shadow: 0 12px 30px rgb(78 161 255 / 0.7);
            outline-offset: 3px;
            outline: 3px solid #1e3c72;
        }

        /* Loading state for button */
        button.btn-primary.loading {
            pointer-events: none;
            opacity: 0.8;
        }

        button.btn-primary.loading::after {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            top: 50%;
            left: 50%;
            margin-left: -10px;
            margin-top: -10px;
            border: 2px solid transparent;
            border-top: 2px solid white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Link */
        p.text-center small {
            color: #495057;
            user-select: none;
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

        /* Error Message */
        .alert-error {
            background-color: #f8d7da;
            color: #842029;
            border-radius: 0.625rem;
            padding: 0.9rem 1rem;
            margin-bottom: 1.5rem;
            text-align: center;
            font-weight: 600;
            box-shadow: 0 0 8px #f5c2c7;
            user-select: none;
            /* Animation for error appearance */
            animation: shake 0.5s ease-in-out;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }

        /* Success Message */
        .alert-success {
            background-color: #d1e7dd;
            color: #0f5132;
            border-radius: 0.625rem;
            padding: 0.9rem 1rem;
            margin-bottom: 1.5rem;
            text-align: center;
            font-weight: 600;
            box-shadow: 0 0 8px #badbcc;
            user-select: none;
            animation: slideDown 0.3s ease-out;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Animations */
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(40px) translateZ(0);
            }
            to {
                opacity: 1;
                transform: translateY(0) translateZ(0);
            }
        }

        /* Responsive */
        @media (max-width: 480px) {
            .login-card {
                padding: 2rem 1.5rem 2rem;
            }
            button.btn-primary {
                font-size: 1rem;
                height: 44px;
            }
        }

        /* Reduced motion support */
        @media (prefers-reduced-motion: reduce) {
            .login-card {
                animation: none;
            }
            
            button.btn-primary:hover,
            button.btn-primary:focus-visible {
                transform: none;
            }
            
            .alert-error {
                animation: none;
            }
            
            .alert-success {
                animation: none;
            }
        }

        /* High contrast mode support */
        @media (prefers-contrast: high) {
            .login-card {
                background: #ffffff;
                border: 2px solid #000;
            }
            
            input.form-control {
                border: 2px solid #000;
            }
            
            input.form-control:focus {
                border-color: #0066cc;
                box-shadow: 0 0 8px #0066cc;
            }
        }

        /* Focus indicators for better accessibility */
        .form-control:focus-visible,
        .btn-primary:focus-visible,
        .password-toggle:focus-visible {
            outline: 3px solid #4ea1ff;
            outline-offset: 2px;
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
    /* Performance optimization */
    will-change: transform;
    transform: translateZ(0);
}

.resend-link {
  color: #4ea1ff;
  font-weight: 600;
  text-decoration: none;
  transition: color 0.3s ease, text-shadow 0.3s ease;
}

.resend-link:hover,
.resend-link:focus-visible {
  color: #1e3c72;
  text-decoration: underline;
  text-shadow: 0 1px 2px rgba(78, 161, 255, 0.4);
  outline: 2px solid #4ea1ff;
  border-radius: 4px;
  padding: 2px 4px;
}


    </style>
</head>
<body>
  
    <main class="login-card" role="main" aria-label="User Login Form">
        <div class="logo-img">
    <img src="sony logo.png" alt="Logo">
  </div>
        <h3>Login to Your Account</h3>

        <?php if ($loginError): ?>
            <div class="alert-error" role="alert" aria-live="assertive"><?= htmlspecialchars($loginError) ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <div class="mb-4">
                <label for="email" class="visually-hidden">Email address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    placeholder="Email"
                    required
                    autocomplete="email"
                    autofocus
                />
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


            <button type="submit" class="btn btn-primary" aria-label="Login to your account">
                Login
            </button>
        </form>
<h3><a href="forgot_password.php" class="forgot-password-link">Forgot Password?</a></h3>
<p class="text-center small mt-3">
  Didn't verify your account?
  <a href="resend_verification.php" class="resend-link">Click here to verify now</a>
</p>

        <p class="text-center mt-4 small">
            Don't have an account? <a href="register.php" aria-label="Apply for attachment">Register here</a>
        </p>
    </main>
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
