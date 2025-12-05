<?php
session_start();
require_once '../db.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin_login.php");
    exit();
}

// Get application ID from URL
$application_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch application details
$app_sql = "SELECT a.*, u.name, u.email, u.institution 
            FROM applications a 
            JOIN users u ON a.user_id = u.id 
            WHERE a.id = ?";
$stmt = $conn->prepare($app_sql);
$stmt->bind_param('i', $application_id);
$stmt->execute();
$application = $stmt->get_result()->fetch_assoc();

if (!$application) {
    die("Application not found.");
}

// Fetch comments for this application
$comments_sql = "SELECT sc.*, s.name as supervisor_name 
                FROM supervisor_comments sc
                JOIN supervisors s ON sc.supervisor_id = s.id
                WHERE sc.application_id = ?
                ORDER BY sc.created_at DESC";
$stmt = $conn->prepare($comments_sql);
$stmt->bind_param('i', $application_id);
$stmt->execute();
$comments_result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supervisor Comments - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .comment-card {
            border-left: 4px solid #0d6efd;
            margin-bottom: 1rem;
        }
        .comment-header {
            background-color: #f8f9fa;
            padding: 0.5rem 1rem;
            border-bottom: 1px solid #eee;
        }
        .comment-body {
            padding: 1rem;
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Supervisor Comments</h2>
            <a href="admin_dashboard.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
            </a>
        </div>

        <div class="card mb-4">
            <div class="card-header bg-light">
                <h5 class="mb-0">Application Details</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>Applicant:</strong> <?= htmlspecialchars($application['name']) ?></p>
                        <p><strong>Email:</strong> <?= htmlspecialchars($application['email']) ?></p>
                        <p><strong>Institution:</strong> <?= htmlspecialchars($application['institution']) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Course:</strong> <?= htmlspecialchars($application['course']) ?></p>
                        <p><strong>Department:</strong> <?= htmlspecialchars($application['department']) ?></p>
                        <p><strong>Period:</strong> <?= date('M j, Y', strtotime($application['start_date'])) ?> to <?= date('M j, Y', strtotime($application['end_date'])) ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Supervisor Comments</h5>
                <span class="badge bg-primary"><?= $comments_result->num_rows ?> comments</span>
            </div>
            <div class="card-body">
                <?php if ($comments_result->num_rows > 0): ?>
                    <?php while ($comment = $comments_result->fetch_assoc()): ?>
                        <div class="card comment-card mb-3">
                            <div class="comment-header d-flex justify-content-between">
                                <div>
                                    <strong><?= htmlspecialchars($comment['supervisor_name']) ?></strong>
                                    <small class="text-muted ms-2"><?= date('M j, Y g:i a', strtotime($comment['created_at'])) ?></small>
                                </div>
                            </div>
                            <div class="comment-body">
                                <?= nl2br(htmlspecialchars($comment['comment'])) ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-comment-slash text-muted mb-3" style="font-size: 3rem;"></i>
                        <p class="text-muted">No comments available for this application.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
