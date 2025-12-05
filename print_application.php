<?php
session_start();
require_once 'db.php';

// Check if application ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('Invalid application ID');
}

$app_id = (int)$_GET['id'];
$user_id = isset($_SESSION['user']) ? (int)$_SESSION['user'] : 0;

// Fetch application details
$stmt = $conn->prepare("
    SELECT a.*, 
           s.name as supervisor_name,
           u.name, u.email, u.phone, u.institution, u.role
    FROM applications a
    LEFT JOIN supervisors s ON a.supervisor_id = s.id
    LEFT JOIN users u ON a.user_id = u.id
    WHERE a.id = ? AND a.user_id = ?
");

$stmt->bind_param("ii", $app_id, $user_id);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$app) {
    die('Application not found or access denied');
}

// Function to format date
function formatDate($dateString) {
    if (empty($dateString) || $dateString === '0000-00-00') return 'N/A';
    return date('F j, Y', strtotime($dateString));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Application - Sony Sugar</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        .print-header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #0057a4;
            padding-bottom: 10px;
        }
        .print-section {
            margin-bottom: 25px;
            page-break-inside: avoid;
        }
        .print-section h4 {
            color: #0057a4;
            border-bottom: 1px solid #eee;
            padding-bottom: 5px;
            margin-bottom: 15px;
        }
        .print-row {
            display: flex;
            margin-bottom: 8px;
        }
        .print-label {
            font-weight: bold;
            width: 40%;
            min-width: 150px;
        }
        .print-value {
            width: 60%;
        }
        .print-signature {
            margin-top: 50px;
            text-align: right;
        }
        .print-signature-line {
            display: inline-block;
            width: 200px;
            border-top: 1px solid #000;
            margin-top: 50px;
            padding-top: 5px;
            text-align: center;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                padding: 0;
            }
            .print-section {
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body onload="window.print();">
    <div class="print-header">
        <h2>Sony Sugar Company Limited</h2>
        <h3>Attachment/Internship Application</h3>
        <p>Application ID: #<?php echo htmlspecialchars($app['id']); ?></p>
    </div>
    
    <div class="print-section">
        <h4>Personal Information</h4>
        <div class="print-row">
            <div class="print-label">Full Name:</div>
            <div class="print-value"><?php echo htmlspecialchars($app['name']); ?></div>
        </div>
        <div class="print-row">
            <div class="print-label">Email:</div>
            <div class="print-value"><?php echo htmlspecialchars($app['email']); ?></div>
        </div>
        <div class="print-row">
            <div class="print-label">Phone:</div>
            <div class="print-value"><?php echo htmlspecialchars($app['phone']); ?></div>
        </div>
        <div class="print-row">
            <div class="print-label">Institution:</div>
            <div class="print-value"><?php echo htmlspecialchars($app['institution']); ?></div>
        </div>
    </div>
    
    <div class="print-section">
        <h4>Application Details</h4>
        <div class="print-row">
            <div class="print-label">Application Type:</div>
            <div class="print-value"><?php echo ucfirst(htmlspecialchars($app['role'])); ?></div>
        </div>
        <div class="print-row">
            <div class="print-label">Department:</div>
            <div class="print-value"><?php echo htmlspecialchars($app['department']); ?></div>
        </div>
        <div class="print-row">
            <div class="print-label">Course/Program:</div>
            <div class="print-value"><?php echo htmlspecialchars($app['course']); ?></div>
        </div>
        <div class="print-row">
            <div class="print-label">Start Date:</div>
            <div class="print-value"><?php echo formatDate($app['start_date']); ?></div>
        </div>
        <div class="print-row">
            <div class="print-label">End Date:</div>
            <div class="print-value"><?php echo formatDate($app['end_date']); ?></div>
        </div>
        <div class="print-row">
            <div class="print-label">Status:</div>
            <div class="print-value"><?php echo ucfirst(htmlspecialchars($app['status'])); ?></div>
        </div>
    </div>
    
    <div class="print-section">
        <h4>Supervisor Details</h4>
        <div class="print-row">
            <div class="print-label">Supervisor:</div>
            <div class="print-value"><?php echo !empty($app['supervisor_name']) ? htmlspecialchars($app['supervisor_name']) : 'Not assigned'; ?></div>
        </div>
    </div>
    
    <div class="print-section">
        <div class="print-row">
            <div class="print-label">Application Date:</div>
            <div class="print-value"><?php echo formatDate($app['created_at']); ?></div>
        </div>
    </div>
    
    <div class="print-signature">
        <div class="print-signature-line">
            Applicant's Signature
        </div>
    </div>
    
    <div class="no-print" style="margin-top: 30px; text-align: center;">
        <button onclick="window.print();" class="btn btn-primary">Print</button>
        <button onclick="window.close();" class="btn btn-secondary">Close</button>
    </div>
</body>
</html>
