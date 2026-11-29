<?php
session_start();
require_once '../backend/config.php';

// Access Control: Ensure user is logged in as an employer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Student Applications - Workplace Supervisor Portal</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-layout {
            max-width: 1000px;
            margin: 40px auto;
            padding: 0 20px;
        }
        .header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }
        .btn-back {
            background-color: #555;
            color: #fff;
            padding: 8px 16px;
            text-decoration: none;
            border-radius: 6px;
            font-size: 14px;
        }
        .btn-back:hover { background-color: #333; }

        .alert {
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
            display: none;
            font-size: 14px;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; color: #555; font-size: 14px; }

        .badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; text-transform: capitalize; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-accepted { background: #d4edda; color: #155724; }
        .badge-rejected { background: #f8d7da; color: #721c24; }

        .btn-accept { background: #28a745; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; font-weight: bold; font-size: 12px; }
        .btn-accept:hover { background: #218838; }
        .btn-reject { background: #dc3545; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; font-weight: bold; font-size: 12px; }
        .btn-reject:hover { background: #c82333; }
        .action-btns { display: flex; gap: 8px; }
    </style>
</head>
<body>

<div class="dashboard-layout">
    <div class="header-bar">
        <div>
            <h2>Student Applications 👥</h2>
            <p class="subtitle" style="margin: 0;">Review applicant profiles and accept candidates for field attachment</p>
        </div>
        <a href="employer_dashboard.php" class="btn-back">← Back to Dashboard</a>
    </div>

    <div id="alertBox" class="alert"></div>

    <div class="card" style="max-width: 100%;">
        <h3>Submitted Student Applications</h3>
        <table>
            <thead>
                <tr>
                    <th>Student Name</th>
                    <th>Student No.</th>
                    <th>Course</th>
                    <th>Applied Position</th>
                    <th>Applied Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="applicantTableBody">
                <tr><td colspan="7" style="text-align: center; color: #777;">Loading applicant profiles...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
    const API_URL = '../backend/application_review_api.php';

    async function loadApplications() {
        try {
            const res = await fetch(`${API_URL}?action=fetch`);
            const result = await res.json();
            const tbody = document.getElementById('applicantTableBody');

            if (result.status === 'success' && result.data.length > 0) {
                tbody.innerHTML = result.data.map(app => `
                    <tr>
                        <td>
                            <strong>${app.student_name}</strong><br>
                            <small style="color: #666;">${app.student_email}</small>
                        </td>
                        <td>${app.student_number || 'N/A'}</td>
                        <td>${app.course_name || 'N/A'}</td>
                        <td><strong>${app.internship_title}</strong></td>
                        <td>${app.applied_at}</td>
                        <td>
                            <span class="badge badge-${app.status}">${app.status}</span>
                        </td>
                        <td>
                            ${app.status === 'pending' ? `
                                <div class="action-btns">
                                    <button class="btn-accept" onclick="updateApplicationStatus(${app.application_id}, 'accepted')">Accept</button>
                                    <button class="btn-reject" onclick="updateApplicationStatus(${app.application_id}, 'rejected')">Reject</button>
                                </div>
                            ` : `<span style="color: #888; font-size: 13px;">Decided</span>`}
                        </td>
                    </tr>
                `).join('');
            } else {
                tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #777;">No applications submitted for your postings yet.</td></tr>`;
            }
        } catch (err) {
            console.error(err);
        }
    }

    async function updateApplicationStatus(appId, newStatus) {
        const alertBox = document.getElementById('alertBox');

        try {
            const res = await fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ application_id: appId, status: newStatus })
            });
            const result = await res.json();

            alertBox.style.display = 'block';
            if (result.status === 'success') {
                alertBox.className = 'alert alert-success';
                alertBox.innerText = result.message;
                loadApplications();
            } else {
                alertBox.className = 'alert alert-danger';
                alertBox.innerText = result.message;
            }
        } catch (err) {
            alertBox.style.display = 'block';
            alertBox.className = 'alert alert-danger';
            alertBox.innerText = 'Server error. Failed to update application status.';
        }
    }

    loadApplications();
</script>

</body>
</html>