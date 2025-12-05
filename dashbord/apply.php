<?php
session_start();

require_once __DIR__ . '/../logger.php';
app_log_request_start('apply.php');

if (!isset($_SESSION['user'])) {
    app_log_event('auth', 'unauthorized_application_attempt', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'], 'WARN');
    header("Location: ../login.php");
    exit();
}

require __DIR__ . '/../db.php';
// Fetch departments and their courses from database
$departments = [];
$dept_query = $conn->query("SELECT id, name FROM departments ORDER BY name");
while ($dept = $dept_query->fetch_assoc()) {
    $dept_id = $dept['id'];
    $departments[$dept['name']] = [
        'id' => $dept_id,
        'courses' => []
    ];
    
    // Fetch courses for this department
    $course_query = $conn->prepare("SELECT id, name FROM courses WHERE department_id = ? ORDER BY name");
    $course_query->bind_param("i", $dept_id);
    $course_query->execute();
    $result = $course_query->get_result();
    
    while ($course = $result->fetch_assoc()) {
        $departments[$dept['name']]['courses'][] = [
            'id' => $course['id'],
            'name' => $course['name']
        ];
    }
}

// Convert departments to JSON for JavaScript
$departments_json = json_encode($departments);
require __DIR__ . '/../PHPMailer/src/Exception.php';
require __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

app_log_event('application', 'page_view', [
    'user_id' => $_SESSION['user'],
    'method' => $_SERVER['REQUEST_METHOD']
], 'INFO');

// Collect validation errors to show in the form if any
$validation_errors = [];

// Fetch user's data from database
$user_phone = '';
$passport = '';
if (isset($_SESSION['user'])) {
    $user_id = $_SESSION['user'];
    $stmt = $conn->prepare("SELECT phone, passport FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
        $user_phone = $user_data['phone'] ?? '';
        $passport = $user_data['passport'] ?? '';
    }
}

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

        if ($fileError !== 0) {
            $error_messages = [
                UPLOAD_ERR_INI_SIZE => "The uploaded file exceeds the upload_max_filesize directive in php.ini.",
                UPLOAD_ERR_FORM_SIZE => "The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form.",
                UPLOAD_ERR_PARTIAL => "The uploaded file was only partially uploaded.",
                UPLOAD_ERR_NO_FILE => "No file was uploaded.",
                UPLOAD_ERR_NO_TMP_DIR => "Missing a temporary folder.",
                UPLOAD_ERR_CANT_WRITE => "Failed to write file to disk.",
                UPLOAD_ERR_EXTENSION => "A PHP extension stopped the file upload.",
            ];
            $error_message = $error_messages[$fileError] ?? "Upload failed with error code: $fileError";
            
            app_log_event('application', 'file_upload_error', [
                'user_id' => $user_id,
                'file_error' => $fileError,
                'error_message' => $error_message,
                'file_size' => $fileSize
            ], 'ERROR');
            
            die("<div style='text-align: center; padding: 20px; font-family: Arial, sans-serif;'>
                    <h2 style='color: #dc3545;'>Upload Failed</h2>
                    <p style='color: #6c757d; margin: 15px 0;'>{$error_message}</p>
                    <p style='color: #6c757d;'>Please try again or contact support if the problem persists.</p>
                    <a href='apply.php' style='display: inline-block; margin-top: 15px; padding: 10px 20px; 
                       background-color: #2e7d32; color: white; text-decoration: none; border-radius: 5px;'>
                        Return to Application
                    </a>
                 </div>");
        }
        
        if ($fileSize > 5 * 1024 * 1024) {
            $fileSizeMB = number_format($fileSize / (1024 * 1024), 2);
            app_log_event('application', 'file_too_large', [
                'user_id' => $user_id,
                'file_size' => $fileSize,
                'file_size_mb' => $fileSizeMB
            ], 'WARNING');
            
            die("<div style='text-align: center; padding: 20px; font-family: Arial, sans-serif;'>
                    <h2 style='color: #dc3545;'>File Too Large</h2>
                    <p style='color: #6c757d; margin: 15px 0;'>
                        The file you uploaded is {$fileSizeMB} MB. Maximum allowed size is 5 MB.
                    </p>
                    <p style='color: #6c757d;'>Please reduce the file size and try again.</p>
                    <a href='apply.php' style='display: inline-block; margin-top: 15px; padding: 10px 20px; 
                       background-color: #2e7d32; color: white; text-decoration: none; border-radius: 5px;'>
                        Try Again
                    </a>
                 </div>");
        }

        $newFileName = "attachment_" . uniqid() . ".pdf";
        // Use absolute path for file uploads
        $uploadPath = dirname(__DIR__) . '/uploads/' . $newFileName;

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
                    header("Location: ../dashbord/index.php?submitted=true");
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
                'error' => move_uploaded_file($fileTmp, $uploadPath) ? 'Unknown error' : 'Failed to move file to ' . $uploadPath
            ], 'ERROR');
            die("Failed to upload file.");
        }
    }
}
?>


<?php
require_once __DIR__ . '/../db.php';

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
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <?php include __DIR__ . '/../includes/loading-spinner.php'; ?>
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
        .btn-custom {
            width: 100%;
            padding: 16px;
            font-size: 1.15rem;
            font-weight: 600;
            border-radius: 10px;
            border: none;
            background-color: #0057a4;
            color: white;
            box-shadow: 0 4px 15px rgba(0, 87, 164, 0.3);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .btn-custom:hover, .btn-custom:focus {
            background-color: #003366;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 87, 164, 0.4);
            outline: none;
        }

        .btn-custom i {
            font-size: 1.2em;
            margin-right: 8px;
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
    <img src="../sony logo.png" alt="Logo">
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
 <select class="form-select form-control" name="department" id="department" required aria-label="Department of Interest">
    <option value="">Select Department</option>
    <?php foreach ($departments as $dept_name => $dept_data): ?>
        <option value="<?php echo htmlspecialchars($dept_name); ?>">
            <?php echo htmlspecialchars($dept_name); ?>
        </option>
    <?php endforeach; ?>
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
// Departments and courses data from PHP
const departments = <?php echo $departments_json; ?>;

const departmentSelect = document.getElementById('department');
const courseSelect = document.getElementById('course');

// When department changes, update courses
departmentSelect.addEventListener('change', function() {
    const deptName = this.value;
    courseSelect.innerHTML = '<option value="">Select your Course / Field of Study</option>';
    
    if (deptName && departments[deptName]) {
        // Add courses for selected department
        departments[deptName].courses.forEach(course => {
            const option = document.createElement('option');
            option.value = course.name; // Changed from course.id to course.name
            option.textContent = course.name;
            courseSelect.appendChild(option);
        });
    }
    
    // Update role hidden field
    document.getElementById('role').value = deptName;
});

// Also update role when course is selected
courseSelect.addEventListener('change', function() {
    const deptName = departmentSelect.value;
    const courseName = this.value; // Changed to use value directly
    document.getElementById('role').value = `${deptName} - ${courseName}`;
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
    
    <div class="mb-4">
        <label class="form-label">Phone Number</label>
        <?php 
        // Get the phone number from POST if this is a form submission, otherwise from the database
        $display_phone = $_POST['phone_number'] ?? $user_phone;
        if (!empty($display_phone)): ?>
            <input type="tel" 
                   class="form-control" 
                   value="<?php echo htmlspecialchars($display_phone); ?>" 
                   readonly 
                   style="background-color: #f8f9fa;" />
            <small class="form-text text-muted">Contact admin to update your phone number.</small>
            <input type="hidden" name="phone_number" value="<?php echo htmlspecialchars($display_phone); ?>" />
        <?php else: ?>
            <input type="tel" 
                   class="form-control" 
                   name="phone_number" 
                   placeholder="Phone Number" 
                   pattern="[0-9+\-\s]+" 
                   required />
            <small class="form-text text-muted">Please enter a valid phone number.</small>
        <?php endif; ?>
    </div>
    
    <!-- Passport Photo -->
    <div class="mb-4">
        <label class="form-label">Passport Photo</label><br>
        <?php if (!empty($passport) && file_exists(__DIR__ . "/../uploads/passports/$passport")): ?>
            <img src="../uploads/passports/<?php echo htmlspecialchars(basename($passport)); ?>" 
                 alt="Passport Photo" 
                 width="100" 
                 height="100" 
                 class="rounded-circle border"
                 style="object-fit: cover;">
        <?php else: ?>
            <div class="text-muted">No passport photo uploaded</div>
        <?php endif; ?>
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
    
    <button type="submit" class="btn btn-custom w-100" id="submitBtn">
        <i class="bi bi-send-check me-1"></i>Submit Application
    </button>
</form>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.querySelector('form');
        const startDateInput = document.getElementById('start_date');
        const endDateInput = document.getElementById('end_date');
        const submitBtn = document.getElementById('submitBtn');
        
        // Set minimum start date to today
        const today = new Date();
        today.setHours(0, 0, 0, 0); // Normalize to start of day
        const todayFormatted = today.toISOString().split('T')[0];
        startDateInput.min = todayFormatted;
        
        // Update end date min when start date changes
        startDateInput.addEventListener('change', function() {
            if (this.value) {
                // Set minimum end date to the day after start date
                const nextDay = new Date(this.value);
                nextDay.setDate(nextDay.getDate() + 1);
                endDateInput.min = nextDay.toISOString().split('T')[0];
                
                // If end date is before or equal to start date, clear it
                if (endDateInput.value && new Date(endDateInput.value) <= new Date(this.value)) {
                    endDateInput.value = '';
                }
            }
            validateDates();
        });
        
        // Update validation when end date changes
        endDateInput.addEventListener('change', function() {
            if (this.value && startDateInput.value) {
                // Set maximum start date to the day before end date
                const prevDay = new Date(this.value);
                prevDay.setDate(prevDay.getDate() - 1);
                startDateInput.max = prevDay.toISOString().split('T')[0];
                
                // If start date is after or equal to end date, clear it
                if (startDateInput.value && new Date(startDateInput.value) >= new Date(this.value)) {
                    startDateInput.value = '';
                }
            } else {
                startDateInput.removeAttribute('max');
            }
            validateDates();
        });
        
        function validateDates() {
            // Reset custom validity
            startDateInput.setCustomValidity('');
            endDateInput.setCustomValidity('');
            
            if (!startDateInput.value || !endDateInput.value) {
                return false; // Don't proceed if either date is empty
            }
            
            const startDate = new Date(startDateInput.value);
            const endDate = new Date(endDateInput.value);
            
            // Check if start date is in the past
            if (startDate < today) {
                startDateInput.setCustomValidity('Start date cannot be in the past');
                startDateInput.reportValidity();
                return false;
            }
            
            // Check if end date is after start date
            if (endDate <= startDate) {
                endDateInput.setCustomValidity('End date must be after start date');
                endDateInput.reportValidity();
                return false;
            }
            
            // Calculate months difference
            const monthsDiff = (endDate.getFullYear() - startDate.getFullYear()) * 12 + 
                             (endDate.getMonth() - startDate.getMonth());
            
            // Check if period is at least 2 months
            if (monthsDiff < 2) {
                endDateInput.setCustomValidity('The attachment period must be at least 2 months');
                endDateInput.reportValidity();
                return false;
            }
            
            // Check if period exceeds 3 months
            if (monthsDiff > 3) {
                endDateInput.setCustomValidity('The attachment period cannot exceed 3 months');
                endDateInput.reportValidity();
                return false;
            }
            
            return true;
        }
        
        // Form submission handler
        form.addEventListener('submit', function(e) {
            if (!validateDates()) {
                e.preventDefault();
            }
        });
    });
    </script>

    </main>

    <!-- Bootstrap Bundle JS (Popper + Bootstrap) for future enhancements if needed -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php
app_log_request_end('success');
?>
</body>

</html>
