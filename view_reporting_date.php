<?php
// Include database connection
include 'db.php';

// Get current reporting date
$reporting_date = 'Not set';
$result = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'reporting_date' LIMIT 1");
if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $reporting_date = $row['setting_value'];
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Current Reporting Date</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            padding: 20px;
            background: #f8f9fa;
        }
        .reporting-date {
            max-width: 500px;
            margin: 50px auto;
            padding: 30px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            text-align: center;
        }
        .date-display {
            font-size: 24px;
            font-weight: bold;
            color: #1e3c72;
            margin: 20px 0;
            padding: 15px;
            background: #f0f5ff;
            border-radius: 5px;
            border-left: 4px solid #4ea1ff;
        }
        .back-link {
            margin-top: 20px;
            display: inline-block;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="reporting-date">
            <h2><i class="fas fa-calendar-alt me-2"></i>Current Reporting Date</h2>
            <div class="date-display">
                <?php if ($reporting_date === 'Not set'): ?>
                    <span class="text-muted">No reporting date set</span>
                <?php else: ?>
                    <?= date('F j, Y', strtotime($reporting_date)) ?>
                <?php endif; ?>
            </div>
            <p class="text-muted">
                <i class="fas fa-info-circle me-1"></i>
                This is the current reporting date set in the system.
            </p>
            <a href="admin_dashboard.php" class="btn btn-primary back-link">
                <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
            </a>
        </div>
    </div>
</body>
</html>
