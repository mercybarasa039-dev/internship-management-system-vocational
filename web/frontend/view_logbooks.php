<?php
session_start();
require_once '../backend/config.php';

// Access Control: Assigned assessors only
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: login.php");
    exit();
}

$lecturer_id = (int) $_SESSION['user_id'];
$message = "";

$student_filter = filter_var($_GET['student_id'] ?? 0, FILTER_VALIDATE_INT);
$student_filter = $student_filter === false ? 0 : (int) $student_filter;
$studentCondition = $student_filter > 0 ? ' AND l.student_id = ?' : '';
$logbooks_sql = "
    SELECT l.*, u_stu.full_name AS student_name, sp.student_number
    FROM logbooks l
    JOIN applications a ON a.application_id = l.application_id
    JOIN supervisions s ON s.application_id = a.application_id
    JOIN users u_stu ON l.student_id = u_stu.user_id
    LEFT JOIN student_profiles sp ON sp.user_id = u_stu.user_id
    WHERE s.lecturer_id = ? AND s.active = 1
      AND a.status = 'accepted' AND a.selected_at IS NOT NULL
      {$studentCondition}
    ORDER BY l.submitted_at DESC
";
$stmt = $conn->prepare($logbooks_sql);
if ($student_filter > 0) {
    $stmt->bind_param('ii', $lecturer_id, $student_filter);
} else {
    $stmt->bind_param('i', $lecturer_id);
}

if ($stmt->execute()) {
    $logbooks_res = $stmt->get_result();
} else {
    $logbooks_res = false;
    $message = "<div class='alert alert-danger'>Unable to load logbooks. Database error: " . htmlspecialchars($conn->error) . "</div>";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Assigned Logbooks - Internship Portal</title>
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
        .container { 
            max-width: 1000px; 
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
            margin-bottom: 25px; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
        }
        .header-bar h2 { margin: 0; font-size: 20px; }
        .btn-back {
            background-color: #ffffff;
            color: #800000;
            padding: 8px 16px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: bold;
            font-size: 14px;
        }
        .logbook-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 6px solid #800000;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        .logbook-header {
            display: flex;
            justify-content: space-between;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            color: white;
            text-transform: capitalize;
        }
        .status-pending { background-color: #f39c12; }
        .status-approved { background-color: #27ae60; }
        .status-rejected { background-color: #c0392b; }
        
        .activities-box {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 14px;
            line-height: 1.5;
            border: 1px solid #eee;
        }
        textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font-family: inherit;
            margin-top: 5px;
        }
        .btn-approve { background: #27ae60; color: white; border: none; padding: 10px 18px; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-reject { background: #c0392b; color: white; border: none; padding: 10px 18px; border-radius: 4px; cursor: pointer; font-weight: bold; margin-left: 10px; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>

<div class="overlay">
    <div class="container">
        <div class="header-bar">
            <h2>Review Assigned Student Logbooks</h2>
            <a href="lecturer_dashboard.php" class="btn-back">🔙 Dashboard</a>
        </div>

        <?php echo $message; ?>

        <?php if ($logbooks_res && $logbooks_res->num_rows > 0): ?>
            <?php while ($logbook = $logbooks_res->fetch_assoc()): ?>
                <?php
                    $logbook_id = $logbook['log_id'];
                    $activity_text = $logbook['activity_details'];
                    $existing_comment = $logbook['comments'] ?? '';
                    $current_status = strtolower($logbook['status'] ?? 'pending');
                ?>
                <div class="logbook-card">
                    <div class="logbook-header">
                        <div>
                            <h3 style="margin: 0; color: #800000;"><?php echo htmlspecialchars($logbook['student_name']); ?></h3>
                            <small style="color: #666;">Student No: <?php echo htmlspecialchars($logbook['student_number'] ?? 'N/A'); ?> | Week <?php echo htmlspecialchars($logbook['week_number']); ?> | Hours: <?php echo htmlspecialchars($logbook['hours_worked']); ?></small>
                        </div>
                        <div>
                            <span class="status-badge status-<?php echo htmlspecialchars($current_status); ?>">
                                <?php echo htmlspecialchars(ucfirst($current_status)); ?>
                            </span>
                        </div>
                    </div>
                    
                    <strong>Activities Recorded:</strong>
                    <div class="activities-box">
                        <?php echo nl2br(htmlspecialchars($activity_text)); ?>
                    </div>

                    <p><strong>Evidence photo:</strong>
                        <a href="../backend/<?php echo htmlspecialchars($logbook['evidence_path'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">View submitted evidence</a>
                    </p>
                    <?php if ($current_status === 'pending'): ?>
                    <form class="logbook-review-form">
                        <input type="hidden" name="logbook_id" value="<?php echo $logbook_id; ?>">
                        <div style="margin-bottom: 12px;">
                            <label style="font-weight: bold; font-size: 14px;">Feedback / remarks (required for rejection):</label>
                            <textarea name="comments" rows="2" placeholder="Write feedback for student..."><?php echo htmlspecialchars($existing_comment); ?></textarea>
                        </div>
                        <div>
                            <button type="submit" name="decision" value="approved" class="btn-approve">Approve</button>
                            <button type="submit" name="decision" value="rejected" class="btn-reject">Request revision</button>
                        </div>
                    </form>
                    <?php elseif ($existing_comment !== ''): ?>
                        <p><strong>Review feedback:</strong> <?php echo nl2br(htmlspecialchars($existing_comment)); ?></p>
                    <?php endif; ?>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="logbook-card" style="text-align: center; color: #666; padding: 40px;">
                <p style="font-size: 16px; margin: 0;">No submitted logbooks found.</p>
            </div>
        <?php endif; ?>
        
    </div>
</div>

<script>
document.querySelectorAll('.logbook-review-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const submitter = event.submitter;
        const data = new FormData(form);
        data.set('action', 'review_logbook');
        data.set('decision', submitter.value);
        try {
            const response = await fetch('../backend/workflow_api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(Object.fromEntries(data.entries())),
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'success') {
                window.alert(result.message || 'The review could not be saved.');
                return;
            }
            window.location.reload();
        } catch (error) {
            window.alert('The review could not be saved. Check your connection and try again.');
        }
    });
});
</script>

</body>
</html>