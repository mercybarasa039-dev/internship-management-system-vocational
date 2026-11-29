<?php
// web/backend/login_api.php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

session_start();
require_once 'config.php';

$data = json_decode(file_get_contents("php://input"), true);

$email = trim($data['email'] ?? '');
$password = trim($data['password'] ?? '');

if (empty($email) || empty($password)) {
    echo json_encode(["status" => "error", "message" => "All fields are required."]);
    exit();
}

// Fixed column names: user_id and password_hash
$stmt = $conn->prepare("SELECT user_id, full_name, password_hash, role FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($user = $result->fetch_assoc()) {
    if (password_verify($password, $user['password_hash'])) {
        
        // Save user session details
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role'] = $user['role'];

        // Determine dashboard redirect based on user role
        $redirect_page = 'index.php';
        if ($user['role'] === 'student') {
            $redirect_page = 'index.php';
        } elseif ($user['role'] === 'employer') {
            $redirect_page = 'employer_dashboard.php';
        } elseif ($user['role'] === 'coordinator') {
            $redirect_page = 'coordinator_dashboard.php';
        } elseif ($user['role'] === 'admin') {
            $redirect_page = 'admin_management.php';
        } elseif ($user['role'] === 'lecturer') {
            $redirect_page = 'lecturer_dashboard.php';
        }

        echo json_encode([
            "status" => "success",
            "message" => "Login successful",
            "redirect" => $redirect_page,
            "user" => [
                "id" => $user['user_id'],
                "full_name" => $user['full_name'],
                "role" => $user['role']
            ]
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Invalid password."]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "User account not found."]);
}
exit();
?>