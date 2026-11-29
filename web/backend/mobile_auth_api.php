<?php
declare(strict_types=1);

require_once __DIR__ . '/mobile_api_common.php';
require_once __DIR__ . '/config.php';
$conn->set_charset('utf8mb4');

function mobileRespond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function mobileInput(): array
{
    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        mobileRespond(['status' => 'error', 'message' => 'Send a valid JSON request.'], 400);
    }
    return $payload;
}

function mobileEmail(string $email): string
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        mobileRespond(['status' => 'error', 'message' => 'Enter a valid email address.'], 422);
    }
    return $email;
}

$input = mobileInput();
$action = (string) ($input['action'] ?? '');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        mobileRespond(['status' => 'error', 'message' => 'Use POST for this endpoint.'], 405);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        mobileRespond(['status' => 'success', 'message' => 'Signed out.']);
    }

    if ($action === 'departments') {
        $departments = $conn->query(
            'SELECT department_id, department_name FROM departments ORDER BY department_name'
        )->fetch_all(MYSQLI_ASSOC);
        mobileRespond(['status' => 'success', 'departments' => $departments]);
    }

    if ($action === 'login') {
        $email = mobileEmail((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        if ($password === '') {
            mobileRespond(['status' => 'error', 'message' => 'Enter your password.'], 422);
        }

        $statement = $conn->prepare(
            'SELECT user_id, full_name, password_hash, role FROM users WHERE email = ? LIMIT 1'
        );
        $statement->bind_param('s', $email);
        $statement->execute();
        $user = $statement->get_result()->fetch_assoc();

        if (!$user) {
            mobileRespond(['status' => 'error', 'message' => 'Invalid email or password.'], 401);
        }

        $storedPassword = (string) $user['password_hash'];
        if (password_verify($password, $storedPassword)) {
            if (password_needs_rehash($storedPassword, PASSWORD_DEFAULT)) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $update = $conn->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
                $userId = (int) $user['user_id'];
                $update->bind_param('si', $newHash, $userId);
                $update->execute();
            }
        } elseif (hash_equals($storedPassword, $password)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $update = $conn->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
            $userId = (int) $user['user_id'];
            $update->bind_param('si', $newHash, $userId);
            $update->execute();
        } else {
            mobileRespond(['status' => 'error', 'message' => 'Invalid email or password.'], 401);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role'] = $user['role'];

        mobileRespond([
            'status' => 'success',
            'message' => 'Sign in successful.',
            'user' => [
                'id' => (int) $user['user_id'],
                'full_name' => $user['full_name'],
                'role' => $user['role'],
            ],
        ]);
    }

    if ($action === 'register') {
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $email = mobileEmail((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $role = (string) ($input['role'] ?? '');

        if (!isValidPersonName($fullName)) {
            mobileRespond(['status' => 'error', 'message' => 'Enter a valid full name using at least two letters. Numbers alone are not accepted.'], 422);
        }
        if (strlen($password) < 8) {
            mobileRespond(['status' => 'error', 'message' => 'Password must be at least 8 characters.'], 422);
        }
        if (!in_array($role, ['student', 'employer'], true)) {
            mobileRespond(['status' => 'error', 'message' => 'Choose student or employer registration.'], 422);
        }

        $studentNumber = trim((string) ($input['student_number'] ?? ''));
        $courseName = trim((string) ($input['course_name'] ?? ''));
        $departmentId = filter_var($input['department_id'] ?? null, FILTER_VALIDATE_INT);
        $companyName = trim((string) ($input['company_name'] ?? ''));
        $jobTitle = trim((string) ($input['job_title'] ?? ''));

        if ($role === 'student' && ($studentNumber === '' || $courseName === '' || $departmentId === false || $departmentId === null || $departmentId < 1)) {
            mobileRespond(['status' => 'error', 'message' => 'Student number, course, and department are required.'], 422);
        }
        if ($role === 'student') {
            $departmentLookup = $conn->prepare('SELECT department_id FROM departments WHERE department_id = ? LIMIT 1');
            $departmentLookup->bind_param('i', $departmentId);
            $departmentLookup->execute();
            if (!$departmentLookup->get_result()->fetch_assoc()) {
                mobileRespond(['status' => 'error', 'message' => 'Select an available department and try again.'], 422);
            }
        }
        if ($role === 'employer' && $companyName === '') {
            mobileRespond(['status' => 'error', 'message' => 'Company or organization name is required.'], 422);
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $conn->begin_transaction();

        $statement = $conn->prepare(
            'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $statement->bind_param('ssss', $fullName, $email, $passwordHash, $role);
        $statement->execute();
        $userId = (int) $conn->insert_id;

        if ($role === 'student') {
            $profile = $conn->prepare(
                'INSERT INTO student_profiles (user_id, student_number, course_name, department_id) VALUES (?, ?, ?, ?)'
            );
            $profile->bind_param('issi', $userId, $studentNumber, $courseName, $departmentId);
            $profile->execute();
        } else {
            $companyLookup = $conn->prepare(
                'SELECT company_id FROM companies WHERE LOWER(company_name) = LOWER(?) LIMIT 1'
            );
            $companyLookup->bind_param('s', $companyName);
            $companyLookup->execute();
            $company = $companyLookup->get_result()->fetch_assoc();

            if ($company) {
                $companyId = (int) $company['company_id'];
            } else {
                $industry = 'Other';
                $companyInsert = $conn->prepare(
                    'INSERT INTO companies (company_name, industry, contact_email) VALUES (?, ?, ?)'
                );
                $companyInsert->bind_param('sss', $companyName, $industry, $email);
                $companyInsert->execute();
                $companyId = (int) $conn->insert_id;
            }

            if ($jobTitle === '') {
                $jobTitle = 'Company Supervisor';
            }
            $profile = $conn->prepare(
                'INSERT INTO employer_profiles (user_id, company_id, job_title) VALUES (?, ?, ?)'
            );
            $profile->bind_param('iis', $userId, $companyId, $jobTitle);
            $profile->execute();
        }

        $conn->commit();
        mobileRespond([
            'status' => 'success',
            'message' => 'Account created successfully.',
            'user' => ['id' => $userId, 'full_name' => $fullName, 'role' => $role],
        ], 201);
    }

    if ($action === 'request_reset') {
        $email = mobileEmail((string) ($input['email'] ?? ''));
        $lookup = $conn->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
        $lookup->bind_param('s', $email);
        $lookup->execute();
        $account = $lookup->get_result()->fetch_assoc();

        $genericMessage = 'If an account exists for that email, a reset code has been sent.';
        if (!$account) {
            mobileRespond(['status' => 'success', 'message' => $genericMessage]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 1800);
        $delete = $conn->prepare('DELETE FROM password_resets WHERE email = ?');
        $delete->bind_param('s', $email);
        $delete->execute();
        $save = $conn->prepare(
            'INSERT INTO password_resets (email, code, expires_at) VALUES (?, ?, ?)'
        );
        $save->bind_param('sss', $email, $code, $expiresAt);
        $save->execute();

        $subject = 'Internship Portal password reset';
        $body = "Your password reset code is $code. It expires in 30 minutes.";
        $fromAddress = getenv('MAIL_FROM_ADDRESS') ?: ('no-reply@' . ($_SERVER['SERVER_NAME'] ?? 'localhost'));
        $headers = "From: Internship Portal <$fromAddress>\r\n";
        $mailSent = @mail($email, $subject, $body, $headers);

        if (!$mailSent && getenv('APP_DEBUG') === '1') {
            mobileRespond([
                'status' => 'success',
                'message' => 'Email delivery failed. Use this local development code; configure Gmail SMTP before using email reset.',
                'debug_code' => $code,
            ]);
        }
        if (!$mailSent) {
            $deleteCode = $conn->prepare('DELETE FROM password_resets WHERE email = ?');
            $deleteCode->bind_param('s', $email);
            $deleteCode->execute();
            error_log('Password reset email could not be handed to the configured mail transport.');
            mobileRespond([
                'status' => 'error',
                'message' => 'The reset email could not be sent. Configure Gmail SMTP in XAMPP, restart Apache, and try again.',
            ], 503);
        }
        mobileRespond(['status' => 'success', 'message' => $genericMessage]);
    }

    if ($action === 'reset_password') {
        $email = mobileEmail((string) ($input['email'] ?? ''));
        $code = trim((string) ($input['code'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        if (!preg_match('/^\d{6}$/', $code)) {
            mobileRespond(['status' => 'error', 'message' => 'Enter the 6-digit reset code.'], 422);
        }
        if (strlen($password) < 8) {
            mobileRespond(['status' => 'error', 'message' => 'Password must be at least 8 characters.'], 422);
        }

        $lookup = $conn->prepare(
            'SELECT id FROM password_resets WHERE email = ? AND code = ? AND expires_at >= UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1'
        );
        $lookup->bind_param('ss', $email, $code);
        $lookup->execute();
        if (!$lookup->get_result()->fetch_assoc()) {
            mobileRespond(['status' => 'error', 'message' => 'That reset code is invalid or has expired.'], 422);
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $conn->begin_transaction();
        $update = $conn->prepare('UPDATE users SET password_hash = ? WHERE email = ?');
        $update->bind_param('ss', $passwordHash, $email);
        $update->execute();
        $delete = $conn->prepare('DELETE FROM password_resets WHERE email = ?');
        $delete->bind_param('s', $email);
        $delete->execute();
        $conn->commit();

        mobileRespond(['status' => 'success', 'message' => 'Password updated. Sign in with your new password.']);
    }

    mobileRespond(['status' => 'error', 'message' => 'Unknown authentication action.'], 404);
} catch (Throwable $error) {
    if ($conn instanceof mysqli) {
        $conn->rollback();
    }
    error_log('Mobile auth API error: ' . $error->getMessage());
    if ((int) $error->getCode() === 1062) {
        mobileRespond(['status' => 'error', 'message' => 'That email or student number is already registered.'], 409);
    }
    mobileRespond(['status' => 'error', 'message' => 'The request could not be completed. Check the server configuration.'], 500);
}