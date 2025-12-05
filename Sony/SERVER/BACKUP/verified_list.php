<?php
session_start();
require_once __DIR__ . '/logger.php';
app_log_request_start('verified_list.php');

include 'db.php';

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

        body {
            padding: 20px;
        }
        .logo-img {
            text-align: center;
            margin-bottom: 20px;
        }
        .logo-img img {
            max-width: 100px;
        }
        .signature-space {
            height: 40px;
            border-bottom: 1px solid #000;
            margin-bottom: 5px;
        }
    </style>
</head>
<body>
    <div class="logo-img">
        <img src="sony logo.png" alt="Logo" />
    </div>

    <h2 class="text-center mb-4">Verified Internship Applicants</h2>

    <table class="table table-bordered">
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
