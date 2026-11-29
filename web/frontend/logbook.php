<?php
session_start();
require_once '../backend/config.php';

// Access Control: Ensure user is logged in and is a student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$placement_stmt = $conn->prepare(
    "SELECT a.application_id, i.title, c.company_name
     FROM applications a
     JOIN internships i ON i.internship_id = a.internship_id
     JOIN companies c ON c.company_id = i.company_id
     WHERE a.student_id = ? AND a.status = 'accepted' AND a.selected_at IS NOT NULL
     LIMIT 1"
);
$placement_stmt->bind_param("i", $student_id);
$placement_stmt->execute();
$selected_placement = $placement_stmt->get_result()->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly Logbook - Internship Portal</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-layout {
            max-width: 900px;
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
        .btn-back:hover {
            background-color: #333;
        }
        .form-row {
            display: flex;
            gap: 20px;
            margin-bottom: 15px;
        }
        .form-group {
            flex: 1;
            display: flex;
            flex-direction: column;
            margin-bottom: 15px;
        }
        .form-group label {
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 14px;
        }
        .form-group input, .form-group textarea {
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
            outline: none;
            font-size: 14px;
        }
        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }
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
    </style>
</head>
<body>

<div class="dashboard-layout">
    <!-- Header Bar -->
    <div class="header-bar">
        <div>
            <h2>Weekly Logbook Entry 📖</h2>
            <p class="subtitle" style="margin: 0;">Record your field attachment activities and upload evidence</p>
        </div>
        <a href="student_dashboard.php" class="btn-back">← Back to Dashboard</a>
    </div>

    <!-- Entry Form Card -->
    <div class="card" style="max-width: 100%; margin-bottom: 30px;">
        <h3>New or revised entry</h3>
        <?php if ($selected_placement): ?>
            <p>Placement: <strong><?php echo htmlspecialchars($selected_placement['company_name'] . ' — ' . $selected_placement['title']); ?></strong></p>
        <?php else: ?>
            <p>Choose a host-approved placement in My Applications before submitting logbooks.</p>
        <?php endif; ?>
        
        <div id="alertBox" class="alert"></div>

        <form id="logbookForm">
            <input type="hidden" id="application_id" value="<?php echo (int) ($selected_placement['application_id'] ?? 0); ?>">
            <div class="form-row">
                <div class="form-group">
                    <label for="week_number">Week Number</label>
                    <input type="number" id="week_number" min="1" max="52" placeholder="e.g. 1" required>
                </div>
                <div class="form-group">
                    <label for="hours_worked">Hours Worked</label>
                    <input type="number" id="hours_worked" min="1" max="168" value="40" required>
                </div>
            </div>

            <div class="form-group">
                <label for="activity_details">Activity Details</label>
                <textarea id="activity_details" placeholder="Describe the tasks completed and tools used..." required></textarea>
            </div>

            <div class="form-group">
                <label for="evidence">Evidence Photo (JPEG, PNG, or WebP; max 5 MB)</label>
                <input type="file" id="evidence" accept="image/jpeg,image/png,image/webp" required>
            </div>
            <button type="submit" class="btn" style="width: 100%;" <?php echo $selected_placement ? '' : 'disabled'; ?>>Submit Logbook Entry</button>
        </form>
    </div>

    <!-- History Card -->
    <div class="card" style="max-width: 100%;">
        <h3>Submitted Logbook Entries</h3>
        <table>
            <thead>
                <tr>
                    <th>Week</th>
                    <th>Activity Details</th>
                    <th>Hours</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Evidence</th>
                    <th>Feedback</th>
                </tr>
            </thead>
            <tbody id="logTableBody">
                <tr><td colspan="7" style="text-align: center; color: #777;">Loading logbook entries...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
    const API_URL = '../backend/logbook_api.php';

    async function loadLogbooks() {
        try {
            const res = await fetch(`${API_URL}?action=fetch`);
            const result = await res.json();
            const tbody = document.getElementById('logTableBody');
            
            if (result.status === 'success' && result.data.length > 0) {
                tbody.innerHTML = result.data.map(log => `
                    <tr>
                        <td><strong>Week ${log.week_number}</strong></td>
                        <td>${log.activity_details.replace(/\n/g, '<br>')}</td>
                        <td>${log.hours_worked} hrs · revision ${log.revision_number}</td>
                        <td>${log.submitted_at}</td>
                        <td>
                            <span class="badge badge-${log.status}">${log.status}</span>
                        </td>
                        <td><a href="../backend/${log.evidence_path}" target="_blank" rel="noopener">View photo</a></td>
                        <td>${log.comments || '—'}</td>
                    </tr>
                `).join('');
            } else {
                tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #777;">No logbook entries submitted yet.</td></tr>`;
            }
        } catch (err) {
            console.error(err);
        }
    }

    document.getElementById('logbookForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const alertBox = document.getElementById('alertBox');
        
        const payload = new FormData();
        payload.append('action', 'submit_logbook');
        payload.append('application_id', document.getElementById('application_id').value);
        payload.append('week_number', document.getElementById('week_number').value);
        payload.append('hours_worked', document.getElementById('hours_worked').value);
        payload.append('activity_details', document.getElementById('activity_details').value);
        const evidence = document.getElementById('evidence').files[0];
        if (evidence) payload.append('evidence', evidence);

        try {
            const res = await fetch('../backend/workflow_api.php', {
                method: 'POST',
                body: payload
            });
            const result = await res.json();

            alertBox.style.display = 'block';
            if (result.status === 'success') {
                alertBox.className = 'alert alert-success';
                alertBox.innerText = result.message;
                document.getElementById('logbookForm').reset();
                loadLogbooks();
            } else {
                alertBox.className = 'alert alert-danger';
                alertBox.innerText = result.message;
            }
        } catch (err) {
            alertBox.style.display = 'block';
            alertBox.className = 'alert alert-danger';
            alertBox.innerText = 'Server error. Failed to save entry.';
        }
    });

    loadLogbooks();
</script>

</body>
</html>