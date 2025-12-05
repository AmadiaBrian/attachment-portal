<?php
session_start();
include 'db.php'; // MySQLi connection

// Include logging functionality
require_once 'logger.php';
app_log_request_start('messages_admin.php');

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// ==== MASS DELETE MESSAGES ====
if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids'])) {
    $ids = array_map('intval', $_POST['selected_ids']);
    $idList = implode(',', $ids);
    
    app_log_event('messages', 'mass_delete_attempt', [
        'message_ids' => $ids,
        'count' => count($ids),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
    
    if ($conn->query("DELETE FROM messages WHERE id IN ($idList)")) {
        $success = "✅ " . count($ids) . " messages deleted successfully.";
        app_log_event('messages', 'mass_delete_success', [
            'message_ids' => $ids,
            'count' => count($ids),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    } else {
        $error = "❌ Error deleting messages: " . $conn->error;
        app_log_event('messages', 'mass_delete_failed', [
            'message_ids' => $ids,
            'count' => count($ids),
            'error' => $conn->error,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'ERROR');
    }
}

// ==== SINGLE DELETE ====
if (isset($_POST['delete_id'])) {
    $deleteId = intval($_POST['delete_id']);
    
    app_log_event('messages', 'single_delete_attempt', [
        'message_id' => $deleteId,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
    
    $stmt = $conn->prepare("DELETE FROM messages WHERE id = ?");
    $stmt->bind_param("i", $deleteId);
    if ($stmt->execute()) {
        $success = "✅ Message ID $deleteId deleted successfully.";
        app_log_event('messages', 'single_delete_success', [
            'message_id' => $deleteId,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    } else {
        $error = "❌ Error deleting message: " . $stmt->error;
        app_log_event('messages', 'single_delete_failed', [
            'message_id' => $deleteId,
            'error' => $stmt->error,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'ERROR');
    }
    $stmt->close();
}

// ==== FETCH ALL MESSAGES ====
$messages = [];
$result = $conn->query("SELECT m.*, u.name as user_name, u.email 
                      FROM messages m 
                      LEFT JOIN users u ON m.user_id = u.id 
                      ORDER BY m.created_at DESC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $messages[] = $row;
    }
    
    app_log_event('messages', 'messages_fetched', [
        'count' => count($messages),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
} else {
    $error = "❌ Error fetching messages: " . $conn->error;
    app_log_event('messages', 'messages_fetch_failed', [
        'error' => $conn->error,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'ERROR');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar {
            background: linear-gradient(135deg, rgb(179, 166, 158), rgb(84, 133, 104));
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .sidebar {
            min-height: calc(100vh - 56px);
            background: #fff;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1);
        }
        .sidebar .nav-link {
            color: #333;
            padding: 10px 20px;
            margin: 5px 0;
            border-radius: 5px;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: #e9ecef;
            color: #1e3c72;
            font-weight: 500;
        }
        .sidebar .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 8px;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
        }
        .card-header {
            background: #fff;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
        }
        .table-scroll {
            max-height: 500px;
            overflow: auto;
        }
        .table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            background-color: #f8f9fa;
        }
        .message-text {
            max-width: 400px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        .status-read { background-color: #d4edda; color: #155724; }
        .status-unread { background-color: #fff3cd; color: #856404; }
        
        /* Custom checkbox styling */
        .form-check-input:checked {
            background-color: #198754;
            border-color: #198754;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <img src="sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Admin Panel</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="admin_dashboard.php">
                            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i> Logout
                        </a>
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
                        <li class="nav-item">
                            <a href="admin_dashboard.php" class="nav-link">
                                <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                            </a>
                        </li>
                        <li>
                            <a href="interns.php" class="nav-link">
                                <i class="fas fa-users me-2"></i> Interns
                            </a>
                        </li>
                        <li>
                            <a href="admin_manage_safety.php" class="nav-link">
                                <i class="fas fa-user-shield me-2"></i> Safety Team
                            </a>
                        </li>
                        <li>
                            <a href="messages_admin.php" class="nav-link active">
                                <i class="fas fa-envelope me-2"></i> Messages
                            </a>
                        </li>
                        <li>
                            <a href="settings.php" class="nav-link">
                                <i class="fas fa-cog me-2"></i> Settings
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="mb-0">
                        <i class="fas fa-envelope me-2"></i>Messages
                    </h2>
                    <div>
                        <button type="button" class="btn btn-danger" id="deleteSelectedBtn" disabled>
                            <i class="fas fa-trash-alt me-1"></i> Delete Selected
                        </button>
                    </div>
                </div>

                <?php if (isset($success)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo $success; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <i class="fas fa-inbox me-2"></i> <strong>All Messages</strong>
                        <span class="badge bg-primary ms-2"><?php echo count($messages); ?> messages</span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (!empty($messages)): ?>
                            <form id="messagesForm" method="post" action="">
                                <div class="table-responsive table-scroll">
                                    <table class="table table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th width="50">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="selectAll">
                                                    </div>
                                                </th>
                                                <th>#</th>
                                                <th>From</th>
                                                <th>Email</th>
                                                <th>Message</th>
                                                <th>Date</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($messages as $index => $message): ?>
                                                <tr>
                                                    <td>
                                                        <div class="form-check">
                                                            <input class="form-check-input message-checkbox" type="checkbox" 
                                                                   name="selected_ids[]" value="<?php echo $message['id']; ?>">
                                                        </div>
                                                    </td>
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td><?php echo htmlspecialchars($message['user_name'] ?? 'System'); ?></td>
                                                    <td><?php echo htmlspecialchars($message['email'] ?? 'N/A'); ?></td>
                                                    <td class="message-text" title="<?php echo htmlspecialchars($message['message']); ?>">
                                                        <?php echo htmlspecialchars($message['message']); ?>
                                                    </td>
                                                    <td><?php echo date('M d, Y H:i', strtotime($message['created_at'])); ?></td>
                                                    <td>
                                                        <span class="status-badge status-<?php echo strtolower($message['status']); ?>">
                                                            <?php echo ucfirst($message['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <form method="post" style="display: inline;">
                                                            <input type="hidden" name="delete_id" value="<?php echo $message['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-danger" 
                                                                    onclick="return confirm('Are you sure you want to delete this message?')">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="p-4 text-center text-muted">
                                <i class="fas fa-inbox fa-2x mb-2"></i>
                                <div>No messages found.</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle select all checkboxes
        document.getElementById('selectAll').addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.message-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = this.checked;
            });
            updateDeleteButton();
        });

        // Update delete button state based on selected checkboxes
        document.querySelectorAll('.message-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', updateDeleteButton);
        });

        function updateDeleteButton() {
            const checkedBoxes = document.querySelectorAll('.message-checkbox:checked');
            const deleteBtn = document.getElementById('deleteSelectedBtn');
            
            if (checkedBoxes.length > 0) {
                deleteBtn.disabled = false;
            } else {
                deleteBtn.disabled = true;
            }
        }

        // Handle delete selected button click
        document.getElementById('deleteSelectedBtn').addEventListener('click', function() {
            if (confirm('Are you sure you want to delete the selected messages?')) {
                document.getElementById('messagesForm').submit();
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>
