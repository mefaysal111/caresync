<?php
require_once '../includes/config.php';
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

if (!is_logged_in()) {
    header("Location: " . BASE_URL . "chemist/login.php");
    exit();
}

$role = $_SESSION['role'];
$user_id = $_SESSION['user_id'];

if ($role !== 'chemist') {
    header("Location: " . BASE_URL . "index.php");
    exit();
}

// Fetch stats
$pending_query = "SELECT COUNT(*) as count FROM prescriptions WHERE chemist_id = ? AND status = 'pending'";
$pending_stmt = $conn->prepare($pending_query);
$pending_count = 0;
if ($pending_stmt) {
    $pending_stmt->bind_param("i", $user_id);
    $pending_stmt->execute();
    $pending_count = $pending_stmt->get_result()->fetch_assoc()['count'];
    $pending_stmt->close();
}

$dispensed_query = "SELECT COUNT(*) as count FROM prescriptions WHERE chemist_id = ? AND status = 'dispensed'";
$dispensed_stmt = $conn->prepare($dispensed_query);
$dispensed_count = 0;
if ($dispensed_stmt) {
    $dispensed_stmt->bind_param("i", $user_id);
    $dispensed_stmt->execute();
    $dispensed_count = $dispensed_stmt->get_result()->fetch_assoc()['count'];
    $dispensed_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chemist Dashboard - CareSync Clinic</title>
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
        .stats-container {
            display: flex; gap: 1rem; flex-wrap: wrap;
        }
        .stat-card {
            background: #FFFFFF; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 1.5rem; flex: 1; min-width: 200px; text-align: center;
        }
        .stat-card h3 { font-size: 1.5rem; color: #2563EB; }
        .stat-card p { font-size: 1rem; color: #666; }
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
            .stats-container { flex-direction: column; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <h3>CareSync Chemist</h3>
        <a href="<?php echo BASE_URL; ?>chemist/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="<?php echo BASE_URL; ?>chemist/prescriptions.php"><i class="fas fa-prescription-bottle"></i> Prescriptions</a>
        <a href="<?php echo BASE_URL; ?>logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
    <div class="sidebar-toggle" id="sidebar-toggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header fade-in">
            <h1>Chemist Dashboard</h1>
            <p>Overview of your activities.</p>
        </div>

        <!-- Stats -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Overview</h2>
            <div class="stats-container fade-in">
                <div class="stat-card">
                    <h3><?php echo $pending_count; ?></h3>
                    <p>Pending Prescriptions</p>
                </div>
                <div class="stat-card">
                    <h3><?php echo $dispensed_count; ?></h3>
                    <p>Dispensed Prescriptions</p>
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