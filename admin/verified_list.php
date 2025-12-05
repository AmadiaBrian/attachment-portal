<?php
session_start();
require_once __DIR__ . '/../logger.php';
app_log_request_start('verified_list.php');

include '../db.php';

app_log_event('system', 'verified_list_page_access', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
], 'INFO');

// Fetch only approved internship applications
$sql = "SELECT u.name, u.email, ia.course, ia.department
        FROM internship_applications ia
        JOIN users u ON ia.user_id = u.id
        WHERE ia.status = 'approved'
        ORDER BY u.name ASC";

$result = $conn->query($sql);

if ($result) {
    $count = $result->num_rows;
    app_log_event('system', 'verified_list_query_success', [
        'applicant_count' => $count,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'INFO');
} else {
    app_log_event('system', 'verified_list_query_failed', [
        'error' => $conn->error,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ], 'ERROR');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Verified Applicants List</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        /* Screen appearance */
        body {
            background: #f4f6f9;
            min-height: 100vh;
            font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
            color: #2c3e50;
        }
        .sheet { display: contents; }
        .page-title {
            color: #1f2937;
            font-weight: 800;
            letter-spacing: 0.2px;
        }
        .logo-img img {
            max-width: 120px;
            filter: drop-shadow(0 0 6px rgba(0,0,0,0.2));
        }

        /* Clean table styling */
        .enhanced-table {
            border-collapse: collapse;
            width: 100%;
            table-layout: fixed;
            font-size: 14px;
        }
        .enhanced-table thead th {
            background: #111827;
            color: #fff;
            border: 1px solid #1f2937;
            padding: 10px 12px;
            font-weight: 700;
        }
        .enhanced-table tbody tr:nth-child(even) {
            background: #f9fafb;
        }
        .enhanced-table tbody td {
            vertical-align: middle;
            padding: 10px 12px;
            border: 1px solid #e5e7eb;
            overflow: hidden;
            text-overflow: ellipsis;
            word-break: break-word;
            overflow-wrap: anywhere;
        }
        /* Column sizing (sum ≈ 100%) */
        .enhanced-table th:nth-child(1),
        .enhanced-table td:nth-child(1) { width: 6%; text-align: center; }
        .enhanced-table th:nth-child(2),
        .enhanced-table td:nth-child(2) { width: 22%; }
        .enhanced-table th:nth-child(3),
        .enhanced-table td:nth-child(3) { width: 26%; word-break: break-all; }
        .enhanced-table th:nth-child(4),
        .enhanced-table td:nth-child(4) { width: 16%; }
        .enhanced-table th:nth-child(5),
        .enhanced-table td:nth-child(5) { width: 16%; }
        .enhanced-table th:nth-child(6),
        .enhanced-table td:nth-child(6) { width: 7%; text-align: center; }
        .enhanced-table th:nth-child(7),
        .enhanced-table td:nth-child(7) { width: 7%; text-align: center; }

        /* Signature cells */
        .signature-space {
            height: 36px;
            border-bottom: 1.5px solid #111827;
            margin: 4px 12px;
        }

        /* Print adjustments */
        @media print {
            @page { margin: 14mm; }
            body { background: #fff; }
            .sheet { box-shadow: none; border-radius: 0; margin: 0; padding: 0; }
            .no-print { display: none !important; }
            .page-title { color: #000; }
            .enhanced-table { font-size: 12px; table-layout: fixed; }
            .enhanced-table thead th { background: #000 !important; color: #fff !important; border-color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .enhanced-table td { border-color: #000 !important; padding: 6px 8px !important; }
            .signature-space { height: 20px !important; border-bottom-width: 1px !important; margin: 2px 8px !important; }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
            table { page-break-after: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
            .page-break { page-break-after: always; }
            .page-break:last-child { page-break-after: auto; }
        }
        @media print {
            .no-print {
                display: none;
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
    
        
        <div class="logo-img text-center mb-3">
            <img src="sony logo.png" alt="Logo" />
        </div>

        

        <table class="table table-bordered enhanced-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Full Name</th>
                <th>Email</th>
                <th>Course</th>
                <th>Department</th>
                <th>Signature</th>
                <th>Date</th>
            </tr>
        </thead>
        

        <?php if ($result && $result->num_rows > 0): ?>
            <?php
                $count = 1;
                $rowCount = 0;

                while ($row = $result->fetch_assoc()):
                    if ($rowCount % 20 === 0):
                        if ($rowCount > 0) echo '</tbody>';
                        echo '<tbody class="page-break">';
                    endif;
            ?>
                <tr>
                    <td><?= $count++ ?></td>
                    <td><?= htmlspecialchars($row['name']) ?></td>
                    <td><?= htmlspecialchars($row['email']) ?></td>
                    <td><?= htmlspecialchars($row['course']) ?></td>
                    <td><?= htmlspecialchars($row['department']) ?></td>
                    <td><div class="signature-space"></div></td>
                    <td><div class="signature-space"></div></td>
                </tr>
            <?php
                $rowCount++;
                endwhile;
                echo '</tbody>'; // Close the last tbody
            ?>
        <?php else: ?>
            <tbody>
                <tr>
                    <td colspan="7" class="text-center">No verified applicants found.</td>
                </tr>
            </tbody>
        <?php endif; ?>
        </table>

        <div class="text-center no-print mt-4">
            <button onclick="window.print()" class="btn btn-primary">Print List</button>
        </div>
    

<?php
app_log_request_end('success');
?>

</body>
</html>

<?php $conn->close(); ?>
