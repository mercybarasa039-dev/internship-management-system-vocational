<?php
session_start();
require_once '../backend/config.php';

// Access Control: Academic assessors only
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: login.php");
    exit();
}

$lecturer_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Assessor';
$first_name = explode(' ', trim($full_name))[0] ?: 'Assessor';
$hour = (int) date('G');
$time_greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

// Fetch Assigned Student Placements
$assignments_sql = "
    SELECT 
        s.supervision_id, 
        a.application_id,
        u_stu.user_id AS student_id,
        u_stu.full_name AS student_name, 
        u_stu.email AS student_email,
        sp.student_number,
        sp.course_name,
        c.company_name, 
        c.address AS company_address,
        i.location AS workplace_location,
        i.title AS internship_title
    FROM supervisions s
    JOIN applications a ON s.application_id = a.application_id
    JOIN users u_stu ON a.student_id = u_stu.user_id
    LEFT JOIN student_profiles sp ON u_stu.user_id = sp.user_id
    JOIN internships i ON a.internship_id = i.internship_id
    JOIN companies c ON i.company_id = c.company_id
    WHERE s.lecturer_id = ? AND s.active = 1
      AND a.status = 'accepted' AND a.selected_at IS NOT NULL
    ORDER BY u_stu.full_name ASC
";

$stmt = $conn->prepare($assignments_sql);
$stmt->bind_param("i", $lecturer_id);
$stmt->execute();
$assignments_res = $stmt->get_result();

$visits_stmt = $conn->prepare(
    "SELECT v.visit_id, v.scheduled_at, v.visit_mode, v.meeting_details, v.status,
            u.full_name AS student_name, c.company_name, i.title AS internship_title
     FROM visit_schedules v
     JOIN supervisions s ON s.supervision_id = v.supervision_id
     JOIN applications a ON a.application_id = s.application_id
     JOIN users u ON u.user_id = a.student_id
     JOIN internships i ON i.internship_id = a.internship_id
     JOIN companies c ON c.company_id = i.company_id
     WHERE s.lecturer_id = ? AND s.active = 1
       AND a.status = 'accepted' AND a.selected_at IS NOT NULL
     ORDER BY v.scheduled_at DESC LIMIT 50"
);
$visits_stmt->bind_param('i', $lecturer_id);
$visits_stmt->execute();
$visits_res = $visits_stmt->get_result();

$attendance_stmt = $conn->prepare(
    "SELECT att.attendance_id, att.attendance_date, att.check_in_at, att.check_out_at,
            att.hours_worked, att.location_note, att.status, att.comments,
            u.full_name AS student_name, c.company_name, i.title AS internship_title
     FROM attendance att
     JOIN applications a ON a.application_id = att.application_id
     JOIN supervisions s ON s.application_id = a.application_id
     JOIN users u ON u.user_id = a.student_id
     JOIN internships i ON i.internship_id = a.internship_id
     JOIN companies c ON c.company_id = i.company_id
     WHERE s.lecturer_id = ? AND s.active = 1
       AND a.status = 'accepted' AND a.selected_at IS NOT NULL
     ORDER BY att.attendance_date DESC LIMIT 50"
);
$attendance_stmt->bind_param('i', $lecturer_id);
$attendance_stmt->execute();
$attendance_res = $attendance_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assessor Dashboard - Academic Supervision</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { 
            background: url('images/background.jpg') no-repeat center center fixed; 
            background-size: cover; 
            font-family: Arial, sans-serif; 
            margin: 0; 
            padding: 0;
            color: #333; 
        }
        .overlay { 
            background-color: rgba(0, 0, 0, 0.65); 
            min-height: 100vh; 
            padding: 30px 20px; 
            box-sizing: border-box;
        }
        /* Expanded container to match screen width */
        .container { 
            max-width: 1400px; 
            width: 95%;
            margin: 0 auto; 
        }
        .header-bar { 
            background-color: #800000; 
            color: #ffffff; 
            padding: 18px 25px; 
            border-radius: 8px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
            margin-bottom: 25px; 
        }
        .header-bar h2 { margin: 0; font-size: 22px; }
        .nav-links {
            display: flex;
            gap: 12px;
            align-items: center;
        }
        .btn-nav {
            background-color: #f1c40f; 
            color: #333; 
            padding: 8px 16px; 
            border-radius: 5px; 
            text-decoration: none; 
            font-weight: bold; 
            font-size: 14px;
            transition: background 0.2s ease-in-out;
        }
        .btn-nav:hover {
            background-color: #d4ac0d;
        }
        .btn-logout { 
            background-color: #ffffff; 
            color: #800000; 
            padding: 8px 16px; 
            border-radius: 5px; 
            text-decoration: none; 
            font-weight: bold; 
            font-size: 14px;
        }
        .btn-action {
            background-color: #800000;
            color: #ffffff;
            padding: 6px 12px;
            border-radius: 4px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            display: inline-block;
        }
        .btn-action:hover {
            background-color: #600000;
        }
        .section-card { background: rgba(255,255,255,.96); padding: 22px; border-radius: 8px; border-top: 5px solid #800000; margin-bottom: 22px; }
        .section-card h3 { margin-top: 0; color: #800000; }
        .table-wrap { width: 100%; overflow-x: auto; }
        .workflow-form { display: grid; gap: 8px; min-width: 220px; }
        .workflow-form input, .workflow-form select, .workflow-form textarea { width: 100%; box-sizing: border-box; padding: 8px; border: 1px solid #ccc; border-radius: 4px; }
        .workflow-form button, .decision-button { border: 0; border-radius: 4px; padding: 8px 12px; cursor: pointer; color: #fff; background: #800000; font-weight: bold; }
        .decision-button.approve { background: #236942; }
        .decision-button.reject { background: #a71d2a; }
        .decision-actions { display: flex; gap: 6px; }
        .notice { display: none; padding: 12px 16px; margin-bottom: 18px; border-radius: 5px; background: #d4edda; color: #155724; }
        .notice.error { background: #f8d7da; color: #721c24; }
        /* Card stretches smoothly across the screen */
        .card { 
            background: rgba(255, 255, 255, 0.95); 
            padding: 25px; 
            border-radius: 8px; 
            border-top: 5px solid #800000; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.25);
            margin-bottom: 25px; 
            width: 100%;
            box-sizing: border-box;
        }
        .card h3 {
            margin-top: 0;
            color: #800000;
            font-size: 20px;
        }
        /* Table displays cleanly in full size */
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-top: 15px; 
            background: white; 
            border-radius: 5px;
            overflow: hidden;
        }
        th, td { 
            padding: 14px 18px; 
            border-bottom: 1px solid #ddd; 
            text-align: left; 
            font-size: 15px;
        }
        th { 
            background-color: #800000; 
            color: white; 
            font-weight: bold;
            white-space: nowrap;
        }
        tr:nth-child(even) {
            background-color: #f9f9f9;
        }
    </style>
</head>
<body>

<div class="overlay">
    <div class="container">
        <div class="header-bar">
            <h2><?php echo $time_greeting; ?>, <?php echo htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8'); ?> 👋</h2>
            <div class="nav-links">
                <a href="view_logbooks.php" class="btn-nav">📖 Review Logbooks</a>
                <a href="view_evaluations.php" class="btn-nav">Submit Evaluations</a>
                <a href="logout.php" class="btn-logout">Sign Out</a>
            </div>
        </div>

        <div id="workflowNotice" class="notice" role="status" aria-live="polite"></div>

        <div class="card">
            <h3>📋 My Active Assigned Student Placements</h3>
            <?php if ($assignments_res && $assignments_res->num_rows > 0): ?>
                <div class="table-wrap"><table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student Name</th>
                            <th>Student No.</th>
                            <th>Course</th>
                            <th>Assigned Company</th>
                            <th>Placement Role</th>
                            <th>Workplace details</th>
                            <th>Review</th>
                            <th>Schedule visit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $count = 1; while ($row = $assignments_res->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $count++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['student_name']); ?></strong><br>
                                    <small style="color: #666; font-size: 12px;"><?php echo htmlspecialchars($row['student_email']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($row['student_number'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($row['course_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($row['company_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['internship_title']); ?></td>
                                <td>
                                    <?php echo htmlspecialchars($row['workplace_location'] ?: ($row['company_address'] ?? 'Not provided'), ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td>
                                    <a href="view_logbooks.php?student_id=<?php echo (int) $row['student_id']; ?>" class="btn-action">Logbooks & evidence</a>
                                    <a href="view_evaluations.php" class="btn-action">Assessment</a>
                                </td>
                                <td>
                                    <form class="workflow-form" data-workflow-action="schedule_visit">
                                        <input type="hidden" name="action" value="schedule_visit">
                                        <input type="hidden" name="supervision_id" value="<?php echo (int) $row['supervision_id']; ?>">
                                        <label>Visit date and time
                                            <input type="datetime-local" name="scheduled_at" required>
                                        </label>
                                        <label>Visit mode
                                            <select name="visit_mode" required>
                                                <option value="onsite">On site</option>
                                                <option value="virtual">Virtual</option>
                                            </select>
                                        </label>
                                        <label>Meeting details (required for virtual)
                                            <input type="text" name="meeting_details" maxlength="500" placeholder="Meeting link or visit notes">
                                        </label>
                                        <button type="submit">Schedule visit</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table></div>
            <?php else: ?>
                <p style="color: #666; font-style: italic;">You have not been assigned to supervise any student placements yet.</p>
            <?php endif; ?>
        </div>

        <section class="section-card">
            <h3>Scheduled supervision visits</h3>
            <?php if ($visits_res && $visits_res->num_rows > 0): ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>Student</th><th>Placement</th><th>Date and time</th><th>Mode</th><th>Meeting details</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php while ($visit = $visits_res->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($visit['student_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($visit['internship_title'] . ' · ' . $visit['company_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($visit['scheduled_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars(ucfirst($visit['visit_mode']), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($visit['meeting_details'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars(ucfirst($visit['status']), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table></div>
            <?php else: ?><p>No visits are scheduled yet.</p><?php endif; ?>
        </section>

        <section class="section-card">
            <h3>Assigned students' attendance</h3>
            <?php if ($attendance_res && $attendance_res->num_rows > 0): ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>Student</th><th>Workplace</th><th>Date</th><th>Check-in/out</th><th>Hours</th><th>Status</th><th>Review</th></tr></thead>
                    <tbody>
                    <?php while ($attendance = $attendance_res->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($attendance['student_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($attendance['company_name'] . ' · ' . $attendance['internship_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($attendance['attendance_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($attendance['check_in_at'] . ' / ' . ($attendance['check_out_at'] ?? 'not checked out'), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string) ($attendance['hours_worked'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars(ucfirst($attendance['status']), ENT_QUOTES, 'UTF-8'); ?>
                                <?php if (!empty($attendance['location_note'])): ?><br><small><?php echo htmlspecialchars($attendance['location_note'], ENT_QUOTES, 'UTF-8'); ?></small><?php endif; ?>
                                <?php if (!empty($attendance['comments'])): ?><br><small>Feedback: <?php echo htmlspecialchars($attendance['comments'], ENT_QUOTES, 'UTF-8'); ?></small><?php endif; ?>
                            </td>
                            <td>
                                <?php if ($attendance['status'] === 'submitted' && $attendance['check_out_at']): ?>
                                    <form class="workflow-form attendance-review-form" data-workflow-action="review_attendance">
                                        <input type="hidden" name="action" value="review_attendance">
                                        <input type="hidden" name="attendance_id" value="<?php echo (int) $attendance['attendance_id']; ?>">
                                        <input type="hidden" name="decision" value="">
                                        <label>Comments (required to reject)
                                            <textarea name="comments" rows="2"></textarea>
                                        </label>
                                        <div class="decision-actions">
                                            <button class="decision-button approve" type="button" data-decision="verified">Verify</button>
                                            <button class="decision-button reject" type="button" data-decision="rejected">Reject</button>
                                        </div>
                                    </form>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table></div>
            <?php else: ?><p>No attendance records are available for your assigned students.</p><?php endif; ?>
        </section>
    </div>
</div>

<script>
    const workflowNotice = document.getElementById('workflowNotice');
    const formatLocalDateTime = (date) => {
        const pad = (value) => String(value).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
    };
    document.querySelectorAll('form[data-workflow-action="schedule_visit"] input[name="scheduled_at"]').forEach((input) => {
        input.min = formatLocalDateTime(new Date());
    });
    document.querySelectorAll('.attendance-review-form [data-decision]').forEach((button) => {
        button.addEventListener('click', () => {
            const form = button.closest('form');
            form.querySelector('[name="decision"]').value = button.dataset.decision;
            form.requestSubmit();
        });
    });

    document.querySelectorAll('form[data-workflow-action]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            workflowNotice.style.display = 'block';
            workflowNotice.className = 'notice';
            workflowNotice.textContent = 'Saving...';
            const payload = Object.fromEntries(new FormData(form).entries());
            try {
                const response = await fetch('../backend/workflow_api.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                const result = await response.json();
                if (!response.ok || result.status !== 'success') {
                    throw new Error(result.message || 'The workflow request could not be completed.');
                }
                workflowNotice.textContent = result.message || 'Saved successfully.';
                window.setTimeout(() => window.location.reload(), 700);
            } catch (error) {
                workflowNotice.className = 'notice error';
                workflowNotice.textContent = error instanceof Error ? error.message : 'The workflow request could not be completed.';
            }
        });
    });
</script>

</body>
</html>