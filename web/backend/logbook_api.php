<?php
session_start();
header("Content-Type: application/json");
require_once 'config.php'; // Adjust if your DB connection uses config.php

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
    exit();
}

$student_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';

// FETCH ALL LOGBOOKS
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'fetch') {
    $stmt = $conn->prepare("SELECT log_id, application_id, week_number, activity_details, hours_worked, evidence_path, revision_number, status, submitted_at, comments FROM logbooks WHERE student_id = ? ORDER BY submitted_at DESC");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $logs = [];
    while ($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }
    echo json_encode(['status' => 'success', 'data' => $logs]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Submit logbooks with an evidence photo through workflow_api.php.']);
    exit();
}