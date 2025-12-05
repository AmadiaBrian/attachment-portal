<?php
session_start();
require_once 'db.php';

// Ensure this is an AJAX request
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

if (!$isAjax) {
    http_response_code(403);
    exit('Access Denied');
}

// Database connection
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    http_response_code(500);
    exit('Database connection failed');
}

// Fetch applications with user details
$sql = "SELECT ia.*, u.email, u.phone, u.gender, u.institution, u.course, u.department, 
               DATE_FORMAT(ia.start_date, '%Y-%m-%d') as formatted_start_date,
               DATE_FORMAT(ia.end_date, '%Y-%m-%d') as formatted_end_date
        FROM internship_applications ia
        JOIN users u ON ia.user_id = u.id
        ORDER BY ia.id DESC";
        
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        ?>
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
            <td><?= htmlspecialchars($row['name']) ?></td>
            <td><?= htmlspecialchars($row['phone']) ?></td>
            <td><?= htmlspecialchars($row['gender']) ?></td>
            <td><?= htmlspecialchars($row['institution']) ?></td>
            <td><?= htmlspecialchars($row['course']) ?></td>
            <td><?= htmlspecialchars($row['department']) ?></td>
            <td><?= $row['formatted_start_date'] ?></td>
            <td><?= $row['formatted_end_date'] ?></td>
            <td>
                <span class="badge bg-<?= getStatusBadgeClass($row['status']) ?>">
                    <?= ucfirst($row['status'] ?? 'pending') ?>
                </span>
            </td>
            <td>
                <?php if (!empty($row['attachment_pdf']) && file_exists("uploads/" . $row['attachment_pdf'])): ?>
                    <a href="download.php?file=<?= urlencode($row['attachment_pdf']) ?>" class="btn btn-sm btn-primary">
                        <i class="fas fa-download"></i> Download
                    </a>
                <?php else: ?>
                    <span class="text-muted">No Document</span>
                <?php endif; ?>
            </td>
            <td class="text-center">
                <div class="btn-group" role="group">
                    <a href="view_application.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-info" title="View">
                        <i class="fas fa-eye"></i>
                    </a>
                    <?php if (($row['status'] ?? '') === 'pending'): ?>
                        <button class="btn btn-sm btn-success approve-btn" data-id="<?= $row['id'] ?>" title="Approve">
                            <i class="fas fa-check"></i>
                        </button>
                        <button class="btn btn-sm btn-warning reject-btn" data-id="<?= $row['id'] ?>" title="Reject">
                            <i class="fas fa-times"></i>
                        </button>
                    <?php endif; ?>
                    <button class="btn btn-sm btn-danger delete-btn" data-id="<?= $row['id'] ?>" title="Delete">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </td>
        </tr>
        <?php
    }
} else {
    echo "<tr><td colspan='14' class='text-center py-4'>No internship applications found.</td></tr>";
}

$conn->close();

// Helper function to get badge class based on status
function getStatusBadgeClass($status) {
    switch (strtolower($status)) {
        case 'approved':
            return 'success';
        case 'rejected':
            return 'danger';
        case 'pending':
        default:
            return 'warning';
    }
}
?>
