<?php
session_start();
header("Content-Type: application/json");
require_once 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$student_id = $_SESSION['user_id'];

$query = "
    SELECT 
        a.application_id, 
        a.status, 
        a.applied_at,
        a.selected_at,
        i.title AS internship_title,
        i.location,
        c.company_name
    FROM applications a
    JOIN internships i ON a.internship_id = i.internship_id
    JOIN companies c ON i.company_id = c.company_id
    WHERE a.student_id = ?
    ORDER BY a.applied_at DESC
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

$applications = [];
while ($row = $result->fetch_assoc()) {
    $applications[] = $row;
}

echo json_encode(['status' => 'success', 'data' => $applications]);