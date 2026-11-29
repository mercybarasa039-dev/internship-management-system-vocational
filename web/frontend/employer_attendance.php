<?php
session_start();
require_once '../backend/config.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'employer') {
    header('Location: login.php');
    exit();
}

$statement = $conn->prepare(
    "SELECT att.attendance_id, att.attendance_date, att.check_in_at, att.check_out_at,
            att.hours_worked, att.location_note, att.status, att.comments,
            u.full_name, sp.student_number, i.title, a.application_id
     FROM attendance att
     JOIN applications a ON a.application_id = att.application_id
     JOIN internships i ON i.internship_id = a.internship_id
     JOIN employer_profiles ep ON ep.company_id = i.company_id
     JOIN users u ON u.user_id = att.student_id
     LEFT JOIN student_profiles sp ON sp.user_id = u.user_id
     WHERE ep.user_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL
     ORDER BY att.attendance_date DESC, u.full_name"
);
$statement->bind_param('i', $_SESSION['user_id']);
$statement->execute();
$rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Student Attendance</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .layout { max-width: 1150px; margin: 32px auto; padding: 0 18px; }
        .head { display: flex; justify-content: space-between; align-items: center; gap: 16px; }
        .card.wide { max-width: none; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 11px; text-align: left; border-bottom: 1px solid #e8d9ae; }
        th { background: #f5efe7; }
        .actions { display: flex; gap: 6px; }
        .actions button { padding: 7px 10px; }
        .notice { padding: 12px; margin: 12px 0; border-radius: 8px; }
    </style>
</head>
<body>
<main class="layout">
    <div class="head"><div><h1>Daily attendance</h1><p class="subtitle">Verify check-ins and hours for students placed at your organization.</p></div><a href="employer_dashboard.php">Back to dashboard</a></div>
    <div id="notice" style="display:none;"></div>
    <section class="card wide"><div class="table-wrap"><table>
        <thead><tr><th>Student</th><th>Date</th><th>Check-in</th><th>Check-out</th><th>Hours</th><th>Location note</th><th>Status</th><th>Review</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?php echo htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8'); ?><br><small><?php echo htmlspecialchars($row['student_number'] ?? '', ENT_QUOTES, 'UTF-8'); ?></small></td>
                <td><?php echo htmlspecialchars($row['attendance_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars($row['check_in_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars($row['check_out_at'] ?? 'Not checked out', ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo $row['hours_worked'] === null ? '—' : number_format((float) $row['hours_worked'], 2); ?></td>
                <td><?php echo htmlspecialchars($row['location_note'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8'); ?><?php if ($row['comments']): ?><br><small><?php echo htmlspecialchars($row['comments'], ENT_QUOTES, 'UTF-8'); ?></small><?php endif; ?></td>
                <td><?php if ($row['status'] === 'submitted' && $row['check_out_at']): ?>
                    <textarea id="comment-<?php echo (int) $row['attendance_id']; ?>" placeholder="Review note" rows="2"></textarea>
                    <div class="actions">
                        <button class="btn" type="button" onclick="reviewAttendance(<?php echo (int) $row['attendance_id']; ?>, 'verified')">Verify</button>
                        <button class="btn" type="button" onclick="reviewAttendance(<?php echo (int) $row['attendance_id']; ?>, 'rejected')">Reject</button>
                    </div>
                <?php elseif (!$row['check_out_at']): ?>Awaiting check-out<?php else: ?>Reviewed<?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8">No attendance records have been submitted.</td></tr><?php endif; ?>
        </tbody>
    </table></div></section>
</main>
<script>
async function reviewAttendance(attendanceId, decision) {
    const notice = document.getElementById('notice');
    try {
        const response = await fetch('../backend/workflow_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'review_attendance',
                attendance_id: attendanceId,
                decision,
                comments: document.getElementById(`comment-${attendanceId}`).value
            })
        });
        const result = await response.json();
        notice.style.display = 'block';
        notice.className = `notice ${result.status === 'success' ? 'alert-success' : 'alert-danger'}`;
        notice.textContent = result.message || 'Attendance review failed.';
        if (result.status === 'success') window.location.reload();
    } catch (error) {
        notice.style.display = 'block';
        notice.className = 'notice alert-danger';
        notice.textContent = 'Could not save the attendance decision.';
    }
}
</script>
</body>
</html>
