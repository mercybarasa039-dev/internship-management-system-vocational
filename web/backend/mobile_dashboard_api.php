<?php
declare(strict_types=1);

require_once __DIR__ . '/mobile_api_common.php';
require_once __DIR__ . '/config.php';
$conn->set_charset('utf8mb4');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    mobileApiRespond(['status' => 'error', 'message' => 'Use GET for this endpoint.'], 405);
}

$role = (string) ($_SESSION['role'] ?? '');
$userId = mobileApiRequireRole($role);

try {
    if ($role === 'student') {
        $profileStatement = $conn->prepare(
            'SELECT student_number, course_name, required_hours FROM student_profiles WHERE user_id = ? LIMIT 1'
        );
        $profileStatement->bind_param('i', $userId);
        $profileStatement->execute();
        $profile = $profileStatement->get_result()->fetch_assoc() ?: [];

        $applicationStatsStatement = $conn->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(status = 'pending'), 0) AS pending,
                    COALESCE(SUM(status = 'accepted'), 0) AS accepted,
                    COALESCE(SUM(status = 'rejected'), 0) AS rejected
             FROM applications WHERE student_id = ?"
        );
        $applicationStatsStatement->bind_param('i', $userId);
        $applicationStatsStatement->execute();
        $applicationStats = $applicationStatsStatement->get_result()->fetch_assoc() ?: [];

        $logbookStatsStatement = $conn->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(status = 'pending'), 0) AS pending,
                    COALESCE(SUM(status = 'approved'), 0) AS approved
             FROM logbooks WHERE student_id = ?"
        );
        $logbookStatsStatement->bind_param('i', $userId);
        $logbookStatsStatement->execute();
        $logbookStats = $logbookStatsStatement->get_result()->fetch_assoc() ?: [];

        $applicationsStatement = $conn->prepare(
            'SELECT a.application_id, a.status, a.applied_at, a.selected_at, i.title AS internship_title,
                    i.location, c.company_name, a.employer_comments
             FROM applications a
             JOIN internships i ON i.internship_id = a.internship_id
             JOIN companies c ON c.company_id = i.company_id
             WHERE a.student_id = ? ORDER BY a.applied_at DESC'
        );
        $applicationsStatement->bind_param('i', $userId);
        $applicationsStatement->execute();
        $applications = $applicationsStatement->get_result()->fetch_all(MYSQLI_ASSOC);

        $logbooksStatement = $conn->prepare(
            'SELECT log_id, application_id, week_number, activity_details, hours_worked, evidence_path,
                    revision_number, status, submitted_at, comments
             FROM logbooks WHERE student_id = ? ORDER BY submitted_at DESC LIMIT 20'
        );
        $logbooksStatement->bind_param('i', $userId);
        $logbooksStatement->execute();
        $logbooks = $logbooksStatement->get_result()->fetch_all(MYSQLI_ASSOC);
        $approvedHoursStatement = $conn->prepare(
            "SELECT COALESCE(SUM(hours_worked), 0) AS total FROM logbooks
             WHERE student_id = ? AND status = 'approved'"
        );
        $approvedHoursStatement->bind_param('i', $userId);
        $approvedHoursStatement->execute();
        $approvedHours = (float) ($approvedHoursStatement->get_result()->fetch_assoc()['total'] ?? 0);

        $activePlacementStatement = $conn->prepare(
            "SELECT a.application_id, i.title AS internship_title, i.location, c.company_name,
                    EXISTS(SELECT 1 FROM attendance att WHERE att.application_id = a.application_id
                           AND att.attendance_date = CURDATE() AND att.check_out_at IS NULL) AS checked_in
             FROM applications a JOIN internships i ON i.internship_id = a.internship_id
             JOIN companies c ON c.company_id = i.company_id
             WHERE a.student_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL LIMIT 1"
        );
        $activePlacementStatement->bind_param('i', $userId);
        $activePlacementStatement->execute();
        $activePlacement = $activePlacementStatement->get_result()->fetch_assoc();
        $attendanceStatement = $conn->prepare(
            'SELECT att.attendance_id, att.application_id, att.attendance_date, att.check_in_at,
                    att.check_out_at, att.hours_worked, att.status, att.comments,
                    c.company_name, i.title AS internship_title
             FROM attendance att
             JOIN applications a ON a.application_id = att.application_id
             JOIN internships i ON i.internship_id = a.internship_id
             JOIN companies c ON c.company_id = i.company_id
             WHERE att.student_id = ? ORDER BY att.attendance_date DESC LIMIT 20'
        );
        $attendanceStatement->bind_param('i', $userId);
        $attendanceStatement->execute();
        $attendance = $attendanceStatement->get_result()->fetch_all(MYSQLI_ASSOC);
        $evaluationsStatement = $conn->prepare(
            "SELECT e.evaluation_id, e.application_id, e.evaluator_type, e.punctuality,
                    e.technical_skills, e.work_ethics, e.teamwork, e.total_score,
                    e.percentage, e.comments, e.evaluated_at, u.full_name AS evaluator_name
             FROM evaluations e
             JOIN applications a ON a.application_id = e.application_id
             JOIN users u ON u.user_id = e.evaluator_id
             WHERE a.student_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL
             ORDER BY e.evaluated_at DESC"
        );
        $evaluationsStatement->bind_param('i', $userId);
        $evaluationsStatement->execute();
        $evaluations = $evaluationsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
        $visitsStatement = $conn->prepare(
            "SELECT v.visit_id, v.scheduled_at, v.visit_mode, v.meeting_details, v.status,
                    assessor.full_name AS assessor_name, c.company_name, i.title AS internship_title
             FROM visit_schedules v
             JOIN supervisions s ON s.supervision_id = v.supervision_id AND s.active = 1
             JOIN applications a ON a.application_id = s.application_id
             JOIN users assessor ON assessor.user_id = s.lecturer_id
             JOIN internships i ON i.internship_id = a.internship_id
             JOIN companies c ON c.company_id = i.company_id
             WHERE a.student_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL
             ORDER BY v.scheduled_at DESC LIMIT 20"
        );
        $visitsStatement->bind_param('i', $userId);
        $visitsStatement->execute();
        $visits = $visitsStatement->get_result()->fetch_all(MYSQLI_ASSOC);

        mobileApiRespond([
            'status' => 'success',
            'role' => 'student',
            'user' => [
                'full_name' => $_SESSION['full_name'] ?? 'Student',
                'student_number' => $profile['student_number'] ?? '',
                'course_name' => $profile['course_name'] ?? '',
                'required_hours' => (int) ($profile['required_hours'] ?? 480),
            ],
            'stats' => [
                'applications' => (int) ($applicationStats['total'] ?? 0),
                'pending_applications' => (int) ($applicationStats['pending'] ?? 0),
                'accepted_applications' => (int) ($applicationStats['accepted'] ?? 0),
                'rejected_applications' => (int) ($applicationStats['rejected'] ?? 0),
                'logbooks' => (int) ($logbookStats['total'] ?? 0),
                'pending_logbooks' => (int) ($logbookStats['pending'] ?? 0),
                'approved_logbooks' => (int) ($logbookStats['approved'] ?? 0),
                'approved_hours' => $approvedHours,
            ],
            'applications' => $applications,
            'logbooks' => $logbooks,
            'attendance' => $attendance,
            'evaluations' => $evaluations,
            'visits' => $visits,
            'active_placement' => $activePlacement,
        ]);
    }

    if ($role === 'employer') {
        $companyStatement = $conn->prepare(
            'SELECT c.company_id, c.company_name, c.industry, c.address, c.verification_status
             FROM employer_profiles ep
             JOIN companies c ON c.company_id = ep.company_id
             WHERE ep.user_id = ? LIMIT 1'
        );
        $companyStatement->bind_param('i', $userId);
        $companyStatement->execute();
        $company = $companyStatement->get_result()->fetch_assoc();
        if (!$company) {
            mobileApiRespond(['status' => 'error', 'message' => 'No company profile is linked to this account.'], 404);
        }
        $companyId = (int) $company['company_id'];

        $positionStatsStatement = $conn->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(deadline >= CURDATE()), 0) AS open
             FROM internships WHERE company_id = ?'
        );
        $positionStatsStatement->bind_param('i', $companyId);
        $positionStatsStatement->execute();
        $positionStats = $positionStatsStatement->get_result()->fetch_assoc() ?: [];

        $applicationStatsStatement = $conn->prepare(
            "SELECT COALESCE(SUM(a.status = 'pending'), 0) AS pending,
                    COALESCE(SUM(a.status = 'accepted'), 0) AS accepted,
                    COUNT(*) AS total
             FROM applications a
             JOIN internships i ON i.internship_id = a.internship_id
             WHERE i.company_id = ?"
        );
        $applicationStatsStatement->bind_param('i', $companyId);
        $applicationStatsStatement->execute();
        $applicationStats = $applicationStatsStatement->get_result()->fetch_assoc() ?: [];

        $applicantsStatement = $conn->prepare(
            'SELECT a.application_id, a.status, a.applied_at, a.selected_at, a.employer_comments,
                    u.full_name AS student_name, sp.course_name, i.title AS internship_title
             FROM applications a
             JOIN internships i ON i.internship_id = a.internship_id
             JOIN users u ON u.user_id = a.student_id
             LEFT JOIN student_profiles sp ON sp.user_id = a.student_id
             WHERE i.company_id = ? ORDER BY a.applied_at DESC LIMIT 30'
        );
        $applicantsStatement->bind_param('i', $companyId);
        $applicantsStatement->execute();
        $applicants = $applicantsStatement->get_result()->fetch_all(MYSQLI_ASSOC);

        $positionsStatement = $conn->prepare(
            'SELECT i.internship_id, i.title, i.location, i.deadline,
                    (SELECT COUNT(*) FROM applications a WHERE a.internship_id = i.internship_id) AS applicant_count
             FROM internships i WHERE i.company_id = ? ORDER BY i.created_at DESC LIMIT 5'
        );
        $positionsStatement->bind_param('i', $companyId);
        $positionsStatement->execute();
        $positions = $positionsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
        $attendanceStatement = $conn->prepare(
            "SELECT att.attendance_id, att.application_id, att.attendance_date, att.check_in_at,
                    att.check_out_at, att.hours_worked, att.status, att.location_note, att.comments,
                    u.full_name AS student_name, c.company_name, i.title AS internship_title
             FROM attendance att
             JOIN applications a ON a.application_id = att.application_id
             JOIN users u ON u.user_id = att.student_id
             JOIN internships i ON i.internship_id = a.internship_id
             JOIN companies c ON c.company_id = i.company_id
             WHERE i.company_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL
             ORDER BY att.attendance_date DESC LIMIT 30"
        );
        $attendanceStatement->bind_param('i', $companyId);
        $attendanceStatement->execute();
        $attendance = $attendanceStatement->get_result()->fetch_all(MYSQLI_ASSOC);

        $logbooksStatement = $conn->prepare(
            "SELECT l.log_id, l.application_id, l.week_number, l.activity_details, l.hours_worked,
                    l.evidence_path, l.revision_number, l.status, l.submitted_at, l.comments,
                    u.full_name AS student_name, i.title AS internship_title
             FROM logbooks l
             JOIN applications a ON a.application_id = l.application_id
             JOIN users u ON u.user_id = a.student_id
             JOIN internships i ON i.internship_id = a.internship_id
             WHERE i.company_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL
             ORDER BY l.submitted_at DESC LIMIT 30"
        );
        $logbooksStatement->bind_param('i', $companyId);
        $logbooksStatement->execute();
        $logbooks = $logbooksStatement->get_result()->fetch_all(MYSQLI_ASSOC);

        $evaluationsStatement = $conn->prepare(
            "SELECT e.application_id, e.punctuality, e.technical_skills, e.work_ethics, e.teamwork,
                    e.total_score, e.percentage, e.comments, e.evaluated_at,
                    u.full_name AS student_name, i.title AS internship_title
             FROM evaluations e
             JOIN applications a ON a.application_id = e.application_id
             JOIN users u ON u.user_id = a.student_id
             JOIN internships i ON i.internship_id = a.internship_id
             WHERE i.company_id = ? AND e.evaluator_type = 'employer'
               AND e.evaluator_id = ? AND a.selected_at IS NOT NULL
             ORDER BY e.evaluated_at DESC LIMIT 30"
        );
        $evaluationsStatement->bind_param('ii', $companyId, $userId);
        $evaluationsStatement->execute();
        $evaluations = $evaluationsStatement->get_result()->fetch_all(MYSQLI_ASSOC);

        mobileApiRespond([
            'status' => 'success',
            'role' => 'employer',
            'user' => ['full_name' => $_SESSION['full_name'] ?? 'Employer'],
            'stats' => [
                'positions' => (int) ($positionStats['total'] ?? 0),
                'open_positions' => (int) ($positionStats['open'] ?? 0),
                'applications' => (int) ($applicationStats['total'] ?? 0),
                'pending_applications' => (int) ($applicationStats['pending'] ?? 0),
                'accepted_applications' => (int) ($applicationStats['accepted'] ?? 0),
            ],
            'company' => [
                'company_name' => $company['company_name'],
                'industry' => $company['industry'],
                'address' => $company['address'] ?? '',
                'verification_status' => $company['verification_status'],
            ],
            'applicants' => $applicants,
            'positions' => $positions,
            'attendance' => $attendance,
            'logbooks' => $logbooks,
            'evaluations' => $evaluations,
        ]);
    }

    mobileApiRespond(['status' => 'error', 'message' => 'This account has no mobile dashboard.'], 403);
} catch (Throwable $error) {
    error_log('Mobile dashboard API error: ' . $error->getMessage());
    mobileApiRespond(['status' => 'error', 'message' => 'Dashboard data could not be loaded.'], 500);
}