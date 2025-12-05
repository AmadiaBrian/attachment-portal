<?php
session_start();

// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Include database connection
require_once __DIR__ . '/../db.php';

// Check authentication
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user'];
$message_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$message = null;
$error = '';

// Fetch user data and message
try {
    // Get current user's data
    $user_stmt = $conn->prepare("SELECT name, email, passport FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user_data = $user_result->fetch_assoc() ?? ['name' => 'User', 'email' => '', 'passport' => ''];
    $user_stmt->close();

    // Get unread message count for the sidebar
    $unread_stmt = $conn->prepare("SELECT COUNT(*) as unread_count FROM messages WHERE user_id = ? AND status = 'unread'");
    $unread_stmt->bind_param("i", $user_id);
    $unread_stmt->execute();
    $unread_result = $unread_stmt->get_result();
    $unread_count = $unread_result->fetch_assoc()['unread_count'] ?? 0;
    $unread_stmt->close();

    // Fetch message details
    $stmt = $conn->prepare("
        SELECT m.*, 
               u.name as user_name, 
               u.email as user_email
        FROM messages m
        JOIN users u ON m.user_id = u.id
        WHERE m.id = ? AND m.user_id = ?
    ");
    $stmt->bind_param("ii", $message_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        $error = "Message not found or you don't have permission to view it.";
    } else {
        $message = $result->fetch_assoc();
        
        // Mark as read if it's unread
        if ($message['status'] === 'unread') {
            $update = $conn->prepare("UPDATE messages SET status = 'read' WHERE id = ?");
            $update->bind_param("i", $message_id);
            $update->execute();
            $update->close();
            $message['status'] = 'read';
        }
    }
    $stmt->close();
} catch (Exception $e) {
    $error = "An error occurred while fetching the message: " . $e->getMessage();
    error_log("Message view error: " . $e->getMessage());
}

// Include header
include __DIR__ . '/../includes/header.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Message - Sony Sugar Attachment Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #0057a4;
            --primary-dark: #003366;
            --light-gray: #f8f9fa;
        }
        body {
            background-color: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .sidebar {
            background: var(--primary-dark);
            color: white;
            min-height: 100vh;
        }
        .user-profile {
            padding: 20px;
            text-align: center;
            background: rgba(0, 0, 0, 0.1);
        }
        .user-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 10px;
        }
        .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 10px 20px;
            margin: 5px 0;
            border-radius: 4px;
        }
        .nav-link:hover, .nav-link.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
        }
        .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 10px;
        }
        .card {
            border: none;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, #8B5A2B, #A67C52);
            color: white;
            border-bottom: none;
            font-weight: 500;
        }
        .message-content {
            white-space: pre-wrap;
            line-height: 1.8;
            padding: 20px;
            background-color: #fff;
            border-radius: 8px;
            border: 1px solid #eee;
        }
        .message-meta {
            background-color: var(--light-gray);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 col-md-3 d-none d-md-block sidebar p-0">
            <div class="user-profile">
    <div class="profile-photo-sidebar">
        <img src="<?php echo !empty($user_data['passport']) ? '../uploads/passports/' . htmlspecialchars($user_data['passport']) : 'assets/images/default-avatar.png'; ?>" 
             alt="Profile Photo" 
             class="img-fluid rounded-circle border border-3 border-white shadow"
             style="width: 100px; height: 100px; object-fit: cover;">
    </div>
    <h6 class="mt-2 mb-1 fw-bold"><?php echo !empty($user_data['name']) ? htmlspecialchars($user_data['name']) : 'User'; ?></h6>
    <p class="text-muted small mb-0"><?php echo !empty($user_data['email']) ? htmlspecialchars($user_data['email']) : ''; ?></p>
</div>
                <div class="mt-3 px-3">
                    <a href="dashboard.php" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                    <a href="messages.php" class="nav-link active">
                        <i class="fas fa-envelope"></i> Messages
                        <?php if ($unread_count > 0): ?>
                            <span class="badge bg-danger float-end"><?php echo $unread_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="my_applications.php" class="nav-link">
                        <i class="fas fa-file-alt"></i> My Applications
                    </a>
                    <a href="profile.php" class="nav-link">
                        <i class="fas fa-user"></i> My Profile
                    </a>
                    <a href="../logout.php" class="nav-link text-danger">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>

            <!-- Main Content -->
            <main class="col-lg-10 col-md-9 ms-sm-auto p-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-envelope text-primary me-2"></i>Message Details
                    </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <a href="messages.php" class="btn btn-sm btn-outline-secondary">
                            <i class="fas fa-arrow-left me-1"></i> Back to Messages
                        </a>
                    </div>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php elseif ($message): ?>
                    <div class="card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span>
                                <i class="fas fa-envelope-open-text me-2"></i>
                                <?php echo !empty($message['subject']) ? htmlspecialchars($message['subject']) : ''; ?>
                                <?php if ($message['status'] === 'unread'): ?>
                                    <span class="badge bg-danger ms-2">New</span>
                                <?php endif; ?>
                            </span>
                            <small class="text-white-50">
                                <?php echo date('F j, Y, g:i a', strtotime($message['created_at'])); ?>
                            </small>
                        </div>
                        <div class="card-body">
                            <div class="message-meta mb-4">
                                <div class="row">
                                    <div class="col-12">
                                        <p class="mb-2">
                                            <strong><i class="fas fa-user me-2"></i>Recipient:</strong><br>
                                            <?php 
                                                echo !empty($message['user_name']) 
                                                    ? htmlspecialchars($message['user_name'] . ' <' . $message['user_email'] . '>')
                                                    : 'N/A';
                                            ?>
                                        </p>
                                        <p class="mb-0">
                                            <strong><i class="fas fa-calendar-alt me-2"></i>Date Received:</strong><br>
                                            <?php echo date('F j, Y, g:i a', strtotime($message['created_at'])); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="message-content">
                                <?php echo nl2br(htmlspecialchars($message['message'] ?? 'No message content.')); ?>
                            </div>
                            
                            <?php if (!empty($message['attachment'])): ?>
                                <div class="mt-4 pt-3 border-top">
                                    <h6><i class="fas fa-paperclip me-2"></i>Attachment:</h6>
                                    <a href="../uploads/<?php echo htmlspecialchars($message['attachment']); ?>" 
                                       class="btn btn-sm btn-outline-primary mt-2" 
                                       target="_blank" 
                                       download>
                                        <i class="fas fa-download me-1"></i> Download File
                                    </a>
                                </div>
                            <?php endif; ?>
                            
                            <div class="mt-4 pt-3 border-top d-flex justify-content-between">
                                <a href="messages.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-arrow-left me-1"></i> Back to Messages
                                </a>
                                <div>
                                   
                                    <a href="#" 
   class="btn btn-outline-danger ms-2 delete-message" 
   data-message-id="<?php echo htmlspecialchars($message_id); ?>">
    <i class="fas fa-trash-alt me-1"></i> Delete
</a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning">Message not found.</div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // Add any client-side functionality here
        });
    </script>
    <script>
document.addEventListener('DOMContentLoaded', function() {
    // Handle delete message
    document.querySelectorAll('.delete-message').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const messageId = this.getAttribute('data-message-id');
            
            if (confirm('Are you sure you want to delete this message? This action cannot be undone.')) {
                fetch(`delete_message.php?message_id=${encodeURIComponent(messageId)}`, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                })
                .then(async response => {
                    const contentType = response.headers.get('content-type');
                    const text = await response.text();
                    
                    // If response is not JSON, throw an error with the response text
                    if (!contentType || !contentType.includes('application/json')) {
                        throw new Error(`Expected JSON but got ${contentType || 'no content-type'}. Response: ${text}`);
                    }
                    
                    try {
                        const data = JSON.parse(text);
                        if (!response.ok) {
                            throw new Error(data.message || 'Request failed');
                        }
                        return data;
                    } catch (e) {
                        throw new Error(`Invalid JSON response: ${text}`);
                    }
                })
                .then(data => {
                    if (data.success) {
                        // Show success message
                        const alert = document.createElement('div');
                        alert.className = 'alert alert-success alert-dismissible fade show';
                        alert.role = 'alert';
                        alert.innerHTML = `
                            ${data.message}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        `;
                        
                        // Insert alert at the top of the main content
                        const mainContent = document.querySelector('main');
                        mainContent.insertBefore(alert, mainContent.firstChild);
                        
                        // Redirect after 1.5 seconds
                        setTimeout(() => {
                            window.location.href = data.redirect || 'messages.php';
                        }, 1500);
                    } else {
                        // Show error message
                        const alert = document.createElement('div');
                        alert.className = 'alert alert-danger alert-dismissible fade show';
                        alert.role = 'alert';
                        alert.innerHTML = `
                            ${data.message || 'An error occurred while deleting the message.'}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        `;
                        
                        // Insert alert at the top of the main content
                        const mainContent = document.querySelector('main');
                        mainContent.insertBefore(alert, mainContent.firstChild);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    try {
                        // Try to parse error as JSON
                        const errorData = JSON.parse(error.message);
                        alert(`Error: ${errorData.message || 'An error occurred'}\n\n${errorData.debug ? JSON.stringify(errorData.debug, null, 2) : ''}`);
                    } catch (e) {
                        // If not JSON, show raw error
                        alert(`Error: ${error.message || 'An error occurred while deleting the message. Please try again.'}`);
                    }
                });
            }
        });
    });
});
</script>
</body>
</html>
<?php
// Close the database connection
$conn->close();

// Include footer
include __DIR__ . '/../includes/footer.php';
?>