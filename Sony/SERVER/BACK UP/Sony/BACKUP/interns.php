<?php
session_start();
include 'db.php';

// Handle approve/reject/delete POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['application_id'])) {
    $action = $_POST['action'];
    $application_id = intval($_POST['application_id']);

    if ($action === 'delete') {
        // Get user_id of application
        $stmt = $conn->prepare("SELECT user_id FROM internship_applications WHERE id = ?");
        $stmt->bind_param("i", $application_id);
        $stmt->execute();
        $stmt->bind_result($user_id);
        $stmt->fetch();
        $stmt->close();

        if ($user_id) {
            // Delete all messages of that user
            $stmt = $conn->prepare("DELETE FROM messages WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $stmt->close();
        }

        // Delete the internship application
        $stmt = $conn->prepare("DELETE FROM internship_applications WHERE id = ?");
        $stmt->bind_param("i", $application_id);
        $stmt->execute();
        $stmt->close();

        header("Location: interns.php");
        exit();
    }

    if (in_array($action, ['approve', 'reject'])) {
        $newStatus = ($action === 'approve') ? 'approved' : 'rejected';

        $stmt = $conn->prepare("UPDATE internship_applications SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $newStatus, $application_id);
        $stmt->execute();
        $stmt->close();

        // Get user_id and name from users table joined with internship_applications
        $stmt = $conn->prepare("SELECT u.id, u.name FROM internship_applications ia JOIN users u ON ia.user_id = u.id WHERE ia.id = ?");
        $stmt->bind_param("i", $application_id);
        $stmt->execute();
        $stmt->bind_result($user_id, $user_name);
        $stmt->fetch();
        $stmt->close();

        // Fetch reporting date from settings table
        $reporting_date = '';
        $formatted_date = '';
        $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'reporting_date' LIMIT 1");
        $stmt->execute();
        $stmt->bind_result($reporting_date);
        if ($stmt->fetch()) {
            $formatted_date = date("F j, Y", strtotime($reporting_date));
        }
        $stmt->close();

        // Prepare personalized message
        if ($newStatus === 'approved') {
            $msg = "Dear $user_name,\n\n"
                 . "Congratulations! Your internship application at Sony Sugar Company LTD has been approved.\n\n"
                 . "Please report on $formatted_date to the HR Office with the following documents:\n\n"
                 . "• 2 copies of your National ID\n"
                 . "• 4 copies of the NITA form signed by your institution\n"
                 . "• A copy of your Insurance Letter\n\n"
                 . "We look forward to having you with us.\n\n"
                 . "HR Department\nSony Sugar Company LTD";
        } else {
            $msg = "Dear $user_name,\n\n"
                 . "We regret to inform you that your internship application has been rejected.\n"
                 . "Please contact the HR department for more information.\n\n"
                 . "HR Department\nSony Sugar Company LTD";
        }

        // Insert the message into messages table
        $stmt = $conn->prepare("INSERT INTO messages (user_id, message) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $msg);
        $stmt->execute();
        $stmt->close();

        header("Location: interns.php");
        exit();
    }
}

// ✅ Fetch active internship period from settings
$period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_internship_period'");
if (!$period_result || $period_result->num_rows === 0) {
    die("Active internship period not set. Contact admin.");
}
$active_period = $period_result->fetch_assoc()['setting_value'];

// ✅ Fetch only internship applications for the active period
$sql = "SELECT ia.id, ia.course, ia.department, ia.start_date, ia.end_date, ia.status, ia.attachment_pdf, u.email, u.passport
        FROM internship_applications ia
        JOIN users u ON ia.user_id = u.id
        WHERE ia.application_period = ?
        ORDER BY ia.start_date DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $active_period);
$stmt->execute();
$result = $stmt->get_result();
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Admin - Internship Applications</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        .logo-img {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        .logo-img img {
            max-width: 120px;
            height: auto;
            filter: drop-shadow(0 0 6px rgba(0, 0, 0, 0.2));
        }
    </style>
</head>
<body>
<div class="container py-4">
    <div class="logo-img">
        <img src="sony logo.png" alt="Logo">
    </div>
    <a href="verified_list.php" class="btn btn-primary btn-lg">
    View Verified Applicants List
</a>
<?php
include 'db.php';

// Delete document
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $stmt = $conn->prepare("SELECT file_path FROM general_forms WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $doc = $stmt->get_result()->fetch_assoc();

    if ($doc && file_exists("uploads/" . $doc['file_path'])) {
        unlink("uploads/" . $doc['file_path']);
    }

    $stmt = $conn->prepare("DELETE FROM general_forms WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    echo "<div class='alert alert-danger'>Document deleted.</div>";
}

// Update title or replace PDF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_id'])) {
    $id = intval($_POST['edit_id']);
    $newTitle = trim($_POST['edit_title']);

    // Optional file replacement
    if (isset($_FILES['edit_file']) && $_FILES['edit_file']['error'] === 0) {
        $newFile = uniqid() . "_" . basename($_FILES['edit_file']['name']);
        $target = "uploads/" . $newFile;

        if (move_uploaded_file($_FILES['edit_file']['tmp_name'], $target)) {
            // Delete old file
            $old = $conn->prepare("SELECT file_path FROM general_forms WHERE id = ?");
            $old->bind_param("i", $id);
            $old->execute();
            $oldFile = $old->get_result()->fetch_assoc();
            if ($oldFile && file_exists("uploads/" . $oldFile['file_path'])) {
                unlink("uploads/" . $oldFile['file_path']);
            }

            $stmt = $conn->prepare("UPDATE general_forms SET title = ?, file_path = ? WHERE id = ?");
            $stmt->bind_param("ssi", $newTitle, $newFile, $id);
        }
    } else {
        $stmt = $conn->prepare("UPDATE general_forms SET title = ? WHERE id = ?");
        $stmt->bind_param("si", $newTitle, $id);
    }

    $stmt->execute();
    echo "<div class='alert alert-success'>Document updated.</div>";
}

// Fetch documents
$docs = $conn->query("SELECT * FROM general_forms ORDER BY uploaded_at DESC");
?>

<!-- 🔧 Document Management Table (No Download Column) -->
<table class="table table-bordered mt-4">
    <thead class="table-dark">
        <tr>
            <th>#</th>
            <th>Title</th>
            <th>Edit</th>
            <th>Delete</th>
        </tr>
    </thead>
    <tbody>
        <?php $i = 1; while ($row = $docs->fetch_assoc()): ?>
            <tr>
                <td><?= $i++ ?></td>
                <td><?= htmlspecialchars($row['title']) ?></td>
                <td>
                    <form method="post" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                        <input type="hidden" name="edit_id" value="<?= $row['id'] ?>">
                        <input type="text" name="edit_title" class="form-control form-control-sm" value="<?= htmlspecialchars($row['title']) ?>" required>
                        <input type="file" name="edit_file" class="form-control form-control-sm" accept="application/pdf">
                        <button type="submit" class="btn btn-sm btn-warning">Update</button>
                    </form>
                </td>
                <td>
                    <a href="?delete=<?= $row['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this document?')">Delete</a>
                </td>
            </tr>
        <?php endwhile; ?>
    </tbody>
</table>
    <h1 class="mb-4 text-center">Internship Applications</h1>

    <table class="table table-bordered table-striped">
        <thead class="table-dark">
            <tr>
                <th>ID</th>
                <th>User Email</th>
                 <th>Passport</th>
                <th>Course</th>
                <th>Department</th>
                <th>Start Date</th>
                <th>End Date</th>
                <th>Status</th>
                <th>Document</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= htmlspecialchars($row['id']) ?></td>
                    <td><?= htmlspecialchars($row['email']) ?></td>
                    <td>
    <?php if (!empty($row['passport']) && file_exists("uploads/passports/" . $row['passport'])): ?>
        <img src="uploads/passports/<?= htmlspecialchars($row['passport']) ?>" alt="Passport" width="60" height="60" style="border-radius: 6px; object-fit: cover;">
    <?php else: ?>
        <span class="text-muted">No Passport</span>
    <?php endif; ?>
</td>

                    <td><?= htmlspecialchars($row['course']) ?></td>
                    <td><?= htmlspecialchars($row['department']) ?></td>
                    <td><?= htmlspecialchars(date('M d, Y', strtotime($row['start_date']))) ?></td>
                    <td><?= htmlspecialchars(date('M d, Y', strtotime($row['end_date']))) ?></td>
                    <td>
                        <span class="badge 
                            <?= $row['status'] === 'approved' ? 'bg-success' : 
                                ($row['status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                            <?= ucfirst($row['status']) ?>
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($row['attachment_pdf']) && file_exists(__DIR__ . "/uploads/{$row['attachment_pdf']}")): ?>
                            <a href="uploads/<?= urlencode($row['attachment_pdf']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">View PDF</a>
                        <?php else: ?>
                            <span class="text-muted">No document</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($row['status'] === 'pending'): ?>
                        <form method="POST" style="display:inline-block;">
                            <input type="hidden" name="application_id" value="<?= $row['id'] ?>" />
                            <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
                        </form>
                        <form method="POST" style="display:inline-block;">
                            <input type="hidden" name="application_id" value="<?= $row['id'] ?>" />
                            <button type="submit" name="action" value="reject" class="btn btn-sm btn-danger">Reject</button>
                        </form>
                        <?php endif; ?>
                        
                      
                        
                        <form method="POST" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to delete this application?');">
                            <input type="hidden" name="application_id" value="<?= $row['id'] ?>" />
                            <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="9" class="text-center">No internship applications found.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php $conn->close(); ?>



<?php
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = isset($_POST['form_title']) ? trim($_POST['form_title']) : '';

    if (empty($title)) {
        $message = "⚠️ Please provide a title for the form.";
    } elseif (!isset($_FILES['medical_form']) || $_FILES['medical_form']['error'] !== 0) {
        $message = "⚠️ Please upload a valid PDF file.";
    } else {
        $targetDir = "uploads/";
        $fileName = uniqid() . "_" . basename($_FILES["medical_form"]["name"]);
        $targetFile = $targetDir . $fileName;

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        if (move_uploaded_file($_FILES["medical_form"]["tmp_name"], $targetFile)) {
            $stmt = $conn->prepare("INSERT INTO general_forms (title, file_path) VALUES (?, ?)");
            $stmt->bind_param("ss", $title, $fileName);
            $stmt->execute();
            $message = "✅ PDF uploaded successfully.";
        } else {
            $message = "❌ Failed to upload file.";
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Upload Medical Form</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <style>
        body {
            padding: 2rem;
            position: relative;
        }
        .upload-button {
            position: absolute;
            top: 220px;
            right: 115px;
            z-index: 1050;
        }
        .btnn {
            width: 100%;
            color: gold;
            background-color: brown;
            border-radius: 29px;
              width: 100%;
            height: 48px;
            font-weight: 700;
            font-size: 1.125rem;
            border-radius: 0.75rem;
            background: linear-gradient(90deg, #1e3c72, #4ea1ff);
            border: none;
            transition: background 0.3s ease, transform 0.2s ease;
            box-shadow: 0 8px 20px rgb(78 161 255 / 0.5);
            user-select: none;
        }
        .btnn:hover {
            background: linear-gradient(90deg, #4ea1ff, #1e3c72);
            transform: scale(1.05);
            box-shadow: 0 12px 30px rgb(78 161 255 / 0.7);
            outline-offset: 3px;
            outline: 3px solid #1e3c72;
        }
        h5 {
             font-weight: 700;
            color: #1e3c72;
            margin-bottom: 1.75rem;
            text-align: center;
            text-shadow: 0 1px 2px rgba(0,0,0,0.1);
            justify-content: center;
        }

        /* Form inputs */
        input.form-control {
            height: 48px;
            font-size: 1rem;
            border-radius: 0.625rem;
            border: 1.8px solid #ced4da;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        input.form-control:focus {
            border-color: #4ea1ff;
            box-shadow: 0 0 8px #4ea1ff88;
            outline: none;
        }

        .form-label {
            font-weight: 700;
            color: #1e3c72;
            margin-bottom: 1.75rem;
            text-align: center;
            text-shadow: 0 1px 2px rgba(0,0,0,0.1);
            justify-content: center;
        }
        

    </style>
</head>
<body>

<!-- Top-right button to open modal -->
<div class="upload-button">
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadModal">
        Upload General Form
    </button>
</div>

<!-- Modal -->
<div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="uploadModalLabel">Upload General Form</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <?php if (isset($message)): ?>
                    <div class="alert alert-info p-2"><?= $message ?></div>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label for="form_title" class="form-label">Form Title</label>
                        <input type="text" class="form-control" id="form_title" name="form_title" placeholder="e.g. Medical Form" required>
                    </div>

                    <div class="mb-3">
                        <label for="medical_form" class="form-label">Select PDF</label>
                        <input type="file" class="form-control" id="medical_form" name="medical_form" accept="application/pdf" required>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btnn btn-success">Upload</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
include 'db.php';

if (isset($_POST['set_periods'])) {
    $attachment = $_POST['active_attachment'];
    $internship = $_POST['active_internship'];

    $stmt1 = $conn->prepare("UPDATE settings SET setting_value=? WHERE setting_key='active_attachment_period'");
    $stmt1->bind_param("s", $attachment);
    $stmt1->execute();

    $stmt2 = $conn->prepare("UPDATE settings SET setting_value=? WHERE setting_key='active_internship_period'");
    $stmt2->bind_param("s", $internship);
    $stmt2->execute();

    echo "<div class='alert alert-success'>Periods updated successfully!</div>";
}
?>

<!-- Bootstrap 5 CSS & JS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- ✅ Custom Button Position Using PX -->
<style>
    .top-right-btn {
        position: absolute;
        top: 125px;
        right: 120px;
        z-index: 1055;
    }
</style>

<!-- 🔹 Trigger Button -->
<div class="top-right-btn">
    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#periodModal">
        Set Active Periods
    </button>
</div>

<!-- 🔹 Modal -->
<div class="modal fade" id="periodModal" tabindex="-1" aria-labelledby="periodModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow rounded-4">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="periodModalLabel">Set Active Periods</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="attachment" class="form-label">Attachment Period</label>
                        <input type="text" name="active_attachment" id="attachment" class="form-control" placeholder="e.g. June 2025" required>
                    </div>
                    <div class="mb-3">
                        <label for="internship" class="form-label">Internship Period</label>
                        <input type="text" name="active_internship" id="internship" class="form-control" placeholder="e.g. July 2025" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="set_periods" class="btn btn-success">Save Periods</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>



</body>
</html>
