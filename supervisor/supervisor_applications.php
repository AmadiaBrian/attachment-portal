<?php
session_start();
require __DIR__ . '/../db.php';
// Ensure supervisor is logged in
if (!isset($_SESSION['supervisor_id'])) {
    header("Location: ../supervisor_login.php");
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];

// Get supervisor's department information
$supervisor_sql = "SELECT department FROM supervisors WHERE id = ?";
$stmt = mysqli_prepare($conn, $supervisor_sql);
mysqli_stmt_bind_param($stmt, 'i', $supervisor_id);
mysqli_stmt_execute($stmt);
$supervisor_result = mysqli_stmt_get_result($stmt);
$supervisor = $supervisor_result ? mysqli_fetch_assoc($supervisor_result) : null;

if (!$supervisor) {
    die("Supervisor not found.");
}

$supervisor_department = $supervisor['department'];

// Get selected filters from URL
$selected_department = $supervisor_department; // Force supervisor's department
$selected_course = $_GET['course'] ?? '';

// Get unique courses for the supervisor's department
$course_sql = "SELECT DISTINCT course FROM applications 
              WHERE department = ? AND course IS NOT NULL AND course != '' 
              ORDER BY course";
$stmt = mysqli_prepare($conn, $course_sql);
mysqli_stmt_bind_param($stmt, 's', $selected_department);
mysqli_stmt_execute($stmt);
$course_result = mysqli_stmt_get_result($stmt);
$courses = [];
while ($row = mysqli_fetch_assoc($course_result)) {
    $courses[] = $row['course'];
}

// Get active period
$period_result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'active_attachment_period'");
if (!$period_result || $period_result->num_rows === 0) {
    die("Active attachment period not set. Contact admin.");
}
$active_period = $period_result->fetch_assoc()['setting_value'];

// Handle search and filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';

// Build the base query
$sql = "SELECT a.*, a.id AS application_id, u.name, u.email, u.phone, u.institution, u.passport, a.document_path 
        FROM applications a
        INNER JOIN users u ON a.user_id = u.id
        WHERE a.department = ? 
        AND a.application_period = ?";

// Add parameters
$params = array($selected_department, $active_period);
$types = "ss";

// Add course filter if selected
if (!empty($selected_course)) {
    $sql .= " AND a.course = ?";
    $params[] = $selected_course;
    $types .= "s";
}

// Add search condition
if (!empty($search)) {
    $sql .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.institution LIKE ? OR a.department LIKE ? OR a.message LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, array_fill(0, 6, $searchTerm));
    $types .= str_repeat("s", 6);
}

// Add status filter
if (!empty($status)) {
    $sql .= " AND a.status = ?";
    $params[] = $status;
    $types .= "s";
}

// Add date filters
if (!empty($start_date)) {
    $sql .= " AND DATE(a.start_date) >= ?";
    $params[] = $start_date;
    $types .= "s";
}

if (!empty($end_date)) {
    $sql .= " AND DATE(a.end_date) <= ?";
    $params[] = $end_date;
    $types .= "s";
}

// Add sorting
$sql .= " ORDER BY a.created_at DESC";

// Prepare and execute the query
$stmt = mysqli_prepare($conn, $sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$applications = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        // Ensure application id is integer and aliased safely
        if (isset($row['application_id'])) { $row['application_id'] = (int)$row['application_id']; }
        $applications[] = $row;
    }
}
$totalApplications = count($applications);

// Precompute latest approvals for all loaded applications in ONE query
$latestApprovals = [];
$appIds = array_column($applications, 'application_id');
$appIds = array_filter(array_map('intval', $appIds));
if (!empty($appIds)) {
    $idList = implode(',', $appIds);
    // Limit to approvals made by the CURRENT supervisor only
    $sid = (int)$_SESSION['supervisor_id'];
    $sqlLatest = "SELECT aa.application_id, aa.action, aa.created_at
                  FROM application_approvals aa
                  JOIN (
                      SELECT application_id, MAX(created_at) AS max_created
                      FROM application_approvals
                      WHERE application_id IN ($idList) AND supervisor_id = $sid
                      GROUP BY application_id
                  ) latest ON aa.application_id = latest.application_id AND aa.created_at = latest.max_created
                  WHERE aa.supervisor_id = $sid";
    $lr = $conn->query($sqlLatest);
    if ($lr) {
        while ($r = $lr->fetch_assoc()) {
            $latestApprovals[(int)$r['application_id']] = $r;
        }
    }
}

// Compute supervisor-specific status counts for quick reports
$statusCounts = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
];
foreach ($applications as $app) {
    $aid = (int)$app['application_id'];
    $curr = isset($latestApprovals[$aid]) ? strtolower($latestApprovals[$aid]['action']) : 'pending';
    if (!isset($statusCounts[$curr])) { $statusCounts[$curr] = 0; }
    $statusCounts[$curr]++;
}

// Compute department counts for reports
$departmentCounts = [];
foreach ($applications as $app) {
    $dept = $app['department'] ?? 'Unknown';
    if (!is_string($dept) || $dept === '') { $dept = 'Unknown'; }
    $departmentCounts[$dept] = ($departmentCounts[$dept] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>View Applications - Supervisor Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar {
            background: linear-gradient(135deg,rgb(179, 166, 158),rgb(84, 133, 104));
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .sidebar {
            min-height: calc(100vh - 56px);
            background: #fff;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1);
        }
        .sidebar .nav-link {
            color: #333;
            padding: 10px 20px;
            margin: 5px 0;
            border-radius: 5px;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: #e9ecef;
            color: #1e3c72;
            font-weight: 500;
        }
        .sidebar .nav-link i {
            width: 24px;
            text-align: center;
            margin-right: 8px;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
        }
        .card-header {
            background: #fff;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
        }
        .table th {
            font-weight: 600;
            border-top: none;
            color: #495057;
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        .status-approved {
            background-color: #d4edda;
            color: #155724;
        }
        .status-rejected {
            background-color: #f8d7da;
            color: #721c24;
        }
        .search-box {
            position: relative;
        }
        .search-box .form-control {
            padding-left: 40px;
            border-radius: 20px;
            border: 1px solid #dee2e6;
        }
        .search-box i {
            position: absolute;
            left: 15px;
            top: 12px;
            color: #6c757d;
        }
        .btn-filter {
            border: 1px solid #dee2e6;
            border-radius: 20px;
            margin-left: 10px;
            padding: 5px 15px;
        }
        /* Reports Section Enhancements */
        .report-card .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .report-title {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .report-title .icon {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: linear-gradient(135deg, #e9f5f0, #f4f9ff);
            color: #2c7a7b;
        }
        .report-subtitle {
            color: #6c757d;
            font-size: 0.9rem;
            margin: 0;
        }
        .report-toolbar .btn {
            border-radius: 30px;
        }
        .chart-container {
            position: relative;
            height: 260px;
            background: #fff;
            border: 1px solid rgba(0,0,0,0.05);
            border-radius: 10px;
            padding: 10px;
        }
        .chart-legend {
            margin-top: 10px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px 14px;
        }
        .legend-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.85rem;
            color: #495057;
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 20px;
            padding: 4px 10px;
        }
        .legend-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
        }
        /* Scrollable tables with sticky headers */
        .table-scroll {
            max-height: 420px;
            overflow: auto;
        }
        /* Slightly smaller height inside the status/actions section */
        #status-actions .table-scroll {
            max-height: 360px;
        }
        /* Make table headers stick to top of the scroll container */
        .table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            background-color: #f8f9fa;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <img src="../sony logo.png" alt="Sony Sugar" height="40" class="d-inline-block align-top">
                <span class="ms-2">Attachment Portal</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['supervisor_name'] ?? 'Supervisor'); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="supervisor_profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-2 p-0 sidebar">
                <div class="d-flex flex-column p-3">
                    <ul class="nav nav-pills flex-column mb-auto">
                        <li class="nav-item">
                            <a id="navDashboard" href="../supervisor" class="nav-link">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a id="navApplications" href="supervisor_applications.php" class="nav-link">
                                <i class="fas fa-file-alt"></i> Course Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a id="navReports" href="supervisor_applications.php#reports" class="nav-link">
                                <i class="fas fa-chart-bar"></i> Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a id="navStatus" href="supervisor_applications.php#status-actions" class="nav-link">
                                <i class="fas fa-list"></i> Status & Actions
                            </a>
                    </div>
                </div>

                <!-- Main Content -->
                <div class="col-md-10 p-4">
                    <div class="card mb-4 border-0 shadow-sm">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h2 class="mb-0">
                                    Applications 
                                    <span class="text-muted">(<?php echo htmlspecialchars($selected_department); ?>)</span>
                                    <?php if (!empty($selected_course)): ?>
                                        <span class="text-muted">/ <?php echo htmlspecialchars($selected_course); ?></span>
                                    <?php endif; ?>
                                    <span class="badge bg-warning text-dark ms-2">Active Period: <?php echo htmlspecialchars($active_period); ?></span>
                                </h2>
                                <a href="supervisor_applications.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-sync-alt me-1"></i> Refresh
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Department and Course Filters -->
                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h5 class="mb-0">
                                <i class="fas fa-filter me-2"></i>Filters
                            </h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" action="" class="mb-0">
                                <input type="hidden" name="department" value="<?php echo htmlspecialchars($selected_department); ?>">
                                <div class="row g-3">
                                    <div class="col-md-5">
                                        <label for="department" class="form-label">Department</label>
                                        <input type="text" 
                                               class="form-control bg-light" 
                                               value="<?php echo htmlspecialchars($selected_department); ?>" 
                                               readonly>
                                    </div>
                                    <div class="col-md-5">
                                        <label for="course" class="form-label">Course</label>
                                        <select class="form-select" id="course" name="course" onchange="this.form.submit()">
                                            <option value="">All Courses</option>
                                            <?php 
                                            $has_default = false;
                                            $default_course = $supervisor_course ?? '';
                                            
                                            // If no course is selected in URL and supervisor has a course, select it by default
                                            if (empty($_GET['course']) && !empty($default_course) && in_array($default_course, $courses)) {
                                                $selected_course = $default_course;
                                            }
                                            
                                            foreach ($courses as $course): 
                                                $is_default = ($course === $default_course);
                                                $is_selected = ($selected_course === $course);
                                                $has_default = $has_default || $is_default;
                                            ?>
                                                <option value="<?php echo htmlspecialchars($course); ?>" <?php echo $is_selected ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($course); ?>
                                                    <?php if ($is_default) echo ' (My Course)'; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2 d-flex align-items-end">
                                        <a href="?" class="btn btn-outline-secondary w-100">Reset Filters</a>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Stats Cards -->
                    <div class="row g-3 mb-4">
                        <div class="col-sm-6 col-lg-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <div class="text-success">Approved</div>
                                    <div class="display-6 fw-bold text-success"><?php echo (int)($statusCounts['approved'] ?? 0); ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <div class="text-danger">Rejected</div>
                                    <div class="display-6 fw-bold text-danger"><?php echo (int)($statusCounts['rejected'] ?? 0); ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <div class="text-warning">Pending</div>
                                    <div class="display-6 fw-bold text-warning"><?php echo (int)($statusCounts['pending'] ?? 0); ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <div class="text-primary">Total</div>
                                    <div class="display-6 fw-bold text-primary"><?php echo (int)$totalApplications; ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Search Bar -->
                    <div class="card mb-4">
                        <div class="card-body">
                            <form action="" method="get" class="mb-0">
                                <input type="hidden" name="department" value="<?php echo htmlspecialchars($selected_department); ?>">
                                <?php if (!empty($selected_course)): ?>
                                    <input type="hidden" name="course" value="<?php echo htmlspecialchars($selected_course); ?>">
                                <?php endif; ?>
                                <div class="search-box">
                                    <i class="fas fa-search"></i>
                                    <input type="text" name="search" class="form-control" placeholder="Search applications..." value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </form>
                            <span class="icon"><i class="fas fa-chart-pie"></i></span>
                            <div>
                                <strong>Reports</strong>
                                <p class="report-subtitle mb-0">Overview of supervisor actions and departmental distribution</p>
                            </div>
                        </div>
                        <div class="report-toolbar">
                            <button id="btnDownloadPng" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-download me-1"></i> Download Charts (PNG)
                            </button>
                            <button id="btnExportCsv" class="btn btn-outline-secondary btn-sm ms-2">
                                <i class="fas fa-file-csv me-1"></i> Export Data (CSV)
                            </button>
                            <button id="btnToggleStatus" class="btn btn-outline-primary btn-sm ms-2">
                                <i class="fas fa-list me-1"></i> Status & Actions
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-4">
                            <div class="col-md-6">
                                <h6 class="text-muted">Status Distribution</h6>
                                <div class="chart-container">
                                    <canvas id="statusChart"></canvas>
                                </div>
                                <div id="statusLegend" class="chart-legend"></div>
                            </div>
                            <div class="col-md-6">
                                <h6 class="text-muted">Applications by Department</h6>
                                <div class="chart-container">
                                    <canvas id="deptChart"></canvas>
                                </div>
                                <div id="deptLegend" class="chart-legend"></div>
                            </div>
                        </div>

                        <!-- Integrated Supervisor Status & Actions (hidden by default) -->
                        <hr class="my-4">
                        <div id="status-actions" class="mt-2 d-none">
                            <h6 class="text-muted mb-3">Supervisor Status & Actions</h6>
                            <div class="table-responsive table-scroll">
                                <table class="table table-striped mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Applicant</th>
                                            <th>Course</th>
                                            <th>Supervisor Status</th>
                                            <th>Last Approval</th>
                                            <th>When</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $i=1; foreach ($applications as $app): ?>
                                            <?php
                                                $aid = (int)$app['application_id'];
                                                $lastAction = isset($latestApprovals[$aid]) ? $latestApprovals[$aid]['action'] : null;
                                                $lastWhen = isset($latestApprovals[$aid]) ? $latestApprovals[$aid]['created_at'] : null;
                                                $currentStatus = $lastAction ? $lastAction : 'pending';
                                                $statusClass = 'status-' . strtolower($currentStatus);
                                            ?>
                                            <tr>
                                                <td><?php echo $i++; ?></td>
                                                <td><?php echo htmlspecialchars($app['name']); ?></td>
                                                <td><?php echo htmlspecialchars($app['course']); ?></td>
                                                <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo ucfirst($currentStatus); ?></span></td>
                                                <td><?php echo $lastAction ? ucfirst($lastAction) : '<span class="text-muted">—</span>'; ?></td>
                                                <td><?php echo $lastWhen ? date('M j, Y g:i a', strtotime($lastWhen)) : '<span class="text-muted">—</span>'; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php if ($totalApplications === 0): ?>
                                <div class="text-center py-4 text-muted">No records to display.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Applications Table -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Applications List</h5>
                        <span class="badge bg-primary"><?php echo $totalApplications; ?> applications</span>
                    </div>
                    <div class="card-body p-0">
                        <?php if ($totalApplications > 0): ?>
                            <div class="table-responsive table-scroll">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Applicant</th>
                                            <th>Email</th>
                                            <th>Institution</th>
                                            <th>Department</th>
                                            <th>Period</th>
                                            <th>Document</th>
                                            <th>Supervisor Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; foreach ($applications as $app): ?>
                                            <tr>
                                                <td><?php echo $counter++; ?></td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <?php if (!empty($app['passport'])): ?>
                                                            <?php 
                                                                $passportVal = $app['passport'];
                                                                $passportPath = (strpos($passportVal, '/') !== false || strpos($passportVal, '\\') !== false)
                                                                    ? $passportVal 
                                                                    : '../uploads/passports/' . $passportVal;
                                                            ?>
                                                            <img src="<?php echo htmlspecialchars($passportPath); ?>" alt="Passport" class="rounded-circle me-2" width="32" height="32" style="object-fit: cover;">
                                                        <?php else: ?>
                                                            <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center me-2" style="width: 32px; height: 32px;">
                                                                <i class="fas fa-user"></i>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php echo htmlspecialchars($app['name']); ?>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($app['email']); ?></td>
                                                <td><?php echo htmlspecialchars($app['institution']); ?></td>
                                                <td><?php echo htmlspecialchars($app['department']); ?></td>
                                                <td>
                                                    <?php 
                                                        $start = new DateTime($app['start_date']);
                                                        $end = new DateTime($app['end_date']);
                                                        $interval = $start->diff($end);
                                                        $months = $interval->y * 12 + $interval->m;
                                                        // If there are remaining days, round up to the nearest month
                                                        if ($interval->d > 0) {
                                                            $months++;
                                                        }
                                                        echo '<span class="fw-medium">' . $months . ' ' . ($months == 1 ? 'month' : 'months') . '</span>';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php if (!empty($app['document_path'])): ?>
                                                        <button type="button" class="btn btn-sm btn-outline-primary view-document" 
                                                            data-doc-path="../uploads/<?php echo htmlspecialchars($app['document_path']); ?>">
                                                            <i class="fas fa-eye me-1"></i> View Document
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="text-muted">No Document</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php 
                                                        $aid = (int)$app['application_id'];
                                                        // Status shown is supervisor-specific: pending until THIS supervisor acts
                                                        $currentStatus = isset($latestApprovals[$aid]) ? $latestApprovals[$aid]['action'] : 'pending';
                                                        $statusClass = 'status-' . strtolower($currentStatus);
                                                        echo '<span class="status-badge ' . $statusClass . '">' . ucfirst($currentStatus) . '</span>';
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php 
                                                        // Disable based on supervisor status only
                                                        $approvedDisabled = strtolower($currentStatus) === 'approved' ? 'disabled' : '';
                                                        $rejectedDisabled = strtolower($currentStatus) === 'rejected' ? 'disabled' : '';
                                                    ?>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-success me-1"
                                                            title="Approve (App #<?php echo (int)$app['application_id']; ?>)"
                                                            data-app-id="<?php echo (int)$app['application_id']; ?>"
                                                            onclick="updateStatus(this.dataset.appId, 'approved')"
                                                            <?php echo $approvedDisabled; ?>>
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-danger"
                                                            title="Reject (App #<?php echo (int)$app['application_id']; ?>)"
                                                            data-app-id="<?php echo (int)$app['application_id']; ?>"
                                                            onclick="updateStatus(this.dataset.appId, 'rejected')"
                                                            <?php echo $rejectedDisabled; ?>>
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <h5>No applications found</h5>
                                <p class="text-muted">There are no applications matching your criteria.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Modal -->
    <div class="modal fade" id="filterModal" tabindex="-1" aria-labelledby="filterModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="filterModalLabel">Filter Applications</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="GET" action="">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Department</label>
                            <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($selected_department); ?>" readonly>
                            <input type="hidden" name="department" value="<?php echo htmlspecialchars($selected_department); ?>">
                        </div>
                        <div class="mb-3">
                            <label for="course" class="form-label">Course</label>
                            <select class="form-select" id="course" name="course">
                                <option value="">All Courses</option>
                                <?php foreach ($courses as $course): ?>
                                    <option value="<?php echo htmlspecialchars($course); ?>" <?php echo $selected_course === $course ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($course); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="">All Statuses</option>
                                <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="start_date" class="form-label">Start Date</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a href="?" class="btn btn-outline-secondary me-auto">Reset Filters</a>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Charts Data from PHP
        const statusData = <?php echo json_encode($statusCounts, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;
        const deptData = <?php echo json_encode($departmentCounts, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;

        document.addEventListener('DOMContentLoaded', () => {
            let statusChart = null;
            let deptChart = null;

            // Prepare friendly labels and colors
            const statusLabels = Object.keys(statusData).map(s => s.charAt(0).toUpperCase() + s.slice(1));
            const statusValues = Object.values(statusData);
            const statusColors = ['#f0ad4e', '#5cb85c', '#d9534f'];

            const deptLabels = Object.keys(deptData);
            const deptValues = Object.values(deptData);
            const deptColor = '#4ea1ff';

            // Status Chart (Doughnut)
            const statusCtx = document.getElementById('statusChart');
            if (statusCtx && Chart) {
                statusChart = new Chart(statusCtx, {
                    type: 'doughnut',
                    data: {
                        labels: statusLabels,
                        datasets: [{
                            data: statusValues,
                            backgroundColor: statusColors,
                            hoverOffset: 4,
                        }]
                    },
                    options: {
                        responsive: true,
                        cutout: '60%',
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: ctx => `${ctx.label}: ${ctx.parsed}` } }
                        }
                    }
                });
                renderLegend('statusLegend', statusLabels, statusColors, statusValues);
            }

            // Department Chart (Bar)
            const deptCtx = document.getElementById('deptChart');
            if (deptCtx && Chart) {
                deptChart = new Chart(deptCtx, {
                    type: 'bar',
                    data: {
                        labels: deptLabels,
                        datasets: [{
                            label: 'Applications',
                            data: deptValues,
                            backgroundColor: deptColor,
                            borderRadius: 6,
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { beginAtZero: true, ticks: { precision: 0 } },
                            x: { ticks: { autoSkip: true, maxRotation: 0 } }
                        }
                    }
                });
                renderLegend('deptLegend', deptLabels, Array(deptLabels.length).fill(deptColor), deptValues);
            }

            // Toolbar actions
            const btnDownload = document.getElementById('btnDownloadPng');
            const btnExport = document.getElementById('btnExportCsv');
            const btnToggleStatus = document.getElementById('btnToggleStatus');
            const statusSection = document.getElementById('status-actions');
            if (btnDownload) btnDownload.addEventListener('click', () => downloadCharts([statusChart, deptChart], ['status-chart.png', 'department-chart.png']));
            if (btnExport) btnExport.addEventListener('click', () => exportCsv());
            if (btnToggleStatus && statusSection) btnToggleStatus.addEventListener('click', () => statusSection.classList.toggle('d-none'));

            // Only show Status & Actions when navigating to #status-actions
            if (location.hash === '#status-actions' && statusSection) {
                statusSection.classList.remove('d-none');
                // ensure the report card is in view
                document.getElementById('reports')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            // Sidebar active state handling
            const navApplications = document.getElementById('navApplications');
            const navReports = document.getElementById('navReports');
            const navStatus = document.getElementById('navStatus');

            function setActiveByHash() {
                // Clear all
                [navApplications, navReports, navStatus].forEach(el => el && el.classList.remove('active'));
                const h = location.hash;
                if (h === '#reports') {
                    navReports?.classList.add('active');
                } else if (h === '#status-actions') {
                    navStatus?.classList.add('active');
                } else {
                    navApplications?.classList.add('active');
                }
            }

            // Smooth scroll for in-page sidebar links
            [navReports, navStatus].forEach(link => {
                if (!link) return;
                link.addEventListener('click', (e) => {
                    // Allow normal navigation if not same page
                    const target = document.querySelector(link.getAttribute('href').split('#')[1] ? `#${link.getAttribute('href').split('#')[1]}` : '');
                    if (target) {
                        e.preventDefault();
                        history.pushState(null, '', link.getAttribute('href'));
                        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        setActiveByHash();
                        if (link === navStatus) {
                            statusSection?.classList.remove('d-none');
                        }
                    }
                });
            });

            window.addEventListener('hashchange', setActiveByHash);
            setActiveByHash();

            function renderLegend(containerId, labels, colors, values) {
                const el = document.getElementById(containerId);
                if (!el) return;
                el.innerHTML = labels.map((lbl, i) => (
                    `<span class="legend-badge"><span class="legend-dot" style="background:${colors[i % colors.length]}"></span>${escapeHtml(lbl)} (${values?.[i] ?? 0})</span>`
                )).join('');
            }

            function downloadCharts(charts, filenames) {
                charts.forEach((chart, i) => {
                    if (!chart) return;
                    const link = document.createElement('a');
                    link.href = chart.toBase64Image('image/png', 1);
                    link.download = filenames[i] || `chart-${i+1}.png`;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                });
            }

            function exportCsv() {
                const rows = [];
                rows.push(['Status Distribution']);
                rows.push(['Status', 'Count']);
                statusLabels.forEach((lbl, i) => rows.push([lbl, String(statusValues[i] ?? 0)]));
                rows.push([]);
                rows.push(['Applications by Department']);
                rows.push(['Department', 'Count']);
                deptLabels.forEach((lbl, i) => rows.push([lbl, String(deptValues[i] ?? 0)]));
                const csv = rows.map(r => r.map(escapeCsv).join(',')).join('\n');
                const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                const link = document.createElement('a');
                const url = URL.createObjectURL(blob);
                link.setAttribute('href', url);
                link.setAttribute('download', 'supervisor-reports.csv');
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            }

            function escapeCsv(val) {
                if (val == null) return '';
                const s = String(val);
                if (/[",\n]/.test(s)) {
                    return '"' + s.replace(/"/g, '""') + '"';
                }
                return s;
            }

            function escapeHtml(str) {
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }
        });

        function updateStatus(applicationId, status) {
            const confirmMsg = `Are you sure you want to ${status} this application?`;
            if (!confirm(confirmMsg)) return;

            // Coerce and validate ID on the client side
            const idNum = Number(applicationId);
            if (!Number.isFinite(idNum) || idNum <= 0) {
                alert('Invalid application ID on client side.');
                console.error('Invalid applicationId passed to updateStatus:', applicationId);
                return;
            }

            let reason;
            if (String(status).toLowerCase() === 'rejected') {
                // Only ask for reason when rejecting
                reason = prompt('Optional: Provide a reason for rejection (Leave blank to skip)');
            }

            const params = { id: idNum, status };
            if (typeof reason === 'string') params.reason = reason; // include only when provided

            // Also include params in query string as a fallback in case POST body is not read by PHP
            const qs = new URLSearchParams();
            qs.set('id', String(idNum));
            qs.set('status', status);
            if (typeof reason === 'string') qs.set('reason', reason);

            console.log('Submitting status update:', { applicationId, status, reason });

            fetch('update_application_status.php?' + qs.toString(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(params)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                    return;
                }
                console.error('Update status failed:', data);
                let debugText = '';
                if (data.debug) {
                    debugText = `\nID: ${data.debug.received_id} (parsed ${data.debug.parsed_id})` +
                                `\nStatus: ${data.debug.received_status} (parsed ${data.debug.parsed_status})`;
                }
                alert('Error updating application status: ' + (data.message || 'Unknown error') + debugText);
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while updating the application status.');
            });
        }
    </script>

    <!-- Document Viewer Modal -->
    <div class="modal fade" id="documentViewerModal" tabindex="-1" aria-labelledby="documentViewerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered resizable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="documentViewerModalLabel">Document Viewer</h5>
                    <div class="ms-auto d-flex align-items-center">
                        <button type="button" class="btn btn-sm btn-outline-light me-2" id="fullscreenBtn" title="Toggle Fullscreen">
                            <i class="fas fa-expand"></i>
                        </button>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-0 d-flex flex-column">
                    <iframe id="documentViewerFrame"></iframe>
                </div>
                <div class="modal-footer">
                    <div class="me-auto">
                        <div class="btn-group" role="group">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomInBtn" title="Zoom In">
                                <i class="fas fa-search-plus"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomOutBtn" title="Zoom Out">
                                <i class="fas fa-search-minus"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomResetBtn" title="Reset Zoom">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
                <div class="resize-handle"></div>
            </div>
        </div>
    </div>

    <style>
    /* Document Viewer Styles */
    .modal-dialog.resizable {
        margin: 30px auto;
    }

    .modal-content {
        resize: both;
        overflow: auto;
        min-width: 600px;
        min-height: 400px;
        max-width: 95vw;
        max-height: 95vh;
    }

    .resize-handle {
        position: absolute;
        right: 0;
        bottom: 0;
        width: 20px;
        height: 20px;
        background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="%236c757d" viewBox="0 0 16 16"><path d="M13.5 3a.5.5 0 0 1 .5.5V6h-2.5a.5.5 0 0 1 0-1H13V3.5a.5.5 0 0 1 .5-.5zM3 3.5a.5.5 0 0 1 1 0v1.5h1.5a.5.5 0 0 1 0 1H4v1.5a.5.5 0 0 1-1 0v-4zm10 8a.5.5 0 0 1-1 0v-1.5h-1.5a.5.5 0 0 1 0-1H12V8a.5.5 0 0 1 1 0v3.5zM3 13.5a.5.5 0 0 0 1 0V12h1.5a.5.5 0 0 0 0-1H4V9.5a.5.5 0 0 0-1 0v4z"/></svg>') no-repeat bottom right;
        cursor: nwse-resize;
        z-index: 1060;
    }

    .modal-body {
        flex: 1;
        min-height: 200px;
        overflow: auto;
    }

    #documentViewerFrame {
        width: 100%;
        height: 100%;
        min-height: 300px;
        border: none;
    }

    .modal-header {
        cursor: move;
        user-select: none;
    }
    </style>

    <script>
    // Document Viewer Functionality
    document.addEventListener('DOMContentLoaded', function() {
        const documentViewerModal = new bootstrap.Modal(document.getElementById('documentViewerModal'));
        const documentViewerFrame = document.getElementById('documentViewerFrame');
        const documentViewerLabel = document.getElementById('documentViewerModalLabel');
        const modalContent = document.querySelector('#documentViewerModal .modal-content');
        const modalHeader = document.querySelector('#documentViewerModal .modal-header');
        const fullscreenBtn = document.getElementById('fullscreenBtn');
        const zoomInBtn = document.getElementById('zoomInBtn');
        const zoomOutBtn = document.getElementById('zoomOutBtn');
        const zoomResetBtn = document.getElementById('zoomResetBtn');
        
        let isDragging = false;
        let startX, startY, startWidth, startHeight, startLeft, startTop;
        let currentZoom = 1;
        const ZOOM_STEP = 0.1;
        
        // Handle document view buttons
        document.querySelectorAll('.view-document').forEach(button => {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                const docPath = this.getAttribute('data-doc-path');
                const docName = 'Document';
                
                // Reset zoom and position
                currentZoom = 1;
                updateZoom();
                
                // Set document viewer content
                documentViewerLabel.textContent = docName;
                
                // Show the modal
                documentViewerModal.show();
                
                // Set the source after a small delay to ensure modal is shown
                setTimeout(() => {
                    if (docPath.toLowerCase().endsWith('.pdf')) {
                        documentViewerFrame.src = docPath + '#toolbar=1&navpanes=1&scrollbar=1';
                    } else {
                        documentViewerFrame.src = docPath;
                    }
                }, 100);
            });
        });
        
        // Zoom functionality
        function updateZoom() {
            if (documentViewerFrame.contentDocument && documentViewerFrame.contentDocument.body) {
                documentViewerFrame.contentDocument.body.style.transform = `scale(${currentZoom})`;
                documentViewerFrame.contentDocument.body.style.transformOrigin = '0 0';
                documentViewerFrame.contentDocument.body.style.width = `${100/currentZoom}%`;
                documentViewerFrame.contentDocument.body.style.height = `${100/currentZoom}%`;
            }
        }
        
        zoomInBtn?.addEventListener('click', () => {
            currentZoom += ZOOM_STEP;
            updateZoom();
        });
        
        zoomOutBtn?.addEventListener('click', () => {
            if (currentZoom > ZOOM_STEP) {
                currentZoom -= ZOOM_STEP;
                updateZoom();
            }
        });
        
        zoomResetBtn?.addEventListener('click', () => {
            currentZoom = 1;
            updateZoom();
        });
        
        // Fullscreen functionality
        fullscreenBtn?.addEventListener('click', () => {
            if (!document.fullscreenElement) {
                modalContent.requestFullscreen().catch(err => {
                    console.error(`Error attempting to enable fullscreen: ${err.message}`);
                });
            } else {
                document.exitFullscreen();
            }
        });
        
        // Make modal draggable
        modalHeader?.addEventListener('mousedown', (e) => {
            if (e.target.closest('button, a, input, select, textarea')) return;
            
            const modalDialog = modalContent.closest('.modal-dialog');
            const rect = modalContent.getBoundingClientRect();
            
            startX = e.clientX;
            startY = e.clientY;
            startLeft = parseInt(window.getComputedStyle(modalDialog).left, 10) || 0;
            startTop = parseInt(window.getComputedStyle(modalDialog).top, 10) || 0;
            
            isDragging = true;
            modalDialog.style.position = 'fixed';
            modalDialog.style.margin = '0';
            modalDialog.style.left = `${startLeft}px`;
            modalDialog.style.top = `${startTop}px`;
            
            e.preventDefault();
        });
        
        document.addEventListener('mousemove', (e) => {
            if (!isDragging) return;
            
            const modalDialog = modalContent.closest('.modal-dialog');
            const dx = e.clientX - startX;
            const dy = e.clientY - startY;
            
            modalDialog.style.left = `${startLeft + dx}px`;
            modalDialog.style.top = `${startTop + dy}px`;
        });
        
        document.addEventListener('mouseup', () => {
            isDragging = false;
        });
        
        // Make modal resizable
        const resizeHandle = document.querySelector('.resize-handle');
        resizeHandle?.addEventListener('mousedown', (e) => {
            e.preventDefault();
            e.stopPropagation();
            
            const modalDialog = modalContent.closest('.modal-dialog');
            const rect = modalDialog.getBoundingClientRect();
            
            startX = e.clientX;
            startY = e.clientY;
            startWidth = rect.width;
            startHeight = rect.height;
            
            document.addEventListener('mousemove', resize);
            document.addEventListener('mouseup', stopResize);
        });
        
        function resize(e) {
            const modalDialog = modalContent.closest('.modal-dialog');
            const newWidth = startWidth + (e.clientX - startX);
            const newHeight = startHeight + (e.clientY - startY);
            
            modalDialog.style.width = `${Math.max(300, newWidth)}px`;
            modalDialog.style.height = `${Math.max(200, newHeight)}px`;
        }
        
        function stopResize() {
            document.removeEventListener('mousemove', resize);
            document.removeEventListener('mouseup', stopResize);
        }
        
        // Reset modal position on close
        document.getElementById('documentViewerModal')?.addEventListener('hidden.bs.modal', function () {
            const modalDialog = modalContent.closest('.modal-dialog');
            modalDialog.style.position = '';
            modalDialog.style.margin = '';
            modalDialog.style.left = '';
            modalDialog.style.top = '';
            modalDialog.style.width = '';
            modalDialog.style.height = '';
            documentViewerFrame.src = '';
        });
    });
    </script>
</body>
</html>
