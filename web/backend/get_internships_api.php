<?php
session_start();
header("Content-Type: application/json");
require_once 'config.php';

// Access Control: Ensure user is logged in as a student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$student_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';

// FETCH ALL AVAILABLE INTERNSHIPS
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'fetch') {
    $query = "
        SELECT 
            i.internship_id, 
            i.title, 
            i.description, 
            i.location, 
            i.deadline, 
            c.company_name, 
            c.industry,
            (SELECT COUNT(*) FROM applications a WHERE a.internship_id = i.internship_id AND a.student_id = ?) AS applied
        FROM internships i
        JOIN companies c ON i.company_id = c.company_id
        WHERE i.deadline >= CURDATE()
          AND c.verification_status = 'verified'
        ORDER BY i.created_at DESC
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $opportunities = [];
    while ($row = $result->fetch_assoc()) {
        $opportunities[] = $row;
    }

    echo json_encode(['status' => 'success', 'data' => $opportunities]);
    exit();
}

// SUBMIT APPLICATION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
    $internship_id = intval($input['internship_id'] ?? 0);

    if ($internship_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid internship selected.']);
        exit();
    }

    // Applications are only accepted for open placements at verified hosts.
    $availability = $conn->prepare(
        "SELECT i.internship_id FROM internships i
         JOIN companies c ON c.company_id = i.company_id
         WHERE i.internship_id = ? AND i.deadline >= CURDATE()
           AND c.verification_status = 'verified' LIMIT 1"
    );
    $availability->bind_param("i", $internship_id);
    $availability->execute();
    if ($availability->get_result()->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'This internship is closed or its host organization is not verified.']);
        exit();
    }

    // Check if already applied
    $check = $conn->prepare("SELECT application_id FROM applications WHERE internship_id = ? AND student_id = ?");
    $check->bind_param("ii", $internship_id, $student_id);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'You have already applied for this position.']);
        exit();
    }

    // Insert new application
    $stmt = $conn->prepare("INSERT INTO applications (internship_id, student_id, status) VALUES (?, ?, 'pending')");
    $stmt->bind_param("ii", $internship_id, $student_id);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Application submitted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to process application.']);
    }
    exit();
}