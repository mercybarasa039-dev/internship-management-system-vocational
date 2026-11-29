<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/config.php';

$name = trim((string) getenv('INTERN_ADMIN_NAME'));
$email = strtolower(trim((string) getenv('INTERN_ADMIN_EMAIL')));
$password = (string) getenv('INTERN_ADMIN_PASSWORD');

if (!isValidPersonName($name) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    fwrite(STDERR, "Set a valid INTERN_ADMIN_NAME (at least two letters), INTERN_ADMIN_EMAIL, and INTERN_ADMIN_PASSWORD (at least 12 characters).\n");
    exit(2);
}

$existing = $conn->query("SELECT user_id FROM users WHERE role = 'admin' LIMIT 1");
if ($existing->num_rows > 0) {
    fwrite(STDERR, "An institutional administrator already exists. No account was created.\n");
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$statement = $conn->prepare(
    "INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, 'admin')"
);
$statement->bind_param('sss', $name, $email, $passwordHash);
$statement->execute();
fwrite(STDOUT, "Initial institutional administrator created. Sign in through the web or mobile app.\n");
