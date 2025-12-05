<?php
session_start();
include "db.php";

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("<div class='alert alert-danger m-4'>Invalid application ID</div>");
}

$user_id = intval($_GET['id']);

// Get application details
$sql = "SELECT u.*, a.id as application_id, a.course, a.department, a.start_date, a.end_date, 
               a.gender, a.skills, a.motivation, a.created_at as application_date
        FROM users u 
        JOIN applications a ON u.id = a.user_id 
        WHERE a.id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $_GET['id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("<div class='alert alert-warning m-4'>Application not found</div>");
}

$application = $result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Application - Sony Sugar Attachment Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #1e3c72;
            --secondary-color: #2a5298;
            --accent-color: #4a90e2;
            --light-gray: #f8f9fa;
            --border-color: #e1e4e8;
            --text-muted: #6c757d;
        }
        
        body {
            background-color: #f5f7fb;
            color: #333;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            line-height: 1.6;
        }
        
        .application-container {
            max-width: 900px;
            margin: 2rem auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 24px rgba(0, 0, 0, 0.08);
            overflow: hidden;
            border: 1px solid var(--border-color);
        }
        
        .app-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 2rem;
            text-align: center;
            position: relative;
            margin-bottom: 2rem;
        }
        
        .app-header h2 {
            margin: 0;
            font-weight: 600;
            font-size: 1.8rem;
        }
        
        .app-subheader {
            color: rgba(255, 255, 255, 0.9);
            font-size: 1rem;
            margin-top: 0.5rem;
        }
        
        .section {
            padding: 0 2rem 2rem;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid var(--border-color);
        }
        
        .section:last-child {
            border-bottom: none;
        }
        
        .section-title {
            color: var(--primary-color);
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 1.25rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid var(--accent-color);
            display: inline-block;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
        }
        
        .info-item {
            margin-bottom: 0.75rem;
        }
        
        .info-label {
            font-weight: 500;
            color: var(--text-muted);
            margin-bottom: 0.25rem;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .info-value {
            font-size: 1rem;
            color: #2c3e50;
            word-break: break-word;
        }
        
        .passport-photo {
            width: 150px;
            height: 150px;
            border-radius: 8px;
            object-fit: cover;
            border: 3px solid white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }
        
        .passport-photo:hover {
            transform: scale(1.05);
        }
        
        .document-btn {
            border-radius: 6px;
            padding: 0.5rem 1rem;
            font-weight: 500;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .btn-print {
            background-color: var(--primary-color);
            color: white;
            border: none;
            padding: 0.5rem 1.25rem;
            border-radius: 6px;
            transition: all 0.2s ease;
        }
        
        .btn-print:hover {
            background-color: #142a50;
            transform: translateY(-1px);
        }
        
        .action-buttons {
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        
        @media print {
            body {
                background: white;
                font-size: 12px;
            }
            
            .container {
                max-width: 100%;
                padding: 0;
            }
            
            .action-buttons {
                display: none;
            }
            
            .application-container {
                box-shadow: none;
                border: none;
                margin: 0;
                padding: 0;
            }
        }
        
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="action-buttons">
            <button onclick="window.print()" class="btn btn-print">
                <i class="fas fa-print me-2"></i>Print Application
            </button>
            <a href="admin_manage_safety.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to Safety Management
            </a>
        </div>

        <div class="application-container">
            <div class="app-header">
                <h2>Attachment Application</h2>
                <div class="app-subheader">
                    Submitted on: <?php echo date('F j, Y', strtotime($application['created_at'])); ?>
                    <span class="mx-2">•</span>
                    Application #<?php echo htmlspecialchars($application['application_id']); ?>
                </div>
            </div>

            <div class="section">
                <h4 class="section-title">
                    <i class="fas fa-user-circle me-2"></i>Personal Information
                </h4>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($application['name']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Email Address</div>
                        <div class="info-value"><?php echo htmlspecialchars($application['email']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Phone Number</div>
                        <div class="info-value"><?php echo !empty($application['phone']) ? htmlspecialchars($application['phone']) : 'N/A'; ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Gender</div>
                        <div class="info-value"><?php echo !empty($application['gender']) ? htmlspecialchars(ucfirst($application['gender'])) : 'N/A'; ?></div>
                    </div>
                    <?php if (!empty($application['passport'])): ?>
                    <div class="info-item">
                        <div class="info-label">Passport Photo</div>
                        <a href="uploads/passports/<?php echo htmlspecialchars($application['passport']); ?>" target="_blank" class="d-inline-block">
                            <img src="uploads/passports/<?php echo htmlspecialchars($application['passport']); ?>" 
                                 alt="Passport Photo" 
                                 class="passport-photo">
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="section">
                <h4 class="section-title">
                    <i class="fas fa-graduation-cap me-2"></i>Education Information
                </h4>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Institution</div>
                        <div class="info-value"><?php echo htmlspecialchars($application['institution']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Course</div>
                        <div class="info-value"><?php echo !empty($application['course']) ? htmlspecialchars($application['course']) : 'N/A'; ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Department</div>
                        <div class="info-value"><?php echo !empty($application['department']) ? htmlspecialchars($application['department']) : 'N/A'; ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Attachment Period</div>
                        <div class="info-value">
                            <?php 
                            if (!empty($application['start_date']) && !empty($application['end_date'])) {
                                echo date('M j, Y', strtotime($application['start_date'])) . ' to ' . date('M j, Y', strtotime($application['end_date']));
                            } else {
                                echo 'N/A';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($application['skills']) || !empty($application['motivation'])): ?>
            <div class="section">
                <h4 class="section-title">
                    <i class="fas fa-info-circle me-2"></i>Additional Information
                </h4>
                <div class="info-grid">
                    <?php if (!empty($application['skills'])): ?>
                    <div class="info-item">
                        <div class="info-label">Skills & Competencies</div>
                        <div class="info-value"><?php echo nl2br(htmlspecialchars($application['skills'])); ?></div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($application['motivation'])): ?>
                    <div class="info-item">
                        <div class="info-label">Motivation for Sony Sugar</div>
                        <div class="info-value"><?php echo nl2br(htmlspecialchars($application['motivation'])); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($application['resume_path'])): ?>
            <div class="section">
                <h4 class="section-title">
                    <i class="fas fa-paperclip me-2"></i>Attachments
                </h4>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?php echo htmlspecialchars($application['resume_path']); ?>" 
                       class="document-btn btn btn-outline-primary" 
                       target="_blank">
                        <i class="fas fa-file-pdf"></i> View Resume
                    </a>
                    <?php if (!empty($application['transcript_path'])): ?>
                    <a href="<?php echo htmlspecialchars($application['transcript_path']); ?>" 
                       class="document-btn btn btn-outline-secondary" 
                       target="_blank">
                        <i class="fas fa-file-alt"></i> View Transcript
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="p-4 text-center text-muted border-top">
                <small>Application submitted through Sony Sugar Attachment Portal</small>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add print-specific functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Add print-specific styles
            const style = document.createElement('style');
            style.textContent = `
                @media print {
                    @page { margin: 0.5cm; }
                    body { 
                        font-size: 11pt !important; 
                        line-height: 1.4 !important;
                    }
                    .info-grid {
                        grid-template-columns: 1fr 1fr !important;
                    }
                    .section {
                        page-break-inside: avoid;
                    }
                }
            `;
            document.head.appendChild(style);
        });
    </script>
</body>
</html>
