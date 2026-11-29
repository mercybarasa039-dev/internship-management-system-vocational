<?php
declare(strict_types=1);

require_once __DIR__ . '/mobile_api_common.php';
require_once __DIR__ . '/config.php';
$conn->set_charset('utf8mb4');

function workflowRespond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function workflowInput(): array
{
    if (str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
        return $_POST;
    }
    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        workflowRespond(['status' => 'error', 'message' => 'Send a valid request.'], 400);
    }
    return $payload;
}

function workflowId(array $input, string $key): int
{
    $id = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id === null || $id < 1) {
        workflowRespond(['status' => 'error', 'message' => 'Select a valid ' . str_replace('_', ' ', $key) . '.'], 422);
    }
    return $id;
}

function workflowCompanyId(mysqli $conn, int $userId): int
{
    $statement = $conn->prepare('SELECT company_id FROM employer_profiles WHERE user_id = ? LIMIT 1');
    $statement->bind_param('i', $userId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    if (!$row) {
        workflowRespond(['status' => 'error', 'message' => 'No organization is linked to this account.'], 403);
    }
    return (int) $row['company_id'];
}

function workflowAssignedApplication(mysqli $conn, int $userId, int $applicationId): bool
{
    $statement = $conn->prepare(
        'SELECT supervision_id FROM supervisions WHERE lecturer_id = ? AND application_id = ? AND active = 1 LIMIT 1'
    );
    $statement->bind_param('ii', $userId, $applicationId);
    $statement->execute();
    return (bool) $statement->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    workflowRespond(['status' => 'error', 'message' => 'Use POST for this endpoint.'], 405);
}

$input = workflowInput();
$action = (string) ($input['action'] ?? '');
$userId = (int) ($_SESSION['user_id'] ?? 0);
$role = (string) ($_SESSION['role'] ?? '');
if ($userId < 1) {
    workflowRespond(['status' => 'error', 'message' => 'Sign in to continue.'], 401);
}

try {
    if ($action === 'verify_company') {
        if ($role !== 'admin') {
            workflowRespond(['status' => 'error', 'message' => 'Only the institutional administrator can verify organizations.'], 403);
        }
        $companyId = workflowId($input, 'company_id');
        $decision = (string) ($input['decision'] ?? '');
        if (!in_array($decision, ['verified', 'rejected'], true)) {
            workflowRespond(['status' => 'error', 'message' => 'Choose verified or rejected.'], 422);
        }
        $statement = $conn->prepare(
            'UPDATE companies SET verification_status = ?, verified_by = ?, verified_at = NOW() WHERE company_id = ?'
        );
        $statement->bind_param('sii', $decision, $userId, $companyId);
        $statement->execute();
        if ($statement->affected_rows === 0) {
            workflowRespond(['status' => 'error', 'message' => 'Organization was not found or already has that status.'], 404);
        }
        workflowRespond(['status' => 'success', 'message' => 'Organization verification updated.']);
    }

    if ($action === 'select_placement') {
        if ($role !== 'student') {
            workflowRespond(['status' => 'error', 'message' => 'Only students can select their placement.'], 403);
        }
        $applicationId = workflowId($input, 'application_id');
        $conn->begin_transaction();
        try {
            $lock = $conn->prepare(
                "SELECT application_id FROM applications WHERE application_id = ? AND student_id = ? AND status = 'accepted' FOR UPDATE"
            );
            $userLock = $conn->prepare('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE');
            $userLock->bind_param('i', $userId);
            $userLock->execute();
            $userLockResult = $userLock->get_result();
            if (!$userLockResult || !$userLockResult->fetch_assoc()) {
                throw new RuntimeException('Your account could not be verified. Please sign in again.');
            }
            $lock->bind_param('ii', $applicationId, $userId);
            $lock->execute();
            $approvedApplication = $lock->get_result();
            if (!$approvedApplication || !$approvedApplication->fetch_assoc()) {
                throw new RuntimeException('Only a host-approved application can be selected.');
            }
            $current = $conn->prepare('SELECT application_id FROM applications WHERE student_id = ? AND selected_at IS NOT NULL FOR UPDATE');
            $current->bind_param('i', $userId);
            $current->execute();
            $currentSelection = $current->get_result()->fetch_assoc();
            if ($currentSelection && (int) $currentSelection['application_id'] !== $applicationId) {
                $oldApplicationId = (int) $currentSelection['application_id'];
                $activity = $conn->prepare(
                    'SELECT
                        EXISTS(SELECT 1 FROM supervisions WHERE application_id = ?) OR
                        EXISTS(SELECT 1 FROM attendance WHERE application_id = ?) OR
                        EXISTS(SELECT 1 FROM logbooks WHERE application_id = ?) AS has_activity'
                );
                $activity->bind_param('iii', $oldApplicationId, $oldApplicationId, $oldApplicationId);
                $activity->execute();
                if ((int) $activity->get_result()->fetch_assoc()['has_activity'] === 1) {
                    throw new RuntimeException('Your selected placement already has supervision or progress records and cannot be changed.');
                }
            }
            $clear = $conn->prepare('UPDATE applications SET selected_at = NULL WHERE student_id = ?');
            $clear->bind_param('i', $userId);
            $clear->execute();
            $select = $conn->prepare('UPDATE applications SET selected_at = NOW() WHERE application_id = ? AND student_id = ?');
            $select->bind_param('ii', $applicationId, $userId);
            $select->execute();
            $conn->commit();
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }
        workflowRespond(['status' => 'success', 'message' => 'Placement selected. Your department coordinator can now review it.']);
    }

    if ($action === 'review_application') {
        if ($role !== 'employer') {
            workflowRespond(['status' => 'error', 'message' => 'Only the host workplace can review applications.'], 403);
        }
        $applicationId = workflowId($input, 'application_id');
        $decision = (string) ($input['decision'] ?? '');
        if (!in_array($decision, ['accepted', 'rejected'], true)) {
            workflowRespond(['status' => 'error', 'message' => 'Choose approve or decline.'], 422);
        }
        $companyId = workflowCompanyId($conn, $userId);
        $save = $conn->prepare(
            "UPDATE applications a JOIN internships i ON i.internship_id = a.internship_id
             JOIN companies c ON c.company_id = i.company_id
             SET a.status = ?, a.employer_comments = ?
             WHERE a.application_id = ? AND i.company_id = ? AND a.status = 'pending'
               AND c.verification_status = 'verified'"
        );
        $comments = trim((string) ($input['comments'] ?? ''));
        $save->bind_param('ssii', $decision, $comments, $applicationId, $companyId);
        $save->execute();
        if ($save->affected_rows !== 1) {
            workflowRespond(['status' => 'error', 'message' => 'Application not found, already reviewed, or host verification is incomplete.'], 409);
        }
        workflowRespond(['status' => 'success', 'message' => $decision === 'accepted' ? 'Application approved. The student can now choose this placement.' : 'Application declined.']);
    }

    if ($action === 'assign_assessor') {
        if (!in_array($role, ['coordinator', 'admin'], true)) {
            workflowRespond(['status' => 'error', 'message' => 'Only a department coordinator can assign assessors.'], 403);
        }
        $applicationId = workflowId($input, 'application_id');
        $assessorId = workflowId($input, 'assessor_id');
        $assignment = $conn->prepare(
            "SELECT a.student_id, sp.department_id FROM applications a
             JOIN student_profiles sp ON sp.user_id = a.student_id
             WHERE a.application_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL LIMIT 1"
        );
        $assignment->bind_param('i', $applicationId);
        $assignment->execute();
        $placement = $assignment->get_result()->fetch_assoc();
        if (!$placement) {
            workflowRespond(['status' => 'error', 'message' => 'Only a student-selected, host-approved placement can be assigned.'], 409);
        }
        $assessor = $conn->prepare(
            "SELECT p.user_id FROM academic_staff_profiles p
             JOIN users u ON u.user_id = p.user_id
             WHERE p.user_id = ? AND p.staff_type = 'lecturer' AND u.role = 'lecturer'
               AND p.department_id = ? LIMIT 1"
        );
        $departmentId = (int) $placement['department_id'];
        $assessor->bind_param('ii', $assessorId, $departmentId);
        $assessor->execute();
        if (!$assessor->get_result()->fetch_assoc()) {
            workflowRespond(['status' => 'error', 'message' => 'Choose an assessor from the student department.'], 422);
        }
        if ($role === 'coordinator') {
            $coordinator = $conn->prepare(
                "SELECT user_id FROM academic_staff_profiles
                 WHERE user_id = ? AND department_id = ? AND staff_type = 'coordinator' LIMIT 1"
            );
            $coordinator->bind_param('ii', $userId, $departmentId);
            $coordinator->execute();
            if (!$coordinator->get_result()->fetch_assoc()) {
                workflowRespond(['status' => 'error', 'message' => 'This placement is outside your assigned department.'], 403);
            }
        }
        $insert = $conn->prepare(
            'INSERT INTO supervisions (lecturer_id, application_id, assigned_by) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE active = 1, assigned_by = VALUES(assigned_by), assigned_at = NOW()'
        );
        $insert->bind_param('iii', $assessorId, $applicationId, $userId);
        $insert->execute();
        workflowRespond(['status' => 'success', 'message' => 'Assessor assigned. You can assign additional assessors for separate visits.']);
    }

    if ($action === 'schedule_visit') {
        if ($role !== 'lecturer') {
            workflowRespond(['status' => 'error', 'message' => 'Only an assigned assessor can schedule a visit.'], 403);
        }
        $supervisionId = workflowId($input, 'supervision_id');
        $scheduledAt = trim((string) ($input['scheduled_at'] ?? ''));
        $mode = (string) ($input['visit_mode'] ?? '');
        $details = trim((string) ($input['meeting_details'] ?? ''));
        $date = DateTime::createFromFormat('!Y-m-d\TH:i', $scheduledAt);
        $dateErrors = DateTime::getLastErrors();
        if (!$date || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count']))
            || $date->format('Y-m-d\TH:i') !== $scheduledAt
            || !in_array($mode, ['onsite', 'virtual'], true) || ($mode === 'virtual' && $details === '')) {
            workflowRespond(['status' => 'error', 'message' => 'Provide a valid visit date and mode; virtual visits require meeting details.'], 422);
        }
        if ($date <= new DateTime()) {
            workflowRespond(['status' => 'error', 'message' => 'A supervision visit must be scheduled for a future date and time.'], 422);
        }
        $ownership = $conn->prepare('SELECT supervision_id FROM supervisions WHERE supervision_id = ? AND lecturer_id = ? AND active = 1');
        $ownership->bind_param('ii', $supervisionId, $userId);
        $ownership->execute();
        if (!$ownership->get_result()->fetch_assoc()) {
            workflowRespond(['status' => 'error', 'message' => 'That placement is not assigned to you.'], 403);
        }
        $insert = $conn->prepare('INSERT INTO visit_schedules (supervision_id, scheduled_at, visit_mode, meeting_details) VALUES (?, ?, ?, ?)');
        $normalizedDate = $date->format('Y-m-d H:i:s');
        $insert->bind_param('isss', $supervisionId, $normalizedDate, $mode, $details);
        $insert->execute();
        workflowRespond(['status' => 'success', 'message' => 'Supervision visit scheduled.']);
    }

    if ($action === 'reassign_assessor') {
        if (!in_array($role, ['coordinator', 'admin'], true)) {
            workflowRespond(['status' => 'error', 'message' => 'Only a department coordinator can reassign an assessor.'], 403);
        }
        $supervisionId = workflowId($input, 'supervision_id');
        $assessorId = workflowId($input, 'assessor_id');
        $assignment = $conn->prepare(
            "SELECT s.application_id, sp.department_id FROM supervisions s
             JOIN applications a ON a.application_id = s.application_id
             JOIN student_profiles sp ON sp.user_id = a.student_id
             WHERE s.supervision_id = ? AND s.active = 1
               AND a.status = 'accepted' AND a.selected_at IS NOT NULL LIMIT 1"
        );
        $assignment->bind_param('i', $supervisionId);
        $assignment->execute();
        $row = $assignment->get_result()->fetch_assoc();
        if (!$row) {
            workflowRespond(['status' => 'error', 'message' => 'The active placement assignment could not be found.'], 404);
        }
        $applicationId = (int) $row['application_id'];
        $departmentId = (int) $row['department_id'];
        if ($role === 'coordinator') {
            $coordinator = $conn->prepare(
                "SELECT user_id FROM academic_staff_profiles WHERE user_id = ? AND department_id = ? AND staff_type = 'coordinator' LIMIT 1"
            );
            $coordinator->bind_param('ii', $userId, $departmentId);
            $coordinator->execute();
            if (!$coordinator->get_result()->fetch_assoc()) {
                workflowRespond(['status' => 'error', 'message' => 'This placement is outside your assigned department.'], 403);
            }
        }
        $newAssessor = $conn->prepare(
            "SELECT user_id FROM academic_staff_profiles WHERE user_id = ? AND department_id = ? AND staff_type = 'lecturer' LIMIT 1"
        );
        $newAssessor->bind_param('ii', $assessorId, $departmentId);
        $newAssessor->execute();
        if (!$newAssessor->get_result()->fetch_assoc()) {
            workflowRespond(['status' => 'error', 'message' => 'Choose an assessor from the student department.'], 422);
        }
        $conn->begin_transaction();
        try {
            $deactivate = $conn->prepare('UPDATE supervisions SET active = 0 WHERE supervision_id = ? AND active = 1');
            $deactivate->bind_param('i', $supervisionId);
            $deactivate->execute();
            $create = $conn->prepare(
                'INSERT INTO supervisions (lecturer_id, application_id, assigned_by) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE active = 1, assigned_by = VALUES(assigned_by), assigned_at = NOW()'
            );
            $create->bind_param('iii', $assessorId, $applicationId, $userId);
            $create->execute();
            $conn->commit();
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }
        workflowRespond(['status' => 'success', 'message' => 'Assessor reassigned. Existing visit history is retained.']);
    }

    if ($action === 'check_in') {
        if ($role !== 'student') {
            workflowRespond(['status' => 'error', 'message' => 'Only students can record attendance.'], 403);
        }
        $applicationId = workflowId($input, 'application_id');
        $placement = $conn->prepare(
            "SELECT application_id FROM applications WHERE application_id = ? AND student_id = ?
             AND status = 'accepted' AND selected_at IS NOT NULL LIMIT 1"
        );
        $placement->bind_param('ii', $applicationId, $userId);
        $placement->execute();
        if (!$placement->get_result()->fetch_assoc()) {
            workflowRespond(['status' => 'error', 'message' => 'Check-in requires your active selected placement.'], 409);
        }
        $note = trim((string) ($input['location_note'] ?? ''));
        $insert = $conn->prepare('INSERT INTO attendance (application_id, student_id, attendance_date, location_note) VALUES (?, ?, CURDATE(), ?)');
        $insert->bind_param('iis', $applicationId, $userId, $note);
        $insert->execute();
        workflowRespond(['status' => 'success', 'message' => 'Daily check-in recorded.']);
    }

    if ($action === 'check_out') {
        if ($role !== 'student') {
            workflowRespond(['status' => 'error', 'message' => 'Only students can record attendance.'], 403);
        }
        $applicationId = workflowId($input, 'application_id');
        $update = $conn->prepare(
            "UPDATE attendance SET check_out_at = NOW(), hours_worked = ROUND(TIMESTAMPDIFF(MINUTE, check_in_at, NOW()) / 60, 2)
             WHERE application_id = ? AND student_id = ? AND attendance_date = CURDATE() AND check_out_at IS NULL"
        );
        $update->bind_param('ii', $applicationId, $userId);
        $update->execute();
        if ($update->affected_rows !== 1) {
            workflowRespond(['status' => 'error', 'message' => 'No open check-in was found for today.'], 409);
        }
        workflowRespond(['status' => 'success', 'message' => 'Check-out recorded. Attendance is awaiting workplace verification.']);
    }

    if ($action === 'submit_logbook') {
        if ($role !== 'student') {
            workflowRespond(['status' => 'error', 'message' => 'Only students can submit logbook entries.'], 403);
        }
        $applicationId = workflowId($input, 'application_id');
        $week = filter_var($input['week_number'] ?? null, FILTER_VALIDATE_INT);
        $hours = filter_var($input['hours_worked'] ?? null, FILTER_VALIDATE_FLOAT);
        $activities = trim((string) ($input['activity_details'] ?? ''));
        $file = $_FILES['evidence'] ?? null;
        if ($week === false || $week < 1 || $week > 52 || $hours === false || $hours <= 0 || $hours > 168 || $activities === '') {
            workflowRespond(['status' => 'error', 'message' => 'Enter a week from 1 to 52, valid hours, and activity details.'], 422);
        }
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
            workflowRespond(['status' => 'error', 'message' => 'Attach an evidence photo no larger than 5 MB.'], 422);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extensions[$mime])) {
            workflowRespond(['status' => 'error', 'message' => 'Evidence must be a JPEG, PNG, or WebP image.'], 422);
        }
        $placement = $conn->prepare(
            "SELECT application_id FROM applications WHERE application_id = ? AND student_id = ?
             AND status = 'accepted' AND selected_at IS NOT NULL LIMIT 1"
        );
        $placement->bind_param('ii', $applicationId, $userId);
        $placement->execute();
        if (!$placement->get_result()->fetch_assoc()) {
            workflowRespond(['status' => 'error', 'message' => 'A selected, host-approved placement is required for a logbook.'], 409);
        }
        $existingStatement = $conn->prepare('SELECT log_id, revision_number, status FROM logbooks WHERE application_id = ? AND week_number = ? LIMIT 1');
        $existingStatement->bind_param('ii', $applicationId, $week);
        $existingStatement->execute();
        $existing = $existingStatement->get_result()->fetch_assoc();
        if ($existing && $existing['status'] !== 'rejected') {
            workflowRespond(['status' => 'error', 'message' => 'An entry for this week already exists and is not awaiting revision.'], 409);
        }
        $directory = __DIR__ . '/uploads/logbook-evidence';
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to prepare evidence storage.');
        }
        $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $fileName)) {
            throw new RuntimeException('Unable to save the evidence photo.');
        }
        $relativePath = 'uploads/logbook-evidence/' . $fileName;
        $revision = $existing ? (int) $existing['revision_number'] + 1 : 1;
        $conn->begin_transaction();
        try {
            if ($existing) {
                $logId = (int) $existing['log_id'];
                $save = $conn->prepare(
                    "UPDATE logbooks SET activity_details = ?, hours_worked = ?, evidence_path = ?, revision_number = ?,
                     status = 'pending', submitted_at = NOW(), reviewed_by = NULL, reviewed_at = NULL, comments = NULL
                     WHERE log_id = ? AND student_id = ? AND status = 'rejected'"
                );
                $save->bind_param('sdsiii', $activities, $hours, $relativePath, $revision, $logId, $userId);
                $save->execute();
                if ($save->affected_rows !== 1) {
                    throw new RuntimeException('The rejected entry changed before the revision was saved. Refresh and retry.');
                }
            } else {
                $save = $conn->prepare(
                    'INSERT INTO logbooks (application_id, student_id, week_number, activity_details, hours_worked, evidence_path)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $save->bind_param('iiisds', $applicationId, $userId, $week, $activities, $hours, $relativePath);
                $save->execute();
                $logId = (int) $conn->insert_id;
            }
            $history = $conn->prepare(
                'INSERT INTO logbook_revisions (log_id, revision_number, activity_details, hours_worked, evidence_path)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $history->bind_param('iisds', $logId, $revision, $activities, $hours, $relativePath);
            $history->execute();
            $conn->commit();
        } catch (Throwable $error) {
            $conn->rollback();
            @unlink($directory . DIRECTORY_SEPARATOR . $fileName);
            throw $error;
        }
        workflowRespond(['status' => 'success', 'message' => 'Logbook entry submitted with evidence.']);
    }

    if ($action === 'review_logbook' || $action === 'review_attendance') {
        if (!in_array($role, ['employer', 'lecturer'], true)) {
            workflowRespond(['status' => 'error', 'message' => 'Only a workplace supervisor or assigned assessor can review this record.'], 403);
        }
        $recordId = workflowId($input, $action === 'review_logbook' ? 'log_id' : 'attendance_id');
        $decision = (string) ($input['decision'] ?? '');
        $comments = trim((string) ($input['comments'] ?? ''));
        $table = $action === 'review_logbook' ? 'logbooks' : 'attendance';
        $recordStatusCondition = $action === 'review_logbook'
            ? "AND r.status = 'pending'"
            : "AND r.status = 'submitted' AND r.check_out_at IS NOT NULL";
        if (!in_array($decision, $action === 'review_logbook' ? ['approved', 'rejected'] : ['verified', 'rejected'], true)) {
            workflowRespond(['status' => 'error', 'message' => 'Choose a valid review decision.'], 422);
        }
        if ($action === 'review_logbook' && $decision === 'rejected' && $comments === '') {
            workflowRespond(['status' => 'error', 'message' => 'Provide feedback explaining the required logbook revision.'], 422);
        }
        if ($action === 'review_attendance' && $decision === 'rejected' && $comments === '') {
            workflowRespond(['status' => 'error', 'message' => 'Provide feedback explaining the attendance rejection.'], 422);
        }
        if ($role === 'employer') {
            $companyId = workflowCompanyId($conn, $userId);
            $ownershipSql = "SELECT r." . ($action === 'review_logbook' ? 'log_id' : 'attendance_id') . " AS id
                FROM {$table} r JOIN applications a ON a.application_id = r.application_id
                JOIN internships i ON i.internship_id = a.internship_id
                WHERE r." . ($action === 'review_logbook' ? 'log_id' : 'attendance_id') . " = ?
                AND i.company_id = ? AND a.selected_at IS NOT NULL AND a.status = 'accepted'
                {$recordStatusCondition} LIMIT 1";
            $ownership = $conn->prepare($ownershipSql);
            $ownership->bind_param('ii', $recordId, $companyId);
        } else {
            $ownershipSql = "SELECT r." . ($action === 'review_logbook' ? 'log_id' : 'attendance_id') . " AS id
                FROM {$table} r JOIN supervisions s ON s.application_id = r.application_id
                WHERE r." . ($action === 'review_logbook' ? 'log_id' : 'attendance_id') . " = ?
                AND s.lecturer_id = ? AND s.active = 1 {$recordStatusCondition} LIMIT 1";
            $ownership = $conn->prepare($ownershipSql);
            $ownership->bind_param('ii', $recordId, $userId);
        }
        $ownership->execute();
        if (!$ownership->get_result()->fetch_assoc()) {
            workflowRespond(['status' => 'error', 'message' => 'You are not assigned to review this record.'], 403);
        }
        if ($action === 'review_logbook') {
            $update = $conn->prepare("UPDATE logbooks SET status = ?, comments = ?, reviewed_by = ?, reviewed_at = NOW() WHERE log_id = ? AND status = 'pending'");
        } else {
            $update = $conn->prepare("UPDATE attendance SET status = ?, comments = ?, verified_by = ?, verified_at = NOW() WHERE attendance_id = ? AND status = 'submitted' AND check_out_at IS NOT NULL");
        }
        $update->bind_param('ssii', $decision, $comments, $userId, $recordId);
        $update->execute();
        workflowRespond(['status' => 'success', 'message' => ucfirst(str_replace('_', ' ', $action)) . ' decision saved.']);
    }

    if ($action === 'submit_evaluation') {
        if (!in_array($role, ['employer', 'lecturer'], true)) {
            workflowRespond(['status' => 'error', 'message' => 'Only workplace supervisors and assigned assessors can evaluate a placement.'], 403);
        }
        $applicationId = workflowId($input, 'application_id');
        $values = [];
        foreach (['punctuality', 'technical_skills', 'work_ethics', 'teamwork'] as $criterion) {
            $value = filter_var($input[$criterion] ?? null, FILTER_VALIDATE_INT);
            if ($value === false || $value < 1 || $value > 5) {
                workflowRespond(['status' => 'error', 'message' => 'Each evaluation score must be from 1 to 5.'], 422);
            }
            $values[] = $value;
        }
        if ($role === 'employer') {
            $companyId = workflowCompanyId($conn, $userId);
            $access = $conn->prepare(
                "SELECT a.application_id FROM applications a JOIN internships i ON i.internship_id = a.internship_id
                 WHERE a.application_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL AND i.company_id = ? LIMIT 1"
            );
            $access->bind_param('ii', $applicationId, $companyId);
            $evaluatorType = 'employer';
        } else {
            $access = $conn->prepare('SELECT application_id FROM supervisions WHERE application_id = ? AND lecturer_id = ? AND active = 1 LIMIT 1');
            $access->bind_param('ii', $applicationId, $userId);
            $evaluatorType = 'lecturer';
        }
        $access->execute();
        if (!$access->get_result()->fetch_assoc()) {
            workflowRespond(['status' => 'error', 'message' => 'You cannot evaluate this placement.'], 403);
        }
        $total = array_sum($values);
        $percentage = $total * 5;
        $comments = trim((string) ($input['comments'] ?? ''));
        $save = $conn->prepare(
            'INSERT INTO evaluations (application_id, evaluator_type, evaluator_id, punctuality, technical_skills,
             work_ethics, teamwork, total_score, percentage, comments)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE punctuality = VALUES(punctuality), technical_skills = VALUES(technical_skills),
             work_ethics = VALUES(work_ethics), teamwork = VALUES(teamwork), total_score = VALUES(total_score),
             percentage = VALUES(percentage), comments = VALUES(comments), evaluated_at = NOW()'
        );
        $save->bind_param('isiiiiiids', $applicationId, $evaluatorType, $userId, $values[0], $values[1], $values[2], $values[3], $total, $percentage, $comments);
        $save->execute();
        workflowRespond(['status' => 'success', 'message' => 'Evaluation saved.']);
    }

    if ($action === 'department_signoff') {
        if ($role !== 'coordinator') {
            workflowRespond(['status' => 'error', 'message' => 'Only a department coordinator can sign off a student.'], 403);
        }
        $applicationId = workflowId($input, 'application_id');
        $decision = (string) ($input['decision'] ?? '');
        if (!in_array($decision, ['signed_off', 'returned'], true)) {
            workflowRespond(['status' => 'error', 'message' => 'Choose signed_off or returned.'], 422);
        }
        $placement = $conn->prepare(
            "SELECT a.student_id, sp.department_id FROM applications a
             JOIN student_profiles sp ON sp.user_id = a.student_id
             JOIN academic_staff_profiles staff ON staff.department_id = sp.department_id
             WHERE a.application_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL
             AND staff.user_id = ? AND staff.staff_type = 'coordinator' LIMIT 1"
        );
        $placement->bind_param('ii', $applicationId, $userId);
        $placement->execute();
        $row = $placement->get_result()->fetch_assoc();
        if (!$row) {
            workflowRespond(['status' => 'error', 'message' => 'This placement is not in your department.'], 403);
        }
        $studentId = (int) $row['student_id'];
        $departmentId = (int) $row['department_id'];
        $hoursStatement = $conn->prepare("SELECT COALESCE(SUM(hours_worked), 0) AS total FROM logbooks WHERE application_id = ? AND status = 'approved'");
        $hoursStatement->bind_param('i', $applicationId);
        $hoursStatement->execute();
        $hours = (float) ($hoursStatement->get_result()->fetch_assoc()['total'] ?? 0);
        $pendingStatement = $conn->prepare("SELECT COUNT(*) AS total FROM logbooks WHERE application_id = ? AND status = 'pending'");
        $pendingStatement->bind_param('i', $applicationId);
        $pendingStatement->execute();
        if ($decision === 'signed_off' && (int) $pendingStatement->get_result()->fetch_assoc()['total'] > 0) {
            workflowRespond(['status' => 'error', 'message' => 'Resolve pending logbook reviews before signing off.'], 409);
        }
        if ($decision === 'signed_off') {
            $evaluations = $conn->prepare(
                "SELECT COUNT(DISTINCT evaluator_type) AS total FROM evaluations
                 WHERE application_id = ? AND evaluator_type IN ('employer', 'lecturer')"
            );
            $evaluations->bind_param('i', $applicationId);
            $evaluations->execute();
            if ((int) $evaluations->get_result()->fetch_assoc()['total'] < 2) {
                workflowRespond(['status' => 'error', 'message' => 'Both workplace and assessor evaluations must be submitted before sign-off.'], 409);
            }
            $required = $conn->prepare('SELECT required_hours FROM student_profiles WHERE user_id = ? LIMIT 1');
            $required->bind_param('i', $studentId);
            $required->execute();
            $requiredHours = (int) ($required->get_result()->fetch_assoc()['required_hours'] ?? 0);
            if ($hours < $requiredHours) {
                workflowRespond(['status' => 'error', 'message' => 'Approved logbook hours do not yet meet the student’s required training hours.'], 409);
            }
        }
        $comments = trim((string) ($input['comments'] ?? ''));
        $save = $conn->prepare(
            'INSERT INTO department_signoffs (department_id, student_id, application_id, coordinator_id, verified_hours, status, comments)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE coordinator_id = VALUES(coordinator_id), verified_hours = VALUES(verified_hours),
             status = VALUES(status), comments = VALUES(comments), signed_off_at = NOW()'
        );
        $save->bind_param('iiiidss', $departmentId, $studentId, $applicationId, $userId, $hours, $decision, $comments);
        $save->execute();
        workflowRespond(['status' => 'success', 'message' => 'Department review recorded.']);
    }

    workflowRespond(['status' => 'error', 'message' => 'Unknown workflow action.'], 404);
} catch (mysqli_sql_exception $error) {
    error_log('Workflow API database error: ' . $error->getMessage());
    workflowRespond(['status' => 'error', 'message' => 'The workflow request could not be saved. Check for duplicate or invalid records.'], 500);
} catch (Throwable $error) {
    error_log('Workflow API error: ' . $error->getMessage());
    workflowRespond(['status' => 'error', 'message' => $error->getMessage()], 400);
}
