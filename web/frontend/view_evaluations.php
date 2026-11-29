<?php
session_start();
require_once '../backend/config.php';

// Access Control: Lecturers only
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: login.php");
    exit();
}

$evaluator_id = (int) $_SESSION['user_id'];
$message = "";

// Handle assessor evaluation submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['application_id'])) {
    $application_id = filter_var($_POST['application_id'], FILTER_VALIDATE_INT);
    $scores = [];
    foreach (['punctuality', 'technical_skills', 'work_ethics', 'teamwork'] as $criterion) {
        $score = filter_var($_POST[$criterion] ?? null, FILTER_VALIDATE_INT);
        if ($score === false || $score < 1 || $score > 5) {
            $scores = [];
            break;
        }
        $scores[] = $score;
    }

    $access = $conn->prepare(
        "SELECT a.application_id FROM applications a
         JOIN supervisions s ON s.application_id = a.application_id AND s.lecturer_id = ? AND s.active = 1
         WHERE a.application_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL LIMIT 1"
    );
    $application_id_for_query = is_int($application_id) ? $application_id : 0;
    $access->bind_param("ii", $evaluator_id, $application_id_for_query);
    $access->execute();
    if (!$application_id || count($scores) !== 4 || !$access->get_result()->fetch_assoc()) {
        $message = "<div class='alert alert-danger'>Select an assigned placement and score each criterion from 1 to 5.</div>";
    } else {
        $total_score = array_sum($scores);
        $percentage = ($total_score / 20) * 100;
        $comments = trim((string) ($_POST['comments'] ?? ''));
        $evaluator_type = 'lecturer';
        $save = $conn->prepare(
            'INSERT INTO evaluations (application_id, evaluator_type, evaluator_id, punctuality, technical_skills,
             work_ethics, teamwork, total_score, percentage, comments)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE punctuality = VALUES(punctuality), technical_skills = VALUES(technical_skills),
             work_ethics = VALUES(work_ethics), teamwork = VALUES(teamwork), total_score = VALUES(total_score),
             percentage = VALUES(percentage), comments = VALUES(comments), evaluated_at = NOW()'
        );
        $save->bind_param(
            "isiiiiiids",
            $application_id,
            $evaluator_type,
            $evaluator_id,
            $scores[0],
            $scores[1],
            $scores[2],
            $scores[3],
            $total_score,
            $percentage,
            $comments
        );
        if ($save->execute()) {
            $message = "<div class='alert alert-success'>Evaluation successfully saved.</div>";
        } else {
            error_log('Assessor evaluation save failed: ' . $save->error);
            $message = "<div class='alert alert-danger'>The evaluation could not be saved.</div>";
        }
    }
}

// Fetch applications and evaluations for students
$sql = "
    SELECT 
        a.application_id,
        u.full_name AS student_name,
        sp.student_number,
        c.company_name,
        i.title AS internship_title
    FROM applications a
    JOIN users u ON a.student_id = u.user_id
    JOIN internships i ON a.internship_id = i.internship_id
    JOIN companies c ON i.company_id = c.company_id
    LEFT JOIN student_profiles sp ON u.user_id = sp.user_id
    JOIN supervisions s ON s.application_id = a.application_id AND s.lecturer_id = " . (int) $_SESSION['user_id'] . " AND s.active = 1
    WHERE a.status = 'accepted' AND a.selected_at IS NOT NULL
";
$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Review Student Assessments</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { font-family: Arial, sans-serif; background: #f4f4f4; margin: 0; padding: 20px; color: #333; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #800000; padding-bottom: 12px; margin-bottom: 20px; }
        .eval-card { border: 1px solid #ddd; background: #fafafa; padding: 20px; border-radius: 6px; margin-bottom: 25px; }
        .section-title { font-weight: bold; color: #800000; margin-bottom: 8px; font-size: 16px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .box-employer { background: #eef2f7; padding: 12px; border-radius: 5px; border-left: 4px solid #2980b9; font-size: 14px; }
        .box-lecturer { background: #fdfefe; padding: 12px; border-radius: 5px; border: 1px solid #ccc; font-size: 14px; }
        select, textarea, input[type="number"] { width: 100%; padding: 8px; margin-top: 5px; margin-bottom: 12px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        .btn-submit { background: #27ae60; color: white; border: none; padding: 10px 20px; font-weight: bold; border-radius: 4px; cursor: pointer; }
        .alert { padding: 12px; border-radius: 5px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; }
        .alert-danger { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <h2>Internship Assessments & Grading</h2>
        <a href="lecturer_dashboard.php" style="background: #800000; color: white; padding: 6px 12px; text-decoration: none; border-radius: 4px; font-size: 14px;">🔙 Dashboard</a>
    </div>

    <?php echo $message; ?>

    <?php if ($result && $result->num_rows > 0): ?>
        <?php while ($row = $result->fetch_assoc()): ?>
            <?php 
                $app_id = $row['application_id'];

                // Fetch Employer Evaluation
                $emp_eval_q = $conn->prepare("SELECT * FROM evaluations WHERE application_id = ? AND evaluator_type = 'employer' ORDER BY evaluated_at DESC LIMIT 1");
                $emp_eval_q->bind_param("i", $app_id);
                $emp_eval_q->execute();
                $emp_data = $emp_eval_q->get_result()->fetch_assoc();

                // Fetch Lecturer's Existing Evaluation
                $lec_eval_q = $conn->prepare("SELECT * FROM evaluations WHERE application_id = ? AND evaluator_type = 'lecturer' AND evaluator_id = ?");
                $lec_eval_q->bind_param("ii", $app_id, $_SESSION['user_id']);
                $lec_eval_q->execute();
                $lec_data = $lec_eval_q->get_result()->fetch_assoc();
            ?>
            <div class="eval-card">
                <h3 style="margin-top: 0; color: #800000;"><?php echo htmlspecialchars($row['student_name']); ?> (<?php echo htmlspecialchars($row['student_number'] ?? 'N/A'); ?>)</h3>
                <p style="margin: 5px 0 15px 0; color: #555;">Placement: <strong><?php echo htmlspecialchars($row['internship_title']); ?></strong> at <strong><?php echo htmlspecialchars($row['company_name']); ?></strong></p>

                <div class="grid-2">
                    <!-- Employer Review Box -->
                    <div class="box-employer">
                        <div class="section-title" style="color: #2980b9;">Workplace supervisor assessment</div>
                        <?php if ($emp_data): ?>
                            <p style="margin: 4px 0;">Punctuality: <strong><?php echo $emp_data['punctuality']; ?>/5</strong></p>
                            <p style="margin: 4px 0;">Technical Skills: <strong><?php echo $emp_data['technical_skills']; ?>/5</strong></p>
                            <p style="margin: 4px 0;">Work Ethics: <strong><?php echo $emp_data['work_ethics']; ?>/5</strong></p>
                            <p style="margin: 4px 0;">Teamwork: <strong><?php echo $emp_data['teamwork']; ?>/5</strong></p>
                            <p style="margin: 4px 0;">Total Score: <strong><?php echo $emp_data['total_score']; ?>/20 (<?php echo $emp_data['percentage']; ?>%)</strong></p>
                            <p style="margin: 8px 0 0 0;"><strong>Comments:</strong><br><?php echo nl2br(htmlspecialchars($emp_data['comments'] ?? 'None')); ?></p>
                        <?php else: ?>
                            <p style="color: #777; font-style: italic;">The workplace supervisor has not submitted an evaluation yet.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Lecturer Grading Form -->
                    <div class="box-lecturer">
                        <div class="section-title">Assessor's Assessment (Your Mark)</div>
                        <form method="POST">
                            <input type="hidden" name="application_id" value="<?php echo $app_id; ?>">
                            
                            <label style="font-size: 13px;">Punctuality (1-5):</label>
                            <input type="number" name="punctuality" min="1" max="5" required value="<?php echo $lec_data['punctuality'] ?? ''; ?>">

                            <label style="font-size: 13px;">Technical Skills (1-5):</label>
                            <input type="number" name="technical_skills" min="1" max="5" required value="<?php echo $lec_data['technical_skills'] ?? ''; ?>">

                            <label style="font-size: 13px;">Work Ethics (1-5):</label>
                            <input type="number" name="work_ethics" min="1" max="5" required value="<?php echo $lec_data['work_ethics'] ?? ''; ?>">

                            <label style="font-size: 13px;">Teamwork (1-5):</label>
                            <input type="number" name="teamwork" min="1" max="5" required value="<?php echo $lec_data['teamwork'] ?? ''; ?>">

                            <label style="font-size: 13px;">Remarks / Feedback:</label>
                            <textarea name="comments" rows="2" placeholder="Add assessor notes..."><?php echo htmlspecialchars($lec_data['comments'] ?? ''); ?></textarea>

                            <button type="submit" class="btn-submit">Save Assessor Marks</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <p style="text-align: center; color: #666;">No active student internship placements found.</p>
    <?php endif; ?>
</div>

</body>
</html>