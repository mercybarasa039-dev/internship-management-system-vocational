<?php
declare(strict_types=1);

require_once __DIR__ . '/mobile_api_common.php';
require_once __DIR__ . '/config.php';
$conn->set_charset('utf8mb4');

function academicRespond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function academicInput(): array
{
    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        academicRespond(['status' => 'error', 'message' => 'Send a valid JSON request.'], 400);
    }
    return $payload;
}

function academicDepartmentId(mysqli $conn, array $input): int
{
    $departmentId = filter_var($input['department_id'] ?? null, FILTER_VALIDATE_INT);
    if ($departmentId === false || $departmentId === null || $departmentId < 1) {
        academicRespond(['status' => 'error', 'message' => 'Select a valid department.'], 422);
    }

    $statement = $conn->prepare('SELECT department_id FROM departments WHERE department_id = ? LIMIT 1');
    $statement->bind_param('i', $departmentId);
    $statement->execute();
    if (!$statement->get_result()->fetch_assoc()) {
        academicRespond(['status' => 'error', 'message' => 'That department no longer exists. Refresh and try again.'], 404);
    }

    return $departmentId;
}

function academicStaffProfile(mysqli $conn, int $userId, string $staffType): array
{
    $statement = $conn->prepare(
        'SELECT p.department_id, d.department_name
         FROM academic_staff_profiles p
         JOIN departments d ON d.department_id = p.department_id
         WHERE p.user_id = ? AND p.staff_type = ? LIMIT 1'
    );
    $statement->bind_param('is', $userId, $staffType);
    $statement->execute();
    $profile = $statement->get_result()->fetch_assoc();
    if (!$profile) {
        academicRespond(['status' => 'error', 'message' => 'This account is not linked to a department. Contact an administrator.'], 403);
    }
    return $profile;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    academicRespond(['status' => 'error', 'message' => 'Use POST for this endpoint.'], 405);
}

$input = academicInput();
$action = (string) ($input['action'] ?? '');
$role = (string) ($_SESSION['role'] ?? '');
$userId = mobileApiRequireRole($role);
$isAdmin = $role === 'admin';
$isCoordinator = $role === 'coordinator';
$isSupervisor = $role === 'faculty_supervisor';
$isDepartmentManager = $isCoordinator || $isSupervisor;
$isLecturer = $role === 'lecturer';
$supervisorProfile = null;
$coordinatorProfile = null;
$departmentManagerProfile = null;
$lecturerProfile = null;

try {
    if (!$isAdmin && !$isDepartmentManager && !$isLecturer) {
        academicRespond(['status' => 'error', 'message' => 'This account cannot use academic management.'], 403);
    }
    if ($isSupervisor) {
        $supervisorProfile = academicStaffProfile($conn, $userId, 'faculty_supervisor');
        $departmentManagerProfile = $supervisorProfile;
    } elseif ($isCoordinator) {
        $coordinatorProfile = academicStaffProfile($conn, $userId, 'coordinator');
        $departmentManagerProfile = $coordinatorProfile;
    } elseif ($isLecturer) {
        $lecturerProfile = academicStaffProfile($conn, $userId, 'lecturer');
    }

    if ($action === 'overview') {
        $departments = $conn->query(
            'SELECT department_id, department_name FROM departments ORDER BY department_name'
        )->fetch_all(MYSQLI_ASSOC);

        if ($isLecturer) {
            $studentsStatement = $conn->prepare(
                "SELECT s.supervision_id, a.application_id, a.student_id, u.full_name AS student_name,
                        u.email AS student_email, sp.student_number, sp.course_name,
                        i.title AS internship_title, c.company_name, a.status AS application_status,
                        d.department_id, d.department_name
                 FROM supervisions s
                 JOIN applications a ON a.application_id = s.application_id
                 JOIN users u ON u.user_id = a.student_id
                 JOIN student_profiles sp ON sp.user_id = u.user_id
                 JOIN departments d ON d.department_id = sp.department_id
                 JOIN internships i ON i.internship_id = a.internship_id
                 JOIN companies c ON c.company_id = i.company_id
                 WHERE s.lecturer_id = ? AND s.active = 1 AND a.status = 'accepted' AND a.selected_at IS NOT NULL
                    AND sp.department_id = ?
                 ORDER BY u.full_name"
            );
            $lecturerDepartmentId = (int) $lecturerProfile['department_id'];
            $studentsStatement->bind_param('ii', $userId, $lecturerDepartmentId);
            $studentsStatement->execute();
            $students = $studentsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
            $visitsStatement = $conn->prepare(
                'SELECT v.visit_id, v.scheduled_at, v.visit_mode, v.meeting_details, v.status,
                        u.full_name AS student_name, c.company_name, i.title AS internship_title
                 FROM visit_schedules v
                 JOIN supervisions s ON s.supervision_id = v.supervision_id
                 JOIN applications a ON a.application_id = s.application_id
                 JOIN users u ON u.user_id = a.student_id
                 JOIN internships i ON i.internship_id = a.internship_id
                 JOIN companies c ON c.company_id = i.company_id
                 WHERE s.lecturer_id = ? AND s.active = 1
                 ORDER BY v.scheduled_at DESC LIMIT 20'
            );
            $visitsStatement->bind_param('i', $userId);
            $visitsStatement->execute();
            $visits = $visitsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
            $logbooksStatement = $conn->prepare(
                "SELECT l.log_id, l.application_id, l.week_number, l.activity_details, l.hours_worked,
                        l.evidence_path, l.revision_number, l.status, l.comments, l.submitted_at,
                        u.full_name AS student_name, c.company_name
                 FROM logbooks l
                 JOIN applications a ON a.application_id = l.application_id
                 JOIN supervisions s ON s.application_id = a.application_id
                 JOIN users u ON u.user_id = a.student_id
                 JOIN internships i ON i.internship_id = a.internship_id
                 JOIN companies c ON c.company_id = i.company_id
                 WHERE s.lecturer_id = ? AND s.active = 1
                   AND a.status = 'accepted' AND a.selected_at IS NOT NULL
                 ORDER BY l.submitted_at DESC LIMIT 20"
            );
            $logbooksStatement->bind_param('i', $userId);
            $logbooksStatement->execute();
            $logbooks = $logbooksStatement->get_result()->fetch_all(MYSQLI_ASSOC);
            $attendanceStatement = $conn->prepare(
                "SELECT att.attendance_id, att.application_id, att.attendance_date, att.check_in_at,
                        att.check_out_at, att.hours_worked, att.status, att.location_note, att.comments,
                        u.full_name AS student_name, c.company_name, i.title AS internship_title
                 FROM attendance att
                 JOIN applications a ON a.application_id = att.application_id
                 JOIN supervisions s ON s.application_id = a.application_id
                 JOIN users u ON u.user_id = a.student_id
                 JOIN internships i ON i.internship_id = a.internship_id
                 JOIN companies c ON c.company_id = i.company_id
                 WHERE s.lecturer_id = ? AND s.active = 1
                   AND a.status = 'accepted' AND a.selected_at IS NOT NULL
                 ORDER BY att.attendance_date DESC LIMIT 30"
            );
            $attendanceStatement->bind_param('i', $userId);
            $attendanceStatement->execute();
            $attendance = $attendanceStatement->get_result()->fetch_all(MYSQLI_ASSOC);
            academicRespond([
                'status' => 'success',
                'role' => $role,
                'user' => ['full_name' => $_SESSION['full_name'] ?? 'Assessor'],
                'department' => $lecturerProfile,
                'departments' => $departments,
                'staff' => [],
                'unassigned_lecturers' => [],
                'students' => $students,
                'placements' => $students,
                'visits' => $visits,
                'assessor_logbooks' => $logbooks,
                'assessor_attendance' => $attendance,
            ]);
        }

        $staffStatement = $conn->prepare(
            'SELECT p.user_id, u.full_name, u.email, p.department_id, d.department_name, p.staff_type
             FROM academic_staff_profiles p
             JOIN users u ON u.user_id = p.user_id
             JOIN departments d ON d.department_id = p.department_id
             WHERE (? = 1 OR p.department_id = ?)
             ORDER BY p.staff_type, u.full_name'
        );
        $scopeDepartmentId = $isDepartmentManager ? (int) $departmentManagerProfile['department_id'] : 0;
        $adminScope = $isAdmin ? 1 : 0;
        $staffStatement->bind_param('ii', $adminScope, $scopeDepartmentId);
        $staffStatement->execute();
        $staff = $staffStatement->get_result()->fetch_all(MYSQLI_ASSOC);

        $unassignedLecturersStatement = $conn->query(
            "SELECT u.user_id, u.full_name, u.email
             FROM users u
             LEFT JOIN academic_staff_profiles p ON p.user_id = u.user_id
             WHERE u.role = 'lecturer' AND p.user_id IS NULL
             ORDER BY u.full_name"
        );
        $unassignedLecturers = $unassignedLecturersStatement->fetch_all(MYSQLI_ASSOC);

        $companies = [];
        $departmentReports = [];
        if ($isAdmin) {
            $companies = $conn->query(
                'SELECT company_id, company_name, industry, address, contact_email, verification_status
                 FROM companies ORDER BY verification_status, company_name'
            )->fetch_all(MYSQLI_ASSOC);
            $departmentReports = $conn->query(
                "SELECT d.department_id, d.department_name,
                        (SELECT COUNT(*) FROM student_profiles sp WHERE sp.department_id = d.department_id) AS students,
                        (SELECT COUNT(*) FROM applications a JOIN student_profiles sp ON sp.user_id = a.student_id
                         WHERE sp.department_id = d.department_id AND a.status = 'accepted' AND a.selected_at IS NOT NULL) AS selected_placements,
                        (SELECT COALESCE(SUM(l.hours_worked), 0) FROM logbooks l
                         JOIN student_profiles sp ON sp.user_id = l.student_id
                         WHERE sp.department_id = d.department_id AND l.status = 'approved') AS approved_hours,
                        (SELECT COUNT(*) FROM department_signoffs ds
                         WHERE ds.department_id = d.department_id AND ds.status = 'signed_off') AS signed_off_students
                 FROM departments d ORDER BY d.department_name"
            )->fetch_all(MYSQLI_ASSOC);
        }

        if ($isAdmin || $isDepartmentManager) {
            $studentsStatement = $conn->prepare(
                "SELECT u.user_id AS student_id, u.full_name AS student_name, u.email AS student_email,
                        sp.student_number, sp.course_name, sp.department_id, d.department_name
                 FROM users u
                 LEFT JOIN student_profiles sp ON sp.user_id = u.user_id
                 LEFT JOIN departments d ON d.department_id = sp.department_id
                 WHERE u.role = 'student'
                   AND (? = 1 OR sp.department_id = ?)
                 ORDER BY u.full_name"
            );
            $scopeDepartmentId = $isDepartmentManager ? (int) $departmentManagerProfile['department_id'] : 0;
            $adminScope = $isAdmin ? 1 : 0;
            $studentsStatement->bind_param('ii', $adminScope, $scopeDepartmentId);
            $studentsStatement->execute();
            $students = $studentsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
        }

        $placementsStatement = $conn->prepare(
            "SELECT a.application_id, a.student_id, u.full_name AS student_name,
                    u.email AS student_email, sp.student_number, sp.course_name,
                    sp.department_id, d.department_name, i.title AS internship_title,
                    c.company_name, active_assignments.supervision_id, NULL AS lecturer_id,
                    active_assignments.assessor_names AS lecturer_name,
                    sp.required_hours,
                    COALESCE((SELECT SUM(l.hours_worked) FROM logbooks l
                              WHERE l.application_id = a.application_id AND l.status = 'approved'), 0) AS approved_hours,
                    (SELECT COUNT(*) FROM logbooks l
                     WHERE l.application_id = a.application_id AND l.status = 'pending') AS pending_logbooks,
                    (SELECT AVG(e.percentage) FROM evaluations e
                     WHERE e.application_id = a.application_id AND e.evaluator_type = 'employer') AS workplace_score,
                    (SELECT AVG(e.percentage) FROM evaluations e
                     WHERE e.application_id = a.application_id AND e.evaluator_type = 'lecturer') AS assessor_score,
                    (SELECT ds.status FROM department_signoffs ds
                     WHERE ds.application_id = a.application_id LIMIT 1) AS signoff_status
             FROM applications a
             JOIN users u ON u.user_id = a.student_id
             JOIN student_profiles sp ON sp.user_id = u.user_id
             JOIN departments d ON d.department_id = sp.department_id
             JOIN internships i ON i.internship_id = a.internship_id
             JOIN companies c ON c.company_id = i.company_id
             LEFT JOIN (
                 SELECT s.application_id, MIN(s.supervision_id) AS supervision_id,
                        GROUP_CONCAT(DISTINCT assessor.full_name ORDER BY assessor.full_name SEPARATOR ', ') AS assessor_names
                 FROM supervisions s JOIN users assessor ON assessor.user_id = s.lecturer_id
                 WHERE s.active = 1 GROUP BY s.application_id
             ) active_assignments ON active_assignments.application_id = a.application_id
             WHERE a.status = 'accepted' AND a.selected_at IS NOT NULL
               AND (? = 1 OR sp.department_id = ?)
             ORDER BY d.department_name, u.full_name"
        );
        $scopeDepartmentId = $isDepartmentManager ? (int) $departmentManagerProfile['department_id'] : 0;
        $adminScope = $isAdmin ? 1 : 0;
        $placementsStatement->bind_param('ii', $adminScope, $scopeDepartmentId);
        $placementsStatement->execute();
        $placements = $placementsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
        academicRespond([
            'status' => 'success',
            'role' => $role,
            'user' => ['full_name' => $_SESSION['full_name'] ?? 'Academic staff'],
            'department' => $departmentManagerProfile,
            'departments' => $departments,
            'staff' => $staff,
            'unassigned_lecturers' => $unassignedLecturers,
            'companies' => $companies,
            'department_reports' => $departmentReports,
            'students' => $students,
            'placements' => $placements,
            'visits' => [],
        ]);
    }

    if ($action === 'create_department') {
        if (!$isAdmin) {
            academicRespond(['status' => 'error', 'message' => 'Only administrators can add departments.'], 403);
        }
        $name = trim((string) ($input['department_name'] ?? ''));
        if ($name === '' || strlen($name) > 100) {
            academicRespond(['status' => 'error', 'message' => 'Enter a department name of 1 to 100 characters.'], 422);
        }
        $statement = $conn->prepare('INSERT INTO departments (department_name) VALUES (?)');
        $statement->bind_param('s', $name);
        $statement->execute();
        academicRespond(['status' => 'success', 'message' => 'Department added.']);
    }

    if ($action === 'register_company') {
        if (!$isAdmin) {
            academicRespond(['status' => 'error', 'message' => 'Only institutional administrators can register host organizations.'], 403);
        }
        $companyName = trim((string) ($input['company_name'] ?? ''));
        $industry = trim((string) ($input['industry'] ?? ''));
        $address = trim((string) ($input['address'] ?? ''));
        $contactEmail = strtolower(trim((string) ($input['contact_email'] ?? '')));
        if ($companyName === '' || strlen($companyName) > 150 || $industry === '' || strlen($industry) > 100) {
            academicRespond(['status' => 'error', 'message' => 'Enter an organization name and industry within the allowed lengths.'], 422);
        }
        if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            academicRespond(['status' => 'error', 'message' => 'Enter a valid contact email address.'], 422);
        }
        $statement = $conn->prepare(
            "INSERT INTO companies (company_name, industry, address, contact_email, verification_status, verified_by, verified_at)
             VALUES (?, ?, ?, NULLIF(?, ''), 'verified', ?, NOW())"
        );
        $statement->bind_param('ssssi', $companyName, $industry, $address, $contactEmail, $userId);
        $statement->execute();
        academicRespond(['status' => 'success', 'message' => 'Verified host organization registered.']);
    }

    if (in_array($action, ['create_supervisor', 'create_coordinator', 'create_lecturer'], true)) {
        if (in_array($action, ['create_supervisor', 'create_coordinator'], true) && !$isAdmin) {
            academicRespond(['status' => 'error', 'message' => 'Only administrators can add department coordinators.'], 403);
        }
        if ($action === 'create_lecturer' && !$isAdmin && !$isDepartmentManager) {
            academicRespond(['status' => 'error', 'message' => 'Only administrators and department coordinators can add assessors.'], 403);
        }

        $departmentId = $isDepartmentManager
            ? (int) $departmentManagerProfile['department_id']
            : academicDepartmentId($conn, $input);
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        if (!isValidPersonName($fullName)) {
            academicRespond(['status' => 'error', 'message' => 'Enter a valid full name using at least two letters. Numbers alone are not accepted.'], 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            academicRespond(['status' => 'error', 'message' => 'Enter a valid email address.'], 422);
        }
        if (strlen($password) < 8) {
            academicRespond(['status' => 'error', 'message' => 'Set a temporary password with at least 8 characters.'], 422);
        }

        $existing = $conn->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
        $existing->bind_param('s', $email);
        $existing->execute();
        if ($existing->get_result()->fetch_assoc()) {
            academicRespond(['status' => 'error', 'message' => 'An account already uses that email address.'], 409);
        }

        $staffType = $action === 'create_lecturer' ? 'lecturer' : 'coordinator';
        $accountRole = $staffType;
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $conn->begin_transaction();
        try {
            $createUser = $conn->prepare(
                'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)'
            );
            $createUser->bind_param('ssss', $fullName, $email, $passwordHash, $accountRole);
            $createUser->execute();
            $newUserId = (int) $conn->insert_id;

            $profile = $conn->prepare(
                'INSERT INTO academic_staff_profiles (user_id, department_id, staff_type) VALUES (?, ?, ?)'
            );
            $profile->bind_param('iis', $newUserId, $departmentId, $staffType);
            $profile->execute();
            $conn->commit();
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }

        academicRespond([
            'status' => 'success',
            'message' => $staffType === 'coordinator' ? 'Department coordinator account created.' : 'Assessor account created.',
        ], 201);
    }

    if ($action === 'link_lecturer') {
        if (!$isAdmin && !$isDepartmentManager) {
            academicRespond(['status' => 'error', 'message' => 'Only administrators and department coordinators can assign assessors to departments.'], 403);
        }
        $departmentId = $isDepartmentManager
            ? (int) $departmentManagerProfile['department_id']
            : academicDepartmentId($conn, $input);
        $lecturerId = filter_var($input['lecturer_id'] ?? null, FILTER_VALIDATE_INT);
        if ($lecturerId === false || $lecturerId === null || $lecturerId < 1) {
            academicRespond(['status' => 'error', 'message' => 'Select a valid assessor.'], 422);
        }
        $lecturer = $conn->prepare(
            "SELECT u.user_id FROM users u
             LEFT JOIN academic_staff_profiles p ON p.user_id = u.user_id
             WHERE u.user_id = ? AND u.role = 'lecturer' AND p.user_id IS NULL LIMIT 1"
        );
        $lecturer->bind_param('i', $lecturerId);
        $lecturer->execute();
        if (!$lecturer->get_result()->fetch_assoc()) {
            academicRespond(['status' => 'error', 'message' => 'That assessor is already linked to a department or no longer exists. Refresh and try again.'], 409);
        }
        $staffType = 'lecturer';
        $profile = $conn->prepare(
            'INSERT INTO academic_staff_profiles (user_id, department_id, staff_type) VALUES (?, ?, ?)'
        );
        $profile->bind_param('iis', $lecturerId, $departmentId, $staffType);
        $profile->execute();
        academicRespond(['status' => 'success', 'message' => 'Assessor added to the department.']);
    }

    if ($action === 'set_student_department') {
        if (!$isAdmin) {
            academicRespond(['status' => 'error', 'message' => 'Only administrators can change a student’s department.'], 403);
        }
        $studentId = filter_var($input['student_id'] ?? null, FILTER_VALIDATE_INT);
        if ($studentId === false || $studentId === null || $studentId < 1) {
            academicRespond(['status' => 'error', 'message' => 'Select a valid student.'], 422);
        }
        $departmentId = academicDepartmentId($conn, $input);

        $student = $conn->prepare(
            "SELECT u.user_id, sp.user_id AS profile_id
             FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.user_id
             WHERE u.user_id = ? AND u.role = 'student' LIMIT 1"
        );
        $student->bind_param('i', $studentId);
        $student->execute();
        $studentRow = $student->get_result()->fetch_assoc();
        if (!$studentRow) {
            academicRespond(['status' => 'error', 'message' => 'Student account not found.'], 404);
        }
        $assigned = $conn->prepare(
            "SELECT s.supervision_id
             FROM applications a
             JOIN supervisions s ON s.application_id = a.application_id
             LEFT JOIN academic_staff_profiles p
                ON p.user_id = s.lecturer_id AND p.staff_type = 'lecturer'
             WHERE a.student_id = ? AND LOWER(a.status) = 'accepted'
                AND p.department_id IS NOT NULL AND p.department_id <> ?
             LIMIT 1"
        );
        $assigned->bind_param('ii', $studentId, $departmentId);
        $assigned->execute();
        if ($assigned->get_result()->fetch_assoc()) {
            academicRespond(['status' => 'error', 'message' => 'A student cannot be moved away from the department of an assigned assessor.'], 409);
        }

        if (!$studentRow['profile_id']) {
            $studentNumber = trim((string) ($input['student_number'] ?? ''));
            $courseName = trim((string) ($input['course_name'] ?? ''));
            if ($studentNumber === '' || strlen($studentNumber) > 50
                || $courseName === '' || strlen($courseName) > 100) {
                academicRespond([
                    'status' => 'error',
                    'message' => 'This student has no profile. Enter their student number and course to create one.',
                ], 422);
            }
            $createProfile = $conn->prepare(
                'INSERT INTO student_profiles (user_id, department_id, student_number, course_name)
                 VALUES (?, ?, ?, ?)'
            );
            $createProfile->bind_param('iiss', $studentId, $departmentId, $studentNumber, $courseName);
            $createProfile->execute();
        } else {
            $update = $conn->prepare('UPDATE student_profiles SET department_id = ? WHERE user_id = ?');
            $update->bind_param('ii', $departmentId, $studentId);
            $update->execute();
        }
        academicRespond(['status' => 'success', 'message' => 'Student department updated.']);
    }

    if ($action === 'assign_student') {
        if (!$isAdmin && !$isDepartmentManager) {
            academicRespond(['status' => 'error', 'message' => 'Only administrators and department coordinators can assign assessors to placements.'], 403);
        }
        $lecturerId = filter_var($input['lecturer_id'] ?? null, FILTER_VALIDATE_INT);
        $applicationId = filter_var($input['application_id'] ?? null, FILTER_VALIDATE_INT);
        if ($lecturerId === false || $lecturerId === null || $lecturerId < 1
            || $applicationId === false || $applicationId === null || $applicationId < 1) {
            academicRespond(['status' => 'error', 'message' => 'Select an assessor and a student-selected placement.'], 422);
        }

        $placement = $conn->prepare(
            "SELECT a.application_id, sp.department_id, p.department_id AS lecturer_department_id,
                    p.staff_type
             FROM applications a
             JOIN users student ON student.user_id = a.student_id AND student.role = 'student'
             JOIN student_profiles sp ON sp.user_id = student.user_id
             JOIN academic_staff_profiles p ON p.user_id = ?
             WHERE a.application_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL LIMIT 1"
        );
        $placement->bind_param('ii', $lecturerId, $applicationId);
        $placement->execute();
        $placementRow = $placement->get_result()->fetch_assoc();
        if (!$placementRow) {
            academicRespond(['status' => 'error', 'message' => 'The selected placement or assessor could not be found. Refresh and try again.'], 404);
        }
        if ($placementRow['staff_type'] !== 'lecturer') {
            academicRespond(['status' => 'error', 'message' => 'Select an account registered as an assessor.'], 422);
        }
        $departmentId = (int) $placementRow['department_id'];
        if ((int) $placementRow['lecturer_department_id'] !== $departmentId) {
            academicRespond(['status' => 'error', 'message' => 'Students can only be assigned to an assessor in the same department.'], 403);
        }
        if ($isDepartmentManager && (int) $departmentManagerProfile['department_id'] !== $departmentId) {
            academicRespond(['status' => 'error', 'message' => 'You can only assign students in your own department.'], 403);
        }

        $assignment = $conn->prepare(
            'INSERT INTO supervisions (lecturer_id, application_id, assigned_by) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE active = 1'
        );
        $assignment->bind_param('iii', $lecturerId, $applicationId, $userId);
        $assignment->execute();
        academicRespond(['status' => 'success', 'message' => 'Assessor assigned. Additional assessors may be assigned for separate visits.']);
    }

    academicRespond(['status' => 'error', 'message' => 'Unknown academic management action.'], 400);
} catch (Throwable $error) {
    error_log('Mobile academic API error: ' . $error->getMessage());
    if ($error instanceof mysqli_sql_exception && $error->getCode() === 1062) {
        academicRespond(['status' => 'error', 'message' => 'That record already exists. Check the email, department, or assignment and try again.'], 409);
    }
    academicRespond(['status' => 'error', 'message' => 'Academic data could not be saved. Verify the database setup and try again.'], 500);
}
