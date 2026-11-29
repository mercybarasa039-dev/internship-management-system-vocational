<?php
session_start();
header('Content-Type: application/json');
require_once 'config.php';

// Fallback database connection
if (!isset($conn) || $conn === null) {
    $conn = new mysqli("localhost", "root", "", "internship_db");
}

// Ensure user is logged in as an employer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$employer_user_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';

// FETCH LOGBOOKS
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'fetch') {
    $query = "
        SELECT DISTINCT
            l.log_id,
            l.week_number,
            l.activity_details,
            l.hours_worked,
            l.status,
            l.submitted_at,
            l.application_id,
            l.evidence_path,
            l.revision_number,
            l.comments,
            u.full_name
        FROM logbooks l
        JOIN users u ON l.student_id = u.user_id
        JOIN applications app ON l.application_id = app.application_id
        JOIN internships i ON app.internship_id = i.internship_id
        JOIN employer_profiles ep ON i.company_id = ep.company_id
        WHERE ep.user_id = ? 
          AND app.status = 'accepted'
          AND app.selected_at IS NOT NULL
        ORDER BY l.submitted_at DESC
    ";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $employer_user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $logs = [];
    while ($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }

    echo json_encode(['status' => 'success', 'data' => $logs]);
    exit();
}

// UPDATE LOGBOOK STATUS (Approve / Reject)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    $log_id = intval($data['log_id'] ?? 0);
    $status = $data['status'] ?? '';

    $comments = trim((string) ($data['comments'] ?? ''));
    if ($log_id > 0 && in_array($status, ['approved', 'rejected']) && ($status !== 'rejected' || $comments !== '')) {
        // Secure UPDATE query: Ensure employer can only approve/reject logbooks belonging to their company's accepted students
        $update_query = "
            UPDATE logbooks l
            JOIN applications app ON l.application_id = app.application_id
            JOIN internships i ON app.internship_id = i.internship_id
            JOIN employer_profiles ep ON i.company_id = ep.company_id
            SET l.status = ?, l.reviewed_by = ?, l.reviewed_at = NOW(), l.comments = ?
            WHERE l.log_id = ? 
              AND ep.user_id = ? 
              AND app.status = 'accepted' AND app.selected_at IS NOT NULL
              AND l.status = 'pending'
        ";

        $stmt = $conn->prepare($update_query);
        $stmt->bind_param("sisii", $status, $employer_user_id, $comments, $log_id, $employer_user_id);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Logbook status updated to ' . $status . '.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to update status or unauthorized.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Provide valid review details and revision feedback when rejecting.']);
    }
    exit();
}
?>