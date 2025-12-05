<?php
session_start();
require_once 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

// Get application ID from URL
$app_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$debug = isset($_GET['debug']) ? true : false;

if (!$app_id) {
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
        die("Application not found or access denied");
    }
    
    $application = $result->fetch_assoc();
    $stmt->close();
    
    // Check if application is approved
    if (strtolower($application['status']) !== 'approved') {
        die("This application is not approved. Only approved applications can generate confirmation letters.");
    }
    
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
        margin: 0;
    }

    html, body {
        margin: 0;
        padding: 0;
        height: 100%;
        background-color: #fff89a !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
        font-family: 'Inter', sans-serif;
        font-size: 10pt;
        line-height: 1.45;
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
        max-width: 760px;
        margin: 0 auto;
        background-color: #fff89a;
        padding: 10px 15px;
        font-size: 8.5pt;
        line-height: 1.25;
        border: 1px solid #ccc;
        min-height: 100vh;
        box-sizing: border-box;
    }

    .header {
        text-align: center;
        margin-bottom: 8px;
    }

    .logo {
        max-width: 65px;
        height: auto;
        margin-bottom: 4px;
    }

    .company-name {
        font-size: 14px;
        font-weight: bold;
        color: #003366;
        margin-bottom: 2px;
    }

    .company-address {
        font-size: 9px;
        color: #333;
    }

    .date {
        text-align: right;
        font-size: 9px;
        margin-bottom: 5px;
    }

    .recipient {
        font-size: 9px;
        margin-bottom: 8px;
    }

    .subject {
        text-align: center;
        font-size: 10.5px;
        font-weight: bold;
        margin-bottom: 8px;
        text-transform: uppercase;
    }

    .content p {
        text-align: justify;
        margin-bottom: 4px;
    }

    ul li {
        margin-bottom: 2px;
    }

    .signature {
        margin-top: 10px;
    }

    .signature-line {
        border-bottom: 1px solid #000;
        width: 150px;
        margin-bottom: 2px;
    }

    .signature-name {
        font-weight: bold;
        font-size: 9.5px;
        margin-bottom: 2px;
    }

    .signature-title {
        font-size: 9px;
        color: #333;
    }

    .print-btn {
        background: #003366;
        color: white;
        border: none;
        padding: 5px 10px;
        border-radius: 3px;
        cursor: pointer;
        font-size: 10px;
        margin: 8px 4px;
    }

    .print-btn:hover {
        background: #001f4d;
    }


    
</style>
    </head>
    <body>
        
        
        <div class="no-print action-buttons">
            <button class="print-btn" onclick="window.print()">
                🖨️ Print Confirmation Letter
            </button>
            <button class="print-btn" onclick="window.close()">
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