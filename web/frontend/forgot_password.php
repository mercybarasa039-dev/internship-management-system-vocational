<?php
require_once '../backend/config.php';

if (!isset($conn) || $conn === null) {
    $conn = new mysqli("localhost", "root", "", "internship_db");
}

$step = 1; 
$error = "";
$success = "";

if (isset($_GET['step'])) {
    $step = (int)$_GET['step'];
}

// Step 1: Request Reset Code
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_request'])) {
    $email = trim($_POST['email']);
    
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        $code = sprintf("%06d", mt_rand(100000, 999999));
        $expires = date('Y-m-d H:i:s', strtotime('+30 minutes'));
        
        // Clear previous resets for this email
        $stmt_del = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
        $stmt_del->bind_param("s", $email);
        $stmt_del->execute();

        // Save new reset code
        $stmt_save = $conn->prepare("INSERT INTO password_resets (email, code, expires_at) VALUES (?, ?, ?)");
        $stmt_save->bind_param("sss", $email, $code, $expires);
        $stmt_save->execute();
        
        $_SESSION['reset_email'] = $email;
        $_SESSION['dev_otp_code'] = $code;
        
        header("Location: forgot_password.php?step=2");
        exit();
    } else {
        $error = "No user account found with that email address.";
    }
}

// Step 2: Verify Code and Update Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_reset'])) {
    $email = $_SESSION['reset_email'] ?? '';
    $code = trim($_POST['code']);
    $new_password = $_POST['new_password'];

    // Direct code lookup without strict timezone dependency
    $stmt = $conn->prepare("SELECT id FROM password_resets WHERE email = ? AND code = ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("ss", $email, $code);
    $stmt->execute();
    $res = $stmt->get_result();
    
    if ($res->num_rows > 0) {
        $hash = password_hash($new_password, PASSWORD_BCRYPT);
        
        $stmt_upd = $conn->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
        $stmt_upd->bind_param("ss", $hash, $email);
        $stmt_upd->execute();

        $stmt_del = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
        $stmt_del->bind_param("s", $email);
        $stmt_del->execute();

        unset($_SESSION['reset_email']);
        unset($_SESSION['dev_otp_code']);
        
        $success = "Password updated successfully! You can now <a href='login.php'>Sign In</a>.";
        $step = 3;
    } else {
        $error = "Invalid verification code. Please make sure you enter the code shown above.";
        $step = 2;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reset Password - Internship Portal</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="auth-container">
    <div class="card">
        <h2>Reset Password</h2>
        <p class="subtitle"><?php echo ($step == 1) ? 'Enter your registered email to receive a code' : 'Enter the code sent to your email'; ?></p>

        <?php if (!empty($_SESSION['dev_otp_code']) && $step == 2): ?>
            <div class="alert alert-success">
                <strong>Local Test Code:</strong> <?php echo $_SESSION['dev_otp_code']; ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>

        <?php if ($step == 1): ?>
            <form method="POST">
                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" required placeholder="name@example.com">
                </div>
                <button type="submit" name="action_request" class="btn">Send Verification Code</button>
            </form>
        <?php elseif ($step == 2): ?>
            <form method="POST">
                <div class="form-group">
                    <label>6-Digit Verification Code</label>
                    <input type="text" name="code" required maxlength="6" placeholder="123456">
                </div>
                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" name="new_password" required minlength="6" placeholder="Enter new password">
                </div>
                <button type="submit" name="action_reset" class="btn">Update Password</button>
            </form>
        <?php endif; ?>

        <div class="links">
            <a href="login.php">Back to Sign In</a>
        </div>
    </div>
</div>
</body>
</html>