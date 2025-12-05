<?php
session_start();
require_once 'db.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// Fetch all supervisor comments with application and user details
$sql = "SELECT sc.*, s.name as supervisor_name, 
               a.course, a.department, a.start_date, a.end_date,
               u.name as applicant_name, u.email, u.institution
        FROM supervisor_comments sc
        JOIN supervisors s ON sc.supervisor_id = s.id
        JOIN applications a ON sc.application_id = a.id
        JOIN users u ON a.user_id = u.id
        ORDER BY sc.created_at DESC";

$result = $conn->query($sql);
$totalComments = $result ? $result->num_rows : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Supervisor Comments - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .comment-card {
            border-left: 4px solid #0d6efd;
            margin-bottom: 1.5rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        .comment-header {
            background-color: #f8f9fa;
            padding: 0.75rem 1.25rem;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .comment-body {
            padding: 1.25rem;
            background-color: #fff;
        }
        .application-info {
            background-color: #f8f9fa;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 0.25rem;
            border: 1px solid #dee2e6;
        }
        .comment-date {
            font-size: 0.85rem;
            color: #6c757d;
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>
                <i class="fas fa-comments me-2"></i>All Supervisor Comments
                <span class="badge bg-primary"><?= $totalComments ?></span>
            </h2>
            <a href="admin_dashboard.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
            </a>
        </div>

        <?php if ($totalComments > 0): ?>
            <div class="row">
                <div class="col-12">
                    <?php while ($comment = $result->fetch_assoc()): ?>
                        <div class="card comment-card mb-4">
                            <div class="comment-header">
                                <div>
                                    <strong><?= htmlspecialchars($comment['supervisor_name']) ?></strong>
                                    <span class="text-muted ms-2">commented on</span>
                                    <strong><?= htmlspecialchars($comment['applicant_name']) ?>'s</strong>
                                    <span class="text-muted ms-2">application</span>
                                </div>
                                <span class="comment-date">
                                    <i class="far fa-clock me-1"></i>
                                    <?= date('M j, Y g:i a', strtotime($comment['created_at'])) ?>
                                </span>
                            </div>
                            <div class="card-body p-0">
                                <div class="application-info">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p class="mb-1"><strong>Applicant:</strong> <?= htmlspecialchars($comment['applicant_name']) ?></p>
                                            <p class="mb-1"><strong>Email:</strong> <?= htmlspecialchars($comment['email']) ?></p>
                                            <p class="mb-1"><strong>Institution:</strong> <?= htmlspecialchars($comment['institution']) ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <p class="mb-1"><strong>Course:</strong> <?= htmlspecialchars($comment['course']) ?></p>
                                            <p class="mb-1"><strong>Department:</strong> <?= htmlspecialchars($comment['department']) ?></p>
                                            <p class="mb-1"><strong>Period:</strong> 
                                                <?= date('M j, Y', strtotime($comment['start_date'])) ?> - 
                                                <?= date('M j, Y', strtotime($comment['end_date'])) ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div class="comment-body">
                                    <h5 class="mb-3">Supervisor's Comment:</h5>
                                    <div class="p-3 bg-light rounded">
                                        <?= nl2br(htmlspecialchars($comment['comment'])) ?>
                                    </div>
                                    <div class="mt-3 text-end">
                                        <a href="view_supervisor_comments.php?id=<?= $comment['application_id'] ?>" 
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-folder-open me-1"></i> View All Comments for This Application
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-info text-center py-4">
                <i class="fas fa-comment-slash fa-3x mb-3 text-muted"></i>
                <h4>No comments found</h4>
                <p class="mb-0">There are no supervisor comments in the system yet.</p>
            </div>
        <?php endif; ?>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
