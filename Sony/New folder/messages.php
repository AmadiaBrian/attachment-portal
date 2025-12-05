<?php
// Start session and include database connection
session_start();
require_once 'db.php';

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

// Initialize variables
$user_id = $_SESSION['user'];
$user_data = ['name' => 'User', 'email' => '', 'passport' => ''];
$unread_count = 0;
$messages = [];

try {
    // Fetch user data with passport
    $user_stmt = $conn->prepare("SELECT name, email, passport FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    if ($user_row = $user_result->fetch_assoc()) {
        $user_data = $user_row;
    }
    $user_stmt->close();

    // Handle message submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {
        $message = trim($_POST['message']);
        if (!empty($message)) {
            $stmt = $conn->prepare("INSERT INTO messages (user_id, message) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $message);
            $stmt->execute();
            $stmt->close();
            
            // Redirect to prevent form resubmission
            header("Location: messages.php");
            exit();
        }
    }

    // Fetch messages
    $msg_stmt = $conn->prepare("
        SELECT m.*, u.name as sender_name 
        FROM messages m
        LEFT JOIN users u ON m.user_id = u.id
        WHERE m.user_id = ?
        ORDER BY m.created_at DESC
    ");
    $msg_stmt->bind_param("i", $user_id);
    $msg_stmt->execute();
    $messages = $msg_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $msg_stmt->close();

    // Count unread messages and mark as read
    $unread_count = 0;
    $unread_ids = [];
    foreach ($messages as $msg) {
        if ($msg['status'] === 'unread') {
            $unread_count++;
            $unread_ids[] = $msg['id'];
        }
    }

    // Mark messages as read
    if (!empty($unread_ids)) {
        $id_list = implode(',', $unread_ids);
        $conn->query("UPDATE messages SET status = 'read' WHERE id IN ($id_list)");
    }

} catch (Exception $e) {
    $error_message = "A system error occurred. Please try again later.";
    error_log("Error in messages.php: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - <?php echo htmlspecialchars($user_data['name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0057a4;
            --primary-dark: #003366;
            --secondary-color: #00264d;
            --accent-color: #ffc107;
            --light-bg: #f8f9fa;
            --border-radius: 8px;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        body {
            background-color: var(--light-bg);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .sidebar {
            background: var(--primary-dark);
            min-height: 100vh;
            color: white;
        }

        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 0.7rem 1rem;
            margin: 0.2rem 0;
            border-radius: 4px;
            transition: all 0.3s;
        }

        .sidebar .nav-link:hover, 
        .sidebar .nav-link.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
        }

        .sidebar .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 8px;
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 20px;
        }

        .card-header {
            background: white;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
            padding: 15px 20px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #ffc107;
            color: #000;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }

        .message-card {
            transition: all 0.2s;
            border-left: 4px solid var(--primary-color);
        }

        .message-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.1) !important;
        }

        .unread {
            background-color: rgba(0, 87, 164, 0.05);
            border-left: 4px solid var(--accent-color);
        }

        .message-time {
            font-size: 0.8rem;
            color: #6c757d;
        }

        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }

        .btn-primary:hover {
            background-color: var(--primary-dark);
            border-color: var(--primary-dark);
        }

        .badge-notification {
            position: absolute;
            top: -5px;
            right: -5px;
            font-size: 0.6rem;
            padding: 0.25em 0.5em;
        }

        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1) !important;
            padding: 0.5rem 1rem !important;
        }

        .navbar.navbar-expand-lg {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;
        }

        body .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;
        }

        .navbar-brand, 
        .navbar-brand:hover,
        .nav-link,
        .nav-link:hover,
        .navbar-toggler,
        .navbar-nav .nav-link {
            color: white !important;
            text-decoration: none !important;
        }

        .navbar-toggler {
            border-color: rgba(255, 255, 255, 0.5) !important;
        }

        .navbar-toggler-icon {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba%28255, 255, 255, 0.8%29' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e") !important;
        }

        .dropdown-menu {
            border: none;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            border-radius: 0.5rem;
        }

        .dropdown-item {
            padding: 0.5rem 1.5rem;
        }

        .dropdown-item:hover {
            background-color: #f8f9fa;
        }

        .dropdown-divider {
            margin: 0.5rem 0;
        }

        .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background-color: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104)) !important;">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <img src="sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2 d-none d-md-inline">Attachment Portal</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php if (!empty($user_data['passport']) && file_exists('uploads/passports/' . $user_data['passport'])): ?>
                                <img src="uploads/passports/<?= htmlspecialchars($user_data['passport']) ?>" 
                                     alt="Profile" 
                                     style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover; margin-right: 0.5rem;">
                            <?php else: ?>
                                <div style="width: 32px; height: 32px; border-radius: 50%; background: var(--primary-color); color: white;
                                     display: flex; align-items: center; justify-content: center; font-weight: bold; margin-right: 0.5rem;">
                                    <?= strtoupper(substr($user_data['name'] ?? 'U', 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <span class="d-none d-md-inline"><?= htmlspecialchars(explode(' ', $user_data['name'])[0]) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                            <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 p-0 sidebar">
                <div class="d-flex flex-column p-3">
                    <!-- User Profile Summary -->
                    <div class="d-flex align-items-center mb-4">
                        <?php if (!empty($user_data['passport'])): 
                            $passport_path = 'uploads/passports/' . $user_data['passport'];
                            if (file_exists($passport_path)): ?>
                                <img src="<?= htmlspecialchars($passport_path) ?>" 
                                     alt="<?= htmlspecialchars($user_data['name']) ?>" 
                                     style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover; margin-right: 0.75rem;">
                            <?php else: ?>
                                <div style="width: 40px; height: 40px; border-radius: 50%; background: #ffc107; color: #000;
                                     display: flex; align-items: center; justify-content: center; font-weight: bold; margin-right: 0.75rem;">
                                    <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="width: 40px; height: 40px; border-radius: 50%; background: #ffc107; color: #000;
                                 display: flex; align-items: center; justify-content: center; font-weight: bold; margin-right: 0.75rem;">
                                <?= strtoupper(substr($user_data['name'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <div class="text-white fw-bold"><?= htmlspecialchars($user_data['name']) ?></div>
                            <small class="text-white-50"><?= htmlspecialchars($user_data['email']) ?></small>
                        </div>
                    </div>

                    <!-- Navigation -->
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="messages.php">
                                <i class="fas fa-envelope"></i> Messages
                                <?php if ($unread_count > 0): ?>
                                    <span class="badge bg-danger rounded-pill ms-1"><?= $unread_count ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_applications.php">
                                <i class="fas fa-file-alt"></i> My Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="documents.php">
                                <i class="fas fa-file-pdf"></i> Documents
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="calendar.php">
                                <i class="fas fa-calendar-alt"></i> Calendar
                            </a>
                        </li>
                        <li class="nav-item mt-4">
                            <a class="nav-link text-warning" href="logout.php">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-lg-10 p-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-4 border-bottom">
                    <h1 class="h3">
                        <i class="fas fa-envelope text-primary me-2"></i>Messages
                        <?php if ($unread_count > 0): ?>
                            <span class="badge bg-danger ms-2"><?= $unread_count ?> Unread</span>
                        <?php endif; ?>
                    </h1>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newMessageModal">
                        <i class="fas fa-plus me-1"></i> New Message
                    </button>
                </div>

                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($error_message) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Your Messages</h5>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="filterDropdown" data-bs-toggle="dropdown">
                                        <i class="fas fa-filter me-1"></i> Filter
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="?filter=all">All Messages</a></li>
                                        <li><a class="dropdown-item" href="?filter=unread">Unread Only</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <?php if (!empty($messages)): ?>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($messages as $message): ?>
                                            <a href="#" class="list-group-item list-group-item-action border-0 message-card <?= $message['status'] === 'unread' ? 'unread' : '' ?>" 
                                               data-bs-toggle="modal" 
                                               data-bs-target="#messageModal" 
                                               data-message="<?= htmlspecialchars($message['message']) ?>"
                                               data-sender="<?= htmlspecialchars($message['sender_name']) ?>"
                                               data-time="<?= date('M j, Y g:i A', strtotime($message['created_at'])) ?>">
                                                <div class="d-flex w-100 justify-content-between">
                                                    <h6 class="mb-1"><?= htmlspecialchars($message['sender_name']) ?></h6>
                                                    <small class="text-muted"><?= date('M j, Y', strtotime($message['created_at'])) ?></small>
                                                </div>
                                                <p class="mb-1"><?= strlen($message['message']) > 100 ? substr($message['message'], 0, 100) . '...' : $message['message'] ?></p>
                                                <small class="text-muted">Click to view full message</small>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-5">
                                        <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                                        <h5>No Messages</h5>
                                        <p class="text-muted">You don't have any messages yet.</p>
                                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newMessageModal">
                                            <i class="fas fa-plus me-1"></i> New Message
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- New Message Modal -->
    <div class="modal fade" id="newMessageModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-paper-plane me-2"></i>New Message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="messages.php">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="recipient" class="form-label">To</label>
                            <select class="form-select" id="recipient" required>
                                <option value="">Select recipient...</option>
                                <option value="admin">Administrator</option>
                                <option value="support">Support Team</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="subject" class="form-label">Subject</label>
                            <input type="text" class="form-control" id="subject" required>
                        </div>
                        <div class="mb-3">
                            <label for="message" class="form-label">Message</label>
                            <textarea class="form-control" id="message" name="message" rows="5" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Send Message</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Message Modal -->
    <div class="modal fade" id="messageModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="messageModalTitle">Message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <p class="text-muted mb-1">From: <span id="messageSender"></span></p>
                        <p class="text-muted">Date: <span id="messageTime"></span></p>
                    </div>
                    <div class="border p-3 rounded bg-light">
                        <p id="messageContent" class="mb-0"></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="replyBtn">
                        <i class="fas fa-reply me-1"></i> Reply
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Initialize tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });

        // Handle message modal
        const messageModal = document.getElementById('messageModal');
        if (messageModal) {
            messageModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                const message = button.getAttribute('data-message');
                const sender = button.getAttribute('data-sender');
                const time = button.getAttribute('data-time');
                
                const modalTitle = messageModal.querySelector('.modal-title');
                const messageSender = messageModal.querySelector('#messageSender');
                const messageTime = messageModal.querySelector('#messageTime');
                const messageContent = messageModal.querySelector('#messageContent');
                
                modalTitle.textContent = 'Message from ' + sender;
                messageSender.textContent = sender;
                messageTime.textContent = time;
                messageContent.textContent = message;
            });
        }

        // Auto-resize textarea
        const textarea = document.querySelector('textarea');
        if (textarea) {
            textarea.addEventListener('input', function () {
                this.style.height = 'auto';
                this.style.height = (this.scrollHeight) + 'px';
            });
        }

        // Auto-focus message input when modal is shown
        const newMessageModal = document.getElementById('newMessageModal');
        if (newMessageModal) {
            newMessageModal.addEventListener('shown.bs.modal', function () {
                document.getElementById('message').focus();
            });
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>