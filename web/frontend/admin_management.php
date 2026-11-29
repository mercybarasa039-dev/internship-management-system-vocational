<?php
session_start();
require_once '../backend/config.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit();
}

$userId = (int) $_SESSION['user_id'];
$fullName = $_SESSION['full_name'] ?? 'Administrator';
$firstName = explode(' ', trim($fullName))[0] ?: 'Administrator';
$hour = (int) date('G');
$timeGreeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];
$message = '';
$error = '';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $providedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $providedToken)) {
        $error = 'The form expired. Refresh the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        try {
            if ($action === 'create_department') {
                $name = trim((string) ($_POST['department_name'] ?? ''));
                if ($name === '' || strlen($name) > 100) {
                    throw new RuntimeException('Enter a department name of up to 100 characters.');
                }
                $statement = $conn->prepare('INSERT INTO departments (department_name) VALUES (?)');
                $statement->bind_param('s', $name);
                $statement->execute();
                $message = 'Department registered.';
            } elseif ($action === 'register_host') {
                $name = trim((string) ($_POST['company_name'] ?? ''));
                $industry = trim((string) ($_POST['industry'] ?? ''));
                $address = trim((string) ($_POST['address'] ?? ''));
                $email = strtolower(trim((string) ($_POST['contact_email'] ?? '')));
                if ($name === '' || $industry === '' || strlen($name) > 150 || strlen($industry) > 100) {
                    throw new RuntimeException('Enter a host organization name and industry.');
                }
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Enter a valid contact email address.');
                }
                $existing = $conn->prepare('SELECT company_id FROM companies WHERE LOWER(company_name) = LOWER(?) LIMIT 1');
                $existing->bind_param('s', $name);
                $existing->execute();
                $company = $existing->get_result()->fetch_assoc();
                if ($company) {
                    $companyId = (int) $company['company_id'];
                    $save = $conn->prepare(
                        "UPDATE companies SET industry = ?, address = ?, contact_email = ?,
                         verification_status = 'verified', verified_by = ?, verified_at = NOW()
                         WHERE company_id = ?"
                    );
                    $save->bind_param('sssii', $industry, $address, $email, $userId, $companyId);
                } else {
                    $save = $conn->prepare(
                        "INSERT INTO companies (company_name, industry, address, contact_email, verification_status, verified_by, verified_at)
                         VALUES (?, ?, ?, ?, 'verified', ?, NOW())"
                    );
                    $save->bind_param('ssssi', $name, $industry, $address, $email, $userId);
                }
                $save->execute();
                $message = 'Verified host organization registered.';
            } elseif ($action === 'create_workplace_supervisor') {
                $name = trim((string) ($_POST['full_name'] ?? ''));
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                $password = (string) ($_POST['password'] ?? '');
                $jobTitle = trim((string) ($_POST['job_title'] ?? ''));
                $companyId = filter_var($_POST['company_id'] ?? null, FILTER_VALIDATE_INT);
                if (!isValidPersonName($name) || !filter_var($email, FILTER_VALIDATE_EMAIL)
                    || strlen($password) < 8 || $companyId === false || $companyId < 1
                    || ($jobTitle !== '' && strlen($jobTitle) > 100)) {
                    throw new RuntimeException('Provide a name, valid email, password of at least 8 characters, host organization, and valid job title.');
                }

                $host = $conn->prepare(
                    "SELECT company_id FROM companies WHERE company_id = ? AND verification_status = 'verified' LIMIT 1"
                );
                $host->bind_param('i', $companyId);
                $host->execute();
                if (!$host->get_result()->fetch_assoc()) {
                    throw new RuntimeException('Select a verified host organization.');
                }

                $conn->begin_transaction();
                try {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $createUser = $conn->prepare(
                        "INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, 'employer')"
                    );
                    $createUser->bind_param('sss', $name, $email, $hash);
                    $createUser->execute();
                    $supervisorId = (int) $conn->insert_id;
                    $profile = $conn->prepare(
                        'INSERT INTO employer_profiles (user_id, company_id, job_title) VALUES (?, ?, ?)'
                    );
                    $profile->bind_param('iis', $supervisorId, $companyId, $jobTitle);
                    $profile->execute();
                    $conn->commit();
                } catch (Throwable $exception) {
                    $conn->rollback();
                    throw $exception;
                }
                $message = 'Workplace supervisor account created and linked to the host. The supervisor can now sign in to the organization dashboard.';
            } elseif ($action === 'create_coordinator') {
                $name = trim((string) ($_POST['full_name'] ?? ''));
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                $password = (string) ($_POST['password'] ?? '');
                $departmentId = filter_var($_POST['department_id'] ?? null, FILTER_VALIDATE_INT);
                if (!isValidPersonName($name) || !filter_var($email, FILTER_VALIDATE_EMAIL)
                    || strlen($password) < 8 || $departmentId === false || $departmentId < 1) {
                    throw new RuntimeException('Provide a name, valid email, password of at least 8 characters, and department.');
                }
                $conn->begin_transaction();
                try {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $createUser = $conn->prepare(
                        "INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, 'coordinator')"
                    );
                    $createUser->bind_param('sss', $name, $email, $hash);
                    $createUser->execute();
                    $coordinatorId = (int) $conn->insert_id;
                    $profile = $conn->prepare(
                        "INSERT INTO academic_staff_profiles (user_id, department_id, staff_type) VALUES (?, ?, 'coordinator')"
                    );
                    $profile->bind_param('ii', $coordinatorId, $departmentId);
                    $profile->execute();
                    $conn->commit();
                } catch (Throwable $exception) {
                    $conn->rollback();
                    throw $exception;
                }
                $message = 'Department coordinator account created.';
            } elseif ($action === 'verify_host') {
                $companyId = filter_var($_POST['company_id'] ?? null, FILTER_VALIDATE_INT);
                $decision = (string) ($_POST['decision'] ?? '');
                if ($companyId === false || $companyId < 1 || !in_array($decision, ['verified', 'rejected'], true)) {
                    throw new RuntimeException('Choose a valid host organization and decision.');
                }
                $update = $conn->prepare(
                    'UPDATE companies SET verification_status = ?, verified_by = ?, verified_at = NOW() WHERE company_id = ?'
                );
                $update->bind_param('sii', $decision, $userId, $companyId);
                $update->execute();
                $message = 'Organization verification decision saved.';
            } else {
                throw new RuntimeException('Unknown management action.');
            }
        } catch (Throwable $exception) {
            $error = $exception instanceof mysqli_sql_exception && $exception->getCode() === 1062
                ? 'That email or department name is already registered.'
                : $exception->getMessage();
        }
    }
}

$departments = $conn->query('SELECT department_id, department_name FROM departments ORDER BY department_name')->fetch_all(MYSQLI_ASSOC);
$pendingHosts = $conn->query(
    "SELECT company_id, company_name, industry, address, contact_email
     FROM companies WHERE verification_status = 'pending' ORDER BY created_at"
)->fetch_all(MYSQLI_ASSOC);
$verifiedHosts = $conn->query(
    "SELECT company_id, company_name FROM companies
     WHERE verification_status = 'verified' ORDER BY company_name"
)->fetch_all(MYSQLI_ASSOC);
$workplaceSupervisors = $conn->query(
    "SELECT u.full_name, u.email, ep.job_title, c.company_name
     FROM employer_profiles ep
     JOIN users u ON u.user_id = ep.user_id
     JOIN companies c ON c.company_id = ep.company_id
     WHERE u.role = 'employer'
     ORDER BY c.company_name, u.full_name"
)->fetch_all(MYSQLI_ASSOC);

$reportSql = "
    SELECT d.department_id, d.department_name,
        (SELECT COUNT(*) FROM student_profiles sp WHERE sp.department_id = d.department_id) AS students,
        (SELECT COUNT(DISTINCT a.student_id) FROM applications a
         JOIN student_profiles sp ON sp.user_id = a.student_id
         WHERE sp.department_id = d.department_id AND a.status = 'accepted' AND a.selected_at IS NOT NULL) AS placements,
        (SELECT COALESCE(SUM(l.hours_worked), 0) FROM logbooks l
         JOIN student_profiles sp ON sp.user_id = l.student_id
         WHERE sp.department_id = d.department_id AND l.status = 'approved') AS approved_hours,
        (SELECT COUNT(*) FROM evaluations e
         JOIN applications a ON a.application_id = e.application_id
         JOIN student_profiles sp ON sp.user_id = a.student_id
         WHERE sp.department_id = d.department_id) AS evaluations,
        (SELECT COUNT(*) FROM department_signoffs ds WHERE ds.department_id = d.department_id AND ds.status = 'signed_off') AS signoffs
    FROM departments d ORDER BY d.department_name";
$reports = $conn->query($reportSql)->fetch_all(MYSQLI_ASSOC);

if (($_GET['export'] ?? '') === 'departments') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="internship-department-summary.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Department', 'Students', 'Selected placements', 'Approved logbook hours', 'Evaluations', 'Signed off']);
    foreach ($reports as $row) {
        fputcsv($output, [$row['department_name'], $row['students'], $row['placements'], $row['approved_hours'], $row['evaluations'], $row['signoffs']]);
    }
    fclose($output);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Institution Administration</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .layout { max-width: 1150px; margin: 32px auto; padding: 0 18px; }
        .header, .section-head { display: flex; justify-content: space-between; align-items: center; gap: 16px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(270px, 1fr)); gap: 18px; }
        .wide { max-width: none; margin-bottom: 20px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 11px; border-bottom: 1px solid #e8d9ae; text-align: left; }
        th { background: #f5efe7; }
        .inline { display: inline-flex; gap: 8px; }
        .inline .btn { width: auto; padding: 8px 12px; }
        .back { color: #7a1118; font-weight: 700; }
        .notice { padding: 12px; border-radius: 8px; margin-bottom: 16px; }
        .notice.success { background: #f3fbf7; color: #236942; }
        .notice.error { background: #fff0f1; color: #a71d2a; }
    </style>
</head>
<body>
<main class="layout">
    <div class="header">
        <div><h1><?php echo $timeGreeting; ?>, <?php echo h($firstName); ?></h1><p class="subtitle">Institution administration · Manage verified hosts, departments, coordinators, and institute-wide reporting.</p></div>
        <a class="back" href="logout.php">Logout</a>
    </div>
    <?php if ($message): ?><div class="notice success"><?php echo h($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="notice error"><?php echo h($error); ?></div><?php endif; ?>

    <div class="grid">
        <section class="card wide">
            <h2>Register a verified host</h2>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                <input type="hidden" name="action" value="register_host">
                <div class="form-group"><label>Organization name</label><input name="company_name" required maxlength="150"></div>
                <div class="form-group"><label>Industry or trade</label><input name="industry" required maxlength="100"></div>
                <div class="form-group"><label>Address</label><input name="address"></div>
                <div class="form-group"><label>Contact email</label><input type="email" name="contact_email"></div>
                <button class="btn" type="submit">Register verified organization</button>
            </form>
        </section>
        <section class="card wide">
            <h2>Add a department</h2>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                <input type="hidden" name="action" value="create_department">
                <div class="form-group"><label>Department name</label><input name="department_name" required maxlength="100"></div>
                <button class="btn" type="submit">Add department</button>
            </form>
        </section>
        <section class="card wide">
            <h2>Register department coordinator</h2>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                <input type="hidden" name="action" value="create_coordinator">
                <div class="form-group"><label>Full name</label><input name="full_name" required minlength="2" maxlength="100" pattern="[\p{L}][\p{L}\p{M} .'-]{1,99}" title="Enter a full name using at least two letters." autocomplete="name"></div>
                <div class="form-group"><label>Email</label><input type="email" name="email" required></div>
                <div class="form-group"><label>Temporary password</label><input type="password" name="password" required minlength="8"></div>
                <div class="form-group"><label>Department</label><select name="department_id" required>
                    <option value="">Select department</option>
                    <?php foreach ($departments as $department): ?><option value="<?php echo (int) $department['department_id']; ?>"><?php echo h($department['department_name']); ?></option><?php endforeach; ?>
                </select></div>
                <button class="btn" type="submit" <?php echo $departments ? '' : 'disabled'; ?>>Create coordinator account</button>
            </form>
        </section>
        <section class="card wide">
            <h2>Create a workplace-supervisor login</h2>
            <p>Create an account linked to a verified host organization. The supervisor uses these credentials to sign in and access that organization's dashboard.</p>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                <input type="hidden" name="action" value="create_workplace_supervisor">
                <div class="form-group"><label>Full name</label><input name="full_name" required minlength="2" maxlength="100" pattern="[\p{L}][\p{L}\p{M} .'-]{1,99}" title="Enter a full name using at least two letters." autocomplete="name"></div>
                <div class="form-group"><label>Email</label><input type="email" name="email" required></div>
                <div class="form-group"><label>Temporary password</label><input type="password" name="password" required minlength="8"></div>
                <div class="form-group"><label>Job title (optional)</label><input name="job_title" maxlength="100" placeholder="e.g. Workplace Supervisor"></div>
                <div class="form-group"><label>Verified host organization</label><select name="company_id" required>
                    <option value="">Select host organization</option>
                    <?php foreach ($verifiedHosts as $host): ?><option value="<?php echo (int) $host['company_id']; ?>"><?php echo h($host['company_name']); ?></option><?php endforeach; ?>
                </select></div>
                <button class="btn" type="submit" <?php echo $verifiedHosts ? '' : 'disabled'; ?>>Create workplace-supervisor account</button>
                <?php if (!$verifiedHosts): ?><p>Register and verify a host organization first.</p><?php endif; ?>
            </form>
        </section>
    </div>

    <section class="card wide">
        <h2>Workplace-supervisor accounts and dashboard access</h2>
        <?php if (!$workplaceSupervisors): ?><p>No workplace-supervisor accounts are linked to host organizations yet.</p><?php else: ?>
            <div class="table-wrap"><table><thead><tr><th>Supervisor</th><th>Email</th><th>Job title</th><th>Host organization</th></tr></thead><tbody>
            <?php foreach ($workplaceSupervisors as $supervisor): ?><tr>
                <td><?php echo h($supervisor['full_name']); ?></td>
                <td><?php echo h($supervisor['email']); ?></td>
                <td><?php echo h($supervisor['job_title'] ?? ''); ?></td>
                <td><?php echo h($supervisor['company_name']); ?></td>
            </tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>

    <section class="card wide">
        <h2>Host organizations awaiting verification</h2>
        <?php if (!$pendingHosts): ?><p>No organizations are waiting for review.</p><?php else: ?>
            <div class="table-wrap"><table><thead><tr><th>Organization</th><th>Industry</th><th>Contact</th><th>Decision</th></tr></thead><tbody>
            <?php foreach ($pendingHosts as $host): ?><tr>
                <td><?php echo h($host['company_name']); ?><br><small><?php echo h($host['address'] ?? ''); ?></small></td>
                <td><?php echo h($host['industry']); ?></td><td><?php echo h($host['contact_email'] ?? ''); ?></td>
                <td><form method="post" class="inline">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                    <input type="hidden" name="action" value="verify_host">
                    <input type="hidden" name="company_id" value="<?php echo (int) $host['company_id']; ?>">
                    <button class="btn" name="decision" value="verified">Verify</button>
                    <button class="btn" name="decision" value="rejected">Reject</button>
                </form></td>
            </tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>

    <section class="card wide">
        <div class="section-head"><h2>Institute-wide department report</h2><a class="back" href="?export=departments">Export grade summary CSV</a></div>
        <div class="table-wrap"><table><thead><tr><th>Department</th><th>Students</th><th>Selected placements</th><th>Approved hours</th><th>Evaluations</th><th>Sign-offs</th></tr></thead><tbody>
        <?php foreach ($reports as $report): ?><tr>
            <td><?php echo h($report['department_name']); ?></td><td><?php echo (int) $report['students']; ?></td>
            <td><?php echo (int) $report['placements']; ?></td><td><?php echo number_format((float) $report['approved_hours'], 2); ?></td>
            <td><?php echo (int) $report['evaluations']; ?></td><td><?php echo (int) $report['signoffs']; ?></td>
        </tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
</main>
</body>
</html>
