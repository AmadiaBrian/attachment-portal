<?php
include 'db.php'; // MySQLi connection

// Include logging functionality
require_once 'logger.php';
app_log_request_start('messages_admin.php');

// ==== MASS DELETE MESSAGES ====
if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids'])) {
    $ids = array_map('intval', $_POST['selected_ids']); // Sanitize to integers
    $idList = implode(',', $ids);
    
    app_log_event('messages', 'mass_delete_attempt', [
        'message_ids' => $ids,
        'count' => count($ids),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
    
    if ($conn->query("DELETE FROM messages WHERE id IN ($idList)")) {
        app_log_event('messages', 'mass_delete_success', [
            'message_ids' => $ids,
            'count' => count($ids),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
        echo "<p style='color:green;'>✅ Selected messages deleted successfully.</p>";
    } else {
        app_log_event('messages', 'mass_delete_failed', [
            'message_ids' => $ids,
            'count' => count($ids),
            'error' => $conn->error,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'ERROR');
        echo "<p style='color:red;'>❌ Error deleting messages: " . $conn->error . "</p>";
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
        app_log_event('messages', 'single_delete_success', [
            'message_id' => $deleteId,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
        echo "<p style='color:green;'>✅ Message ID $deleteId deleted successfully.</p>";
    } else {
        app_log_event('messages', 'single_delete_failed', [
            'message_id' => $deleteId,
            'error' => $stmt->error,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ], 'ERROR');
        echo "<p style='color:red;'>❌ Error deleting message: " . $stmt->error . "</p>";
    }
    $stmt->close();
}

// ==== FETCH ALL MESSAGES ====
$messages = [];
$result = $conn->query("SELECT id, user_id, message, status, created_at FROM messages ORDER BY created_at DESC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $messages[] = $row;
    }
    
    app_log_event('messages', 'messages_fetched', [
        'count' => count($messages),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
} else {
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
    <title>Admin - Messages | Sony Sugar</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
            color: #2e2e2e;
            min-height: 100vh;
            padding: 40px 20px;
        }
        .container {
            max-width: 1200px;
            width: 100%;
            margin: 0 auto;
            padding: 0 15px;
        }
        .card {
            background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.1);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        h2 {
            color: #2e7d32;
            margin-bottom: 25px;
            font-weight: 700;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 10px;
            overflow: hidden;
        }
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }
        th {
            background-color: #2e7d32;
            color: white;
            font-weight: 600;
        }
        tr:hover {
            background-color: rgba(0, 0, 0, 0.02);
        }
        .btn-danger {
            background-color: #d32f2f;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            color: white;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: relative;
            overflow: hidden;
        }
        .btn-danger:hover {
            background-color: #b71c1c;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        .btn-danger:active {
            transform: translateY(0);
            box-shadow: 0 1px 2px rgba(0,0,0,0.1);
        }
        .btn-danger::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 5px;
            height: 5px;
            background: rgba(255, 255, 255, 0.5);
            opacity: 0;
            border-radius: 100%;
            transform: scale(1, 1) translate(-50%, -50%);
            transform-origin: 50% 50%;
        }
        .btn-danger:focus:not(:active)::after {
            animation: ripple 0.6s ease-out;
        }
        @keyframes ripple {
            0% {
                transform: scale(0, 0);
                opacity: 0.5;
            }
            100% {
                transform: scale(20, 20);
                opacity: 0;
            }
        }
        .btn-primary {
            background-color: #2e7d32;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            margin-top: 15px;
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            background-color: #1b5e20;
            transform: translateY(-1px);
        }
    </style>
    <script>
        // Select/Deselect all checkboxes
        function toggleSelectAll(source) {
            let checkboxes = document.querySelectorAll('.msg-checkbox');
            checkboxes.forEach(cb => cb.checked = source.checked);
        }
    </script>
</head>
<body>
<div class="container">
    <div class="card">
        <h2><i class="bi bi-envelope"></i> Messages Table</h2>

<form method="POST" action="">
<table>
    <tr>
        <th><input type="checkbox" onclick="toggleSelectAll(this)"></th>
        <th>#</th>
        <th>Message</th>
        <th>Status</th>
        <th>Created At</th>
        <th>Action</th>
    </tr>

    <?php if (!empty($messages)): ?>
        <?php $rowNumber = 1; ?>
        <?php foreach ($messages as $msg): ?>
            <tr>
                <td><input type="checkbox" class="msg-checkbox" name="selected_ids[]" value="<?= $msg['id'] ?>"></td>
                <td><?= $rowNumber++ ?></td>
                <td><?= htmlspecialchars($msg['message']) ?></td>
                <td><?= htmlspecialchars($msg['status']) ?></td>
                <td><?= htmlspecialchars($msg['created_at']) ?></td>
                <td>
                    <form method="POST" action="" style="display:inline;">
                        <input type="hidden" name="delete_id" value="<?= $msg['id'] ?>">
                        <button type="submit" class="btn-danger" onclick="return confirm('Delete this message?')">
                            <i class="bi bi-trash"></i> Delete
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    <?php else: ?>
        <tr><td colspan="7">No messages found.</td></tr>
    <?php endif; ?>
</table>

<?php if (!empty($messages)): ?>
    <br>
    <button type="submit" name="delete_selected" class="btn-danger" onclick="return confirm('Delete all selected messages?')">
        <i class="bi bi-trash"></i> Delete Selected
    </button>
<?php endif; ?>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $conn->close(); ?>
