<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $user_id = $_SESSION['user'];
    $course = $_POST['course'];
    $department = $_POST['department'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $phone_number = $_POST['phone_number'];
    $message = $_POST['message'];

    // Get the active application period
    $period_sql = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
    if (!$period_sql || $period_sql->num_rows == 0) {
        die("Active attachment period not set. Contact admin.");
    }
    $active_period = $period_sql->fetch_assoc()['setting_value'];

    // File handling
    $file = $_FILES['attachment_pdf'];
    $fileName = $file['name'];
    $fileTmp = $file['tmp_name'];
    $fileSize = $file['size'];
    $fileError = $file['error'];
    $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if ($fileExt !== 'pdf') {
        die("Only PDF files are allowed.");
    }

    if ($fileError !== 0 || $fileSize > 5 * 1024 * 1024) {
        die("Upload failed. File must be less than 5MB and error-free.");
    }

    $newFileName = "attachment_" . uniqid() . ".pdf";
    $uploadPath = "uploads/" . $newFileName;

    if (!move_uploaded_file($fileTmp, $uploadPath)) {
        die("Failed to upload file.");
    }

    // Updated query: add application_period
    $sql = "INSERT INTO applications (
        user_id, course, department, start_date, phone_number, end_date, message, document_path, status, application_period
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }

    // Bind parameters (9)
    $stmt->bind_param("issssssss", $user_id, $course, $department, $start_date, $phone_number, $end_date, $message, $newFileName, $active_period);

    if (!$stmt->execute()) {
        die("Execute failed: " . $stmt->error);
    }

    header("Location: dashboard.php?submitted=true");
    exit();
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
    <meta charset="UTF-8" />
    <title>Attachment Application | SonySugar Portal</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <!-- Import Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />

    <!-- Google Fonts: Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet" />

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
            background: #fff;
            max-width: 700px;
            width: 100%;
            padding: 40px 45px;
            border-radius: 20px;
            border: 1px solid #d1e7dd;
            box-shadow: 0 12px 32px rgb(67 160 71 / 0.15);
            animation: slideFadeIn 0.7s ease forwards;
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
  <form method="POST" enctype="multipart/form-data" novalidate>
    <div class="mb-4">
        <input class="form-control" name="course" placeholder="Course Name" required aria-label="Course Name" />
    </div>
    <div class="mb-4">
        <input class="form-control" name="department" placeholder="Preferred Department" required aria-label="Preferred Department" />
    </div>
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
        <textarea class="form-control" name="message" rows="4" placeholder="Optional message to admin..." aria-label="Optional message to admin"></textarea>
    </div>
    
    <!-- New Phone Number Input -->
    <div class="mb-4">
        <input type="tel" class="form-control" name="phone_number" placeholder="Phone Number" aria-label="Phone Number" pattern="[0-9+\-\s]+" title="Please enter a valid phone number" />
    </div>
    
    <button type="submit" class="btn btn-success" aria-live="polite">Submit Application</button>
</form>

    </main>

    <!-- Bootstrap Bundle JS (Popper + Bootstrap) for future enhancements if needed -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
