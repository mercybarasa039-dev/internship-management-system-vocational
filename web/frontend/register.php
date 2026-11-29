<?php
// Load database connection
require_once '../backend/config.php';

// Fallback check to prevent prepare() on null errors
if (!isset($conn) || $conn === null) {
    $conn = new mysqli("localhost", "root", "", "internship_db");
}

$error = "";
$success = "";
$departments = $conn->query(
    'SELECT department_id, department_name FROM departments ORDER BY department_name'
)->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim((string) ($_POST['full_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $department_id = filter_var($_POST['department_id'] ?? null, FILTER_VALIDATE_INT);
    
    // Force role to be student
    $role = 'student';

    if (!isValidPersonName($full_name)) {
        $error = "Enter a valid full name using at least two letters. Numbers alone are not accepted.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
        $error = "Enter a valid email address and a password of at least 8 characters.";
    } elseif ($department_id === false || $department_id === null || $department_id < 1) {
        $error = "Select the department you belong to.";
    } else {
        $department = $conn->prepare('SELECT department_id FROM departments WHERE department_id = ? LIMIT 1');
        $department->bind_param('i', $department_id);
        $department->execute();

        if (!$department->get_result()->fetch_assoc()) {
            $error = "The selected department is no longer available. Refresh and try again.";
        } else {
            $check = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            $check->bind_param("s", $email);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $error = "An account with this email already exists.";
            } else {
                $password_hash = password_hash($password, PASSWORD_BCRYPT);
                $student_num = "STD" . random_int(1000, 9999);
                $conn->begin_transaction();
                try {
                    $stmt = $conn->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("ssss", $full_name, $email, $password_hash, $role);
                    $stmt->execute();
                    $user_id = $conn->insert_id;

                    $stmt_prof = $conn->prepare(
                        "INSERT INTO student_profiles (user_id, student_number, course_name, department_id)
                         VALUES (?, ?, 'Bachelor of ICT', ?)"
                    );
                    $stmt_prof->bind_param("isi", $user_id, $student_num, $department_id);
                    $stmt_prof->execute();
                    $conn->commit();
                    $success = "Registration successful! You can now <a href='login.php'>Sign In</a>.";
                } catch (Throwable $registrationError) {
                    $conn->rollback();
                    $error = $registrationError->getCode() === 1062
                        ? "An account with this email or student number already exists."
                        : "Registration could not be completed. Please try again.";
                    error_log('Student registration failed: ' . $registrationError->getMessage());
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Create Account - Internship Portal</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="auth-container">
    <div class="card">
        <h2>Create Student Account</h2>
        <p class="subtitle">Join the Internship Portal today</p>
        
        <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>

        <form method="POST" action="register.php">
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" name="full_name" required minlength="2" maxlength="100" pattern="[\p{L}][\p{L}\p{M} .'-]{1,99}" title="Enter a full name using at least two letters." autocomplete="name" placeholder="e.g. John Doe">
            </div>
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" required placeholder="name@example.com">
            </div>
            <div class="form-group">
                <label for="department_id">Department</label>
                <select id="department_id" name="department_id" required>
                    <option value="">Select your department</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?php echo (int) $department['department_id']; ?>" <?php echo (string) ($_POST['department_id'] ?? '') === (string) $department['department_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($department['department_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$departments): ?><small>Departments are not set up yet. Please contact the institution administrator.</small><?php endif; ?>
            </div>
            
            <!-- Role is now fixed to Student, so no dropdown is needed -->
            <input type="hidden" name="role" value="student">

            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" required minlength="8" autocomplete="new-password">
            </div>
            <button type="submit" class="btn">Register</button>
        </form>
        <div class="links">
            Already have an account? <a href="login.php">Sign In</a>
        </div>
    </div>
</div>
</body>
</html>