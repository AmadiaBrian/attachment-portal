<?php
session_start();
require_once 'db.php';
require_once __DIR__ . '/logger.php';
app_log_request_start('generate_intern_confirmation.php');

// Check if user is logged in
if (!isset($_SESSION['user'])) {
	header("Location: login.php");
	exit();
}

// Get application ID from URL
$app_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$debug = isset($_GET['debug']) ? true : false;

if (!$app_id) {
	app_log_event('letters', 'invalid_intern_app_id', ['id' => $_GET['id'] ?? null], 'WARN');
	die("Invalid application ID");
}

try {
	// Fetch internship application details with user information
	$stmt = $conn->prepare("
		SELECT 
			ia.id as app_id,
			ia.course,
			ia.department,
			ia.start_date,
			ia.end_date,
			ia.status,
			ia.attachment_pdf,
			u.name,
			u.email,
			u.institution,
			u.phone
		FROM internship_applications ia
		JOIN users u ON ia.user_id = u.id
		WHERE ia.id = ? AND ia.user_id = ?
	");
	
	$stmt->bind_param("ii", $app_id, $_SESSION['user']);
	$stmt->execute();
	$result = $stmt->get_result();
	
	if (!$result || $result->num_rows === 0) {
		app_log_event('letters', 'intern_app_not_found_or_denied', ['id' => $app_id, 'user_id' => $_SESSION['user']], 'WARN');
		die("Internship application not found or access denied");
	}
	
	$application = $result->fetch_assoc();
	$stmt->close();
	
	// Check if application is approved
	if (strtolower($application['status']) !== 'approved') {
		app_log_event('letters', 'intern_not_approved', ['id' => $app_id, 'status' => $application['status']], 'WARN');
		die("This internship application is not approved. Only approved applications can generate confirmation letters.");
	}
	
	app_log_event('letters', 'intern_generate_start', ['id' => $app_id]);
	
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
	<title>Internship Confirmation Letter - <?= htmlspecialchars($application['name']) ?></title>
	 
</head>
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


    <body>
        <div class="no-print" style="text-align: center; padding: 5px 0;">
            <button class="print-btn" onclick="window.print()" style="font-size: 9px; padding: 3px 8px;">
                🖨️ Print
            </button>
            <button class="print-btn" onclick="window.close()" style="font-size: 9px; padding: 3px 8px;">
                ❌ Close
            </button>
        </div>
        
        <div class="letter-container">
            <div class="header">
                <img src="sony logo.png" alt="Sony Sugar Company Logo" class="logo">
                <div class="company-name">SONY SUGAR COMPANY LIMITED</div>
                <div class="company-address">
                    P.O. Box 21-40100<br>
                    Awendo, Kenya<br>
                    Tel: +254 20 1234567 | Email: info@sonysugar.co.ke
                </div>
            </div>
            
            <div class="date">
                <?= date('F j, Y') ?>
            </div>
            
            <div class="recipient">
                <strong><?= htmlspecialchars($application['name']) ?></strong><br>
                <?= htmlspecialchars($application['institution']) ?><br>
                <?= htmlspecialchars($application['email']) ?><br>
                <?= htmlspecialchars($application['phone']) ?>
            </div>
            
            <div class="subject">
                CONFIRMATION LETTER FOR INTERNSHIP PROGRAM
            </div>
            
            <div class="content">
                <p>Dear <?= htmlspecialchars($application['name']) ?>,</p>
                
                <p>We are pleased to confirm that your application for internship at Sony Sugar Company Limited has been <strong>APPROVED</strong>.</p>
                
                <p><strong>Internship Details:</strong></p>
                <ul>
                    <li><strong>Course/Field:</strong> <?= htmlspecialchars($application['course']) ?></li>
                    <li><strong>Department:</strong> <?= htmlspecialchars($application['department']) ?></li>
                    <li><strong>Start Date:</strong> <?= date('F j, Y', strtotime($application['start_date'])) ?></li>
                    <li><strong>End Date:</strong> <?= date('F j, Y', strtotime($application['end_date'])) ?></li>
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
                <p>Please report to the Human Resource Department on your start date at 8:00 AM. You will be briefed on company policies, safety procedures, and assigned to your respective department for the internship period.</p>
                
                <p><strong>Internship Program Details:</strong></p>
                <ul>
                    <li>Duration: <?= date('F j', strtotime($application['start_date'])) ?> - <?= date('F j, Y', strtotime($application['end_date'])) ?></li>
                    <li>Working hours: 8:00 AM - 5:00 PM (Monday - Friday)</li>
                    <li>Dress code: Business casual or smart casual</li>
                    <li>Lunch will be provided at the company cafeteria</li>
                    <li>Transport to and from the company is your responsibility</li>
                </ul>
                
                <p><strong>What to Expect:</strong></p>
                <ul>
                    <li>Hands-on experience in your field of study</li>
                    <li>Mentorship from experienced professionals</li>
                    <li>Exposure to real-world industry practices</li>
                    <li>Networking opportunities</li>
                    <li>Certificate of completion upon successful internship</li>
                </ul>
                
                <p>We look forward to having you as part of our team and hope this internship will be a valuable learning experience for your future career.</p>
                
                <p>If you have any questions or need clarification, please do not hesitate to contact the HR Department.</p>
                
                <p>Best regards,</p>
            </div>
            
            <div class="signature">
                <div class="signature-line"></div>
                <div class="signature-name">Gordon Opondo</div>
                <div class="signature-title">Human Resource Manager</div>
                <div class="signature-title">Sony Sugar Company Limited</div>
            </div>
        </div>
        
        <script>
            // Auto-print when page loads (optional)
            // window.onload = function() { window.print(); }
        </script>
    </body>
    </html>
    <?php
    
} catch (Exception $e) {
    error_log("Error generating internship confirmation letter: " . $e->getMessage());
    die("An error occurred while generating the confirmation letter. Please try again later.");
}

$conn->close();
?> 