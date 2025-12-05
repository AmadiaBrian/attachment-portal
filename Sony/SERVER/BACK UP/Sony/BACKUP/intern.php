<?php
session_start();
session_regenerate_id(true);

// Security headers (optional but recommended)
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// Check authentication
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

require_once 'db.php';

$user_id = $_SESSION['user'];
$internships = [];
$messages = [];
$user_data = ['passport' => '', 'phone' => '', 'name' => '', 'email' => '', 'institution' => ''];
$passportPath = '';
$passportAbsolutePath = '';

try {
    // Fetch user data with all required fields
    $user_stmt = $conn->prepare("SELECT passport, phone, name, email, institution FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user_data = $user_result->fetch_assoc() ?: $user_data;
    $user_stmt->close();

    // Set passport paths
    if (!empty($user_data['passport'])) {
        $passportFile = basename($user_data['passport']);
        $passportPath = 'uploads/passports/' . $passportFile;
        $passportAbsolutePath = __DIR__ . '/uploads/passports/' . $passportFile;
    }

    // Fetch internship applications with more details
    $app_stmt = $conn->prepare("SELECT id, course AS company, department AS position, start_date, end_date, status, attachment_pdf FROM internship_applications WHERE user_id = ?");
    if (!$app_stmt) {
        die("Prepare failed: " . $conn->error);
    }

    $app_stmt->bind_param("i", $user_id);

    if (!$app_stmt->execute()) {
        die("Execute failed: " . $app_stmt->error);
    }

    $result = $app_stmt->get_result();
    if ($result === false) {
        die("get_result failed");
    }

    $internships = $result->fetch_all(MYSQLI_ASSOC);
    error_log("Internships fetched: " . count($internships));
    $app_stmt->close();

    // Fetch messages
    $msg_stmt = $conn->prepare("SELECT message, status, created_at FROM messages WHERE user_id = ? ORDER BY created_at DESC");
    $msg_stmt->bind_param("i", $user_id);
    $msg_stmt->execute();
    $messages = $msg_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $msg_stmt->close();

    // Mark unread messages as read
    if (!empty($messages)) {
        $update_stmt = $conn->prepare("UPDATE messages SET status = 'read' WHERE user_id = ? AND status = 'unread'");
        $update_stmt->bind_param("i", $user_id);
        $update_stmt->execute();
        $update_stmt->close();
    }

    // Fetch documents for modal
    $doc_stmt = $conn->prepare("SELECT title, file_path, uploaded_at FROM general_forms ORDER BY uploaded_at DESC");
    $doc_stmt->execute();
    $documents = $doc_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $doc_stmt->close();

} catch (Exception $e) {
    error_log("Database error: " . $e->getMessage());
    $error_message = "A system error occurred. Please try again later.";
}

$conn->close();
?>


<!-- Later in your HTML part -->

<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error_message) ?></div>
<?php endif; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Dashboard - Internship Portal</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Student internship dashboard">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
    <style>
        <?php include 'dashboard-style.css'; ?>
    </style>
</head>
<style>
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
<body>
<div class="container py-4 fade-in">
    

    <div class="logo-img">
        <img src="sony logo.png" alt="Sony Sugar Company Logo" class="img-fluid" />
    </div>
<form action="delete_account.php" method="POST" onsubmit="return confirm('Are you sure you want to delete your account? This action cannot be undone.');">
    <button type="submit" class="btn btn-danger">Delete My Account</button>
</form>

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
        <h1 class="dashboard-title h2 mb-0"><i class="bi bi-speedometer2 me-2"></i>My Internships</h1>
        <div class="d-flex gap-2">
            <a href="intern_aply.php" class="btn btn-custom mt-2 mt-md-0"><i class="bi bi-plus-circle me-1"></i>New Internship Application</a>
            <button type="button" class="btn btn-custom mt-2 mt-md-0" data-bs-toggle="modal" data-bs-target="#documentModal">
                📄 Available Documents
            </button>
        </div>
    </div>

    <div class="profile-section text-center">
        <?php if (!empty($passportFile) && file_exists($passportAbsolutePath)): ?>
            <img src="<?= htmlspecialchars($passportPath) ?>" alt="Passport Photo" class="profile-img mb-3" />
        <?php else: ?>
            <div class="text-muted mb-3"><i class="bi bi-person-circle fs-1"></i><br>No passport uploaded</div>
        <?php endif; ?>

        <?php if (!empty($user_data['phone'])): ?>
            <div class="mb-4">
                <h5 class="h6 text-muted">Phone Number</h5>
                <p class="fs-5 fw-semibold"><?= htmlspecialchars($user_data['phone']) ?></p>
            </div>
        <?php endif; ?>

        <button onclick="window.location.href='update_profile.php'" class="btn btn-primary update-btn">
            <i class="bi bi-pencil-square me-2"></i>Update Profile
        </button>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered custom-table m-0">
                    <thead>
                        <tr>
                            <th scope="col">Company</th>
                            <th scope="col">Position</th>
                            <th scope="col">Start Date</th>
                            <th scope="col">End Date</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($internships)): ?>
                            <?php foreach ($internships as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['company']) ?></td>
                                    <td><?= htmlspecialchars($row['position']) ?></td>
                                    <td><?= htmlspecialchars(date('M d, Y', strtotime($row['start_date']))) ?></td>
                                    <td><?= htmlspecialchars(date('M d, Y', strtotime($row['end_date']))) ?></td>
                                    <td class="text-center">
                                        <?php
                                        $status = strtolower($row['status']);
                                        $badgeClass = match($status) {
                                            'approved' => 'badge-approved',
                                            'rejected' => 'badge-rejected',
                                            default => 'badge-pending'
                                        };
                                        ?>
                                        <span class="badge badge-status <?= $badgeClass ?>">
                                            <?= ucfirst($status) ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="action-buttons">
                                            <?php if ($status === 'approved'): ?>
                                                <a href="generate_intern_confirmation.php?id=<?= $row['id'] ?>" 
                                                   class="btn btn-success btn-sm" 
                                                   target="_blank">
                                                    <i class="bi bi-file-earmark-pdf me-1"></i>Generate Confirmation Letter
                                                </a>
                                            <?php endif; ?>
                                            <button type="button" 
                                                    class="btn btn-info btn-sm" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#internshipModal<?= $row['id'] ?>">
                                                <i class="bi bi-eye me-1"></i>View Details
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <!-- Internship Details Modal -->
                                <div class="modal fade" id="internshipModal<?= $row['id'] ?>" tabindex="-1" aria-labelledby="internshipModalLabel<?= $row['id'] ?>" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="internshipModalLabel<?= $row['id'] ?>">
                                                    Internship Details
                                                </h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <p><strong>Company:</strong> <?= htmlspecialchars($row['company']) ?></p>
                                                        <p><strong>Position:</strong> <?= htmlspecialchars($row['position']) ?></p>
                                                        <p><strong>Start Date:</strong> <?= htmlspecialchars(date('M d, Y', strtotime($row['start_date']))) ?></p>
                                                        <p><strong>End Date:</strong> <?= htmlspecialchars(date('M d, Y', strtotime($row['end_date']))) ?></p>
                                                        <p><strong>Status:</strong> 
                                                            <span class="badge badge-status <?= $badgeClass ?>">
                                                                <?= ucfirst($status) ?>
                                                            </span>
                                                        </p>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <p><strong>Student Name:</strong> <?= htmlspecialchars($user_data['name']) ?></p>
                                                        <p><strong>Email:</strong> <?= htmlspecialchars($user_data['email']) ?></p>
                                                        <p><strong>Institution:</strong> <?= htmlspecialchars($user_data['institution']) ?></p>
                                                        <p><strong>Phone:</strong> <?= htmlspecialchars($user_data['phone']) ?></p>
                                                    </div>
                                                </div>
                                                <?php if (!empty($row['attachment_pdf'])): ?>
                                                    <div class="mt-3">
                                                        <strong>Uploaded Document:</strong>
                                                        <p class="mt-2">
                                                            <a href="uploads/<?= htmlspecialchars($row['attachment_pdf']) ?>" 
                                                               target="_blank" 
                                                               class="btn btn-sm btn-outline-primary">
                                                                <i class="bi bi-file-earmark-pdf me-1"></i>View Document
                                                            </a>
                                                        </p>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="modal-footer">
                                                <?php if ($status === 'approved'): ?>
                                                    <a href="generate_intern_confirmation.php?id=<?= $row['id'] ?>" 
                                                       class="btn btn-success" 
                                                       target="_blank">
                                                        <i class="bi bi-file-earmark-pdf me-1"></i>Generate Confirmation Letter
                                                    </a>
                                                <?php endif; ?>
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No internship applications submitted yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-white">
            <h2 class="dashboard-title h5 mb-0"><i class="bi bi-chat-dots me-2"></i>Messages from Admin</h2>
        </div>
        <div class="card-body p-0">
            <?php if (!empty($messages)): ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($messages as $msg): ?>
                        <li class="list-group-item <?= $msg['status'] === 'unread' ? 'fw-bold' : '' ?>">
                            <div class="d-flex justify-content-between">
                                <div><?= htmlspecialchars($msg['message']) ?></div>
                                <small class="text-muted ms-2 flex-shrink-0">
                                    <i class="bi bi-clock me-1"></i><?= date('M d, Y h:i A', strtotime($msg['created_at'])) ?>
                                </small>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="text-muted p-4 text-center">You have no messages yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>
<style>
        :root {
            --primary-color: #0057a4;
            --primary-dark: #003366;
            --secondary-color: #00264d;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
        }

        body {
            background: #f8f9fa;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            line-height: 1.6;
        }

        .dashboard-title {
            font-weight: 600;
            color: var(--secondary-color);
        }

        .btn-custom {
            background-color: var(--primary-color);
            color: #fff;
            transition: all 0.3s ease;
            border: none;
            padding: 0.5rem 1.25rem;
        }

        .btn-custom:hover, .btn-custom:focus {
            background-color: var(--primary-dark);
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .btn-success {
            background-color: var(--success-color);
            border-color: var(--success-color);
        }

        .btn-success:hover {
            background-color: #218838;
            border-color: #1e7e34;
        }

        .custom-table th {
            background-color: var(--primary-dark);
            color: #fff;
            text-align: center;
            vertical-align: middle;
        }

        .custom-table td {
            vertical-align: middle;
        }

        .badge-status {
            padding: 0.5rem 0.75rem;
            font-size: 0.8rem;
            border-radius: 20px;
            font-weight: 500;
            text-transform: capitalize;
        }

        .badge-pending {
            background-color: var(--warning-color);
            color: #212529;
        }

        .badge-approved {
            background-color: var(--success-color);
            color: #fff;
        }

        .badge-rejected {
            background-color: var(--danger-color);
            color: #fff;
        }

        .fade-in {
            animation: fadeIn 0.7s ease-in-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .list-group-item {
            border-left: 5px solid var(--primary-color);
            transition: all 0.2s ease;
        }

        .list-group-item:hover {
            background-color: #f8f9fa;
        }

        .list-group-item.fw-bold {
            background-color: #e9f5ff;
        }

        .card {
            border: none;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            border-radius: 0.5rem;
            overflow: hidden;
            margin-bottom: 1.5rem;
        }

        .card-header {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .logo-img {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .logo-img img {
            max-width: 120px;
            height: auto;
            filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
        }

        .profile-section {
            background: #fff;
            border-radius: 0.5rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .profile-img {
            width: 120px;
            height: 120px;
            object-fit: cover;
            border-radius: 50%;
            box-shadow: 0 0 12px rgba(0, 0, 0, 0.1);
            border: 3px solid #fff;
        }

        .update-btn {
            padding: 0.625rem 1.5rem;
            border-radius: 0.5rem;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(0, 123, 255, 0.2);
            transition: all 0.3s ease;
        }

        .update-btn:hover {
            box-shadow: 0 6px 16px rgba(0, 123, 255, 0.3);
            transform: translateY(-3px);
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .document-card {
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 1rem;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
        }

        .document-title {
            font-weight: 600;
        }

        @media (max-width: 768px) {
            .table-responsive {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            
            .d-flex.justify-content-between {
                flex-direction: column;
                gap: 1rem;
            }
            
            .btn-custom {
                width: 100%;
            }

            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php
include 'db.php';

$sql = "SELECT title, file_path, uploaded_at FROM general_forms ORDER BY uploaded_at DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Available Documents</title>

    <!-- Bootstrap CSS & JS -->
   
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <style>
        body {
            padding: 1rem;
            background-color: #f5f5f5;
        }

        .document-card {
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 1rem;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
        }

        .document-title {
            font-weight: 600;
        }

        .top-right-btn {
            position: absolute;
            top: auto;
            right: 115px;
            z-index: 1050;
        }
    </style>
</head>
<body>


</div>

<!-- ✅ Modal -->
<div class="modal fade" id="documentModal" tabindex="-1" aria-labelledby="documentModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="documentModalLabel">📄 Available Documents</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="document-card mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="document-title"><?= htmlspecialchars($row['title']) ?></div>
                            <small class="text-muted">Uploaded on <?= date('F j, Y', strtotime($row['uploaded_at'])) ?></small>
                        </div>
                        <a class="btn btn-sm btn-success" href="uploads/<?= htmlspecialchars($row['file_path']) ?>" download>
                            Download
                        </a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="alert alert-info">No documents available.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

</body>
</html> 