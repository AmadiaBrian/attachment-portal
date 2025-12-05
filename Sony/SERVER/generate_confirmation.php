<?php
session_start();
require_once 'db.php';
require_once __DIR__ . '/logger.php';
app_log_request_start('generate_confirmation.php');

// Check if user is logged in
if (!isset($_SESSION['user'])) {
	header("Location: login.php");
	exit();
}

// Get application ID from URL
$app_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$debug = isset($_GET['debug']) ? true : false;

if (!$app_id) {
	app_log_event('letters', 'invalid_app_id', ['id' => $_GET['id'] ?? null], 'WARN');
	die("Invalid application ID");
}

try {
	// Fetch application details with user information
	$stmt = $conn->prepare("
		SELECT 
			a.id as app_id,
			a.course,
			a.department,
			a.start_date,
			a.end_date,
			a.status,
			a.message,
			u.name,
			u.email,
			u.institution,
			u.phone
		FROM applications a
		JOIN users u ON a.user_id = u.id
		WHERE a.id = ? AND a.user_id = ?
	");
	
	$stmt->bind_param("ii", $app_id, $_SESSION['user']);
	$stmt->execute();
	$result = $stmt->get_result();
	
	if (!$result || $result->num_rows === 0) {
		app_log_event('letters', 'app_not_found_or_denied', ['id' => $app_id, 'user_id' => $_SESSION['user']], 'WARN');
		die("Application not found or access denied");
	}
	
	$application = $result->fetch_assoc();
	$stmt->close();
	
	// Check if application is approved
	if (strtolower($application['status']) !== 'approved') {
		app_log_event('letters', 'not_approved', ['id' => $app_id, 'status' => $application['status']], 'WARN');
		die("This application is not approved. Only approved applications can generate confirmation letters.");
	}
	
	app_log_event('letters', 'generate_start', ['id' => $app_id]);
	
	// Debug output if requested
	if ($debug) {
		echo "<h2>Debug Information</h2>";
		echo "<pre>";
		print_r($application);
		echo "</pre>";
		echo "<hr>";
	}
	
	// Generate HTML for PDF printing
	?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Confirmation Letter - <?= htmlspecialchars($application['name']) ?></title>
	<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
	<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

	 <style>
  @media print {
    @page {
        size: A4 portrait;
        margin: 5mm 3mm;
    }

    html, body {
        margin: 0;
        padding: 0;
        width: 100%;
        height: 100%;
        background-color: #fff89a !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
        font-family: Arial, sans-serif;
        font-size: 9pt;
        line-height: 1.3;
    }

    .no-print {
        display: none !important;
    }

    body {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .letter-container {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 20px 25px 50px 25px !important;
        background-color: #fff89a !important;
        box-shadow: none;
        border: none;
        font-family: 'Inter', sans-serif;
    }

    .header,
    .subject,
    .signature-name {
        font-family: 'Playfair Display', serif;
    }

    .company-name {
        font-size: 16px;
        font-weight: 700;
    }

    .subject {
        font-size: 11pt;
        font-weight: 600;
        margin-bottom: 10px;
        text-transform: uppercase;
    }

    .content p, ul li {
        font-size: 10pt;
        margin-bottom: 6px;
    }

    .signature {
        margin-top: 30px;
        font-size: 9pt;
    }
}


    body {
        font-family: "Georgia", "Times New Roman", serif;
        background-color: white;
        margin: 0;
        padding: 0;
        color: #222;
    }

    .letter-container {
        width: 100%;
        margin: 0 auto;
        background-color: #fff89a;
        padding: 5px 8px;
        font-size: 8pt;
        line-height: 1.2;
        border: none;
        min-height: auto;
        box-sizing: border-box;
        page-break-inside: avoid;
    }

    .header {
        text-align: center;
        margin-bottom: 4px;
    }

    .logo {
        max-width: 50px;
        height: auto;
        margin-bottom: 2px;
    }

    .company-name {
        font-size: 11px;
        font-weight: bold;
        color: #003366;
        margin-bottom: 1px;
    }

    .company-address {
        font-size: 7px;
        color: #333;
        line-height: 1.1;
    }

    .date {
        text-align: right;
        font-size: 7px;
        margin-bottom: 3px;
    }

    .recipient {
        font-size: 8px;
        margin-bottom: 4px;
    }

    .subject {
        text-align: center;
        font-size: 9px;
        font-weight: bold;
        margin: 3px 0;
        text-transform: uppercase;
    }

    .content p {
        text-align: left;
        margin: 2px 0;
        text-align: justify;
        text-justify: inter-word;
    }

    ul {
        margin: 3px 0;
        padding-left: 15px;
    }
    ul li {
        margin-bottom: 1px;
        font-size: 7.5px;
    }

    .signature {
        margin-top: 5px;
    }

    .signature-line {
        border-bottom: 1px solid #000;
        width: 100px;
        margin-bottom: 1px;
    }

    .signature-name {
        font-weight: bold;
        font-size: 8px;
        margin-bottom: 1px;
    }

    .signature-title {
        font-size: 7px;
        color: #333;
        line-height: 1.1;
    }

    .print-btn {
        background: #003366;
        color: white;
        border: none;
        padding: 3px 6px;
        border-radius: 2px;
        cursor: pointer;
        font-size: 8px;
        margin: 4px 2px;
    }

    .print-btn:hover {
        background: #001f4d;
    }


    
</style>
    </head>
    <body>
        
        
        <div class="no-print action-buttons" style="text-align: center; padding: 5px 0;">
            <button class="print-btn" onclick="window.print()" style="font-size: 9px; padding: 3px 8px;">
                🖨️ Print
            </button>
            <button class="print-btn" onclick="window.close()" style="font-size: 9px; padding: 3px 8px;">
                ❌ Close
            </button>
        </div>
        
        <div class="letter-container">
            <div class="decorative-corner top-left"></div>
            <div class="decorative-corner top-right"></div>
            <div class="decorative-corner bottom-left"></div>
            <div class="decorative-corner bottom-right"></div>
            
            <div class="header">
                <img src="sony logo.png" alt="Sony Sugar Company Logo" class="logo">
                <div class="company-name">SONY SUGAR COMPANY LIMITED</div>
                <div class="company-address">
                    <strong>Head Office:</strong><br>
                    P.O. Box 21-40100, Awendo, Kenya<br>
                    <strong>Tel:</strong> +254 20 1234567 | <strong>Email:</strong> info@sonysugar.co.ke<br>
                    <strong>Website:</strong> www.sonysugar.co.ke
                </div>
            </div>
            
            <div class="date">
                <strong>Date:</strong> <?= date('F j, Y') ?>
            </div>
            
            <div class="recipient">
                <strong><?= htmlspecialchars($application['name']) ?></strong>
                <div class="recipient-info">
                    <?= htmlspecialchars($application['institution']) ?><br>
                    <?= htmlspecialchars($application['email']) ?><br>
                    <?= htmlspecialchars($application['phone']) ?>
                </div>
            </div>
            
            <div class="subject">
                CONFIRMATION LETTER FOR INDUSTRIAL ATTACHMENT
            </div>
            
            <div class="content">
                <p>Dear <strong><?= htmlspecialchars($application['name']) ?></strong>,</p>
                
                <p>We are pleased to confirm that your application for industrial attachment at Sony Sugar Company Limited has been <strong>APPROVED</strong>. This letter serves as official confirmation of your acceptance into our industrial attachment program.</p>
                
                <p><strong>Attachment Details:</strong></p>
                <ul>
                    <li><strong>Course:</strong> <?= htmlspecialchars($application['course']) ?></li>
                    <li><strong>Department:</strong> <?= htmlspecialchars($application['department']) ?></li>
                    <li><strong>Start Date:</strong> <?= date('F j, Y', strtotime($application['start_date'])) ?></li>
                    <li><strong>End Date:</strong> <?= date('F j, Y', strtotime($application['end_date'])) ?></li>
                    <li><strong>Duration:</strong> <?= date_diff(date_create($application['start_date']), date_create($application['end_date']))->format('%a days') ?></li>
                </ul>
                
                <p><strong>Required Documents for Reporting:</strong></p>
                <ul>
                    <li>Two (2) copies of your National Identification Card</li>
                    <li>Four (4) copies of NITA form stamped and signed by your institution</li>
                    <li>One (1) copy of Insurance Letter</li>
                    <li>Original and copy of your academic transcripts</li>
                    <li>Letter of introduction from your institution</li>
                </ul>
                
                <p><strong>Reporting Instructions:</strong></p>
                <p>Please report to the Human Resource Department on your start date at 8:00 AM. You will be briefed on company policies, safety procedures, and assigned to your respective department. Please arrive 15 minutes early for registration and orientation.</p>
                
                <p><strong>Important Notes:</strong></p>
                <ul>
                    <li>Dress code: Business casual or smart casual (no jeans, t-shirts, or open shoes)</li>
                    <li>Bring your own writing materials and notebook</li>
                    <li>Lunch will be provided at the company cafeteria</li>
                    <li>Transport to and from the company is your responsibility</li>
                    <li>Working hours: 8:00 AM - 5:00 PM (Monday - Friday)</li>
                    <li>Attendance will be monitored and reported to your institution</li>
                </ul>
                
                <p>We look forward to having you as part of our team and hope this attachment will be a valuable learning experience for your future career. Our experienced staff will provide mentorship and guidance throughout your attachment period.</p>
                
                <p>If you have any questions or need clarification, please do not hesitate to contact the HR Department at the above contact details.</p>
                
                <p>Best regards,</p>
            </div>
            
            <div class="signature">
                <div class="signature-line"></div>
                <div class="signature-name">Gordon Opondo</div>
                <div class="signature-title">Human Resource Manager</div>
                <div class="signature-title">Sony Sugar Company Limited</div>
                <div class="signature-title">Tel: +254 20 1234567 | Email: hr@sonysugar.co.ke</div>
            </div>
        </div>
        
        <script>
            // Auto-print when page loads (optional)
            // window.onload = function() { window.print(); }
            
            // Add smooth scrolling
            document.addEventListener('DOMContentLoaded', function() {
                // Add any additional JavaScript here
            });
        </script>
    </body>
    </html>
    <?php
    
} catch (Exception $e) {
    error_log("Error generating confirmation letter: " . $e->getMessage());
    die("An error occurred while generating the confirmation letter. Please try again later.");
}

$conn->close();
?> 