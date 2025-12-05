<?php
session_start();

require_once __DIR__ . '/logger.php';
app_log_request_start('apply.php');

if (!isset($_SESSION['user'])) {
    app_log_event('auth', 'unauthorized_application_attempt', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    header("Location: login.php");
    exit();
}

require 'db.php';
require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

app_log_event('application', 'page_view', [
    'user_id' => $_SESSION['user'],
    'method' => $_SERVER['REQUEST_METHOD']
], 'INFO');

// Collect validation errors to show in the form if any
$validation_errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $user_id = $_SESSION['user'];
    $course = $_POST['course'];
    $department = $_POST['department'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $phone_number = $_POST['phone_number'];
    $gender = $_POST['gender'];
    $skills = $_POST['skills'] ?? '';
    $motivation = $_POST['motivation'] ?? '';

    app_log_event('application', 'submission_attempt', [
        'user_id' => $user_id,
        'course' => $course,
        'department' => $department,
        'start_date' => $start_date,
        'end_date' => $end_date
    ], 'INFO');

    // Server-side validation: all fields mandatory
    if (empty($department)) { $validation_errors[] = 'Preferred Department is required.'; }
    if (empty($course)) { $validation_errors[] = 'Course / Field of Study is required.'; }
    if (empty($start_date)) { $validation_errors[] = 'Start Date is required.'; }
    if (empty($end_date)) { $validation_errors[] = 'End Date is required.'; }
    if (empty($phone_number)) { $validation_errors[] = 'Phone Number is required.'; }
    if (empty($gender)) { $validation_errors[] = 'Gender is required.'; }
    if (empty(trim($skills))) { $validation_errors[] = 'Skills are required.'; }
    if (empty(trim($motivation))) { $validation_errors[] = 'Motivation is required.'; }

    // Validate date order if both present
    if (!empty($start_date) && !empty($end_date)) {
        $sd = strtotime($start_date);
        $ed = strtotime($end_date);
        if ($sd === false || $ed === false) {
            $validation_errors[] = 'Invalid Start or End date.';
        } elseif ($sd > $ed) {
            $validation_errors[] = 'Start Date cannot be after End Date.';
        }
    }

    // Validate phone format (basic)
    if (!empty($phone_number) && !preg_match('/^[0-9+\-\s]{7,20}$/', $phone_number)) {
        $validation_errors[] = 'Phone Number format is invalid.';
    }

    // Ensure a file was uploaded
    if (!isset($_FILES['attachment_pdf']) || ($_FILES['attachment_pdf']['error'] !== 0)) {
        $validation_errors[] = 'You must upload your PDF document.';
    }

    // If validation passed, continue; otherwise, skip processing so errors can show
    if (empty($validation_errors)) {
        // Get applicant name
        $name_query = $conn->prepare("SELECT name FROM users WHERE id = ?");
        $name_query->bind_param("i", $user_id);
        $name_query->execute();
        $result = $name_query->get_result();
        $applicant_name = ($result->num_rows > 0) ? $result->fetch_assoc()['name'] : 'Applicant';

        // Get active attachment period
        $period_sql = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
        if (!$period_sql || $period_sql->num_rows == 0) {
            app_log_event('application', 'no_active_period', ['user_id' => $user_id], 'ERROR');
            die("Active attachment period not set. Contact admin.");
        }
        $active_period = $period_sql->fetch_assoc()['setting_value'];

        // Handle file
        $file = $_FILES['attachment_pdf'];
        $fileName = $file['name'];
        $fileTmp = $file['tmp_name'];
        $fileSize = $file['size'];
        $fileError = $file['error'];
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if ($fileExt !== 'pdf') {
            app_log_event('application', 'invalid_file_type', [
                'user_id' => $user_id,
                'file_type' => $fileExt
            ], 'WARN');
            die("Only PDF files are allowed.");
        }

        if ($fileError !== 0 || $fileSize > 5 * 1024 * 1024) {
            app_log_event('application', 'file_upload_error', [
                'user_id' => $user_id,
                'file_error' => $fileError,
                'file_size' => $fileSize
            ], 'ERROR');
            die("Upload failed. File must be less than 5MB and error-free.");
        }

        $newFileName = "attachment_" . uniqid() . ".pdf";
        $uploadPath = "uploads/" . $newFileName;

        if (move_uploaded_file($fileTmp, $uploadPath)) {
            app_log_event('application', 'file_uploaded', [
                'user_id' => $user_id,
                'file_name' => $newFileName,
                'file_size' => $fileSize
            ], 'INFO');

            // Insert into database
            $sql = "INSERT INTO applications (
                user_id, course, department, start_date, phone_number, end_date, 
                document_path, status, application_period, gender, skills, motivation
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                app_log_event('application', 'database_prepare_failed', [
                    'user_id' => $user_id,
                    'error' => $conn->error
                ], 'ERROR');
                die("Prepare failed: " . $conn->error);
            }

            $stmt->bind_param(
                "issssssssss", 
                $user_id, $course, $department, $start_date, $phone_number, $end_date, 
                $newFileName, $active_period, $gender, $skills, $motivation
            );

            if ($stmt->execute()) {
                $application_id = $conn->insert_id;
                app_log_event('application', 'submitted_successfully', [
                    'user_id' => $user_id,
                    'application_id' => $application_id,
                    'course' => $course,
                    'department' => $department
                ], 'INFO');

                // Send email with PHPMailer
                $mail = new PHPMailer(true);

                try {
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';
                    $mail->SMTPAuth = true;
                    $mail->Username = 'otienobrian029@gmail.com'; // Gmail
                    $mail->Password = 'dwuunoftzkodeome';         // App Password
                    $mail->SMTPSecure = 'tls';
                    $mail->Port = 587;

                    $mail->setFrom('otienobrian029@gmail.com', 'Sony Sugar Attachment');
                    $mail->addAddress('otienobrian029@gmail.com'); // Admin email

                    $mail->addAttachment($uploadPath);

                    $mail->isHTML(true);
                    $mail->Subject = 'Attachment Application Received';
                    $mail->Body = "
                    <style>
                        body {
                            font-family: Arial, sans-serif;
                            color: #333;
                        }
                        .container {
                            padding: 20px;
                            border: 1px solid #e0e0e0;
                            border-radius: 8px;
                            background-color: #f9f9f9;
                        }
                        .header {
                            background-color: #004080;
                            color: #fff;
                            padding: 10px 20px;
                            border-radius: 8px 8px 0 0;
                        }
                        .content {
                            padding: 15px 20px;
                        }
                        .footer {
                            margin-top: 20px;
                            font-size: 13px;
                            color: #888;
                        }
                    </style>
                
                    <div class='container'>
                        <div class='header'>
                            <h2>Attachment Application Received</h2>
                        </div>
                        <div class='content'>
                            <p>Dear {$applicant_name},</p>
                            <p>Your <strong>attachment application</strong> at <strong>Sony Sugar Company</strong> has been successfully received.</p>
            
                            <p>Please wait for further communication from the company regarding your application approval.</p>
            
                            <h4>Application Summary:</h4>
                            <ul>
                                <li><strong>Course:</strong> {$course}</li>
                                <li><strong>Department Applied:</strong> {$department}</li>
                                <li><strong>Phone Number:</strong> {$phone_number}</li>
                                <li><strong>Start Date:</strong> {$start_date}</li>
                                <li><strong>End Date:</strong> {$end_date}</li>
                            </ul>
            
                            <p>The documents you uploaded have been received and are under review.</p>
                        </div>
                        
                    </div>
                ";
            

                    $mail->send();
                    header("Location: dashboard.php?submitted=true");
                    exit();
                } catch (Exception $e) {
                    app_log_event('application', 'email_send_failed', [
                        'user_id' => $user_id,
                        'error' => $mail->ErrorInfo
                    ], 'ERROR');
                    die("Mailer Error: {$mail->ErrorInfo}");
                }
            } else {
                app_log_event('application', 'database_submission_failed', [
                    'user_id' => $user_id,
                    'error' => $stmt->error
                ], 'ERROR');
                die("Execute failed: " . $stmt->error);
            }
        } else {
            app_log_event('application', 'file_upload_failed', [
                'user_id' => $user_id,
                'error' => move_uploaded_file($fileTmp, $uploadPath) ? 'Unknown error' : $uploadPath
            ], 'ERROR');
            die("Failed to upload file.");
        }
    }
}
?>


<?php
include 'db.php';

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
        border: 1px solid rgba(0, 0, 0, 0.1);
        box-shadow: 0 10px 30px rgba(31, 38, 135, 0.1);
        animation: float-in 0.5s ease-out;
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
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
    <meta charset="UTF-8" />
    <title>Attachment Application | SonySugar Portal</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <!-- Import Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />

    <!-- Google Fonts: Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet" />
    <?php include 'includes/loading-spinner.php'; ?>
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
    <main class="apply-card" role="main" aria-labelledby="formTitle">
         <div class="logo-img">
    <img src="sony logo.png" alt="Logo">
  </div>
        <h3 id="formTitle">Attachment Application</h3>
        <?php if (!empty($validation_errors)): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Please fix the following error(s):</strong>
                <ul class="mb-0">
                    <?php foreach ($validation_errors as $err): ?>
                        <li><?php echo htmlspecialchars($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
<!-- Department -->
<div class="mb-4">
  <label for="department" class="form-label">Preferred Department</label>
  <select class="form-control" name="department" id="department" required aria-label="Preferred Department">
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
<div class="mb-4">
  <label for="course" class="form-label">Course / Field of Study</label>
  <select class="form-select form-control" name="course" id="course" required aria-label="Course / Field of Study">
    <option value="">Select your Course / Field of Study</option>
  </select>
  <input type="hidden" name="role" id="role" value="">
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

// Update course dropdown when department changes and set role when course is selected
departmentSelect.addEventListener("change", function () {
  const dept = this.value;
  courseSelect.innerHTML = '<option value="">Select your Course / Field of Study</option>'; // Reset
  document.getElementById('role').value = ''; // Reset role

  if (dept && courseOptions[dept]) {
    courseOptions[dept].forEach(course => {
      const option = document.createElement("option");
      option.value = course;
      option.textContent = course;
      // Set data-role attribute to be used for role
      option.setAttribute('data-role', course.toLowerCase().replace(/\s+/g, '_'));
      courseSelect.appendChild(option);
    });
  }
});

// Update role when course is selected
courseSelect.addEventListener("change", function() {
  const selectedOption = this.options[this.selectedIndex];
  const role = selectedOption.getAttribute('data-role') || '';
  document.getElementById('role').value = role;
});
</script>

    <div class="row mb-4">
        <div class="col-md-6">
            <label class="form-label" for="start_date">Start Date</label>
            <input type="date" id="start_date" class="form-control" name="start_date" required aria-required="true" />
        </div>
        <div class="col-md-6 mt-3 mt-md-0">
            <label class="form-label" for="end_date">End Date</label>
            <input type="date" id="end_date" class="form-control" name="end_date" required aria-required="true" />
        </div>
    </div>
    <div class="mb-4">
        <label class="form-label" for="attachment_pdf">Upload All Required Documents (PDF Only)</label>
        <input type="file" id="attachment_pdf" name="attachment_pdf" accept="application/pdf" class="form-control" required aria-describedby="fileHelp" aria-required="true" />
        <small id="fileHelp" class="text-muted">Merge all documents (e.g., letter, ID, etc.) into one PDF before uploading.</small>
    </div>
    
    <!-- New Phone Number Input -->
    <div class="mb-4">
        <input type="tel" class="form-control" name="phone_number" placeholder="Phone Number" aria-label="Phone Number" pattern="[0-9+\-\s]+" title="Please enter a valid phone number" required />
    </div>
    
    <!-- New Gender Input -->
    <div class="mb-4">
        <label class="form-label" for="gender">Gender</label>
        <select class="form-select form-control" name="gender" id="gender" required aria-label="Gender">
            <option value="">Select your Gender</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
            <option value="Other">Other</option>
        </select>
    </div>
    
    <!-- New Skills Input -->
    <div class="mb-4">
        <label class="form-label" for="skills">Skills</label>
        <textarea class="form-control" name="skills" rows="4" placeholder="List your relevant skills..." aria-label="Skills" required></textarea>
    </div>
    
    <!-- New Motivation Input -->
    <div class="mb-4">
        <label class="form-label" for="motivation">Motivation</label>
        <textarea class="form-control" name="motivation" rows="4" placeholder="Why do you want to apply for this attachment?" aria-label="Motivation" required></textarea>
    </div>
    
    <button type="submit" class="btn btn-success" aria-live="polite">Submit Application</button>
</form>

    </main>

    <!-- Bootstrap Bundle JS (Popper + Bootstrap) for future enhancements if needed -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php
app_log_request_end('success');
?>
</body>

</html>
