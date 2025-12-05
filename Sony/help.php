<?php
// Start secure session
session_start();

// Include necessary files
require_once 'includes/header.php';
require_once 'db.php';

// Set page title
$page_title = "Help Center - Sony Sugar Attachment Portal";
?>

<div class="container py-5">
    <div class="row">
        <div class="col-lg-3 d-none d-lg-block">
            <!-- Sidebar Navigation -->
            <div class="sticky-top pt-3">
                <h5 class="mb-3">Help Topics</h5>
                <div class="list-group">
                    <a href="#getting-started" class="list-group-item list-group-item-action">Getting Started</a>
                    <a href="#applications" class="list-group-item list-group-item-action">Applications</a>
                    <a href="#documents" class="list-group-item list-group-item-action">Documents</a>
                    <a href="#messages" class="list-group-item list-group-item-action">Messages</a>
                    <a href="#profile" class="list-group-item list-group-item-action">Profile & Settings</a>
                    <a href="#troubleshooting" class="list-group-item list-group-item-action">Troubleshooting</a>
                    <a href="#contact" class="list-group-item list-group-item-action">Contact Support</a>
                </div>
            </div>
        </div>
        
        <div class="col-lg-9">
            <h1 class="mb-4"><i class="fas fa-question-circle me-2"></i>Help Center</h1>
            
            <!-- Search Bar -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="input-group">
                        <input type="text" class="form-control" placeholder="Search help articles...">
                        <button class="btn btn-primary" type="button">
                            <i class="fas fa-search"></i> Search
                        </button>
                    </div>
                </div>
            </div>

            <!-- Getting Started -->
            <div id="getting-started" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-play-circle me-2"></i>Getting Started</h2>
                <div class="card mb-3">
                    <div class="card-body">
                        <h5>Welcome to Sony Sugar Attachment Portal</h5>
                        <p>This portal is designed to help you manage your internship/attachment applications with Sony Sugar Company. Follow these steps to get started:</p>
                        <ol>
                            <li>Complete your profile with accurate information</li>
                            <li>Submit a new application for internship/attachment</li>
                            <li>Upload required documents</li>
                            <li>Track your application status</li>
                        </ol>
                    </div>
                </div>
            </div>

            <!-- Applications -->
            <div id="applications" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-file-alt me-2"></i>Applications</h2>
                <div class="accordion" id="applicationsAccordion">
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOne">
                                How do I submit a new application?
                            </button>
                        </h3>
                        <div id="collapseOne" class="accordion-collapse collapse show" data-bs-parent="#applicationsAccordion">
                            <div class="accordion-body">
                                <p>To submit a new application:</p>
                                <ol>
                                    <li>Log in to your account</li>
                                    <li>Click on "New Application" in the dashboard</li>
                                    <li>Fill in all required fields</li>
                                    <li>Upload any required documents</li>
                                    <li>Review your information and submit</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTwo">
                                How can I check my application status?
                            </button>
                        </h3>
                        <div id="collapseTwo" class="accordion-collapse collapse" data-bs-parent="#applicationsAccordion">
                            <div class="accordion-body">
                                <p>Your application status is displayed on your dashboard. You can also view detailed status information by clicking on the application in the "My Applications" section.</p>
                                <p>Status indicators include:</p>
                                <ul>
                                    <li><span class="badge bg-secondary">Draft</span> - Application is not yet submitted</li>
                                    <li><span class="badge bg-primary">Submitted</span> - Application is under review</li>
                                    <li><span class="badge bg-warning">In Progress</span> - Application is being processed</li>
                                    <li><span class="badge bg-success">Approved</span> - Application has been approved</li>
                                    <li><span class="badge bg-danger">Rejected</span> - Application was not approved</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Documents -->
            <div id="documents" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-file-upload me-2"></i>Documents</h2>
                <div class="card">
                    <div class="card-body">
                        <h5>Uploading Documents</h5>
                        <p>To upload documents:</p>
                        <ol>
                            <li>Go to the "Documents" section</li>
                            <li>Click "Upload New Document"</li>
                            <li>Select the file from your device</li>
                            <li>Choose the document type</li>
                            <li>Add a description (optional)</li>
                            <li>Click "Upload"</li>
                        </ol>
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle me-2"></i>
                            Accepted file types: PDF, DOC, DOCX, JPG, PNG (Max size: 5MB)
                        </div>
                    </div>
                </div>
            </div>

            <!-- Messages -->
            <div id="messages" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-envelope me-2"></i>Messages</h2>
                <div class="card">
                    <div class="card-body">
                        <h5>Using the Messaging System</h5>
                        <p>The messaging system allows you to communicate with the Sony Sugar team regarding your applications or any inquiries.</p>
                        <p><strong>To view messages:</strong> Click on the "Messages" link in the main navigation</p>
                        <p><strong>To read a message:</strong> Click on the message subject to view its contents</p>
                        <p><strong>To check for new messages:</strong> Look for the notification badge next to the Messages link</p>
                    </div>
                </div>
            </div>

            <!-- Profile & Settings -->
            <div id="profile" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-user-cog me-2"></i>Profile & Settings</h2>
                <div class="card">
                    <div class="card-body">
                        <h5>Updating Your Profile</h5>
                        <p>Keep your profile information up to date to ensure smooth processing of your applications.</p>
                        <p><strong>To update your profile:</strong></p>
                        <ol>
                            <li>Click on your name in the top-right corner</li>
                            <li>Select "Profile" from the dropdown menu</li>
                            <li>Make the necessary changes</li>
                            <li>Click "Save Changes" to update your information</li>
                        </ol>
                    </div>
                </div>
            </div>

            <!-- Troubleshooting -->
            <div id="troubleshooting" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-tools me-2"></i>Troubleshooting</h2>
                <div class="accordion" id="troubleshootingAccordion">
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#troubleOne">
                                I forgot my password
                            </button>
                        </h3>
                        <div id="troubleOne" class="accordion-collapse collapse show" data-bs-parent="#troubleshootingAccordion">
                            <div class="accordion-body">
                                <p>If you've forgotten your password:</p>
                                <ol>
                                    <li>Go to the login page</li>
                                    <li>Click on "Forgot Password"</li>
                                    <li>Enter your registered email address</li>
                                    <li>Check your email for a password reset link</li>
                                    <li>Follow the instructions to create a new password</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#troubleTwo">
                                I'm having trouble uploading documents
                            </button>
                        </h3>
                        <div id="troubleTwo" class="accordion-collapse collapse" data-bs-parent="#troubleshootingAccordion">
                            <div class="accordion-body">
                                <p>If you're experiencing issues with document uploads:</p>
                                <ul>
                                    <li>Ensure the file size is under 5MB</li>
                                    <li>Check that the file type is supported (PDF, DOC, DOCX, JPG, PNG)</li>
                                    <li>Try using a different web browser</li>
                                    <li>Check your internet connection</li>
                                    <li>If the problem persists, contact support</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact Support -->
            <div id="contact" class="mb-5">
                <h2 class="mb-3"><i class="fas fa-headset me-2"></i>Contact Support</h2>
                <div class="card">
                    <div class="card-body">
                        <h5>Need further assistance?</h5>
                        <p>Our support team is here to help you with any questions or issues you may have.</p>
                        
                        <div class="row mt-4">
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <h6><i class="fas fa-envelope me-2"></i>Email Support</h6>
                                    <p class="ms-4">support@sonysugar.co.ke</p>
                                </div>
                                
                                <div class="mb-4">
                                    <h6><i class="fas fa-phone me-2"></i>Phone Support</h6>
                                    <p class="ms-4">+254 20 123 4567</p>
                                    <p class="ms-4 text-muted">Monday - Friday, 8:00 AM - 5:00 PM EAT</p>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <h6><i class="fas fa-map-marker-alt me-2"></i>Visit Us</h6>
                                    <p class="ms-4">
                                        Sony Sugar Company<br>
                                        P.O. Box 107-40401<br>
                                        Awendo, Kenya
                                    </p>
                                </div>
                                
                                <div class="mb-4">
                                    <h6><i class="fas fa-clock me-2"></i>Office Hours</h6>
                                    <p class="ms-4">
                                        Monday - Friday: 8:00 AM - 5:00 PM<br>
                                        Saturday: 9:00 AM - 1:00 PM<br>
                                        Sunday: Closed
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle me-2"></i>
                            For the fastest response, please include your application reference number in all communications.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Back to top button -->
<button type="button" class="btn btn-primary btn-floating btn-lg rounded-circle" id="btn-back-to-top">
    <i class="fas fa-arrow-up"></i>
</button>

<style>
    /* Custom styles for help page */
    .sticky-top {
        top: 20px;
    }
    
    .accordion-button:not(.collapsed) {
        background-color: #f8f9fa;
        color: #0d6efd;
    }
    
    .accordion-button:focus {
        box-shadow: none;
        border-color: rgba(0,0,0,.125);
    }
    
    /* Back to top button */
    #btn-back-to-top {
        position: fixed;
        bottom: 20px;
        right: 20px;
        display: none;
        z-index: 99;
        width: 50px;
        height: 50px;
        padding: 0;
        justify-content: center;
        align-items: center;
    }
    
    /* Responsive adjustments */
    @media (max-width: 991.98px) {
        .sticky-top {
            position: static;
        }
    }
</style>

<script>
    // Back to top button
    const backToTopButton = document.getElementById("btn-back-to-top");
    
    // Show/hide the button based on scroll position
    window.onscroll = function() {
        if (document.body.scrollTop > 20 || document.documentElement.scrollTop > 20) {
            backToTopButton.style.display = "flex";
        } else {
            backToTopButton.style.display = "none";
        }
    };
    
    // Scroll to top when button is clicked
    backToTopButton.addEventListener("click", function() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    });
    
    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });
</script>

<?php include 'includes/footer.php'; ?>
