<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../db.php';

// Security check - only allow if logged in
if (!isset($_SESSION['user'])) {
    die('Please log in first');
}

$user_id = (int)$_SESSION['user'];

// Get table structure
$structure = $conn->query("DESCRIBE messages")->fetch_all(MYSQLI_ASSOC);

// Get message counts
$total_messages = $conn->query("SELECT COUNT(*) as count FROM messages")->fetch_assoc()['count'];
$user_messages = $conn->query("SELECT COUNT(*) as count FROM messages WHERE user_id = $user_id")->fetch_assoc()['count'];

// Get sample messages
$all_messages = $conn->query("SELECT id, user_id, message, created_at, status FROM messages ORDER BY created_at DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);

// Get user's messages
$user_specific = $conn->query("SELECT id, user_id, message, created_at, status FROM messages WHERE user_id = $user_id ORDER BY created_at DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Messages Debug</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <h1>Messages Debug</h1>
        
        <div class="alert alert-info">
            <strong>User ID:</strong> <?= $user_id ?><br>
            <strong>Total Messages:</strong> <?= $total_messages ?><br>
            <strong>Your Messages:</strong> <?= $user_messages ?>
        </div>
        
        <h3>Messages Table Structure</h3>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Field</th>
                    <th>Type</th>
                    <th>Null</th>
                    <th>Key</th>
                    <th>Default</th>
                    <th>Extra</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($structure as $column): ?>
                <tr>
                    <td><?= htmlspecialchars($column['Field']) ?></td>
                    <td><?= htmlspecialchars($column['Type']) ?></td>
                    <td><?= htmlspecialchars($column['Null']) ?></td>
                    <td><?= htmlspecialchars($column['Key']) ?></td>
                    <td><?= htmlspecialchars($column['Default'] ?? 'NULL') ?></td>
                    <td><?= htmlspecialchars($column['Extra']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <h3>Recent Messages (All Users)</h3>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>User ID</th>
                    <th>Message Preview</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($all_messages as $msg): ?>
                <tr>
                    <td><?= $msg['id'] ?></td>
                    <td><?= $msg['user_id'] ?></td>
                    <td><?= htmlspecialchars(substr($msg['message'] ?? 'No message', 0, 50) . (strlen($msg['message'] ?? '') > 50 ? '...' : '')) ?></td>
                    <td><span class="badge bg-<?= ($msg['status'] ?? '') === 'unread' ? 'danger' : 'success' ?>"><?= ucfirst($msg['status'] ?? 'unknown') ?></span></td>
                    <td><?= $msg['created_at'] ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <h3>Your Recent Messages</h3>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>User ID</th>
                    <th>Message Preview</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($user_specific) > 0): ?>
                    <?php foreach ($user_specific as $msg): ?>
                    <tr>
                        <td><?= $msg['id'] ?></td>
                        <td><?= $msg['user_id'] ?></td>
                        <td><?= htmlspecialchars(substr($msg['message'] ?? 'No message', 0, 50) . (strlen($msg['message'] ?? '') > 50 ? '...' : '')) ?></td>
                        <td><span class="badge bg-<?= ($msg['status'] ?? '') === 'unread' ? 'danger' : 'success' ?>"><?= ucfirst($msg['status'] ?? 'unknown') ?></span></td>
                        <td><?= $msg['created_at'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="text-center">No messages found for your account</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        
        <div class="mt-4">
            <a href="messages.php" class="btn btn-primary">Back to Messages</a>
        </div>
    </div>
</body>
</html>
