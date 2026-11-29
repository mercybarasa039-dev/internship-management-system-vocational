<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

$route = $_GET['route'] ?? '';

try {
    if ($route === 'health' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        database()->query('SELECT 1');
        jsonResponse(['status' => 'ok', 'message' => 'PHP API is running.']);
    }

    if ($route === 'internships' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $statement = database()->query(
            'SELECT internships.*, companies.company_name
             FROM internships
             JOIN companies ON internships.company_id = companies.company_id
             ORDER BY internships.internship_id DESC'
        );
        jsonResponse(['data' => $statement->fetchAll()]);
    }

    if ($route === 'internships' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = requestBody();
        requireFields($data, ['company_id', 'title', 'description', 'location', 'deadline']);

        $statement = database()->prepare(
            'INSERT INTO internships (company_id, title, description, location, deadline)
             VALUES (:company_id, :title, :description, :location, :deadline)'
        );
        $statement->execute([
            ':company_id' => (int) $data['company_id'],
            ':title' => trim((string) $data['title']),
            ':description' => trim((string) $data['description']),
            ':location' => trim((string) $data['location']),
            ':deadline' => $data['deadline'],
        ]);

        jsonResponse([
            'message' => 'Vacancy posted successfully!',
            'internship_id' => (int) database()->lastInsertId(),
        ], 201);
    }

    jsonResponse(['error' => 'Route not found.'], 404);
} catch (PDOException $error) {
    jsonResponse(['error' => 'Database error: ' . $error->getMessage()], 500);
}
