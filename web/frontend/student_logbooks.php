<?php
session_start();
require_once '../backend/config.php';

// Access Control: Students only
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['user_id'];

// Fetch logbooks and assessor feedback for this specific student
$sql = "SELECT * FROM logbooks WHERE student_id = ? ORDER BY week_number DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Logbooks & Feedback</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { font-family: Arial, sans-serif; background: #f4f4f4; margin: 0; padding: 20px; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #800000; padding-bottom: 10px; margin-bottom: 20px; }
        .logbook-item { border: 1px solid #ddd; padding: 15px; border-radius: 5px; margin-bottom: 15px; background: #fafafa; }
        .status-badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; color: white; text-transform: capitalize; }
        .status-pending { background-color: #f39c12; }
        .status-approved { background-color: #27ae60; }
        .status-rejected { background-color: #c0392b; }
        .feedback-box { background: #eef2f7; padding: 10px; margin-top: 10px; border-left: 4px solid #2980b9; font-size: 14px; }
        .btn-back { background: #800000; color: white; padding: 6px 12px; text-decoration: none; border-radius: 4px; font-size: 14px; }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <h2>My Submitted Logbooks</h2>
        <a href="student_dashboard.php" class="btn-back">🔙 Dashboard</a>
    </div>

    <?php if ($result && $result->num_rows > 0): ?>
        <?php while ($row = $result->fetch_assoc()): ?>
            <?php 
                $status = strtolower($row['status'] ?? 'pending');
                $feedback = $row['comments'] ?? 'No feedback provided yet.';
            ?>
            <div class="logbook-item">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <strong>Week <?php echo htmlspecialchars($row['week_number']); ?></strong>
                    <span class="status-badge status-<?php echo htmlspecialchars($status); ?>">
                        <?php echo htmlspecialchars(ucfirst($status)); ?>
                    </span>
                </div>
                
                <p style="margin: 10px 0 5px 0;"><strong>Activities Done:</strong></p>
                <p style="margin: 0; color: #555;"><?php echo nl2br(htmlspecialchars($row['activity_details'])); ?></p>
                
                <div class="feedback-box">
                    <strong>Assessor feedback:</strong><br>
                    <?php echo nl2br(htmlspecialchars($feedback)); ?>
                </div>
                <small style="color: #888; display: block; margin-top: 8px;">Submitted on: <?php echo htmlspecialchars($row['submitted_at']); ?></small>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <p style="text-align: center; color: #666;">You haven't submitted any logbooks yet.</p>
    <?php endif; ?>
</div>

</body>
</html>