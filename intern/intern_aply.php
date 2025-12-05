<?php
session_start();
session_regenerate_id(true);

require_once __DIR__ . '/../logger.php';
app_log_request_start('intern_aply.php');

require_once '../db.php';
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['user'])) {
    app_log_event('auth', 'unauthorized_internship_attempt', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user'];
$phone = '';
$passport = '';
$email = '';
$name = '';

app_log_event('internship', 'page_view', [
    'user_id' => $user_id,
    'method' => $_SERVER['REQUEST_METHOD']
], 'INFO');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course = trim($_POST['course']);
    $department = trim($_POST['department']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];

    app_log_event('internship', 'submission_attempt', [
        'user_id' => $user_id,
        'course' => $course,
        'department' => $department,
        'start_date' => $start_date,
        'end_date' => $end_date
    ], 'INFO');

    $attachmentPdf = $_FILES['attachment_pdf'];
    $allowedType = 'application/pdf';
    $maxSize = 5 * 1024 * 1024; // 5MB

    // Fetch active internship period
    $period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_internship_period'");
    if (!$period_result || $period_result->num_rows === 0) {
        $error = "Active internship period not set. Contact admin.";
        app_log_event('internship', 'no_active_period', ['user_id' => $user_id], 'ERROR');
    } else {
        $active_period = $period_result->fetch_assoc()['setting_value'];

        if ($course && $department && $start_date && $end_date && $attachmentPdf['error'] === UPLOAD_ERR_OK) {
            if ($attachmentPdf['type'] !== $allowedType) {
                $error = "Only PDF files are allowed.";
                app_log_event('internship', 'invalid_file_type', [
                    'user_id' => $user_id,
                    'file_type' => $attachmentPdf['type']
                ], 'WARN');
            } elseif ($attachmentPdf['size'] > $maxSize) {
                $error = "PDF file must be less than 5MB.";
                app_log_event('internship', 'file_size_exceeded', [
                    'user_id' => $user_id,
                    'file_size' => $attachmentPdf['size']
                ], 'WARN');
            } else {
                $uploadDir = 'uploads/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                $ext = pathinfo($attachmentPdf['name'], PATHINFO_EXTENSION);
                $newPdfName = "intern_doc_" . time() . "_" . uniqid() . "." . $ext;
                $uploadPath = $uploadDir . $newPdfName;

                if (move_uploaded_file($attachmentPdf['tmp_name'], $uploadPath)) {
                    app_log_event('internship', 'file_uploaded', [
                        'user_id' => $user_id,
                        'file_name' => $newPdfName,
                        'file_size' => $attachmentPdf['size']
                    ], 'INFO');

                    // Insert application
                    $stmt = $conn->prepare("INSERT INTO internship_applications 
                        (user_id, course, department, start_date, end_date, attachment_pdf, status, application_period) 
                        VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)");
                    $stmt->bind_param("issssss", $user_id, $course, $department, $start_date, $end_date, $newPdfName, $active_period);
                    
                    if ($stmt->execute()) {
                        $application_id = $conn->insert_id;
                        app_log_event('internship', 'submitted_successfully', [
                            'user_id' => $user_id,
                            'application_id' => $application_id,
                            'course' => $course,
                            'department' => $department
                        ], 'INFO');

                        $stmt->close();

                        // Fetch user's email and name
                        $stmt = $conn->prepare("SELECT name, email, passport, phone FROM users WHERE id = ?");
                        $stmt->bind_param("i", $user_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        if ($user = $result->fetch_assoc()) {
                            $email = $user['email'];
                            $name = $user['name'];
                            $passport = $user['passport'];
                            $phone = $user['phone'];
                        }
                        $stmt->close();

                        // Send email
                        $mail = new PHPMailer(true);
                        try {
                            // SMTP settings
                            $mail->isSMTP();
                            $mail->Host       = 'smtp.gmail.com';
                            $mail->SMTPAuth   = true;
                            $mail->Username   = 'otienobrian029@gmail.com'; // Replace with your Gmail
                            $mail->Password   = 'dwuunoftzkodeome';        // Gmail App Password (not main password)
                            $mail->SMTPSecure = 'tls';
                            $mail->Port       = 587;

                            // Email settings
                            $mail->setFrom('otienobrian029@gmail.com', 'Sony Sugar Internship');
                            $mail->addAddress($email, $name);
                            $mail->isHTML(true);
                            $mail->Subject = 'Internship Application Received';

                            // ✅ Add PDF attachment to applicant email
                            $mail->addAttachment($uploadPath, 'Your_Attachment_Application.pdf');

                            $mail->Body = "
                                <p>Dear <strong>$name</strong>,</p>
                                <p>Your internship application at <strong>Sony Sugar Company</strong> has been successfully received.</p>
                                <p>Please wait for a message from the company regarding approval.</p>
                                <p>We've attached a copy of your submitted document for your reference.</p>
                                <br>
                                <p>Best regards,<br>
                            <strong>Sony Sugar Internship Team</strong></p>
                        ";

                            $mail->send();
                        } catch (Exception $e) {
                            error_log("Email could not be sent. Mailer Error: {$mail->ErrorInfo}");
                            app_log_event('internship', 'email_failed', [
                                'user_id' => $user_id,
                                'error' => $mail->ErrorInfo
                            ], 'ERROR');
                        }

                        header("Location: intern.php");
                        exit();
                    } else {
                        $error = "Failed to insert application into database.";
                        app_log_event('internship', 'db_insert_failed', [
                            'user_id' => $user_id,
                            'course' => $course,
                            'department' => $department,
                            'start_date' => $start_date,
                            'end_date' => $end_date
                        ], 'ERROR');
                    }
                } else {
                    $error = "Failed to upload PDF file.";
                    app_log_event('internship', 'file_upload_failed', [
                        'user_id' => $user_id,
                        'file_name' => $attachmentPdf['name'],
                        'error_code' => $attachmentPdf['error']
                    ], 'ERROR');
                }
            }
        } else {
            $error = "Please fill in all fields and upload a PDF.";
            app_log_event('internship', 'submission_missing_fields', [
                'user_id' => $user_id,
                'course' => $course,
                'department' => $department,
                'start_date' => $start_date,
                'end_date' => $end_date
            ], 'WARN');
        }
    }
}

// Fetch user data for display (if needed)
$stmt = $conn->prepare("SELECT passport, phone FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $phone = $row['phone'];
    $passport = $row['passport'];
}
$stmt->close();

app_log_request_end('intern_aply.php');
?>




<?php
include '../db.php';

// Get portal status
$result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'portal_status'");
$row = $result->fetch_assoc();
$portal_status = $row['setting_value'];

if ($portal_status !== 'open') {
    echo '
    <div class="portal-closed-container">
        <div class="portal-closed-card">
            <div class="portal-closed-icon">
                <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#dc3545" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line>
                </svg>
            </div>
            <h2 class="portal-closed-title">Portal Closed</h2>
            <div class="portal-closed-message">
                <p>The application portal is currently not accepting submissions.</p>
                <p>Please check back during the next application period.</p>
            </div>
            <div class="portal-closed-contact">
                <p>For urgent inquiries, please contact:</p>
                <p class="contact-email">otienobrian029@gmail.com</p>
            </div>
        </div>
    </div>
    <style>
    .portal-closed-container {
        display: flex;
        justify-content: center;
        align-items: center;
        min-height: 60vh;
        padding: 20px;
        background-color: #f8f9fa;
    }
    
    .portal-closed-card {
        max-width: 500px;
        width: 100%;
        padding: 30px;
        text-align: center;
        background: white;
        border-radius: 10px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        border-top: 5px solid #dc3545;
        transform: translateY(0);
        animation: float-in 0.5s ease-out;
    }
    
    .portal-closed-icon {
        margin-bottom: 20px;
    }
    
    .portal-closed-title {
        color: #dc3545;
        margin-bottom: 15px;
        font-size: 28px;
        font-weight: 600;
    }
    
    .portal-closed-message {
        color: #6c757d;
        margin-bottom: 25px;
        line-height: 1.6;
    }
    
    .portal-closed-contact {
        background-color: #f8f9fa;
        padding: 15px;
        border-radius: 6px;
        margin-top: 20px;
    }
    
    .contact-email {
        color: #007bff;
        font-weight: 500;
        margin-top: 5px;
    }
    
    @keyframes float-in {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    @media (max-width: 576px) {
        .portal-closed-card {
            padding: 20px;
        }
        
        .portal-closed-title {
            font-size: 24px;
        }
    }
    </style>
    ';
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Internship Application</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    body {
      margin: 0;
      padding: 0;
      font-family: 'Inter', sans-serif;
      background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
      color: #2e2e2e;
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 20px;
    }
    .container {
      max-width: 800px;
      width: 100%;
      padding: 0 15px;
    }
    .card {
      background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
      border: 1px solid rgba(0, 0, 0, 0.1);
      border-radius: 20px;
      max-width: 800px;
      width: 100%;
      padding: 40px 45px;
      margin: 0 auto;
      box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.1);
      backdrop-filter: blur(10px);
      -webkit-backdrop-filter: blur(10px);
    }
    .btn-custom {
      background-color: #0057a4;
      color: white;
    }
    .btn-custom:hover {
      background-color: #003366;
    }
  </style>
  
     <style>
        /* Base Reset */
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
            color: #2e2e2e;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        /* Container card */
        .apply-card {
            background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
            max-width: 800px;
            width: 100%;
            padding: 40px 45px;
            border-radius: 20px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.1);
            animation: slideFadeIn 0.7s ease forwards;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            margin: 0 auto;
        }

        @keyframes slideFadeIn {
            0% {
                opacity: 0;
                transform: translateY(40px);
            }

            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Heading */
        h3 {
            font-weight: 700;
            font-size: 2.2rem;
            color: #2e7d32;
            margin-bottom: 2rem;
            text-align: center;
            letter-spacing: 0.04em;
        }

        /* Form labels */
        label.form-label {
            font-weight: 600;
            font-size: 1rem;
            color: #1b5e20;
        }

        /* Inputs and textarea styling */
        input.form-control,
        textarea.form-control {
            border: 1.8px solid #a5d6a7;
            border-radius: 12px;
            padding: 14px 18px;
            font-size: 1.05rem;
            background-color: #f9fff9;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
            color: #1b3a1b;
        }

        input.form-control:focus,
        textarea.form-control:focus {
            border-color: #388e3c;
            background-color: #ffffff;
            box-shadow: 0 0 10px rgba(56, 142, 60, 0.3);
            outline: none;
        }

        textarea.form-control {
            resize: vertical;
            min-height: 90px;
        }

        /* File input */
        input[type="file"] {
            padding: 10px 14px;
            border-radius: 12px;
            background-color: #e6f4ea;
            border: 1.5px solid #81c784;
            color: #2e7d32;
            cursor: pointer;
            font-weight: 600;
            transition: background-color 0.3s ease;
        }

        input[type="file"]:hover {
            background-color: #c8e6c9;
        }

        /* Small muted text */
        small.text-muted {
            font-size: 0.85rem;
            color: #4b6b4b;
        }

        /* Submit button */
        button.btn-success {
            width: 100%;
            padding: 16px;
            font-size: 1.15rem;
            font-weight: 700;
            border-radius: 14px;
            border: none;
            background: linear-gradient(90deg, #43a047, #2e7d32);
            box-shadow: 0 10px 20px rgba(67, 160, 71, 0.35);
            transition: background 0.4s ease, transform 0.2s ease;
            user-select: none;
        }

        button.btn-success:hover,
        button.btn-success:focus {
            background: linear-gradient(90deg, #2e7d32, #145214);
            transform: scale(1.05);
            outline: none;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .apply-card {
                padding: 30px 25px;
                border-radius: 16px;
            }

            h3 {
                font-size: 1.8rem;
            }

            input.form-control,
            textarea.form-control {
                font-size: 1rem;
                padding: 12px 15px;
            }

            button.btn-success {
                font-size: 1.05rem;
                padding: 14px;
            }
        }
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
</head>
<body>


 

  <div class="card p-4">
    <div class="container py-5">
  <div class="text-center mb-4">
    <img src="../sony logo.png" alt="Sony Logo" style="max-width: 150px;">
    <h2 class="mt-3">Internship Application Form</h2>
  </div>
   <?php if (isset($error)): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>
    <form method="post" action="" enctype="multipart/form-data">
<!-- Department -->
<div class="mb-3">
  <label for="department" class="form-label">Preferred Department</label>
  <select class="form-control" name="department" id="department" required>
    <option value="">Select a Department</option>
    <option value="Agriculture Services">Agriculture Services</option>
    <option value="Manufacturing">Manufacturing</option>
    <option value="Finance">Finance</option>
    <option value="Human Resources">Human Resources</option>
    <option value="Procurement">Procurement</option>
    <option value="Marketing and Business Development">Marketing and Business Development</option>
    <option value="Information and Communication Technology (ICT)">Information and Communication Technology (ICT)</option>
    <option value="Company Secretary / Legal Services">Company Secretary / Legal Services</option>
    <option value="Quality Assurance">Quality Assurance</option>
    <option value="Audit">Audit</option>
    <option value="Planning and Strategy">Planning and Strategy</option>
    <option value="Corporate Affairs & Communication">Corporate Affairs & Communication</option>
    <option value="Other">Other (Please specify in motivation)</option>
  </select>
</div>

<!-- Course -->
<div class="mb-3">
  <label for="course" class="form-label">Course / Field of Study</label>
  <select class="form-select form-control" name="course" id="course" required>
    <option value="">Select your Course / Field of Study</option>
  </select>
</div>

<script>
// Mapping of departments to available courses
const courseOptions = {
  "Agriculture Services": [
    "Agriculture (General)",
    "Agronomy & Soil Science",
    "Agriculture Economics",
    "Agribusiness Management",
    "Agriculture Extension and Education",
    "Horticulture"
  ],
  "Manufacturing": [
    "Mechanical Engineering",
    "Chemical Engineering",
    "Civil Engineering",
    "Electrical Engineering",
    "Environmental Engineering",
    "Sugar Technology",
    "Building Technology / Construction Management"
  ],
  "Finance": [
    "Accounting / Finance",
    "Economics",
    "Insurance / Actuarial Studies"
  ],
  "Human Resources": [
    "Human Resource Management",
    "Business Administration"
  ],
  "Procurement": [
    "Procurement",
    "Logistics & Supply Chain Management",
    "Project Management"
  ],
  "Marketing and Business Development": [
    "Marketing & Business Development",
    "Strategic Planning"
  ],
  "Information and Communication Technology (ICT)": [
    "Computer Science",
    "Information Technology (IT)",
    "Business Information Technology (BBIT)",
    "Management Information Systems (MIS)",
    "Applied Statistics with IT",
    "Data Science / Data Analytics"
  ],
  "Company Secretary / Legal Services": [
    "Law (LLB)"
  ],
  "Quality Assurance": [
    "Food Science & Technology",
    "Chemistry"
  ],
  "Audit": [
    "Accounting / Finance",
    "Applied Statistics"
  ],
  "Planning and Strategy": [
    "Strategic Planning",
    "Economics",
    "Project Management"
  ],
  "Corporate Affairs & Communication": [
    "Public Relations & Communication Studies",
    "Journalism / Media Studies",
    "Education - English / Literature"
  ],
  "Other": [
    "Other (Please Specify in Motivation)"
  ]
};

// Elements
const departmentSelect = document.getElementById("department");
const courseSelect = document.getElementById("course");

// Update course dropdown when department changes
departmentSelect.addEventListener("change", function () {
  const dept = this.value;
  courseSelect.innerHTML = '<option value="">Select your Course / Field of Study</option>'; // Reset

  if (dept && courseOptions[dept]) {
    courseOptions[dept].forEach(course => {
      const option = document.createElement("option");
      option.value = course;
      option.textContent = course;
      courseSelect.appendChild(option);
    });
  }
});
</script>



  <div class="row">
    <div class="col-md-6 mb-3">
      <label for="start_date" class="form-label">Start Date</label>
      <input type="date" class="form-control" name="start_date" id="start_date" required>
    </div>
    <div class="col-md-6 mb-3">
      <label for="end_date" class="form-label">End Date</label>
      <input type="date" class="form-control" name="end_date" id="end_date" required>
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label">Phone Number</label>
    <input type="text" class="form-control" value="<?= htmlspecialchars($phone) ?>" disabled>
  </div>

  <div class="mb-3">
    <label class="form-label">Passport Photo</label><br>
    <?php if ($passport && file_exists(__DIR__ . "/../uploads/passports/$passport")): ?>
      <img src="../uploads/passports/<?= htmlspecialchars(basename($passport)) ?>" alt="Passport" width="100" height="100" class="rounded-circle border">
    <?php else: ?>
      <span class="text-muted">No photo uploaded</span>
    <?php endif; ?>
  </div>

  <!-- ✅ PDF Upload Field -->
  <div class="mb-4">
    <label class="form-label" for="attachment_pdf">Upload All Required Documents (PDF Only)</label>
    <input type="file" id="attachment_pdf" name="attachment_pdf" accept="application/pdf" class="form-control" required aria-describedby="fileHelp" aria-required="true" />
    <small id="fileHelp" class="text-muted">Merge all documents (e.g., letter, ID, etc.) into one PDF before uploading.</small>
  </div>

  <button type="submit" class="btn btn-custom w-100">
    <i class="bi bi-send-check me-1"></i>Submit Application
  </button>
</form>

  </div>
</div>
 
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
