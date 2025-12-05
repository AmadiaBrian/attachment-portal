<?php
// Start session and include necessary files
session_start();
require_once 'db.php';
require_once 'includes/loading-spinner.php';

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

// Get application ID from URL
$application_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($application_id <= 0) {
    header("Location: dashboard.php");
    exit();
}

// Fetch application details
$application = [];
$user_id = $_SESSION['user'];

// Check if user is admin or the owner of the application
$is_admin = isset($_SESSION['admin_user']);
$query = $is_admin 
    ? "SELECT a.*, u.name, u.email, u.phone, u.institution, u.passport 
       FROM applications a 
       JOIN users u ON a.user_id = u.id 
       WHERE a.id = ?"
    : "SELECT a.*, u.name, u.email, u.phone, u.institution, u.passport 
       FROM applications a 
       JOIN users u ON a.user_id = u.id 
       WHERE a.id = ? AND a.user_id = ?";

// Debug: Output the query and parameters
error_log("SQL Query: " . $query);
error_log("Application ID: " . $application_id);
if (!$is_admin) {
    error_log("User ID: " . $user_id);
}

$stmt = $conn->prepare($query);
if ($is_admin) {
    $stmt->bind_param("i", $application_id);
} else {
    $stmt->bind_param("ii", $application_id, $user_id);
}

$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Application not found or you don't have permission to view it.";
    header("Location: dashboard.php");
    exit();
}

$application = $result->fetch_assoc();
$stmt->close();

// Debug: Check what data we got from the database
error_log("Application Data: " . print_r($application, true));

// Function to get status badge class
function getStatusBadgeClass($status) {
    switch (strtolower($status)) {
        case 'approved':
            return 'success';
        case 'rejected':
            return 'danger';
        case 'pending':
        default:
            return 'warning';
    }
}

// Set page title
$page_title = "Application Details - " . htmlspecialchars($application['course']);

// Include the header
if (!@include('includes/header.php')) {
    die('Error: Could not find the header file. Please check the file path.');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Application Details</h2>
            <a href="dashboard.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
            </a>
        </div>

        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php 
                echo $_SESSION['success_message'];
                unset($_SESSION['success_message']);
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4 class="mb-0">
                    <?php echo htmlspecialchars($application['course']); ?>
                    <span class="badge bg-<?php echo getStatusBadgeClass($application['status']); ?> ms-2">
                        <?php echo ucfirst($application['status']); ?>
                    </span>
                </h4>
                <div class="d-flex">
                    <?php if ($is_admin): ?>
                        <button class="btn btn-sm btn-outline-primary me-2" data-bs-toggle="modal" data-bs-target="#updateStatusModal">
                            <i class="fas fa-edit me-1"></i> Update Status
                        </button>
                    <?php endif; ?>
                    <a href="update_profile.php" class="btn btn-sm btn-outline-secondary me-2">
                        <i class="fas fa-user-edit me-1"></i> Update Profile
                    </a>
                    <?php if (!empty($application['document_path']) && file_exists('uploads/' . $application['document_path'])): ?>
                        <a href="download.php?file=<?php echo urlencode($application['document_path']); ?>" 
                           class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-download me-1"></i> Download Document
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 text-center mb-3 mb-md-0">
                        <?php 
                        // Initialize passport path
                        $passportPath = 'assets/images/default-avatar.png';
                        $passportExists = false;
                        
                        // Check if passport data exists
                        if (!empty($application['passport'])) {
                            // Sanitize the filename to prevent directory traversal
                            $passportFile = basename($application['passport']);
                            
                            // Define the relative path (matching dashboard)
                            $uploadDir = 'uploads/passports/';
                            $passportPath = $uploadDir . $passportFile;
                            
                            // Check if file exists
                            $passportExists = file_exists($passportPath);
                            
                            // If not found, try with absolute path
                            if (!$passportExists) {
                                $absolutePath = __DIR__ . '/' . $uploadDir . $passportFile;
                                if (file_exists($absolutePath)) {
                                    $passportPath = $uploadDir . $passportFile; // Keep relative path for web access
                                    $passportExists = true;
                                }
                            }
                        }
                        
                        // Set the final image source
                        $imgSrc = $passportExists ? $passportPath : 'assets/images/default-avatar.png';
                        ?>
                        <div class="passport-photo-container mb-3">
                            <img src="<?php echo htmlspecialchars($imgSrc); ?>" 
                                 alt="Passport Photo" 
                                 class="img-thumbnail" 
                                 style="width: 200px; height: 250px; object-fit: cover;
                                        border: 1px solid #dee2e6;
                                        <?php echo !$passportExists ? 'background-color: #f8f9fa;' : ''; ?>">
                            <?php if (!$passportExists): ?>
                                <div class="text-center mt-2 text-muted">
                                    <i class="fas fa-user fa-3x"></i>
                                    <p class="small mb-0">No photo available</p>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if ($is_admin && $passportExists): ?>
                        <a href="<?php echo htmlspecialchars($imgSrc); ?>" 
                           class="btn btn-sm btn-outline-primary mt-2" 
                           target="_blank" 
                           download>
                            <i class="fas fa-download me-1"></i> Download Passport
                        </a>
                        <?php endif; ?>
                        
                        <!-- Debug Info (visible to admins) -->
                        <?php if ($is_admin): ?>
                        <div class="mt-3 p-2 bg-light border rounded small">
                            <p class="mb-1"><strong>Debug Info:</strong></p>
                            <p class="mb-1">Passport File: <?php echo htmlspecialchars($application['passport'] ?? 'Not set'); ?></p>
                            <p class="mb-1">Final Path: <?php echo htmlspecialchars($imgSrc); ?></p>
                            <p class="mb-1">Exists: <?php echo $passportExists ? 'Yes' : 'No'; ?></p>
                            <?php if (!$passportExists && !empty($application['passport'])): ?>
                                <p class="mb-1 text-danger">Checked at: <?php echo htmlspecialchars($passportPath); ?></p>
                                <?php 
                                $checkPath = __DIR__ . '/uploads/passports/' . basename($application['passport']); 
                                ?>
                                <p class="mb-1">Absolute Check: <?php echo htmlspecialchars($checkPath); ?></p>
                                <p class="mb-1">Absolute Exists: <?php echo file_exists($checkPath) ? 'Yes' : 'No'; ?></p>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-9">
                        <div class="row">
                            <div class="col-md-12">
                                <h5 class="mb-3">Application Information</h5>
                                <table class="table table-bordered">
                                    <tr>
                                        <th style="width: 40%;">Applicant Name:</th>
                                        <td><?php echo htmlspecialchars($application['name']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Email:</th>
                                        <td><?php echo htmlspecialchars($application['email']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Phone:</th>
                                        <td><?php echo htmlspecialchars($application['phone']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Institution:</th>
                                        <td><?php echo htmlspecialchars($application['institution']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Department:</th>
                                        <td><?php echo htmlspecialchars($application['department']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Course:</th>
                                        <td><?php echo htmlspecialchars($application['course']); ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <h5 class="mb-3">Program Details</h5>
                    <table class="table table-bordered">
                        <tr>
                            <th style="width: 40%;">Start Date:</th>
                            <td><?php echo !empty($application['start_date']) ? date('F j, Y', strtotime($application['start_date'])) : 'N/A'; ?></td>
                        </tr>
                        <tr>
                            <th>End Date:</th>
                            <td><?php echo !empty($application['end_date']) ? date('F j, Y', strtotime($application['end_date'])) : 'N/A'; ?></td>
                        </tr>
                        <tr>
                            <th>Reporting Date:</th>
                            <td>
                                <?php 
                                if (!empty($application['reporting_date'])) {
                                    echo date('F j, Y', strtotime($application['reporting_date']));
                                } else {
                                    echo 'To be determined';
                                }
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Application Period:</th>
                            <td><?php echo !empty($application['application_period']) ? htmlspecialchars($application['application_period']) : 'N/A'; ?></td>
                        </tr>
                        <tr>
                            <th>Gender:</th>
                            <td><?php echo !empty($application['gender']) ? htmlspecialchars($application['gender']) : 'Not specified'; ?></td>
                        </tr>
                        <tr>
                            <th>Application Date:</th>
                            <td><?php echo date('F j, Y \a\t g:i A', strtotime($application['created_at'])); ?></td>
                        </tr>
                    </table>
                </div>
            </div>

            <?php if (!empty($application['skills'])): ?>
                <div class="mt-4">
                    <h5>Skills</h5>
                    <div class="card">
                        <div class="card-body">
                            <?php echo nl2br(htmlspecialchars($application['skills'])); ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($application['motivation'])): ?>
                <div class="mt-4">
                    <h5>Motivation</h5>
                    <div class="card">
                        <div class="card-body">
                            <?php echo nl2br(htmlspecialchars($application['motivation'])); ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($application['message'])): ?>
                <div class="mt-4">
                    <h5>Additional Message</h5>
                    <div class="card">
                        <div class="card-body">
                            <?php echo nl2br(htmlspecialchars($application['message'])); ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Update Status Modal (for admin) -->
    <?php if ($is_admin): ?>
    <div class="modal fade" id="updateStatusModal" tabindex="-1" aria-labelledby="updateStatusModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="updateStatusForm" action="update_application_status.php" method="POST">
                    <input type="hidden" name="application_id" value="<?php echo $application_id; ?>">
                    <div class="modal-header">
                        <h5 class="modal-title" id="updateStatusModalLabel">Update Application Status</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status" required>
                                <option value="pending" <?php echo $application['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="approved" <?php echo $application['status'] === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                <option value="rejected" <?php echo $application['status'] === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="admin_notes" class="form-label">Notes (Optional)</label>
                            <textarea class="form-control" id="admin_notes" name="admin_notes" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Include footer -->
    <?php include 'includes/footer.php'; ?>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Handle form submission with AJAX
        $(document).ready(function() {
            $('#updateStatusForm').on('submit', function(e) {
                e.preventDefault();
                
                $.ajax({
                    url: $(this).attr('action'),
                    type: 'POST',
                    data: $(this).serialize(),
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            location.reload();
                        } else {
                            alert(response.message || 'An error occurred');
                        }
                    },
                    error: function() {
                        alert('An error occurred while updating the status');
                    }
                });
            });
        });
    </script>
</body>
</html>
