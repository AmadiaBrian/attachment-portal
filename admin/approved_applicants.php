<?php
session_start();

// Include database connection and logging functionality
require_once '../db.php';
require_once '../logger.php';
app_log_request_start('approved_applicants.php');

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header('Location: ../admin');
    exit();
}

// Check if user is logged in


// Log successful page access
app_log_event('approved_applicants', 'page_access', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    'admin_id' => $_SESSION['admin_id'] ?? 'unknown'
]);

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
            background: #f4f6f9;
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
        .table-wrapper { display: contents; }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 0.92rem;
        }
        th, td {
            border: 1px solid #ccc;
            padding: 0.6rem;
            text-align: center;
            vertical-align: middle;
            overflow: hidden;
            text-overflow: ellipsis;
            word-break: break-word;
            overflow-wrap: anywhere;
        }
        th {
            background: #1e3c72;
            color: white;
        }
        tbody tr:nth-child(even) { background: #f9fafb; }
        /* Column widths (approximate sum ~100%) after removing Email & Period */
        thead th:nth-child(1), tbody td:nth-child(1) { width: 7%; }
        thead th:nth-child(2), tbody td:nth-child(2) { width: 25%; text-align: left; }
        thead th:nth-child(3), tbody td:nth-child(3) { width: 12%; }
        thead th:nth-child(4), tbody td:nth-child(4) { width: 16%; }
        thead th:nth-child(5), tbody td:nth-child(5) { width: 16%; }
        thead th:nth-child(6), tbody td:nth-child(6) { width: 12%; }
        thead th:nth-child(7), tbody td:nth-child(7) { width: 6%; }
        thead th:nth-child(8), tbody td:nth-child(8) { width: 6%; }
        /* Signature line */
        .signature-space { height: 28px; border-bottom: 1.5px solid #111827; margin: 2px 6px; }
        .print-btn {
            display: block;
            margin: 1rem auto 2rem;
            padding: 0.6rem 2rem;
            font-size: 1rem;
        }
        @media print {
            @page { margin: 10mm; }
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
            h3 { display: none !important; }
            .header img { max-height: 60px !important; }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
            table { page-break-after: auto; font-size: 11px; border-collapse: collapse; }
            tr { page-break-inside: avoid; page-break-after: auto; line-height: 1.1; }
            thead th { background: #000 !important; color: #fff !important; border-color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            td, th { border-color: #000 !important; border-width: 0.5px !important; }
            .page-break {
                page-break-after: always;
            }
            .page-break:last-child {
                page-break-after: auto;
            }
            th, td { padding: 2px 4px !important; }
            .signature-space { height: 14px !important; border-bottom-width: 0.75px !important; margin: 1px 2px !important; }
        }
    </style>
</head>
<body>

<div class="header">
    <img src="../sony logo.png" alt="Organization Logo">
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
                <th>Phone</th>
                <th>Institution</th>
                <th>Course</th>
                <th>Department</th>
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
                    <td><?= htmlspecialchars($app['phone_number']) ?></td>
                    <td><?= htmlspecialchars($app['institution']) ?></td>
                    <td><?= htmlspecialchars($app['course']) ?></td>
                    <td><?= htmlspecialchars($app['department']) ?></td>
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
