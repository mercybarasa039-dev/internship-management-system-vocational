<?php
session_start();
header('Content-Type: application/json');
require_once 'config.php';

// Fallback database connection
if (!isset($conn) || $conn === null) {
    $conn = new mysqli("localhost", "root", "", "internship_db");
}

// Access Control: Ensure user is logged in as an employer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$employer_user_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';

// 1. FETCH ACCEPTED INTERNS FOR THE DROPDOWN
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'fetch_students') {
    $query = "
        SELECT 
            app.application_id,
            u.full_name AS student_name,
            sp.student_number,
            i.title AS internship_title
        FROM applications app
        JOIN users u ON app.student_id = u.user_id
        LEFT JOIN student_profiles sp ON u.user_id = sp.user_id
        JOIN internships i ON app.internship_id = i.internship_id
        JOIN employer_profiles ep ON i.company_id = ep.company_id
        WHERE ep.user_id = ? 
          AND app.status = 'accepted'
          AND app.selected_at IS NOT NULL
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $employer_user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $students = [];
    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }

    echo json_encode(['status' => 'success', 'data' => $students]);
    exit();
}

// 2. SUBMIT EVALUATION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    $application_id   = intval($data['application_id'] ?? 0);
    $punctuality      = intval($data['punctuality'] ?? 0);
    $technical_skills = intval($data['technical_skills'] ?? 0);
    $work_ethics      = intval($data['work_ethics'] ?? 0);
    $teamwork         = intval($data['teamwork'] ?? 0);
    $comments         = trim($data['comments'] ?? '');

    if ($application_id > 0
        && min($punctuality, $technical_skills, $work_ethics, $teamwork) >= 1
        && max($punctuality, $technical_skills, $work_ethics, $teamwork) <= 5) {
        $access = $conn->prepare(
            "SELECT a.application_id FROM applications a
             JOIN internships i ON i.internship_id = a.internship_id
             JOIN employer_profiles ep ON ep.company_id = i.company_id
             WHERE a.application_id = ? AND ep.user_id = ?
               AND a.status = 'accepted' AND a.selected_at IS NOT NULL LIMIT 1"
        );
        $access->bind_param("ii", $application_id, $employer_user_id);
        $access->execute();
        if (!$access->get_result()->fetch_assoc()) {
            echo json_encode(['status' => 'error', 'message' => 'Choose a student from your selected host-approved placements.']);
            exit();
        }
        // Calculate scores
        $total_score = $punctuality + $technical_skills + $work_ethics + $teamwork;
        $percentage = ($total_score / 20) * 100;
        $evaluator_type = 'employer';

        $stmt = $conn->prepare("
            INSERT INTO evaluations (application_id, evaluator_type, evaluator_id, punctuality, technical_skills, work_ethics, teamwork, total_score, percentage, comments)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                punctuality = VALUES(punctuality),
                technical_skills = VALUES(technical_skills),
                work_ethics = VALUES(work_ethics),
                teamwork = VALUES(teamwork),
                total_score = VALUES(total_score),
                percentage = VALUES(percentage),
                comments = VALUES(comments),
                evaluated_at = NOW()
        ");
        
        $stmt->bind_param("isiiiiiids", $application_id, $evaluator_type, $employer_user_id, $punctuality, $technical_skills, $work_ethics, $teamwork, $total_score, $percentage, $comments);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Evaluation submitted successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database insert failed.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Select a student and score each criterion from 1 to 5.']);
    }
    exit();
}
?>