<?php
// Start session and include necessary files
session_start();
require_once __DIR__ . '/../db.php';

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit();
}

// Get application ID from URL
$application_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($application_id <= 0) {
    header("Location: ../dashbord");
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
    header("Location: ../dashbord");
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
$header_path = __DIR__ . '/../includes/header.php';
if (file_exists($header_path)) {
    require_once $header_path;
} else {
    error_log("Header file not found at: " . $header_path);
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
            <a href="../dashbord" class="btn btn-outline-secondary">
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
                    
                    <a href="update_profile.php" class="btn btn-sm btn-outline-secondary me-2">
                        <i class="fas fa-user-edit me-1"></i> Update Profile
                    </a>
                    <?php if (!empty($application['document_path'])): ?>
                        <?php 
                        $doc_path = '../uploads/' . basename($application['document_path']);
                        if (file_exists($doc_path)): 
                        ?>
                           
                            <a href="../uploads/<?php echo basename($application['document_path']); ?>" 
                               class="btn btn-sm btn-outline-primary me-2"
                               download
                               title="Download Document">
                                <i class="fas fa-download me-1"></i> Download
                            </a>
                        <?php endif; ?>
                        <button class="btn btn-sm btn-outline-warning" 
                                data-bs-toggle="modal" 
                                data-bs-target="#updateDocumentModal"
                                data-document="<?php echo !empty($application['document_path']) ? '../uploads/' . basename($application['document_path']) : ''; ?>"
                                title="Update Document">
                            <i class="fas fa-file-pdf me-1"></i> View Document
                        </button>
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
                        
                        // Check if the passport file exists in the database
                        if (!empty($application['passport'])) {
                            // Get just the filename from the path
                            $passportFile = basename($application['passport']);
                            
                            // Define the relative path from the dashboard directory
                            $uploadDir = '../uploads/passports/';
                            $passportPath = $uploadDir . $passportFile;
                            
                            // Check if file exists using absolute path
                            $absolutePath = __DIR__ . '/../uploads/passports/' . $passportFile;
                            $passportExists = file_exists($absolutePath);
                            
                            // If file exists, use the relative path for the image src
                            if ($passportExists) {
                                $passportPath = $uploadDir . $passportFile;
                            }
                        }
                        
                        // Set the final image source
                        $imgSrc = $passportExists ? $passportPath : 'assets/images/default-avatar.png';
                        ?>
                        <div class="passport-photo-container mb-4">
                            <div class="passport-photo-wrapper" style="
                                width: 200px;
                                height: 200px;
                                margin: 0 auto 15px;
                                padding: 5px;
                                background: #fff;
                                border: 1px solid #e0e0e0;
                                border-radius: 50%;
                                box-shadow: 0 4px 15px rgba(0,0,0,0.1);
                                position: relative;
                                overflow: hidden;
                            ">
                                <?php if ($passportExists): ?>
                                    <img src="<?php echo htmlspecialchars($imgSrc); ?>" 
                                         alt="Passport Photo" 
                                         style="
                                             width: 100%;
                                             height: 100%;
                                             object-fit: cover;
                                             border-radius: 50%;
                                             border: 3px solid #fff;
                                             box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                                         ">
                                    <div class="passport-overlay" style="
                                        position: absolute;
                                        top: 0;
                                        left: 0;
                                        right: 0;
                                        bottom: 0;
                                        background: linear-gradient(to bottom, rgba(0,0,0,0.1) 0%, rgba(0,0,0,0.3) 100%);
                                        opacity: 0.5;
                                        transition: all 0.3s ease;
                                    "></div>
                                <?php else: ?>
                                    <div class="d-flex flex-column align-items-center justify-content-center h-100 bg-light" style="border-radius: 50%;">
                                        <div class="text-center text-muted">
                                            <i class="fas fa-user-circle" style="font-size: 5rem; opacity: 0.3;"></i>
                                            <p class="mt-2 mb-0 small">No photo</p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if ($passportExists && $is_admin): ?>
                            <div class="text-center mt-3">
                                <a href="<?php echo htmlspecialchars($imgSrc); ?>" 
                                   class="btn btn-sm btn-primary rounded-pill" 
                                   target="_blank" 
                                   download
                                   style="min-width: 120px; padding: 0.25rem 1rem;">
                                    <i class="fas fa-download me-1"></i> Download
                                </a>
                            </div>
                            <?php endif; ?>
                        </div>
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

    <!-- Document View Modal -->
    <div class="modal fade" id="documentModal" tabindex="-1" aria-labelledby="documentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="documentModalLabel">Document Viewer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <iframe id="documentViewer" style="width: 100%; height: 80vh; border: none;"></iframe>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <a href="#" id="downloadDocument" class="btn btn-primary">
                        <i class="fas fa-download me-1"></i> Download
                    </a>
                </div>
            </div>
        </div>
    </div>

    

    <!-- Include footer -->
    <?php 
    $footer_path = __DIR__ . '/../includes/footer.php';
    if (file_exists($footer_path)) {
        include $footer_path;
    } else {
        error_log("Footer file not found at: " . $footer_path);
    }
    ?>

    <!-- Document Update Modal -->
    <div class="modal fade" id="updateDocumentModal" tabindex="-1" aria-labelledby="updateDocumentModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="documentForm" action="update_document.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="application_id" value="<?php echo $application_id; ?>">
                    <div class="modal-header">
                        <h5 class="modal-title" id="updateDocumentModalLabel">View Application Document</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- Current Document Preview -->
                        <div class="mb-4">
                            <h6>Current Document:</h6>
                            <div class="card
                                <div class="card-body p-2">
                                    <div id="currentDocumentPreview" class="text-center">
                                        <i class="fas fa-file-pdf fa-3x text-danger mb-2"></i>
                                        <p class="mb-0">Loading document preview...</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                      
                        
                        
                          <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                       
                    </div>
                    </div>
                  
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Handle document modal show event
        document.getElementById('documentModal').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const documentPath = button.getAttribute('data-document');
            const iframe = this.querySelector('#documentViewer');
            const downloadLink = this.querySelector('#downloadDocument');
            
            // Set iframe source to the document
            iframe.src = documentPath;
            // Set download link
            downloadLink.href = documentPath;
            downloadLink.setAttribute('download', '');
        });

        // Reset iframe source when modal is hidden
        document.getElementById('documentModal').addEventListener('hidden.bs.modal', function () {
            const iframe = this.querySelector('#documentViewer');
            iframe.src = '';
        });

        // Show current document in modal
        document.getElementById('updateDocumentModal').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const documentPath = button.getAttribute('data-document');
            const previewContainer = this.querySelector('#currentDocumentPreview');
            
            if (documentPath) {
                // Create object URL for the PDF
                const pdfUrl = documentPath + '#toolbar=0&navpanes=0&scrollbar=0&view=FitH';
                previewContainer.innerHTML = `
                    <iframe src="${pdfUrl}" style="width: 100%; height: 400px; border: none;"></iframe>
                    <div class="mt-2">
                        <a href="${documentPath}" class="btn btn-sm btn-outline-primary" download>
                            <i class="fas fa-download me-1"></i> Download Current Document
                        </a>
                    </div>
                `;
            } else {
                previewContainer.innerHTML = '<p class="text-muted">No document currently uploaded.</p>';
            }
            
            // Reset new document preview
            document.getElementById('newDocumentPreviewContainer').style.display = 'none';
        });
        
        // Preview new document when selected
        document.getElementById('document')?.addEventListener('change', function(e) {
            const file = this.files[0];
            const previewContainer = document.getElementById('newDocumentPreview');
            const previewParent = document.getElementById('newDocumentPreviewContainer');
            
            if (file) {
                if (file.type === 'application/pdf') {
                    const fileUrl = URL.createObjectURL(file);
                    previewContainer.innerHTML = `
                        <iframe src="${fileUrl}#toolbar=0&navpanes=0&scrollbar=0&view=FitH" style="width: 100%; height: 400px; border: none;"></iframe>
                        <div class="mt-2">
                            <span class="text-muted">${file.name}</span>
                        </div>
                    `;
                    previewParent.style.display = 'block';
                } else {
                    previewContainer.innerHTML = '<div class="alert alert-warning mb-0">Please select a PDF file</div>';
                    previewParent.style.display = 'block';
                    this.value = ''; // Clear the file input
                }
            } else {
                previewParent.style.display = 'none';
            }
        });

        // Handle document form submission
        document.getElementById('documentForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalBtnText = submitBtn.innerHTML;
            
            // Show loading state
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Uploading...';
            
            fetch('update_document.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show success message
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-success alert-dismissible fade show';
                    alert.role = 'alert';
                    alert.innerHTML = `
                        <i class="fas fa-check-circle me-2"></i>
                        ${data.message}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    `;
                    
                    // Insert alert at the top of the main content
                    document.querySelector('.container.py-4').insertBefore(alert, document.querySelector('.container.py-4').firstChild);
                    
                    // Close the modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('updateDocumentModal'));
                    modal.hide();
                    
                    // Reload the page after a short delay
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    // Show error message
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-danger alert-dismissible fade show';
                    alert.role = 'alert';
                    alert.innerHTML = `
                        <i class="fas fa-exclamation-circle me-2"></i>
                        ${data.message || 'Failed to update document. Please try again.'}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    `;
                    
                    // Insert alert at the top of the modal
                    document.querySelector('#updateDocumentModal .modal-body').insertBefore(alert, document.querySelector('#updateDocumentModal .modal-body').firstChild);
                    
                    // Re-enable the submit button
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnText;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while uploading the document. Please try again.');
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnText;
            });
        });

        // Update file input label when a file is selected
        document.getElementById('document')?.addEventListener('change', function(e) {
            const fileName = e.target.files[0] ? e.target.files[0].name : 'Choose file...';
            document.getElementById('fileLabel').textContent = fileName;
        });

        // Update file input label when a file is selected
        document.getElementById('document')?.addEventListener('change', function(e) {
            const fileName = e.target.files[0] ? e.target.files[0].name : 'Choose file...';
            document.getElementById('fileLabel').textContent = fileName;
        });

        // Handle status update form submission with AJAX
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

            // Handle document form submission with AJAX
            $('#documentForm').on('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                const submitBtn = $(this).find('button[type="submit"]');
                const originalBtnText = submitBtn.html();
                
                // Show loading state
                submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Uploading...');
                
                $.ajax({
                    url: $(this).attr('action'),
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            // Show success message
                            const alert = $('<div class="alert alert-success alert-dismissible fade show" role="alert">' +
                                '<i class="fas fa-check-circle me-2"></i>' + response.message +
                                '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
                                '</div>');
                            
                            // Insert alert at the top of the main content
                            $('.container.py-4').prepend(alert);
                            
                            // Close the modal
                            const modal = bootstrap.Modal.getInstance(document.getElementById('updateDocumentModal'));
                            modal.hide();
                            
                            // Reload the page after a short delay
                            setTimeout(() => {
                                location.reload();
                            }, 1500);
                        } else {
                            // Show error message
                            const alert = $('<div class="alert alert-danger alert-dismissible fade show" role="alert">' +
                                '<i class="fas fa-exclamation-circle me-2"></i>' + 
                                (response.message || 'Failed to update document. Please try again.') +
                                '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
                                '</div>');
                            
                            // Insert alert at the top of the modal
                            $('#updateDocumentModal .modal-body').prepend(alert);
                            
                            // Re-enable the submit button
                            submitBtn.prop('disabled', false).html(originalBtnText);
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Error:', error);
                        alert('An error occurred while uploading the document. Please try again.');
                        submitBtn.prop('disabled', false).html(originalBtnText);
                    }
                });
            });
        });
    </script>
</body>
</html>
