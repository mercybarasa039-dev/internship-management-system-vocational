<?php
session_start();
require_once '../backend/config.php';

// Access Control: Employer only
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: login.php");
    exit();
}

$employer_user_id = $_SESSION['user_id'];

// Correct Query: Join employer_profiles via user_id, then link company_id to internships
$query = "
    SELECT 
        a.application_id,
        u.full_name AS student_name,
        sp.student_number,
        sp.course_name,
        i.title AS position,
        e.punctuality,
        e.technical_skills,
        e.work_ethics,
        e.teamwork,
        e.total_score,
        e.percentage,
        e.comments,
        e.evaluated_at
    FROM applications a
    INNER JOIN users u ON a.student_id = u.user_id
    LEFT JOIN student_profiles sp ON u.user_id = sp.user_id
    INNER JOIN internships i ON a.internship_id = i.internship_id
    INNER JOIN employer_profiles ep ON i.company_id = ep.company_id
    LEFT JOIN evaluations e ON a.application_id = e.application_id
    WHERE ep.user_id = ? 
      AND LOWER(a.status) = 'accepted'
    ORDER BY u.full_name ASC
";

$stmt = $conn->prepare($query);

if (!$stmt) {
    // Fallback Query: If employer_profiles uses employer_id instead of company_id
    $fallback_query = "
        SELECT 
            a.application_id,
            u.full_name AS student_name,
            sp.student_number,
            sp.course_name,
            i.title AS position,
            e.punctuality,
            e.technical_skills,
            e.work_ethics,
            e.teamwork,
            e.total_score,
            e.percentage,
            e.comments,
            e.evaluated_at
        FROM applications a
        INNER JOIN users u ON a.student_id = u.user_id
        LEFT JOIN student_profiles sp ON u.user_id = sp.user_id
        INNER JOIN internships i ON a.internship_id = i.internship_id
        INNER JOIN employer_profiles ep ON (i.company_id = ep.employer_id OR i.company_id = ep.company_id)
        LEFT JOIN evaluations e ON a.application_id = e.application_id
        WHERE ep.user_id = ? 
          AND LOWER(a.status) = 'accepted'
        ORDER BY u.full_name ASC
    ";
    $stmt = $conn->prepare($fallback_query);
    
    if (!$stmt) {
        die("SQL Query Error: " . $conn->error);
    }
}

$stmt->bind_param("i", $employer_user_id);
$stmt->execute();
$students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Evaluations - Workplace Supervisor Panel</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-layout { max-width: 900px; margin: 40px auto; padding: 0 20px; }
        .header-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; }
        .btn-back { background-color: #555; color: #fff; padding: 8px 16px; text-decoration: none; border-radius: 6px; font-size: 14px; }
        .btn-back:hover { background-color: #333; }
        
        .eval-card { background: #fff; padding: 20px; border-radius: 8px; border: 1px solid #ddd; margin-bottom: 20px; }
        .eval-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin: 15px 0; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { font-weight: 600; font-size: 13px; margin-bottom: 5px; }
        .form-group select, .form-group textarea { padding: 8px; border: 1px solid #ccc; border-radius: 6px; }
        
        .score-badge { display: inline-block; padding: 4px 8px; background: #e2e8f0; border-radius: 4px; font-weight: bold; font-size: 13px; }
        .btn-submit { background-color: #0d6efd; color: white; border: none; padding: 8px 20px; border-radius: 6px; cursor: pointer; font-weight: 600; }
        .btn-submit:hover { background-color: #0b5ed7; }
    </style>
</head>
<body>

<div class="dashboard-layout">
    <div class="header-bar">
        <div>
            <h2>Student Performance Evaluations 📝</h2>
            <p class="subtitle" style="margin: 0;">Assess performance and score field attachment interns</p>
        </div>
        <a href="employer_dashboard.php" class="btn-back">← Back to Dashboard</a>
    </div>

    <?php if (empty($students)): ?>
        <div class="card" style="background:#fff; padding:20px; border-radius:8px; border:1px solid #ddd;">
            <p style="text-align: center; color: #666; margin:0;">No accepted interns currently assigned to your company.</p>
        </div>
    <?php else: ?>
        <?php foreach ($students as $student): ?>
            <div class="eval-card">
                <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                    <div>
                        <h3 style="margin: 0;"><?php echo htmlspecialchars($student['student_name']); ?></h3>
                        <p style="margin: 4px 0; color: #666; font-size: 14px;">
                            <strong>Reg No:</strong> <?php echo htmlspecialchars($student['student_number'] ?? 'N/A'); ?> | 
                            <strong>Course:</strong> <?php echo htmlspecialchars($student['course_name'] ?? 'N/A'); ?>
                        </p>
                        <p style="margin: 0; color: #666; font-size: 14px;"><strong>Role:</strong> <?php echo htmlspecialchars($student['position']); ?></p>
                    </div>
                    <?php if ($student['percentage'] !== null): ?>
                        <span class="score-badge">Score: <?php echo $student['percentage']; ?>%</span>
                    <?php endif; ?>
                </div>

                <hr style="margin: 15px 0; border: 0; border-top: 1px solid #eee;">

                <form onsubmit="submitEvaluation(event, <?php echo $student['application_id']; ?>)">
                    <div class="eval-grid">
                        <div class="form-group">
                            <label>Punctuality & Attendance (1-5)</label>
                            <select id="p_<?php echo $student['application_id']; ?>" required>
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <option value="<?php echo $i; ?>" <?php echo ($student['punctuality'] == $i) ? 'selected' : ''; ?>><?php echo $i; ?> Star<?php echo $i > 1 ? 's' : ''; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Technical Competence (1-5)</label>
                            <select id="t_<?php echo $student['application_id']; ?>" required>
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <option value="<?php echo $i; ?>" <?php echo ($student['technical_skills'] == $i) ? 'selected' : ''; ?>><?php echo $i; ?> Star<?php echo $i > 1 ? 's' : ''; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Work Ethics & Discipline (1-5)</label>
                            <select id="w_<?php echo $student['application_id']; ?>" required>
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <option value="<?php echo $i; ?>" <?php echo ($student['work_ethics'] == $i) ? 'selected' : ''; ?>><?php echo $i; ?> Star<?php echo $i > 1 ? 's' : ''; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Teamwork & Communication (1-5)</label>
                            <select id="tm_<?php echo $student['application_id']; ?>" required>
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <option value="<?php echo $i; ?>" <?php echo ($student['teamwork'] == $i) ? 'selected' : ''; ?>><?php echo $i; ?> Star<?php echo $i > 1 ? 's' : ''; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Workplace Supervisor Remarks & Recommendations</label>
                        <textarea id="c_<?php echo $student['application_id']; ?>" rows="3" placeholder="Provide general feedback on the intern's work..."><?php echo htmlspecialchars($student['comments'] ?? ''); ?></textarea>
                    </div>

                    <div style="margin-top: 15px; display: flex; justify-content: space-between; align-items: center;">
                        <span id="msg_<?php echo $student['application_id']; ?>" style="font-size: 13px;"></span>
                        <button type="submit" class="btn-submit">Save Evaluation</button>
                    </div>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
    async function submitEvaluation(e, appId) {
        e.preventDefault();
        const msgBox = document.getElementById(`msg_${appId}`);

        const payload = {
            application_id: appId,
            punctuality: document.getElementById(`p_${appId}`).value,
            technical_skills: document.getElementById(`t_${appId}`).value,
            work_ethics: document.getElementById(`w_${appId}`).value,
            teamwork: document.getElementById(`tm_${appId}`).value,
            comments: document.getElementById(`c_${appId}`).value
        };

        try {
            const res = await fetch('../backend/submit_evaluation_api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const result = await res.json();

            if (result.status === 'success') {
                msgBox.style.color = 'green';
                msgBox.innerText = '✓ ' + result.message;
            } else {
                msgBox.style.color = 'red';
                msgBox.innerText = '✗ ' + result.message;
            }
        } catch (err) {
            msgBox.style.color = 'red';
            msgBox.innerText = 'Server error.';
        }
    }
</script>

</body>
</html>