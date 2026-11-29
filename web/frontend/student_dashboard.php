<?php
session_start();
require_once '../backend/config.php';

// Access Control: Ensure user is logged in and is a student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Student';
$first_name = explode(' ', trim($full_name))[0] ?: 'Student';
$hour = (int) date('G');
$time_greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

// Fetch student profile details
$stmt = $conn->prepare("SELECT * FROM student_profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Internship Portal</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-layout {
            max-width: 900px;
            margin: 40px auto;
            padding: 0 20px;
        }
        .header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }
        .btn-logout {
            background-color: var(--error, #dc2626);
            width: auto;
            padding: 8px 16px;
            text-decoration: none;
            display: inline-block;
            color: #fff;
            border-radius: 6px;
        }
        .btn-logout:hover {
            background-color: #b91c1c;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
    </style>
</head>
<body>

<div class="dashboard-layout">
    <div class="header-bar">
        <div>
            <h2><?php echo $time_greeting; ?>, <?php echo htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8'); ?> 👋</h2>
            <p class="subtitle" style="margin: 0;">Student Control Panel</p>
        </div>
        <a href="logout.php" class="btn btn-logout">Sign Out</a>
    </div>

    <div class="card" style="max-width: 100%;">
        <h3>Student Profile Info</h3>
        <p><strong>Student Number:</strong> <?php echo htmlspecialchars($profile['student_number'] ?? 'Not Set'); ?></p>
        <p><strong>Course:</strong> <?php echo htmlspecialchars($profile['course_name'] ?? 'Bachelor of ICT'); ?></p>
    </div>

    <div class="grid">
        <div class="card">
            <h3>Find Internships</h3>
            <p class="subtitle">Browse and apply for available field attachment slots.</p>
            <a href="browse_internships.php" class="btn" style="display: inline-block; text-align: center; text-decoration: none;">Browse Opportunities</a>
        </div>

        <div class="card">
            <h3>My Applications</h3>
            <p class="subtitle">Check if your applications were accepted or rejected.</p>
            <a href="my_applications.php" class="btn" style="display: inline-block; text-align: center; text-decoration: none;">Track Applications</a>
        </div>

        <div class="card">
            <h3>Weekly Logbook</h3>
            <p class="subtitle">Submit and manage your field training logs.</p>
            <a href="logbook.php" class="btn" style="display: inline-block; text-align: center; text-decoration: none;">Open Logbook</a>
        </div>
    </div>
</div>

</body>
</html>