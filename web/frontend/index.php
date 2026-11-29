<?php
require_once '../backend/config.php';

// If user is already logged in, redirect them directly to their role-based dashboard
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'student') {
        header("Location: student_dashboard.php");
        exit();
    } elseif ($_SESSION['role'] === 'employer') {
        header("Location: employer_dashboard.php");
        exit();
    } elseif ($_SESSION['role'] === 'admin') {
        header("Location: admin_management.php");
        exit();
    } elseif ($_SESSION['role'] === 'coordinator') {
        header("Location: coordinator_dashboard.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Internship Management System</title>
    <!-- Version query parameter added to force browser style cache refresh -->
    <link rel="stylesheet" href="style.css?v=2">
</head>
<body>

<div class="auth-container">
    <div class="card" style="max-width: 500px; text-align: center;">
        <h2>Internship Portal</h2>
        <p class="subtitle">Connecting students, workplace supervisors, assessors, and department coordinators</p>

        <div style="margin: 30px 0; font-size: 14px; color: var(--text-muted); line-height: 1.6;">
            Access internship opportunities, submit weekly logbooks, manage applications, and conduct performance evaluations all in one place.
        </div>

        <a href="login.php" class="btn" style="display: block; text-decoration: none; box-sizing: border-box;">Sign In to Portal</a>

        <div class="links" style="margin-top: 20px;">
            New here? <a href="register.php">Create an Account</a>
        </div>
    </div>
</div>

</body>
</html>