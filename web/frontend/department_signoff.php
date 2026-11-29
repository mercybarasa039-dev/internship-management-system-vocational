<?php
session_start();
require_once '../backend/config.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'coordinator') {
    header('Location: login.php');
    exit();
}

$profile = $conn->prepare(
    "SELECT p.department_id, d.department_name FROM academic_staff_profiles p
     JOIN departments d ON d.department_id = p.department_id
     WHERE p.user_id = ? AND p.staff_type = 'coordinator' LIMIT 1"
);
$profile->bind_param('i', $_SESSION['user_id']);
$profile->execute();
$department = $profile->get_result()->fetch_assoc();
if (!$department) {
    http_response_code(403);
    exit('Your account is not linked to a department. Contact the institutional administrator.');
}

$placementQuery = $conn->prepare(
    "SELECT a.application_id, a.student_id, u.full_name, sp.student_number, sp.course_name,
            i.title AS internship_title, c.company_name,
            COALESCE(hours.approved_hours, 0) AS approved_hours,
            COALESCE(pending.pending_logs, 0) AS pending_logs,
            scores.workplace_score,
            scores.assessor_score,
            signoff.status AS signoff_status
     FROM applications a
     JOIN users u ON u.user_id = a.student_id
     JOIN student_profiles sp ON sp.user_id = a.student_id
     JOIN internships i ON i.internship_id = a.internship_id
     JOIN companies c ON c.company_id = i.company_id
     LEFT JOIN (
         SELECT application_id, SUM(hours_worked) AS approved_hours
         FROM logbooks WHERE status = 'approved' GROUP BY application_id
     ) hours ON hours.application_id = a.application_id
     LEFT JOIN (
         SELECT application_id, COUNT(*) AS pending_logs
         FROM logbooks WHERE status = 'pending' GROUP BY application_id
     ) pending ON pending.application_id = a.application_id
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
$departmentId = (int) $department['department_id'];
$placementQuery->bind_param('i', $departmentId);
$placementQuery->execute();
$placements = $placementQuery->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Sign-off</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .layout { max-width: 1200px; margin: 32px auto; padding: 0 18px; }
        .header { display: flex; justify-content: space-between; align-items: center; gap: 16px; }
        .card.wide { max-width: none; }
        .table-wrap { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #e8d9ae; vertical-align: top; }
        th { background: #f5efe7; white-space: nowrap; }
        .actions { display: flex; gap: 6px; flex-wrap: wrap; }
        .actions button { width: auto; padding: 7px 10px; }
        .return { background: #6b5b58; }
        .notice { padding: 12px; margin: 12px 0; border-radius: 8px; }
        .notice.error { background: #fff0f1; color: #a71d2a; }
        .notice.success { background: #f3fbf7; color: #236942; }
        a { color: #7a1118; font-weight: 700; }
    </style>
</head>
<body>
<main class="layout">
    <div class="header">
        <div><h1>Department review</h1><p class="subtitle"><?php echo htmlspecialchars($department['department_name'], ENT_QUOTES, 'UTF-8'); ?> · Verify hours and evaluation submissions before sign-off.</p></div>
        <a href="department_grade_sheet.php">Export department grade sheet</a>
        <a href="coordinator_dashboard.php">Back to dashboard</a>
    </div>
    <div id="notice" style="display:none;"></div>
    <section class="card wide">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Student</th><th>Selected placement</th><th>Approved hours</th><th>Pending logs</th><th>Workplace score</th><th>Assessor score</th><th>Department status</th><th>Decision</th></tr></thead>
                <tbody>
                <?php foreach ($placements as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8'); ?><br><small><?php echo htmlspecialchars($row['student_number'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo htmlspecialchars($row['course_name'], ENT_QUOTES, 'UTF-8'); ?></small></td>
                        <td><?php echo htmlspecialchars($row['company_name'] . ' · ' . $row['internship_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo number_format((float) $row['approved_hours'], 2); ?></td>
                        <td><?php echo (int) $row['pending_logs']; ?></td>
                        <td><?php echo $row['workplace_score'] === null ? 'Not submitted' : number_format((float) $row['workplace_score'], 1) . '%'; ?></td>
                        <td><?php echo $row['assessor_score'] === null ? 'Not submitted' : number_format((float) $row['assessor_score'], 1) . '%'; ?></td>
                        <td><?php echo htmlspecialchars($row['signoff_status'] ?? 'Not reviewed', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <textarea id="comments-<?php echo (int) $row['application_id']; ?>" placeholder="Review notes" rows="2"></textarea>
                            <div class="actions">
                                <button class="btn" type="button" onclick="submitDecision(<?php echo (int) $row['application_id']; ?>, 'signed_off')" <?php echo (int) $row['pending_logs'] ? 'disabled' : ''; ?>>Sign off</button>
                                <button class="btn return" type="button" onclick="submitDecision(<?php echo (int) $row['application_id']; ?>, 'returned')">Return</button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$placements): ?><tr><td colspan="8">No student-selected placements are ready for review.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<script>
async function submitDecision(applicationId, decision) {
    const notice = document.getElementById('notice');
    const comments = document.getElementById(`comments-${applicationId}`).value;
    try {
        const response = await fetch('../backend/workflow_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'department_signoff', application_id: applicationId, decision, comments })
        });
        const result = await response.json();
        notice.style.display = 'block';
        notice.className = `notice ${result.status === 'success' ? 'success' : 'error'}`;
        notice.textContent = result.message || 'Department review could not be saved.';
        if (result.status === 'success') window.location.reload();
    } catch (error) {
        notice.style.display = 'block';
        notice.className = 'notice error';
        notice.textContent = 'Could not save the department review.';
    }
}
</script>
</body>
</html>
