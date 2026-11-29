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
    <title>Review Student Logbooks - Workplace Supervisor Portal</title>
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
            font-size: 14px;
            display: none;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; color: #555; font-size: 14px; }
        
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; text-transform: capitalize; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-approved { background: #d4edda; color: #155724; }
        .badge-rejected { background: #f8d7da; color: #721c24; }

        .btn-approve { background: #28a745; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; font-weight: bold; font-size: 12px; }
        .btn-approve:hover { background: #218838; }
        .btn-reject { background: #dc3545; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; font-weight: bold; font-size: 12px; }
        .btn-reject:hover { background: #c82333; }
        .action-btns { display: flex; gap: 8px; }
    </style>
</head>
<body>

<div class="dashboard-layout">
    <!-- Header Bar -->
    <div class="header-bar">
        <div>
            <h2>Student Logbook Approvals 📋</h2>
            <p class="subtitle" style="margin: 0;">Review and verify student internship weekly logs</p>
        </div>
        <a href="employer_dashboard.php" class="btn-back">← Back to Dashboard</a>
    </div>

    <!-- Alert Box -->
    <div id="alertBox" class="alert"></div>

    <!-- Logbook Table Card -->
    <div class="card" style="max-width: 100%;">
        <h3>Submitted Student Logs</h3>
        <table>
            <thead>
                <tr>
                    <th>Student Name</th>
                    <th>Week</th>
                    <th>Activity Details</th>
                    <th>Evidence</th>
                    <th>Hours</th>
                    <th>Submitted Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="reviewTableBody">
                <tr><td colspan="8" style="text-align: center; color: #777;">Loading student logbooks...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
    const API_URL = '../backend/logbook_review_api.php';

    async function loadLogs() {
        try {
            const res = await fetch(`${API_URL}?action=fetch`);
            const result = await res.json();
            const tbody = document.getElementById('reviewTableBody');
            
            if (result.status === 'success' && result.data.length > 0) {
                tbody.innerHTML = result.data.map(log => `
                    <tr>
                        <td><strong>${log.full_name}</strong></td>
                        <td>Week ${log.week_number}</td>
                        <td>${log.activity_details.replace(/\n/g, '<br>')}</td>
                        <td><a href="../backend/${log.evidence_path}" target="_blank" rel="noopener">View photo</a><br><small>Revision ${log.revision_number}</small></td>
                        <td>${log.hours_worked} hrs</td>
                        <td>${log.submitted_at}</td>
                        <td>
                            <span class="badge badge-${log.status}">${log.status}</span>
                        </td>
                        <td>
                            ${log.status === 'pending' ? `
                                <div class="action-btns">
                                    <button class="btn-approve" onclick="updateStatus(${log.log_id}, 'approved')">Approve</button>
                                    <button class="btn-reject" onclick="updateStatus(${log.log_id}, 'rejected')">Reject</button>
                                </div>
                            ` : `<span style="color: #888; font-size: 13px;">Reviewed</span>`}
                        </td>
                    </tr>
                `).join('');
            } else {
                tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: #777;">No logbooks pending review.</td></tr>`;
            }
        } catch (err) {
            console.error(err);
        }
    }

    async function updateStatus(logId, newStatus) {
        const alertBox = document.getElementById('alertBox');
        const comments = window.prompt(newStatus === 'rejected' ? 'Explain what the student must revise:' : 'Optional coaching feedback:');
        if (comments === null) return;
        if (newStatus === 'rejected' && !comments.trim()) {
            alertBox.style.display = 'block';
            alertBox.className = 'alert alert-danger';
            alertBox.innerText = 'Add revision feedback before rejecting a logbook.';
            return;
        }
        
        try {
            const res = await fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ log_id: logId, status: newStatus, comments })
            });
            const result = await res.json();

            alertBox.style.display = 'block';
            if (result.status === 'success') {
                alertBox.className = 'alert alert-success';
                alertBox.innerText = result.message;
                loadLogs();
            } else {
                alertBox.className = 'alert alert-danger';
                alertBox.innerText = result.message;
            }
        } catch (err) {
            alertBox.style.display = 'block';
            alertBox.className = 'alert alert-danger';
            alertBox.innerText = 'Server error. Could not update logbook status.';
        }
    }

    loadLogs();
</script>

</body>
</html>