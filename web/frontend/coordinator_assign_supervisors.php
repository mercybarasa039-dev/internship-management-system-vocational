<?php
session_start();
require_once '../backend/config.php';

// Access Control
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'coordinator' && $_SESSION['role'] !== 'admin')) {
    header("Location: login.php");
    exit();
}

$department_id = null;
if ($_SESSION['role'] === 'coordinator') {
    $profile_stmt = $conn->prepare(
        "SELECT department_id FROM academic_staff_profiles WHERE user_id = ? AND staff_type = 'coordinator' LIMIT 1"
    );
    $profile_stmt->bind_param('i', $_SESSION['user_id']);
    $profile_stmt->execute();
    $coordinator_profile = $profile_stmt->get_result()->fetch_assoc();
    if (!$coordinator_profile) {
        http_response_code(403);
        exit('Your account is not linked to a department. Contact the institutional administrator.');
    }
    $department_id = (int) $coordinator_profile['department_id'];
}

$message = "";
$error = "";
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_assessor'])) {
    if (!hash_equals($csrf_token, (string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'The form expired. Refresh the page and try again.';
    } elseif ($department_id === null) {
        $error = 'Only a department coordinator can create an assessor from this page.';
    } else {
        $full_name = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if (!isValidPersonName($full_name) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($password) < 8) {
            $error = 'Enter a full name, valid email, and temporary password of at least 8 characters.';
        } else {
            $existing = $conn->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
            $existing->bind_param('s', $email);
            $existing->execute();
            if ($existing->get_result()->fetch_assoc()) {
                $error = 'An account already uses that email address.';
            } else {
                $conn->begin_transaction();
                try {
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    $create_user = $conn->prepare(
                        "INSERT INTO users (full_name, email, password_hash, role)
                         VALUES (?, ?, ?, 'lecturer')"
                    );
                    $create_user->bind_param('sss', $full_name, $email, $password_hash);
                    $create_user->execute();
                    $assessor_id = (int) $conn->insert_id;
                    $profile = $conn->prepare(
                        "INSERT INTO academic_staff_profiles (user_id, department_id, staff_type)
                         VALUES (?, ?, 'lecturer')"
                    );
                    $profile->bind_param('ii', $assessor_id, $department_id);
                    $profile->execute();
                    $conn->commit();
                    $message = 'Assessor account created for your department. They can now sign in to the assessor dashboard.';
                } catch (Throwable $registration_error) {
                    $conn->rollback();
                    error_log('Coordinator assessor registration failed: ' . $registration_error->getMessage());
                    $error = $registration_error->getCode() === 1062
                        ? 'An account already uses that email address.'
                        : 'The assessor account could not be created. Please try again.';
                }
            }
        }
    }
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_supervisor'])) {
    $lecturer_id = intval($_POST['lecturer_id'] ?? 0);
    $application_id = intval($_POST['application_id'] ?? 0);

    if ($lecturer_id > 0 && $application_id > 0) {
        $check_stmt = $conn->prepare(
            "SELECT a.application_id, sp.department_id FROM applications a
             JOIN student_profiles sp ON sp.user_id = a.student_id
             WHERE a.application_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL"
        );
        $check_stmt->bind_param("i", $application_id);
        $check_stmt->execute();
        $placement = $check_stmt->get_result()->fetch_assoc();

        $placement_department_id = (int) ($placement['department_id'] ?? 0);
        $assessor_stmt = $conn->prepare(
            "SELECT user_id FROM academic_staff_profiles
             WHERE user_id = ? AND department_id = ? AND staff_type = 'lecturer'"
        );
        $assessor_stmt->bind_param("ii", $lecturer_id, $placement_department_id);
        $assessor_stmt->execute();

        if (!$placement || $assessor_stmt->get_result()->num_rows === 0) {
            $error = "Select a student-chosen placement and an assessor from that department.";
        } elseif ($department_id !== null && $department_id !== $placement_department_id) {
            $error = "You can only assign assessors to placements in your department.";
        } else {
            $insert_stmt = $conn->prepare(
                "INSERT INTO supervisions (lecturer_id, application_id, assigned_by)
                 VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE active = 1"
            );
            $assigner_id = (int) $_SESSION['user_id'];
            $insert_stmt->bind_param("iii", $lecturer_id, $application_id, $assigner_id);
            if ($insert_stmt->execute()) {
                $message = "Academic assessor successfully assigned.";
            } else {
                $error = "Failed to assign assessor: " . $conn->error;
            }
        }
    } else {
        $error = "Please select both an assessor and a student-selected placement.";
    }
}

// 1. Fetch assessors in the coordinator's department (or all for the institutional admin).
if ($department_id === null) {
    $lecturers_res = $conn->query(
        "SELECT u.user_id, u.full_name, u.email FROM users u
         JOIN academic_staff_profiles p ON p.user_id = u.user_id AND p.staff_type = 'lecturer'
         WHERE u.role = 'lecturer' ORDER BY u.full_name ASC"
    );
} else {
    $lecturers_stmt = $conn->prepare(
        "SELECT u.user_id, u.full_name, u.email FROM users u
         JOIN academic_staff_profiles p ON p.user_id = u.user_id AND p.staff_type = 'lecturer'
         WHERE u.role = 'lecturer' AND p.department_id = ? ORDER BY u.full_name ASC"
    );
    $lecturers_stmt->bind_param('i', $department_id);
    $lecturers_stmt->execute();
    $lecturers_res = $lecturers_stmt->get_result();
}

// 2. Fetch Accepted Student Placements
$placements_sql = "
    SELECT a.application_id, u.full_name AS student_name, c.company_name, i.title AS internship_title, sp.department_id
    FROM applications a
    JOIN users u ON a.student_id = u.user_id
    JOIN student_profiles sp ON sp.user_id = a.student_id
    JOIN internships i ON a.internship_id = i.internship_id
    JOIN companies c ON i.company_id = c.company_id
    WHERE a.status = 'accepted' AND a.selected_at IS NOT NULL" . ($department_id === null ? "" : " AND sp.department_id = " . (int) $department_id) . "
    ORDER BY u.full_name ASC
";
$placements_res = $conn->query($placements_sql);

// 3. Fetch Active Supervision Allocations
$assignments_sql = "
    SELECT s.supervision_id, s.lecturer_id, u_lec.full_name AS lecturer_name, u_stu.full_name AS student_name, sp.department_id, c.company_name, i.title AS internship_title
    FROM supervisions s
    JOIN users u_lec ON s.lecturer_id = u_lec.user_id
    JOIN applications a ON s.application_id = a.application_id
    JOIN users u_stu ON a.student_id = u_stu.user_id
    JOIN student_profiles sp ON sp.user_id = u_stu.user_id
    JOIN internships i ON a.internship_id = i.internship_id
    JOIN companies c ON i.company_id = c.company_id
    WHERE s.active = 1" . ($department_id === null ? "" : " AND EXISTS (
        SELECT 1 FROM student_profiles sp WHERE sp.user_id = a.student_id AND sp.department_id = " . (int) $department_id . "
    )") . "
    ORDER BY u_lec.full_name ASC
";
$assignments_res = $conn->query($assignments_sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Academic Assessors</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { background: url('images/background.jpg') no-repeat center center fixed; background-size: cover; font-family: Arial, sans-serif; margin: 0; color: #333; }
        .overlay { background-color: rgba(0, 0, 0, 0.55); min-height: 100vh; padding: 30px 20px; }
        .container { max-width: 1000px; margin: 0 auto; }
        .header-bar { background-color: #800000; color: #ffffff; padding: 20px 25px; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .header-bar h2 { margin: 0; font-size: 22px; }
        .btn-back { background-color: #ffffff; color: #800000; padding: 8px 16px; border-radius: 5px; text-decoration: none; font-weight: bold; }
        .card { background: rgba(255, 255, 255, 0.95); padding: 25px; border-radius: 8px; border-top: 5px solid #800000; margin-bottom: 25px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; margin-bottom: 6px; font-weight: bold; }
        .form-group select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; }
        .btn-submit { background-color: #800000; color: white; padding: 11px 22px; border: none; border-radius: 5px; font-weight: bold; cursor: pointer; }
        .alert-success { background: #d4edda; color: #155724; padding: 12px; border-radius: 5px; margin-bottom: 15px; }
        .alert-error { background: #f8d7da; color: #721c24; padding: 12px; border-radius: 5px; margin-bottom: 15px; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; }
        th, td { padding: 12px 15px; border-bottom: 1px solid #ddd; text-align: left; }
        th { background-color: #800000; color: white; }
    </style>
</head>
<body>

<div class="overlay">
    <div class="container">
        <div class="header-bar">
            <h2>Assign Academic Assessors</h2>
            <a href="coordinator_dashboard.php" class="btn-back">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?><div class="alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <div class="card">
            <?php if ($department_id !== null): ?>
                <section id="register-assessor">
                    <h3>Register an assessor for your department</h3>
                    <p>Create an assessor login. The account will automatically be linked to your department and can access the assessor dashboard after signing in.</p>
                    <form method="POST" action="#register-assessor">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="form-group">
                            <label for="assessor_full_name">Assessor full name</label>
                            <input id="assessor_full_name" type="text" name="full_name" required minlength="2" maxlength="100" pattern="[\p{L}][\p{L}\p{M} .'-]{1,99}" title="Enter a full name using at least two letters." autocomplete="name">
                        </div>
                        <div class="form-group">
                            <label for="assessor_email">Email address</label>
                            <input id="assessor_email" type="email" name="email" required autocomplete="email">
                        </div>
                        <div class="form-group">
                            <label for="assessor_password">Temporary password</label>
                            <input id="assessor_password" type="password" name="password" required minlength="8" autocomplete="new-password">
                        </div>
                        <button type="submit" name="create_assessor" value="1" class="btn-submit">Create assessor account</button>
                    </form>
                </section>
                <hr>
            <?php endif; ?>
            <h3>New Supervision Allocation</h3>
            <form method="POST" action="">
                <div class="form-group">
                    <label for="lecturer_id">Select Department Assessor:</label>
                    <select name="lecturer_id" id="lecturer_id" required>
                        <option value="">-- Choose Assessor --</option>
                        <?php if ($lecturers_res && $lecturers_res->num_rows > 0): ?>
                            <?php while ($lec = $lecturers_res->fetch_assoc()): ?>
                                <option value="<?php echo $lec['user_id']; ?>">
                                    <?php echo htmlspecialchars($lec['full_name']); ?> (<?php echo htmlspecialchars($lec['email']); ?>)
                                </option>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <option value="" disabled>No assessors found in this department.</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="application_id">Select Student-Chosen Placement:</label>
                    <select name="application_id" id="application_id" required>
                        <option value="">-- Choose Student Placement --</option>
                        <?php if ($placements_res && $placements_res->num_rows > 0): ?>
                            <?php while ($place = $placements_res->fetch_assoc()): ?>
                                <option value="<?php echo $place['application_id']; ?>">
                                    <?php echo htmlspecialchars($place['student_name']); ?> — <?php echo htmlspecialchars($place['company_name']); ?> (<?php echo htmlspecialchars($place['internship_title']); ?>)
                                </option>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <option value="" disabled>No accepted student placements found</option>
                        <?php endif; ?>
                    </select>
                </div>

                <button type="submit" name="assign_supervisor" class="btn-submit">Assign Assessor</button>
            </form>
        </div>

        <div class="card">
            <h3>Active Supervision Allocations</h3>
            <?php if ($assignments_res && $assignments_res->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Assessor</th>
                            <th>Student</th>
                            <th>Company</th>
                            <th>Role</th>
                            <th>Assignment</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $count = 1; while ($row = $assignments_res->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $count++; ?></td>
                                <td><strong><?php echo htmlspecialchars($row['lecturer_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['student_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['company_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['internship_title']); ?></td>
                                <td>
                                    <?php
                                    $option_query = $conn->prepare(
                                        "SELECT p.user_id, u.full_name FROM academic_staff_profiles p
                                         JOIN users u ON u.user_id = p.user_id
                                         WHERE p.staff_type = 'lecturer' AND p.department_id = ?
                                         ORDER BY u.full_name"
                                    );
                                    $student_department = (int) $row['department_id'];
                                    $option_query->bind_param('i', $student_department);
                                    $option_query->execute();
                                    $assessor_options = $option_query->get_result();
                                    ?>
                                    <select id="assessor-<?php echo (int) $row['supervision_id']; ?>">
                                        <?php while ($assessor_option = $assessor_options->fetch_assoc()): ?>
                                            <option value="<?php echo (int) $assessor_option['user_id']; ?>" <?php echo (int) $assessor_option['user_id'] === (int) $row['lecturer_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($assessor_option['full_name']); ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                    <button type="button" class="btn-action" onclick="reassignAssessor(<?php echo (int) $row['supervision_id']; ?>)">Reassign</button>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="color: #666;">No active supervision allocations created yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
<script>
async function reassignAssessor(supervisionId) {
    const assessorId = document.getElementById(`assessor-${supervisionId}`).value;
    if (!assessorId) return;
    try {
        const response = await fetch('../backend/workflow_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'reassign_assessor', supervision_id: supervisionId, assessor_id: assessorId })
        });
        const result = await response.json();
        window.alert(result.message || 'Assessor reassignment failed.');
        if (result.status === 'success') window.location.reload();
    } catch (error) {
        window.alert('Could not reassign the assessor. Please try again.');
    }
}
</script>
</html>