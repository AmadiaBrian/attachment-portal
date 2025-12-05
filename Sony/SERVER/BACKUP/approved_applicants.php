<?php
session_start();

// Include logging functionality
require_once 'logger.php';
app_log_request_start('approved_applicants.php');

// Check if user is logged in


// Log successful page access
app_log_event('approved_applicants', 'page_access', [
    'user_id' => $_SESSION['user'],
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

include 'db.php';

$sql = "SELECT applications.*, users.name, users.email, users.institution, users.passport, applications.phone_number
        FROM applications
        JOIN users ON applications.user_id = users.id
        WHERE applications.status = 'approved'
        ORDER BY applications.id DESC";

$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Approved Applicants - Print View</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #333;
            padding: 2rem;
        }
        .header {
            text-align: center;
            margin-bottom: 2rem;
        }
        .header img {
            max-height: 90px;
            margin-bottom: 0.5rem;
        }
        .header h1 {
            font-size: 1.6rem;
            margin: 0.2rem 0;
            font-weight: bold;
            color:rgb(37, 13, 2);
        }
        h3 {
            text-align: center;
            margin-top: 1rem;
            margin-bottom: 1.5rem;
            font-weight: 600;
            font-size: 1.25rem;
            color: #222;
        }
        .table-wrapper {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0,0,0,0.05);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.92rem;
        }
        th, td {
            border: 1px solid #ccc;
            padding: 0.6rem;
            text-align: center;
            vertical-align: middle;
        }
        th {
            background: #1e3c72;
            color: white;
        }
        .print-btn {
            display: block;
            margin: 1rem auto 2rem;
            padding: 0.6rem 2rem;
            font-size: 1rem;
        }
        @media print {
            .print-btn {
                display: none;
            }
            body {
                background: white;
                padding: 0;
                margin: 0;
            }
            .table-wrapper {
                box-shadow: none;
                padding: 0;
                border: none;
            }
            .page-break {
                page-break-after: always;
            }
            .page-break:last-child {
                page-break-after: auto;
            }
        }
    </style>
</head>
<body>

<div class="header">
    <img src="sony logo.png" alt="Organization Logo">
    <h1>SONY SUGAR COMPANY</h1>
</div>

<h3>Applicants Reporting Sheet</h3>

<button class="btn btn-primary print-btn" onclick="window.print()">🖨️ Print List</button>

<div class="table-wrapper">
<?php if ($result->num_rows > 0): ?>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Applicant</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Institution</th>
                <th>Course</th>
                <th>Department</th>
                <th>Period</th>
                <th>Signature</th>
                <th>Date</th>
            </tr>
        </thead>

        <?php
            $count = 1;
            $rowCount = 0;
            while ($app = $result->fetch_assoc()):
                // Start a new tbody every 20 rows
                if ($rowCount % 20 === 0):
                    if ($rowCount > 0) echo '</tbody>';
                    echo '<tbody class="page-break">';
                endif;
        ?>
                <tr>
                    <td><?= $count++ ?></td>
                    <td><?= htmlspecialchars($app['name']) ?></td>
                    <td><?= htmlspecialchars($app['email']) ?></td>
                    <td><?= htmlspecialchars($app['phone_number']) ?></td>
                    <td><?= htmlspecialchars($app['institution']) ?></td>
                    <td><?= htmlspecialchars($app['course']) ?></td>
                    <td><?= htmlspecialchars($app['department']) ?></td>
                    <td><?= htmlspecialchars($app['start_date']) . ' to ' . htmlspecialchars($app['end_date']) ?></td>
                    <td></td>
                    <td></td>
                </tr>
        <?php
            $rowCount++;
            endwhile;
            echo '</tbody>'; // Close final tbody
        ?>
    </table>
<?php else: ?>
    <div class="alert alert-info text-center">No approved applicants found.</div>
<?php endif; ?>
</div>

</body>
</html>
