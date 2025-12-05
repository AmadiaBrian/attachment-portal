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
<html>
<head>
    <title>Messages Admin</title>
    <style>
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        table, th, td {
            border: 1px solid #aaa;
        }
        th, td {
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #f4f4f4;
        }
        form {
            display: inline;
        }
        button {
            background: red;
            color: white;
            border: none;
            padding: 5px 10px;
            cursor: pointer;
        }
        button:hover {
            background: darkred;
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

<h2>📨 Messages Table</h2>

<form method="POST" action="">
<table>
    <tr>
        <th><input type="checkbox" onclick="toggleSelectAll(this)"></th>
        <th>ID</th>
        <th>User ID</th>
        <th>Message</th>
        <th>Status</th>
        <th>Created At</th>
        <th>Action</th>
    </tr>

    <?php if (!empty($messages)): ?>
        <?php foreach ($messages as $msg): ?>
            <tr>
                <td><input type="checkbox" class="msg-checkbox" name="selected_ids[]" value="<?= $msg['id'] ?>"></td>
                <td><?= htmlspecialchars($msg['id']) ?></td>
                <td><?= htmlspecialchars($msg['user_id']) ?></td>
                <td><?= htmlspecialchars($msg['message']) ?></td>
                <td><?= htmlspecialchars($msg['status']) ?></td>
                <td><?= htmlspecialchars($msg['created_at']) ?></td>
                <td>
                    <form method="POST" action="" style="display:inline;">
                        <input type="hidden" name="delete_id" value="<?= $msg['id'] ?>">
                        <button type="submit" onclick="return confirm('Delete this message?')">Delete</button>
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
    <button type="submit" name="delete_selected" onclick="return confirm('Delete all selected messages?')">🗑 Delete Selected</button>
<?php endif; ?>
</form>

</body>
</html>
<?php $conn->close(); ?>
