
<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/functions.php';

// Initialize logging
$log_file = __DIR__ . '/../logs/app.log';
if (!file_exists(dirname($log_file))) {
    mkdir(dirname($log_file), 0755, true);
}
function log_message($message) {
    global $log_file;
    error_log(date('Y-m-d H:i:s') . " [patient/reports.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check session
if (!is_logged_in()) {
    log_message("Not logged in, redirecting to patient/login.php");
    redirect(BASE_URL . "/patient/login.php");
}

$role = $_SESSION['role'] ?? 'unknown';
$user_id = $_SESSION['user_id'] ?? 0;
log_message("User ID: $user_id, Role: $role");

if ($role !== 'patient') {
    log_message("Invalid role ($role), redirecting to index.php");
    redirect(BASE_URL . "/index.php");
}

// Fetch lab reports for the patient
$reports_query = "
    SELECT lr.report_id, lr.appointment_id, lr.report_name, lr.status, lr.file_path, lr.created_at 
    FROM lab_reports lr 
    WHERE lr.patient_id = ?";
$stmt = $conn->prepare($reports_query);
if ($stmt === false) {
    log_message("Prepare failed for reports query: " . $conn->error);
    $error = "Failed to load lab reports. Please contact the administrator.";
    $reports = [];
} else {
    $stmt->bind_param("i", $user_id);
    if (!$stmt->execute()) {
        log_message("Execute failed for reports query: " . $stmt->error);
        $error = "Failed to load lab reports. Please contact the administrator.";
        $reports = [];
    } else {
        $reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        log_message("Fetched " . count($reports) . " lab reports for patient_id: $user_id");
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Lab Reports - CareSync Clinic</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background-color: #F7F7F7; color: #333333; }
        .container { display: flex; min-height: 100vh; }
        .sidebar {
            width: 250px; background: linear-gradient(180deg, #2563EB, #1D4ED8); color: #FFFFFF;
            padding: 2rem; position: fixed; height: 100%; overflow-y: auto;
            transform: translateX(0); transition: transform 0.3s ease;
        }
        .sidebar.hidden { transform: translateX(-100%); }
        .sidebar h3 { font-size: 1.5rem; margin-bottom: 2rem; }
        .sidebar a {
            display: block; color: #FFFFFF; text-decoration: none; font-size: 1rem;
            padding: 0.75rem; margin-bottom: 0.5rem; border-radius: 8px;
            transition: background-color 0.3s ease;
        }
        .sidebar a:hover { background-color: rgba(255,255,255,0.2); }
        .sidebar-toggle {
            display: none; font-size: 1.5rem; color: #333333; cursor: pointer;
            position: fixed; top: 1rem; left: 1rem; z-index: 1000;
        }
        .main-content { margin-left: 250px; padding: 2rem; width: calc(100% - 250px); }
        .header {
            background: linear-gradient(90deg, #2563EB, #60A5FA); color: #FFFFFF;
            padding: 2rem; border-radius: 12px; position: relative; overflow: hidden;
            margin-bottom: 2rem;
        }
        .header::before {
            content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 50px;
            background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 100" preserveAspectRatio="none"><path d="M0,10 Q250,90 500,10 T1000,90 V100 H0 Z" fill="rgba(255,255,255,0.2)"/></svg>') no-repeat center bottom;
            background-size: 100% 100%;
        }
        .header h1 { font-size: 2rem; font-weight: 700; }
        .header p { font-size: 1rem; opacity: 0.9; }
        .section { margin-bottom: 3rem; }
        .card {
            background: #FFFFFF; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 1.5rem; margin-bottom: 2rem;
        }
        .card h3 { font-size: 1.8rem; margin-bottom: 1.5rem; }
        .table {
            width: 100%; border-collapse: collapse; font-size: 0.9rem;
        }
        .table th, .table td {
            padding: 0.75rem; text-align: left; border-bottom: 1px solid #E5E7EB;
        }
        .table th { background-color: #F9FAFB; font-weight: 600; }
        .text-muted { color: #666; }
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; background-color: #FEE2E2; color: #991B1B; }
        .btn {
            background-color: #2563EB; color: #FFFFFF; padding: 0.5rem 1rem; border-radius: 8px;
            text-decoration: none; font-size: 0.9rem; display: inline-block;
        }
        .btn:hover { background-color: #1D4ED8; }
        .fade-in {
            opacity: 0; transform: translateY(20px); animation: fadeIn 0.8s ease forwards;
        }
        @keyframes fadeIn { to { opacity: 1; transform: translateY(0); } }
        @media (max-width: 768px) {
            .sidebar { width: 200px; transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .sidebar-toggle { display: block; }
            .main-content { margin-left: 0; width: 100%; padding: 1rem; }
            .header h1 { font-size: 1.5rem; }
            .header p { font-size: 0.9rem; }
            .table { font-size: 0.8rem; }
            .table th, .table td { padding: 0.5rem; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <h3>CareSync Patient</h3>
         <a href="<?php echo BASE_URL; ?>patient/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="<?php echo BASE_URL; ?>patient/appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a>
        <a href="<?php echo BASE_URL; ?>patient/reports.php"><i class="fas fa-calendar-check"></i> Reports</a>
        <a href="<?php echo BASE_URL; ?>patient/prescriptions.php"><i class="fas fa-prescription-bottle"></i> Prescriptions</a>
        <a href="<?php echo BASE_URL; ?>logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
    <div class="sidebar-toggle" id="sidebar-toggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header fade-in">
            <h1>My Lab Reports</h1>
            <p>View your lab reports.</p>
        </div>

        <!-- Lab Reports Table -->
        <div class="section">
            <div class="card fade-in">
                <div class="card-body">
                    <h3>Your Lab Reports</h3>
                    <?php if (isset($error)): ?>
                        <div class="alert"><?php echo htmlspecialchars($error); ?></div>
                    <?php elseif (empty($reports)): ?>
                        <p class="text-muted">No lab reports available.</p>
                    <?php else: ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Report Name</th>
                                    <th>Appointment ID</th>
                                    <th>Status</th>
                                    <th>File</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports as $report): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($report['report_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($report['appointment_id'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($report['status'] ?? 'Pending'); ?></td>
                                        <td>
                                            <?php echo $report['file_path'] ? 
                                                '<a href="' . BASE_URL . 'assets/uploads/' . htmlspecialchars($report['file_path']) . '" download class="btn">Download</a>' : 
                                                'No file'; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($report['created_at'] ?? 'now'))); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Sidebar toggle
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebar-toggle');
        sidebarToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
        });

        // Scroll animations
        const fadeIns = document.querySelectorAll('.fade-in');
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.animationPlayState = 'running';
                }
            });
        }, { threshold: 0.1 });
        fadeIns.forEach(el => observer.observe(el));
    </script>
</body>
</html>
<?php log_message("Page rendering complete"); ?>
