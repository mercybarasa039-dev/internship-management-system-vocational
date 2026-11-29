<?php
session_start();
header("Content-Type: application/json");
require_once 'config.php';

// Access Control: Ensure user is logged in as an employer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = $_SESSION['user_id'];
    
    // Read input data
    $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;

    $title = trim($input['title'] ?? '');
    $description = trim($input['description'] ?? '');
    $location = trim($input['location'] ?? 'Gulu');
    
    // Set default deadline to 30 days from today if not provided
    $deadline = !empty($input['deadline']) ? $input['deadline'] : date('Y-m-d', strtotime('+30 days'));

    if (empty($title) || empty($description)) {
        echo json_encode(['status' => 'error', 'message' => 'Please fill in all required fields.']);
        exit();
    }

    // 1. Fetch company_id linked to this logged-in employer
    $company_id = null;
    $comp_stmt = $conn->prepare(
        "SELECT c.company_id, c.verification_status FROM employer_profiles ep
         JOIN companies c ON c.company_id = ep.company_id WHERE ep.user_id = ?"
    );
    $comp_stmt->bind_param("i", $user_id);
    $comp_stmt->execute();
    $comp_res = $comp_stmt->get_result();

    if ($row = $comp_res->fetch_assoc()) {
        if ($row['verification_status'] !== 'verified') {
            echo json_encode(['status' => 'error', 'message' => 'Your organization must be verified by the institutional administrator before you can post internships.']);
            exit();
        }
        $company_id = $row['company_id'];
    }
    $comp_stmt->close();

    if (!$company_id) {
        echo json_encode([
            'status' => 'error', 
            'message' => 'No company profile is linked to this account. Please make sure your employer_profiles table has a record for user_id ' . $user_id
        ]);
        exit();
    }

    // 2. Insert into `internships` table matching exact schema
    $stmt = $conn->prepare("INSERT INTO internships (company_id, title, description, location, deadline) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $company_id, $title, $description, $location, $deadline);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Internship slot posted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to save internship: ' . $stmt->error]);
    }
    $stmt->close();
    exit();
}