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
    <title>Find Internships - Student Portal</title>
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
        .btn-back:hover { background-color: #333; }
        
        .search-box {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
            box-sizing: border-box;
        }
        
        .internship-card {
            background: #fff;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border-left: 5px solid #800000;
        }
        .internship-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }
        .company-tag {
            color: #666;
            font-size: 14px;
            margin: 4px 0 12px 0;
        }
        .badge-applied {
            background: #d4edda;
            color: #155724;
            padding: 6px 12px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 13px;
        }
        .meta-info {
            display: flex;
            gap: 20px;
            font-size: 13px;
            color: #555;
            margin-top: 12px;
        }
        .alert {
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 15px;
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
            <h2>Find Internship Opportunities 🔍</h2>
            <p class="subtitle" style="margin: 0;">Browse and apply for field attachment slots</p>
        </div>
        <a href="student_dashboard.php" class="btn-back">← Back to Dashboard</a>
    </div>

    <div id="alertBox" class="alert"></div>

    <input type="text" id="searchInput" class="search-box" placeholder="Search by role, company, or location..." onkeyup="filterInternships()">

    <div id="internshipContainer">
        <p style="text-align: center; color: #777;">Loading available internships...</p>
    </div>
</div>

<script>
    let allInternships = [];

    async function loadInternships() {
        try {
            const res = await fetch('../backend/get_internships_api.php?action=fetch');
            const result = await res.json();
            const container = document.getElementById('internshipContainer');

            if (result.status === 'success' && result.data.length > 0) {
                allInternships = result.data;
                renderInternships(allInternships);
            } else {
                container.innerHTML = `<div class="card"><p style="text-align: center; color: #777;">No open internship opportunities available right now.</p></div>`;
            }
        } catch (err) {
            console.error(err);
        }
    }

    function renderInternships(list) {
        const container = document.getElementById('internshipContainer');
        if (list.length === 0) {
            container.innerHTML = `<div class="card"><p style="text-align: center; color: #777;">No matching internships found.</p></div>`;
            return;
        }

        container.innerHTML = list.map(item => `
            <div class="internship-card">
                <div class="internship-header">
                    <div>
                        <h3 style="margin:0; color:#333;">${item.title}</h3>
                        <p class="company-tag">🏢 <strong>${item.company_name}</strong> • ${item.industry || 'Industry'}</p>
                    </div>
                    ${item.applied > 0 
                        ? `<span class="badge-applied">✓ Applied</span>`
                        : `<button class="btn" style="width:auto; padding:8px 16px;" onclick="applyInternship(${item.internship_id})">Apply Now</button>`
                    }
                </div>
                <p style="font-size: 14px; color: #444; line-height: 1.5;">${item.description.replace(/\n/g, '<br>')}</p>
                <div class="meta-info">
                    <span>📍 <strong>Location:</strong> ${item.location}</span>
                    <span>⏳ <strong>Deadline:</strong> ${item.deadline}</span>
                </div>
            </div>
        `).join('');
    }

    function filterInternships() {
        const query = document.getElementById('searchInput').value.toLowerCase();
        const filtered = allInternships.filter(i => 
            i.title.toLowerCase().includes(query) ||
            i.company_name.toLowerCase().includes(query) ||
            i.location.toLowerCase().includes(query)
        );
        renderInternships(filtered);
    }

    async function applyInternship(id) {
        const alertBox = document.getElementById('alertBox');

        try {
            const res = await fetch('../backend/get_internships_api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ internship_id: id })
            });
            const result = await res.json();

            alertBox.style.display = 'block';
            if (result.status === 'success') {
                alertBox.className = 'alert alert-success';
                alertBox.innerText = result.message;
                loadInternships();
            } else {
                alertBox.className = 'alert alert-danger';
                alertBox.innerText = result.message;
            }
        } catch (err) {
            alertBox.style.display = 'block';
            alertBox.className = 'alert alert-danger';
            alertBox.innerText = 'Server error. Application failed.';
        }
    }

    loadInternships();
</script>

</body>
</html>