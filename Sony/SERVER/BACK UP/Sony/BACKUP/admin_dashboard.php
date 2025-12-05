<?php
session_start();

if (!isset($_SESSION['admin_user'])) {
    header("Location: admin_login.php");
    exit();
}

// Auto logout after 30 mins inactivity
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    session_unset();
    session_destroy();
    header("Location: login.php?timeout=1");
    exit();
}

$_SESSION['last_activity'] = time();

include 'db.php';

// Fetch active period
$period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
if (!$period_result || $period_result->num_rows === 0) {
    die("Active attachment period not set. Contact admin.");
}
$active_period = $period_result->fetch_assoc()['setting_value'];

// Fetch applications only from active period
$sql = "SELECT applications.*, users.name, users.email, users.institution, users.passport, applications.phone_number
        FROM applications 
        JOIN users ON applications.user_id = users.id
        WHERE applications.application_period = ?
        ORDER BY applications.id DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("s", $active_period);
$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    die("Query failed: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Admin Dashboard - Sony Sugar Attachment Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        body {
            background: linear-gradient(135deg, #1e3c72, #4ea1ff);
            min-height: 100vh;
            color: #222831;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 2rem 1rem;
            /* Performance optimizations */
            will-change: auto;
            contain: layout style paint;
        }
        .container-fluid {
            background: #ffffffdd;
            border-radius: 1rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
            padding: 2rem 2.5rem;
            max-width: 100%;
            margin: 0 auto;
            height: 100%;
            /* Performance optimizations */
            will-change: transform;
            transform: translateZ(0);
            contain: layout style paint;
        }
        h2 {
            font-weight: 700;
            color: #1e3c72;
            text-align: center;
            margin-bottom: 2rem;
            text-shadow: 0 1px 2px rgba(0,0,0,0.1);
            user-select: none;
        }
        .btn-logout {
            background: #ff4e4e;
            border: none;
            font-weight: 600;
            box-shadow: 0 5px 15px rgba(255, 78, 78, 0.4);
            transition: background 0.3s ease, transform 0.2s ease;
            margin-bottom: 1.5rem;
            /* Performance optimization */
            will-change: transform, background-color;
        }
        .btn-logout:hover {
            background: #e03e3e;
            transform: scale(1.05) translateZ(0);
        }
        table {
            background: white;
            border-radius: 0.75rem;
            overflow: hidden;
            box-shadow: 0 6px 20px rgba(0,0,0,0.1);
            width: 100% !important; /* Force full width */
            table-layout: auto; /* Let columns size naturally */
            word-wrap: break-word; /* Wrap long content */
            /* Performance optimization */
            will-change: transform;
            transform: translateZ(0);
        }
        thead {
            background: linear-gradient(90deg, #1e3c72, #4ea1ff);
            color: goldenrod;
            font-weight: 600;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        tbody tr {
            transition: background 0.3s ease;
            /* Performance optimization */
            will-change: background-color;
        }
        tbody tr:hover {
            background: #f1faff;
            transform: translateZ(0);
        }
        td, th {
            vertical-align: middle !important;
            padding: 0.6rem 0.75rem;
            font-size: 0.9rem;
            text-align: center;
            word-break: break-word;
            color: goldenrod;
            /* Performance optimization */
            will-change: color;
        }
        td:nth-child(8) { /* Message column */
            text-align: left;
            max-width: 350px;
            white-space: normal !important;
            font-size: 0.88rem;
        }
        .btn-sm {
            font-weight: 600;
            padding: 0.35rem 0.75rem;
            border-radius: 0.5rem;
            box-shadow: 0 3px 10px rgb(78 161 255 / 0.3);
            transition: transform 0.2s ease;
            font-size: 0.85rem;
            white-space: nowrap;
            /* Performance optimization */
            will-change: transform;
        }
        .btn-sm:hover {
            transform: scale(1.05) translateZ(0);
        }
        .btn-success {
            background: #4ea1ff;
            border: none;
        }
        .btn-success:hover {
            background: #1e3c72;
        }
        .btn-danger {
            background: #ff4e4e;
            border: none;
        }
        .btn-danger:hover {
            background: #d43939;
        }
        .btn-outline-primary {
            border-color: #4ea1ff;
            color: #4ea1ff;
            font-size: 0.9rem;
            white-space: nowrap;
        }
        .btn-outline-primary:hover {
            background-color: #4ea1ff;
            color: white;
        }

        /* Loading state for table */
        .table-loading {
            position: relative;
            opacity: 0.7;
            pointer-events: none;
        }

        .table-loading::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 40px;
            height: 40px;
            margin: -20px 0 0 -20px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #4ea1ff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            z-index: 100;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Status badges with better styling */
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .status-approved {
            background: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }

        .status-rejected {
            background: #f8d7da;
            color: #842029;
            border: 1px solid #f5c2c7;
        }

        /* Search and filter controls */
        .controls-row {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .search-box {
            flex: 1;
            min-width: 200px;
            position: relative;
        }

        .search-box input {
            width: 100%;
            padding: 0.5rem 1rem 0.5rem 2.5rem;
            border: 1px solid #ced4da;
            border-radius: 0.5rem;
            font-size: 0.9rem;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .search-box input:focus {
            border-color: #4ea1ff;
            box-shadow: 0 0 8px #4ea1ff88;
            outline: none;
        }

        .search-box::before {
            content: '🔍';
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            font-size: 0.9rem;
        }

        .filter-dropdown {
            padding: 0.5rem 1rem;
            border: 1px solid #ced4da;
            border-radius: 0.5rem;
            background: white;
            font-size: 0.9rem;
            cursor: pointer;
            transition: border-color 0.3s ease;
        }

        .filter-dropdown:focus {
            border-color: #4ea1ff;
            outline: none;
        }

        /* Responsive improvements */
        @media (max-width: 1200px) {
            body {
                padding: 1.5rem 1rem;
            }
            td:nth-child(8) {
                max-width: 250px;
            }
            .controls-row {
                flex-direction: column;
                align-items: stretch;
            }
        }
        @media (max-width: 992px) {
            td:nth-child(8) {
                max-width: 200px;
                font-size: 0.85rem;
            }
            .btn-sm {
                font-size: 0.75rem;
                padding: 0.3rem 0.6rem;
            }
            .controls-row {
                gap: 0.5rem;
            }
        }
        @media (max-width: 768px) {
            body {
                padding: 1rem 0.5rem;
            }
            .btn-logout {
                display: block;
                width: 100%;
                margin-bottom: 1rem;
            }
            table {
                font-size: 0.85rem;
            }
            td:nth-child(8) {
                max-width: 150px;
                font-size: 0.8rem;
            }
            .container-fluid {
                padding: 1rem;
            }
            .controls-row {
                margin-bottom: 1rem;
            }
        }

        /* Reduced motion support */
        @media (prefers-reduced-motion: reduce) {
            tbody tr {
                transition: none;
            }
            
            .btn-logout:hover,
            .btn-sm:hover {
                transform: none;
            }
            
            .table-loading::after {
                animation: none;
            }
        }

        /* High contrast mode support */
        @media (prefers-contrast: high) {
            .container-fluid {
                background: #ffffff;
                border: 2px solid #000;
            }
            
            table {
                border: 2px solid #000;
            }
            
            thead {
                background: #000;
                color: #fff;
            }
            
            tbody tr:hover {
                background: #f0f0f0;
            }
        }

        /* Focus indicators for better accessibility */
        .btn-logout:focus-visible,
        .btn-sm:focus-visible,
        .search-box input:focus-visible,
        .filter-dropdown:focus-visible {
            outline: 3px solid #4ea1ff;
            outline-offset: 2px;
        }
    </style>
</head>
<style>
    html, body {
  height: 100%;
  margin: 0;
  padding: 0;
  overflow: hidden; /* prevent page scroll */
}

.container-fluid {
  width: 100vw;
  height: 100vh;
  padding: 1.5rem 2rem;
  box-sizing: border-box;
  overflow-y: auto; /* scroll vertically inside container */
  overflow-x: hidden; /* no horizontal scroll */
  background: #ffffffdd;
  border-radius: 0; /* remove rounding for full screen */
  box-shadow: none; /* remove shadow for fullscreen */
  display: flex;
  flex-direction: column;
}

h2, h4 {
  flex-shrink: 0; /* keep headings fixed */
  user-select: none;
}

.table-responsive {
  flex-grow: 1; /* take remaining space */
  overflow-y: auto; /* vertical scroll for table */
  margin-top: 1rem;
}

/* Optional: reduce padding inside cells a bit for full screen */
td, th {
  padding: 0.4rem 0.6rem;
  font-size: 0.9rem;
}

/* Make logout button aligned top right, no float */
.btn-logout {
  align-self: flex-end;
  margin-bottom: 1rem;
}.logo-img {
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
#delete-alert {
    display: none;
}

#delete-alert.show-alert {
    display: block;
}

.btnn {
    color: gold;
    background-color: #0057a4;
    border-radius: 20px;
    box-shadow: 0 4px 14px rgb(55 65 81 / 0.4);
    font-weight: bold;
}

.btnn:hover {
    color: goldenrod;
     background-color: #0057a4;
    border-radius: 20px;
    background-color: #1e40af;
      box-shadow:
        0 8px 26px rgb(30 64 175 / 0.6);
      transform: translateY(-3px) scale(1.05);
      outline-offset: 3px;
      outline: 2px solid #1e40af;
}

.input {
    height: 48px;
            font-size: 1rem;
            border-radius: 0.625rem;
            border: 1.8px solid #ced4da;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
            height: auto;
            background:rgb(16, 88, 72);
            color: goldenrod;
            font-weight: auto;
}
.input:focus {
     border-color: #4ea1ff;
            box-shadow: 0 0 8px #4ea1ff88;
            outline: none;

}
 .label {
            color: black;
            font-weight: bolder;
        }

</style>
<script>
  setTimeout(() => {
    const alert = document.querySelector('.alert-success');
    if (alert) {
      alert.classList.add('hide');
    }
  }, 4000); // hide after 4 seconds
</script>

<body>


<div class="container-fluid">
     <div class="logo-img">
    <img src="sony logo.png" alt="Logo">
  </div>
  
<?php
include 'db.php';

// Update portal status if form is submitted
if (isset($_POST['toggle_portal'])) {
    $new_status = $_POST['portal_status'];
    $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'portal_status'");
    $stmt->bind_param("s", $new_status);
    $stmt->execute();
    $stmt->close();
}

// Get current portal status
$current_status = 'unknown';
$stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'portal_status' LIMIT 1");
$stmt->execute();
$stmt->bind_result($current_status);
$stmt->fetch();
$stmt->close();
?>

<style>
    .portal-status-container {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1000;
        background: rgba(30, 60, 114, 0.9);
        border-radius: 8px;
        padding: 12px;
        border: 1px solid goldenrod;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        backdrop-filter: blur(5px);
        transition: all 0.3s ease;
    }

    .portal-status-container:hover {
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
    }

    .portal-form {
        display: flex;
        gap: 10px;
        align-items: center;
    }

    .portal-form .label {
        color: goldenrod;
        font-weight: 600;
        margin-right: 8px;
        white-space: nowrap;
    }

    .portal-form .input {
        height: 36px;
        padding: 0 12px;
        border-radius: 6px;
        border: 1px solid rgba(218, 165, 32, 0.5);
        background-color: rgba(0, 0, 0, 0.2);
        color: goldenrod;
        font-weight: 500;
        min-width: 120px;
    }

    .portal-form .btnn {
        background: linear-gradient(to right, #1e3c72, #4ea1ff);
        color: goldenrod;
        border: none;
        padding: 0 16px;
        height: 36px;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .portal-form .btnn:hover {
        background: linear-gradient(to right, #172f5a, #3d8ae5);
        transform: translateY(-1px);
    }

    @media (max-width: 768px) {
        .portal-status-container {
            top: 10px;
            right: 10px;
            padding: 8px;
        }
        
        .portal-form {
            flex-direction: column;
            gap: 8px;
        }
        
        .portal-form .label {
            margin-right: 0;
            font-size: 14px;
        }
        
        .portal-form .input,
        .portal-form .btnn {
            width: 100%;
            height: 32px;
        }
    }
</style>

<div class="portal-status-container">
    <!-- Portal status message -->
    <div style="color: white; font-weight: bold; margin-bottom: 8px;">
        <?php echo $current_status === 'open' ? '🔓 Portal is <span style="color: lime;">OPEN</span>' : '🔒 Portal is <span style="color: red;">CLOSED</span>'; ?>
    </div>

    <!-- Portal toggle form -->
    <form method="POST" class="portal-form">
        <label class="label">Portal Status:</label>
        <select class="input" name="portal_status">
            <option value="open" <?php if ($current_status === 'open') echo 'selected'; ?>>Open</option>
            <option value="closed" <?php if ($current_status === 'closed') echo 'selected'; ?>>Closed</option>
        </select>
        <button class="btnn" type="submit" name="toggle_portal">Save</button>
    </form>
</div>

<script>
// Get current status from PHP
const currentStatus = "<?= $current_status ?>";

// Set the correct option as selected
document.addEventListener('DOMContentLoaded', () => {
    const select = document.getElementById('portal_status');
    if (select) {
        select.value = currentStatus;
    }
});
</script>
 <style>
    .rp-date-form {
        position: fixed;
        top: 20px;
        left: 20px; /* Changed from right to left */
        z-index: 1000;
        background: rgba(30, 60, 114, 0.9);
        border-radius: 8px;
        padding: 12px;
        border: 1px solid goldenrod;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        backdrop-filter: blur(5px);
        transition: all 0.3s ease;
    }

    .rp-date-form:hover {
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
    }

    .rp-date-form .portal-form {
        display: flex;
        gap: 10px;
        align-items: center;
    }

    .rp-date-form .label {
        color: goldenrod;
        font-weight: 600;
        margin-right: 8px;
        white-space: nowrap;
    }

    .rp-date-form .input {
        height: 36px;
        padding: 0 12px;
        border-radius: 6px;
        border: 1px solid rgba(218, 165, 32, 0.5);
        background-color: rgba(0, 0, 0, 0.2);
        color: goldenrod;
        font-weight: 500;
        min-width: 120px;
    }

    .rp-date-form .btnn {
        background: linear-gradient(to right, #1e3c72, #4ea1ff);
        color: goldenrod;
        border: none;
        padding: 0 16px;
        height: 36px;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .rp-date-form .btnn:hover {
        background: linear-gradient(to right, #172f5a, #3d8ae5);
        transform: translateY(-1px);
    }

    @media (max-width: 768px) {
        .rp-date-form {
            top: 10px;
            left: 10px; /* Changed from right to left */
            padding: 8px;
        }
        
        .rp-date-form .portal-form {
            flex-direction: column;
            gap: 8px;
        }
        
        .rp-date-form .label {
            margin-right: 0;
            font-size: 14px;
        }
        
        .rp-date-form .input,
        .rp-date-form .btnn {
            width: 100%;
            height: 32px;
        }
    }
</style>
<a href="interns.php" class="btn btn-primary verify-btn">Verify Interns</a>

<style>
.verify-btn {
    transition: all 0.3s ease;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    font-weight: 600;
    padding: 10px 20px;
    color: gold;
    background-color:rgb(27, 31, 34);
}

.verify-btn:hover {
    background-color:rgb(58, 64, 72);
    color: goldenrod;
    transform: scale(1.05);
    box-shadow: 0 6px 20px rgba(13, 110, 253, 0.3);
}
</style>




<form method="POST" action="update_reporting_date.php" class="rp-date-form">
    <div class="portal-form">
        <label class="label" for="reporting_date">Set Reporting Date:</label>
        <input class="input" type="date" id="reporting_date" name="reporting_date" required>
        <button class="btnn" type="submit">Save Date</button>
    </div>
</form>
  <a href="approved_applicants.php" class="btn-approved">
    🖨️ View & Print Approved Applicants
</a>

<style>
.btn-approved {
    display: inline-block;
    background: linear-gradient(135deg,rgb(21, 26, 55),rgb(4, 32, 80));
    color: gold;
    font-weight: 600;
    padding: 0.6rem 1.2rem;
    border-radius: 0.6rem;
    text-decoration: none;
    transition: background 0.3s ease, transform 0.2s ease;
    box-shadow: 0 4px 12px rgba(3, 6, 49, 0.9);
    margin-bottom: 1rem;
    font-weight: bold;
    text-align: center;
}
.btn-approved:hover {
    background: linear-gradient(135deg,rgb(26, 24, 71),rgb(12, 30, 71));
    transform: scale(1.05);
    color: goldenrod;
    text-decoration: none;
}


 .dashboard-title {
            font-weight: 600;
            color: #00264d;
        }

        .btn-custom {
            background-color: #0057a4;
            color: #fff;
            transition: all 0.3s ease;
        }

        .btn-custom:hover {
            background-color: #004080;
        }

        .custom-table th {
            background-color: #003366;
            color: #fff;
            text-align: center;
        }

        .custom-table td {
            vertical-align: middle;
        }

        .badge-status {
            padding: 6px 12px;
            font-size: 0.8rem;
            border-radius: 20px;
        }

        .badge-pending {
            background-color: #ffc107;
            color: #212529;
        }

        .badge-approved {
            background-color: #28a745;
            color: #fff;
        }

        .badge-rejected {
            background-color: #dc3545;
            color: #fff;
        }

        .fade-in {
            animation: fadeIn 0.7s ease-in-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .list-group-item {
            border-left: 5px solid #0057a4;
        }

        .list-group-item.fw-bold {
            background-color: #e9f5ff;
        }

        .card {
            border: none;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

       
</style>

    <h2>All Applications</h2>
    <a href="logout.php" class="btn btn-logout float-end">Logout</a>
    

    <?php if ($result->num_rows > 0): ?>
    <div class="table-responsive">
    <table class="table table-bordered custom-table m-0">
        <?php if (isset($_GET['deleted'])): ?>
    <div id="delete-alert" class="alert alert-success text-center fw-semibold show-alert">
        Application deleted successfully.
    </div>
<?php else: ?>
    <div id="delete-alert" class="alert alert-success text-center fw-semibold"></div>
<?php endif; ?>

      <thead>
    <tr>
        <th>Serial No</th>
        <th>Applicant</th>
        <th>Email</th>
         <th>Phone Number</th>
        <th>Institution</th>
        <th>Course</th>
        <th>Department</th>
        <th>Period</th>
        <th>Passport</th> <!-- New column -->
        <th>Document</th>
        <th>Status</th>
        <th>Action</th>
    </tr>
</thead>
<tbody>
<?php while ($app = $result->fetch_assoc()): ?>
    <tr>
        <td><?= htmlspecialchars($app['id']) ?></td>
        <td><?= htmlspecialchars($app['name']) ?></td>
        <td><?= htmlspecialchars($app['email']) ?></td>
        <td><?= htmlspecialchars($app['phone_number']) ?></td>
        <td><?= htmlspecialchars($app['institution']) ?></td>
        <td><?= htmlspecialchars($app['course']) ?></td>
        <td><?= htmlspecialchars($app['department']) ?></td>
        <td><?= htmlspecialchars($app['start_date']) . ' to ' . htmlspecialchars($app['end_date']) ?></td>
       

       <td>
    <?php
        $passportFile = $app['passport'];
        $passportRelativePath = 'uploads/passports/' . $passportFile;
        $passportAbsolutePath = __DIR__ . '/uploads/passports/' . $passportFile;

        if (!empty($passportFile) && file_exists($passportAbsolutePath)):
    ?>
        <img src="<?= htmlspecialchars($passportRelativePath) ?>" alt="Passport" 
             style="width: 60px; height: 60px; object-fit: cover; border-radius: 50%; box-shadow: 0 0 6px rgba(0,0,0,0.2);" />
    <?php else: ?>
        <span class="text-muted">No Image</span>
    <?php endif; ?>
</td>


        <td>
            <?php if (!empty($app['document_path'])): ?>
                <a href="uploads/<?= htmlspecialchars($app['document_path']) ?>" target="_blank" class="btn btn-outline-primary btn-sm" rel="noopener noreferrer">
                    View Document
                </a>
            <?php else: ?>
                <span class="text-muted">No Document</span>
            <?php endif; ?>
        </td>
        <td>
            <?php 
                $statusClass = $app['status'] === 'approved' ? 'text-success' : 
                               ($app['status'] === 'rejected' ? 'text-danger' : 'text-warning');
            ?>
            <span class="<?= $statusClass ?> fw-bold"><?= ucfirst(htmlspecialchars($app['status'])) ?></span>
        </td>
<td>
    <?php if ($app['status'] === 'pending'): ?>
        <a href="update_status.php?id=<?= $app['id'] ?>&status=approved" class="btn btn-success btn-sm mb-1">Approve</a>
        <a href="update_status.php?id=<?= $app['id'] ?>&status=rejected" class="btn btn-danger btn-sm mb-1">Reject</a>
    <?php endif; ?>
    
    <a href="delete_application.php?id=<?= $app['id'] ?>" class="btn btn-outline-danger btn-sm"
       onclick="return confirm('Are you sure you want to delete this application? This action cannot be undone.')">
        Delete
    </a>
</td>


    </tr>
<?php endwhile; ?>
</tbody>

    </table>
    </div>
    <?php else: ?>
        <div class="alert alert-info text-center fw-semibold">No applications found.</div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>


</body>
</html>
