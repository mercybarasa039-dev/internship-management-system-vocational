<?php
session_start();
require_once '../backend/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Applications - Student Portal</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-layout { max-width: 900px; margin: 40px auto; padding: 0 20px; }
        .header-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; }
        .btn-back { background-color: #555; color: #fff; padding: 8px 16px; text-decoration: none; border-radius: 6px; font-size: 14px; }
        .btn-back:hover { background-color: #333; }
        
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; color: #555; font-size: 14px; }

        .badge { padding: 6px 12px; border-radius: 4px; font-size: 12px; font-weight: bold; text-transform: capitalize; display: inline-block; }
        .badge-pending { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .badge-accepted { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .badge-rejected { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>

<div class="dashboard-layout">
    <div class="header-bar">
        <div>
            <h2>My Applications 📋</h2>
            <p class="subtitle" style="margin: 0;">Track the status of your field attachment requests</p>
        </div>
        <a href="student_dashboard.php" class="btn-back">← Back to Dashboard</a>
    </div>

    <div id="alertBox" class="alert" style="display:none;"></div>
    <div class="card" style="max-width: 100%;">
        <h3>Application History</h3>
        <table>
            <thead>
                <tr>
                    <th>Company</th>
                    <th>Position</th>
                    <th>Location</th>
                    <th>Applied Date</th>
                    <th>Status</th>
                    <th>Placement choice</th>
                </tr>
            </thead>
            <tbody id="applicationsTable">
                <tr><td colspan="6" style="text-align: center; color: #777;">Loading your applications...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
    async function loadStudentApplications() {
        try {
            const res = await fetch('../backend/get_student_applications_api.php');
            const result = await res.json();
            const tbody = document.getElementById('applicationsTable');

            if (result.status === 'success' && result.data.length > 0) {
                tbody.innerHTML = result.data.map(app => `
                    <tr>
                        <td><strong>${app.company_name}</strong></td>
                        <td>${app.internship_title}</td>
                        <td>${app.location}</td>
                        <td>${app.applied_at}</td>
                        <td>
                            <span class="badge badge-${app.status}">
                                ${app.status === 'accepted' ? '✓ Host approved' : app.status === 'rejected' ? '✗ Host declined' : '⏳ Awaiting host'}
                            </span>
                        </td>
                        <td>${app.selected_at
                            ? '<strong>Selected</strong>'
                            : app.status === 'accepted'
                                ? `<button class="btn" onclick="selectPlacement(${Number(app.application_id)})">Choose this placement</button>`
                                : '—'}</td>
                    </tr>
                `).join('');
            } else {
                tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: #777;">You have not applied for any internships yet.</td></tr>`;
            }
        } catch (err) {
            console.error(err);
        }
    }

    async function selectPlacement(applicationId) {
        const alertBox = document.getElementById('alertBox');
        try {
            const response = await fetch('../backend/workflow_api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'select_placement', application_id: applicationId })
            });
            const result = await response.json();
            alertBox.style.display = 'block';
            alertBox.className = result.status === 'success' ? 'alert alert-success' : 'alert alert-danger';
            alertBox.innerText = result.message || 'Placement selection failed.';
            if (result.status === 'success') loadStudentApplications();
        } catch (error) {
            alertBox.style.display = 'block';
            alertBox.className = 'alert alert-danger';
            alertBox.innerText = 'Could not save your placement choice. Please try again.';
        }
    }

    loadStudentApplications();
</script>

</body>
</html>