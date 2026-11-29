<?php
session_start();
header("Content-Type: application/json");
require_once 'config.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'employer') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$employer_user_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';

// 1. FETCH ALL APPLICATIONS FOR THIS EMPLOYER'S INTERNSHIPS
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'fetch') {
    $query = "
        SELECT 
            a.application_id,
            a.status,
            a.employer_comments,
            a.applied_at,
            i.title AS internship_title,
            u.full_name AS student_name,
            u.email AS student_email,
            sp.student_number,
            sp.course_name
        FROM applications a
        JOIN internships i ON a.internship_id = i.internship_id
        JOIN employer_profiles ep ON i.company_id = ep.company_id
        JOIN users u ON a.student_id = u.user_id
        LEFT JOIN student_profiles sp ON u.user_id = sp.user_id
        WHERE ep.user_id = ?
        ORDER BY a.applied_at DESC
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $employer_user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $applications = [];
    while ($row = $result->fetch_assoc()) {
        $applications[] = $row;
    }

    echo json_encode(['status' => 'success', 'data' => $applications]);
    exit();
}

// 2. UPDATE APPLICATION STATUS (Accept / Reject)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
    
    $application_id = intval($input['application_id'] ?? 0);
    $status = strtolower(trim($input['status'] ?? ''));

    if ($application_id <= 0 || !in_array($status, ['accepted', 'rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid parameters provided.']);
        exit();
    }

    $stmt = $conn->prepare(
        "UPDATE applications a
         JOIN internships i ON i.internship_id = a.internship_id
         JOIN employer_profiles ep ON ep.company_id = i.company_id
         JOIN companies c ON c.company_id = i.company_id
         SET a.status = ?, a.employer_comments = ?
         WHERE a.application_id = ? AND ep.user_id = ?
           AND c.verification_status = 'verified' AND a.status = 'pending'"
    );
    $comments = trim((string) ($input['comments'] ?? ''));
    $stmt->bind_param("ssii", $status, $comments, $application_id, $employer_user_id);

    if ($stmt->execute() && $stmt->affected_rows === 1) {
        echo json_encode(['status' => 'success', 'message' => 'Application status updated to ' . ucfirst($status) . '.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Application not found, already decided, or your organization is not verified.']);
    }
    $stmt->close();
    exit();
}