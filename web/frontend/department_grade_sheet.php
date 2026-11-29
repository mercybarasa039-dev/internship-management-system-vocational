<?php
session_start();
require_once '../backend/config.php';

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['user_id']) || !in_array($role, ['admin', 'coordinator'], true)) {
    header('Location: login.php');
    exit();
}

$departmentId = filter_var($_GET['department_id'] ?? null, FILTER_VALIDATE_INT);
if ($role === 'coordinator') {
    $profile = $conn->prepare(
        "SELECT department_id FROM academic_staff_profiles WHERE user_id = ? AND staff_type = 'coordinator' LIMIT 1"
    );
    $profile->bind_param('i', $_SESSION['user_id']);
    $profile->execute();
    $coordinator = $profile->get_result()->fetch_assoc();
    if (!$coordinator) {
        http_response_code(403);
        exit('Your account is not linked to a department.');
    }
    $departmentId = (int) $coordinator['department_id'];
} elseif (!$departmentId || $departmentId < 1) {
    http_response_code(422);
    exit('Choose a valid department.');
}

$statement = $conn->prepare(
    "SELECT d.department_name, u.full_name, sp.student_number, sp.course_name,
            c.company_name, i.title AS placement, COALESCE(hours.approved_hours, 0) AS approved_hours,
            scores.workplace_score, scores.assessor_score, signoff.status AS department_status,
            signoff.comments AS department_comments
     FROM applications a
     JOIN users u ON u.user_id = a.student_id
     JOIN student_profiles sp ON sp.user_id = a.student_id
     JOIN departments d ON d.department_id = sp.department_id
     JOIN internships i ON i.internship_id = a.internship_id
     JOIN companies c ON c.company_id = i.company_id
     LEFT JOIN (
         SELECT application_id, SUM(hours_worked) AS approved_hours
         FROM logbooks WHERE status = 'approved' GROUP BY application_id
     ) hours ON hours.application_id = a.application_id
     LEFT JOIN (
         SELECT application_id,
             AVG(CASE WHEN evaluator_type = 'employer' THEN percentage END) AS workplace_score,
             AVG(CASE WHEN evaluator_type = 'lecturer' THEN percentage END) AS assessor_score
         FROM evaluations GROUP BY application_id
     ) scores ON scores.application_id = a.application_id
     LEFT JOIN department_signoffs signoff ON signoff.application_id = a.application_id
     WHERE a.status = 'accepted' AND a.selected_at IS NOT NULL AND sp.department_id = ?
     ORDER BY u.full_name"
);
$statement->bind_param('i', $departmentId);
$statement->execute();
$result = $statement->get_result();
$departmentName = '';
$rows = [];
while ($row = $result->fetch_assoc()) {
    $departmentName = $row['department_name'];
    $rows[] = $row;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_-]/', '-', $departmentName) . '-grade-sheet.csv"');
$output = fopen('php://output', 'w');
fputcsv($output, ['Department', 'Student', 'Student number', 'Course', 'Host organization', 'Placement', 'Approved hours', 'Workplace evaluation %', 'Assessor evaluation %', 'Department sign-off', 'Department comments']);
foreach ($rows as $row) {
    fputcsv($output, [
        $row['department_name'], $row['full_name'], $row['student_number'], $row['course_name'],
        $row['company_name'], $row['placement'], $row['approved_hours'],
        $row['workplace_score'], $row['assessor_score'], $row['department_status'], $row['department_comments'],
    ]);
}
fclose($output);
