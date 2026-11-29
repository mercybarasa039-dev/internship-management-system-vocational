<?php
declare(strict_types=1);

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$originHost = $origin !== '' ? strtolower((string) parse_url($origin, PHP_URL_HOST)) : '';
$configuredOrigins = array_filter(array_map('trim', explode(',', getenv('MOBILE_APP_ORIGINS') ?: '')));
$isLocalHost = in_array($originHost, ['localhost', '127.0.0.1', '::1'], true);
$isPrivateIp = filter_var($originHost, FILTER_VALIDATE_IP) !== false
    && filter_var($originHost, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;

if ($origin !== '' && ($isLocalHost || $isPrivateIp || in_array($origin, $configuredOrigins, true))) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}

header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code($origin === '' || $isLocalHost || $isPrivateIp || in_array($origin, $configuredOrigins, true) ? 204 : 403);
    exit;
}

function mobileApiRespond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function mobileApiRequireRole(string $role): int
{
    if (empty($_SESSION['user_id'])) {
        mobileApiRespond(['status' => 'error', 'message' => 'Your session has expired. Please sign in again.'], 401);
    }
    if (($_SESSION['role'] ?? '') !== $role) {
        mobileApiRespond(['status' => 'error', 'message' => 'You do not have access to this dashboard.'], 403);
    }
    return (int) $_SESSION['user_id'];
}