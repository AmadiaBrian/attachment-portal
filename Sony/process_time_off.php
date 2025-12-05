<?php
session_start();
require_once 'db.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    if (!isset($_SESSION['supervisor_id'])) {
        throw new Exception("Supervisor not logged in.");
    }
    $supervisor_id = intval($_SESSION['supervisor_id']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $application_id = intval($_POST['application_id'] ?? 0);
        $student_name   = trim($_POST['student_name'] ?? '');
        $start_date     = trim($_POST['start_date'] ?? '');
        $end_date       = trim($_POST['end_date'] ?? '');
        $reason         = trim($_POST['reason'] ?? '');

        // Debug: print what was received
        echo "<pre>POST Data:\n";
        print_r($_POST);
        echo "</pre>";

        if (empty($application_id) || empty($start_date) || empty($end_date) || empty($reason)) {
            throw new Exception("Missing required fields.");
        }

        if (strtotime($end_date) < strtotime($start_date)) {
            throw new Exception("End date cannot be before start date.");
        }

        // Insert (remove student_name if not in your DB table!)
        $sql = "INSERT INTO time_off_requests 
                (application_id, supervisor_id, start_date, end_date, reason, status, created_at) 
                VALUES (?, ?, ?, ?, ?, 'pending', NOW())";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }

        $stmt->bind_param("iisss", $application_id, $supervisor_id, $start_date, $end_date, $reason);

        if ($stmt->execute()) {
            echo "<p style='color:green;'>Inserted successfully. ID: " . $stmt->insert_id . "</p>";
        } else {
            throw new Exception("Insert failed: " . $stmt->error);
        }
    }

} catch (Exception $e) {
    echo "<p style='color:red;'>Error: " . $e->getMessage() . "</p>";
}

$conn->close();
