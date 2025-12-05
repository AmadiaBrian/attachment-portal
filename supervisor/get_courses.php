<?php
include '../db.php';

header('Content-Type: application/json');

if (isset($_GET['department'])) {
    $department = $_GET['department'];
    
    $sql = "SELECT DISTINCT course 
            FROM applications 
            WHERE department = ? 
            AND course IS NOT NULL 
            AND course != '' 
            ORDER BY course";
    
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $department);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $courses = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $courses[] = $row['course'];
    }
    
    echo json_encode($courses);
} else {
    echo json_encode([]);
}