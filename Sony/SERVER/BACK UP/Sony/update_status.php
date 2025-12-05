<?php
session_start();
include 'db.php';

if (!isset($_SESSION['admin_user'])) {
    header("Location: admin_login.php");
    exit();
}

if (isset($_GET['id'], $_GET['status'])) {
    $id = intval($_GET['id']);
    $status = $_GET['status'];

    if (in_array($status, ['approved', 'rejected'])) {
        // Get the user_id from the application
        $stmt = $conn->prepare("SELECT user_id FROM applications WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->bind_result($user_id);
        $stmt->fetch();
        $stmt->close();

        // Fetch applicant's name from users table
        $applicant_name = '';
        $stmt = $conn->prepare("SELECT name FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->bind_result($applicant_name);
        $stmt->fetch();
        $stmt->close();

        // Update application status
        $stmt = $conn->prepare("UPDATE applications SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $id);
        $stmt->execute();
        $stmt->close();

        // Fetch reporting_date from settings table (assuming setting_key = 'reporting_date')
        $reporting_date = '';
        $formatted_date = '';
        $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'reporting_date' LIMIT 1");
        $stmt->execute();
        $stmt->bind_result($reporting_date);
        if ($stmt->fetch()) {
            $formatted_date = date("F j, Y", strtotime($reporting_date));
        }
        $stmt->close();

        // Prepare message with applicant name
        $greeting = "Dear " . htmlspecialchars($applicant_name) . ",\n\n";

        if ($status === 'approved') {
            $msg = $greeting .
                "Your attachment application has been approved. Kindly report on $formatted_date. You are required to report with the following documents:\n\n" .
                "• Two copies of national identification card (ID)\n" .
                "• Four copies of NITA form stamped and signed by your institution\n" .
                "• A copy of Insurance Letter\n\n" .
                "Gordon Opondo\n" .
                "Human Resource Manager\n" .
                "Sony Sugar Company LTD";
        } else {
            $msg = $greeting .
                "Your attachment application was rejected. For more details, please contact the HR department.";
        }

        // Send message to user
        $stmt = $conn->prepare("INSERT INTO messages (user_id, message) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $msg);
        $stmt->execute();
        $stmt->close();
    }
}

header("Location: admin_dashboard.php");
exit();
?>
