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
    error_log(date('Y-m-d H:i:s') . " [lab_technician/dashboard.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check session
if (!is_logged_in()) {
    log_message("Not logged in, redirecting to lab_technician/login.php");
    header("Location: " . BASE_URL . "/lab_technician/login.php");
    exit();
}

$role = $_SESSION['role'] ?? 'unknown';
$user_id = $_SESSION['user_id'] ?? 0;
log_message("User ID: $user_id, Role: $role");

if ($role !== 'lab_technician') {
    log_message("Invalid role ($role), redirecting to index.php");
    header("Location: " . BASE_URL . "/index.php");
    exit();
}

// Fetch stats for dashboard
$pending_query = "SELECT COUNT(*) as pending_count FROM lab_reports WHERE lab_technician_id = ? AND status = 'Pending'";
$completed_query = "SELECT COUNT(*) as completed_count FROM lab_reports WHERE lab_technician_id = ? AND status = 'Completed'";

$pending_stmt = $conn->prepare($pending_query);
$pending_count = 0;
if ($pending_stmt === false) {
    log_message("Prepare failed for pending query: " . $conn->error);
} else {
    $pending_stmt->bind_param("i", $user_id);
    $pending_stmt->execute();
    $pending_count = $pending_stmt->get_result()->fetch_assoc()['pending_count'];
    $pending_stmt->close();
    log_message("Fetched pending_count: $pending_count");
}

$completed_stmt = $conn->prepare($completed_query);
$completed_count = 0;
if ($completed_stmt === false) {
    log_message("Prepare failed for completed query: " . $conn->error);
} else {
    $completed_stmt->bind_param("i", $user_id);
    $completed_stmt->execute();
    $completed_count = $completed_stmt->get_result()->fetch_assoc()['completed_count'];
    $completed_stmt->close();
    log_message("Fetched completed_count: $completed_count");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Technician Dashboard - CareSync Clinic</title>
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
            padding: 1.5rem; transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .card:hover { transform: translateY(-5px); box-shadow: 0 8px 20px rgba(0,0,0,0.12); }
        .grid { display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); }
        .fade-in {
            opacity: 0; transform: translateY(20px); animation: fadeIn 0.8s ease forwards;
        }
        .fade-in-delay-1 { animation-delay: 0.2s; }
        .fade-in-delay-2 { animation-delay: 0.4s; }
        @keyframes fadeIn { to { opacity: 1; transform: translateY(0); } }
        @media (max-width: 768px) {
            .sidebar { width: 200px; transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .sidebar-toggle { display: block; }
            .main-content { margin-left: 0; width: 100%; padding: 1rem; }
            .header h1 { font-size: 1.5rem; }
            .header p { font-size: 0.9rem; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <h3>CareSync Lab Technician</h3>
        <a href="<?php echo BASE_URL; ?>/lab_technician/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="<?php echo BASE_URL; ?>/lab_technician/reports.php"><i class="fas fa-file-medical"></i> Lab Reports</a>
        <a href="<?php echo BASE_URL; ?>/logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
    <div class="sidebar-toggle" id="sidebar-toggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header fade-in">
            <h1>Lab Technician Dashboard</h1>
            <p>Manage lab reports and tasks.</p>
        </div>

        <!-- Stats -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Overview</h2>
            <div class="grid">
                <div class="card fade-in">
                    <i class="fas fa-vial" style="font-size: 1.5rem; color: #2563EB; margin-bottom: 0.5rem;"></i>
                    <h3 style="font-size: 1.2rem;">Pending Lab Reports</h3>
                    <p style="font-size: 1.5rem; font-weight: 600;"><?php echo htmlspecialchars($pending_count); ?></p>
                </div>
                <div class="card fade-in fade-in-delay-1">
                    <i class="fas fa-check-circle" style="font-size: 1.5rem; color: #16A34A; margin-bottom: 0.5rem;"></i>
                    <h3 style="font-size: 1.2rem;">Completed Lab Reports</h3>
                    <p style="font-size: 1.5rem; font-weight: 600;"><?php echo htmlspecialchars($completed_count); ?></p>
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