<?php
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "internship_db";

// Establish database connection
$conn = new mysqli($host, $user, $pass, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}          

function isValidPersonName(string $name): bool
{
    $letterCount = preg_match_all('/\p{L}/u', $name);
    return $letterCount !== false
        && $letterCount >= 2
        && preg_match('/\A[\p{L}][\p{L}\p{M} .\'-]{1,99}\z/u', $name) === 1;
}

// Start session if not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
