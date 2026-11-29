<?php
session_start();
require_once '../backend/config.php';

// Access Control: Academic Coordinator or Admin only
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['coordinator', 'admin'], true)) {
    header("Location: login.php");
    exit();
}

$full_name = $_SESSION['full_name'] ?? 'Coordinator';
$first_name = explode(' ', trim($full_name))[0] ?: 'Coordinator';
$hour = (int) date('G');
$time_greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

$department_id = null;
if ($_SESSION['role'] === 'coordinator') {
    $profile_stmt = $conn->prepare(
        "SELECT department_id FROM academic_staff_profiles WHERE user_id = ? AND staff_type = 'coordinator' LIMIT 1"
    );
    $profile_stmt->bind_param('i', $_SESSION['user_id']);
    $profile_stmt->execute();
    $profile = $profile_stmt->get_result()->fetch_assoc();
    if (!$profile) {
        http_response_code(403);
        exit('Your account is not linked to a department. Contact the institutional administrator.');
    }
    $department_id = (int) $profile['department_id'];
}

$departmentJoin = $department_id === null ? '' : ' JOIN student_profiles sp ON sp.user_id = u.user_id ';
$departmentCondition = $department_id === null ? '' : ' AND sp.department_id = ? ';
$loadCount = static function (string $sql) use ($conn, $department_id): int {
    $statement = $conn->prepare($sql);
    if ($department_id !== null) {
        $statement->bind_param('i', $department_id);
    }
    $statement->execute();
    return (int) ($statement->get_result()->fetch_assoc()['total'] ?? 0);
};

$total_students = $loadCount(
    "SELECT COUNT(DISTINCT u.user_id) AS total FROM users u {$departmentJoin} WHERE u.role = 'student' {$departmentCondition}"
);
$total_placed = $loadCount(
    "SELECT COUNT(DISTINCT a.student_id) AS total FROM applications a
     JOIN student_profiles sp ON sp.user_id = a.student_id
     WHERE a.status = 'accepted' AND a.selected_at IS NOT NULL " .
     ($department_id === null ? '' : ' AND sp.department_id = ?')
);
$unplaced_students = max(0, $total_students - $total_placed);
$total_companies = $loadCount(
    "SELECT COUNT(DISTINCT c.company_id) AS total FROM companies c
     JOIN internships i ON i.company_id = c.company_id
     JOIN applications a ON a.internship_id = i.internship_id AND a.status = 'accepted' AND a.selected_at IS NOT NULL
     JOIN student_profiles sp ON sp.user_id = a.student_id
     WHERE c.verification_status = 'verified' " . ($department_id === null ? '' : ' AND sp.department_id = ?')
);
$pending_logbooks = $loadCount(
    "SELECT COUNT(*) AS total FROM logbooks l
     JOIN student_profiles sp ON sp.user_id = l.student_id
     WHERE l.status = 'pending' " . ($department_id === null ? '' : ' AND sp.department_id = ?')
);
$completed_evaluations = $loadCount(
    "SELECT COUNT(*) AS total FROM evaluations e
     JOIN applications a ON a.application_id = e.application_id
     JOIN student_profiles sp ON sp.user_id = a.student_id
     WHERE 1 = 1 " . ($department_id === null ? '' : ' AND sp.department_id = ?')
);
$studentsSql = "SELECT u.full_name, u.email, u.created_at, sp.student_number, sp.course_name,
                       d.department_name
                FROM users u
                JOIN student_profiles sp ON sp.user_id = u.user_id
                JOIN departments d ON d.department_id = sp.department_id
                WHERE u.role = 'student'" .
                ($department_id === null ? '' : ' AND sp.department_id = ?') .
                ' ORDER BY u.created_at DESC, u.full_name';
$studentsStatement = $conn->prepare($studentsSql);
if ($department_id !== null) {
    $studentsStatement->bind_param('i', $department_id);
}
$studentsStatement->execute();
$department_students = $studentsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Coordinator Dashboard</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* Shared Background & Base Styling */
        body {
            background: url('images/background.jpg') no-repeat center center fixed;
            background-size: cover;
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            color: #333;
        }

        .overlay {
            background-color: rgba(0, 0, 0, 0.55);
            min-height: 100vh;
            padding: 30px 20px;
        }

        .dashboard-container {
            max-width: 1100px;
            margin: 0 auto;
        }

        .header-bar {
            background-color: #800000; /* Maroon Header */
            color: #ffffff;
            padding: 20px 25px;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
            margin-bottom: 25px;
        }

        .header-bar h2 { margin: 0; font-size: 24px; }
        .header-bar p { margin: 4px 0 0 0; font-size: 14px; opacity: 0.85; }

        .btn-logout {
            background-color: #ffffff;
            color: #800000;
            padding: 9px 18px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: bold;
            font-size: 14px;
            transition: background 0.2s;
        }
        .btn-logout:hover {
            background-color: #f0f0f0;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.92);
            padding: 18px;
            border-radius: 8px;
            border-top: 4px solid #800000;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
            text-align: center;
        }

        .stat-card h3 {
            font-size: 12px;
            color: #555;
            margin: 0 0 8px 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-card .value {
            font-size: 26px;
            font-weight: bold;
            color: #800000;
            margin: 0;
        }

        .section-title {
            color: #ffffff;
            font-size: 18px;
            margin-bottom: 15px;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.8);
        }

        /* Navigation Cards */
        .nav-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
        }

        .nav-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 22px;
            border-radius: 8px;
            text-decoration: none;
            color: inherit;
            border-left: 5px solid #800000;
            box-shadow: 0 4px 10px rgba(0,0,0,0.25);
            transition: transform 0.2s, background 0.2s;
        }

        .nav-card:hover {
            transform: translateY(-4px);
            background: #ffffff;
        }

        .nav-card h4 {
            margin: 0 0 8px 0;
            color: #800000;
            font-size: 17px;
        }

        .nav-card p {
            margin: 0;
            font-size: 13px;
            color: #555;
            line-height: 1.4;
        }
    </style>
</head>
<body>

<div class="overlay">
    <div class="dashboard-container">
        <!-- Header Bar -->
        <div class="header-bar">
            <div>
                <h2><?php echo $time_greeting; ?>, <?php echo htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8'); ?> 👋</h2>
                <p><?php echo $department_id === null ? 'Institute-wide oversight and field attachment management' : 'Department placement and assessment management'; ?></p>
            </div>
            <a href="logout.php" class="btn-logout">Sign Out</a>
        </div>

        <!-- Summary Metrics Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Students</h3>
                <p class="value"><?php echo $total_students; ?></p>
            </div>
            <div class="stat-card">
                <h3>Placed Interns</h3>
                <p class="value"><?php echo $total_placed; ?></p>
            </div>
            <div class="stat-card">
                <h3>Unplaced Students</h3>
                <p class="value"><?php echo $unplaced_students; ?></p>
            </div>
            <div class="stat-card">
                <h3>Companies</h3>
                <p class="value"><?php echo $total_companies; ?></p>
            </div>
            <div class="stat-card">
                <h3>Pending Logs</h3>
                <p class="value"><?php echo $pending_logbooks; ?></p>
            </div>
            <div class="stat-card">
                <h3>Evaluations</h3>
                <p class="value"><?php echo $completed_evaluations; ?></p>
            </div>
        </div>

        <h3 class="section-title">Registered Students</h3>
        <div class="nav-grid">
            <?php if ($department_students): ?>
                <?php foreach ($department_students as $student): ?>
                    <div class="nav-card">
                        <h4><?php echo htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p>
                            <?php echo htmlspecialchars($student['student_number'], ENT_QUOTES, 'UTF-8'); ?>
                            · <?php echo htmlspecialchars($student['course_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                        <p>
                            <?php echo htmlspecialchars($student['department_name'], ENT_QUOTES, 'UTF-8'); ?>
                            · <?php echo htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                        <p>Registered <?php echo htmlspecialchars($student['created_at'], ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="nav-card"><p>No students have registered to this department yet.</p></div>
            <?php endif; ?>
        </div>

        <h3 class="section-title">Management & Supervision Modules</h3>
        
        <!-- Navigation Cards -->
        <div class="nav-grid">
            <?php if ($department_id !== null): ?>
                <a href="coordinator_assign_supervisors.php#register-assessor" class="nav-card">
                    <h4>Register a Department Assessor</h4>
                    <p>Create an assessor login linked to your department, then assign assessors to student-selected placements.</p>
                </a>
            <?php endif; ?>

            <a href="coordinator_assign_supervisors.php" class="nav-card">
                <h4>Assign Academic Assessors</h4>
                <p>Assign one or more department assessors to each student-selected placement.</p>
            </a>

            <a href="department_signoff.php" class="nav-card">
                <h4>Department sign-off</h4>
                <p>Verify approved hours and evaluations and record each department student's final review.</p>
            </a>

            <a href="department_grade_sheet.php" class="nav-card">
                <h4>Export department grade sheet</h4>
                <p>Download computed student hours and workplace and assessor evaluation scores.</p>
            </a>

            <?php if ($department_id === null): ?>
                <a href="admin_management.php" class="nav-card">
                    <h4>Institution management and reports</h4>
                    <p>Register hosts, departments and coordinators; verify organizations and export institute-wide summaries.</p>
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>