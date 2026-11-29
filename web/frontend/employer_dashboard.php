<?php
session_start();
require_once '../backend/config.php';

// Access Control: Ensure user is logged in and is an employer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Workplace Supervisor';
$first_name = explode(' ', trim($full_name))[0] ?: 'Supervisor';
$hour = (int) date('G');
$time_greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

// Fetch company details matching database structure
$company_name = 'Not Configured';
$location = 'Gulu, Uganda';
$verification_status = 'pending';

$stmt = $conn->prepare("
    SELECT c.company_name, c.address, c.verification_status
    FROM employer_profiles ep 
    JOIN companies c ON ep.company_id = c.company_id 
    WHERE ep.user_id = ?
");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $company_name = $row['company_name'] ?? $company_name;
        $location = $row['address'] ?? $location;
        $verification_status = $row['verification_status'] ?? 'pending';
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workplace Supervisor Dashboard - Internship Portal</title>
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
        .btn-logout {
            background-color: var(--error, #dc2626);
            width: auto;
            padding: 8px 16px;
            text-decoration: none;
            display: inline-block;
            color: #fff;
            border-radius: 6px;
        }
        .btn-logout:hover { background-color: #b91c1c; }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        /* Modal Popup Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .modal-content {
            background: #fff;
            padding: 24px;
            border-radius: 8px;
            width: 100%;
            max-width: 500px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .form-group {
            display: flex;
            flex-direction: column;
            margin-bottom: 15px;
        }
        .form-group label { font-weight: 600; margin-bottom: 5px; font-size: 14px; }
        .form-group input, .form-group textarea {
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
            outline: none;
        }
        .alert {
            padding: 10px;
            border-radius: 6px;
            margin-bottom: 12px;
            display: none;
            font-size: 14px;
        }
        .alert-success { background: #d4edda; color: #155724; }
        .alert-danger { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>

<div class="dashboard-layout">
    <div class="header-bar">
        <div>
            <h2><?php echo $time_greeting; ?>, <?php echo htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8'); ?> 👋</h2>
            <p class="subtitle" style="margin: 0;">Workplace supervisor panel</p>
        </div>
        <a href="logout.php" class="btn btn-logout">Sign Out</a>
    </div>

    <div class="card" style="max-width: 100%;">
        <h3>Company Information</h3>
        <p><strong>Company Name:</strong> <?php echo htmlspecialchars($company_name); ?></p>
        <p><strong>Location:</strong> <?php echo htmlspecialchars($location); ?></p>
        <p><strong>Verification:</strong> <?php echo htmlspecialchars(ucfirst($verification_status)); ?><?php if ($verification_status !== 'verified'): ?> — internship posting and application decisions are disabled until the administrator verifies your organization.<?php endif; ?></p>
    </div>

    <div class="grid">
        <div class="card">
            <h3>Post New Internship</h3>
            <p class="subtitle">Create new field attachment slots for students.</p>
            <button class="btn" onclick="openPostModal()" <?php echo $verification_status === 'verified' ? '' : 'disabled'; ?>>+ Post Internship Slot</button>
        </div>

        <div class="card">
            <h3>Student Applications</h3>
            <p class="subtitle">Review student profiles and shortlist candidates.</p>
            <a href="employer_applications.php" class="btn" style="display: inline-block; text-align: center; text-decoration: none;">View Applicants</a>
        </div>

        <div class="card">
            <h3>Verify attendance</h3>
            <p class="subtitle">Review daily student check-ins and verify hours at your workplace.</p>
            <a href="employer_attendance.php" class="btn" style="display: inline-block; text-align: center; text-decoration: none;">Review Attendance</a>
        </div>

        <div class="card">
            <h3>Approve Logbooks</h3>
            <p class="subtitle">Review evidence-backed weekly logbooks and give revision feedback.</p>
            <a href="employer_logbook.php" class="btn" style="display: inline-block; text-align: center; text-decoration: none;">Review Logbooks</a>
        </div>

        <div class="card">
            <h3>Student Evaluations</h3>
            <p class="subtitle">Grade and provide feedback for current attached interns.</p>
            <a href="employer_evaluations.php" class="btn" style="display: inline-block; text-align: center; text-decoration: none;">Evaluate Interns</a>
        </div>
    </div>
</div>

<!-- Modal Dialog -->
<div id="postModal" class="modal">
    <div class="modal-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
            <h3 style="margin:0;">Post Internship Opportunity</h3>
            <span onclick="closePostModal()" style="cursor: pointer; font-size: 20px; font-weight: bold;">&times;</span>
        </div>

        <div id="alertBox" class="alert"></div>

        <form id="postInternshipForm">
            <div class="form-group">
                <label for="title">Title / Role</label>
                <input type="text" id="title" placeholder="e.g. IT Support Intern" required>
            </div>
            <div class="form-group">
                <label for="location">Location</label>
                <input type="text" id="location" value="<?php echo htmlspecialchars($location); ?>" required>
            </div>
            <div class="form-group">
                <label for="description">Job Description</label>
                <textarea id="description" rows="3" placeholder="Outline primary duties..." required></textarea>
            </div>

            <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 15px;">
                <button type="button" class="btn" style="background:#6c757d;" onclick="closePostModal()">Cancel</button>
                <button type="submit" class="btn">Publish Slot</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openPostModal() {
        document.getElementById('postModal').style.display = 'flex';
    }

    function closePostModal() {
        document.getElementById('postModal').style.display = 'none';
        document.getElementById('postInternshipForm').reset();
        document.getElementById('alertBox').style.display = 'none';
    }

    document.getElementById('postInternshipForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const alertBox = document.getElementById('alertBox');

        const payload = {
            title: document.getElementById('title').value,
            location: document.getElementById('location').value,
            description: document.getElementById('description').value
        };

        try {
            const res = await fetch('../backend/post_internship_api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const result = await res.json();

            alertBox.style.display = 'block';
            if (result.status === 'success') {
                alertBox.className = 'alert alert-success';
                alertBox.innerText = result.message;
                setTimeout(() => {
                    closePostModal();
                }, 1500);
            } else {
                alertBox.className = 'alert alert-danger';
                alertBox.innerText = result.message;
            }
        } catch (err) {
            alertBox.style.display = 'block';
            alertBox.className = 'alert alert-danger';
            alertBox.innerText = 'Server error. Failed to publish opportunity.';
        }
    });
</script>

</body>
</html>