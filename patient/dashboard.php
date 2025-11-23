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
    error_log(date('Y-m-d H:i:s') . " [patient/dashboard.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check session
if (!is_logged_in()) {
    log_message("Not logged in, redirecting to patient/login.php");
    header("Location: " . BASE_URL . "/patient/login.php");
    exit();
}

$role = $_SESSION['role'] ?? 'unknown';
$user_id = $_SESSION['user_id'] ?? 0;
log_message("User ID: $user_id, Role: $role");

if ($role !== 'patient') {
    log_message("Invalid role ($role), redirecting to index.php");
    header("Location: " . BASE_URL . "/index.php");
    exit();
}

// Fetch patient's full_name
$full_name_query = "SELECT full_name FROM users WHERE id = ? AND role = 'patient'";
$stmt = $conn->prepare($full_name_query);
if ($stmt === false) {
    log_message("Prepare failed for full_name query: " . $conn->error);
    $user_full_name = 'Patient';
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_full_name = $result->num_rows > 0 ? $result->fetch_assoc()['full_name'] : 'Patient';
    $stmt->close();
    log_message("Fetched full_name: $user_full_name");
}

// Fetch stats with debugging
$appointments_query = "SELECT COUNT(*) as total_appointments FROM appointments WHERE patient_id = ? AND status = 'pending'";
$appointments_stmt = $conn->prepare($appointments_query);
$total_appointments = 0;
if ($appointments_stmt === false) {
    log_message("Prepare failed for booked appointments query: " . $conn->error);
} else {
    $appointments_stmt->bind_param("i", $user_id);
    if (!$appointments_stmt->execute()) {
        log_message("Execute failed for booked appointments query: " . $appointments_stmt->error);
    } else {
        $total_appointments = $appointments_stmt->get_result()->fetch_assoc()['total_appointments'];
        log_message("Fetched $total_appointments booked appointments");
        // Debug: Fetch status counts
        $debug_query = "SELECT status, COUNT(*) as count FROM appointments WHERE patient_id = ? GROUP BY status";
        $debug_stmt = $conn->prepare($debug_query);
        if ($debug_stmt) {
            $debug_stmt->bind_param("i", $user_id);
            $debug_stmt->execute();
            $debug_result = $debug_stmt->get_result();
            $status_counts = [];
            while ($row = $debug_result->fetch_assoc()) {
                $status_counts[$row['status']] = $row['count'];
            }
            log_message("Debug: Appointment status counts: " . json_encode($status_counts));
            $debug_stmt->close();
        }
    }
    $appointments_stmt->close();
}

$prescriptions_query = "SELECT COUNT(*) as total_prescriptions FROM prescriptions WHERE patient_id = ?";
$prescriptions_stmt = $conn->prepare($prescriptions_query);
$total_prescriptions = 0;
if ($prescriptions_stmt === false) {
    log_message("Prepare failed for prescriptions query: " . $conn->error);
} else {
    $prescriptions_stmt->bind_param("i", $user_id);
    $prescriptions_stmt->execute();
    $total_prescriptions = $prescriptions_stmt->get_result()->fetch_assoc()['total_prescriptions'];
    $prescriptions_stmt->close();
    log_message("Fetched $total_prescriptions active prescriptions");
}

// Fetch recent appointments
$recent_appointments_query = "
    SELECT a.appointment_date, a.status, u.full_name as doctor_name
    FROM appointments a
    JOIN users u ON a.doctor_id = u.id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC
    LIMIT 5";
$recent_appointments_stmt = $conn->prepare($recent_appointments_query);
$recent_appointments = [];
if ($recent_appointments_stmt === false) {
    log_message("Prepare failed for recent appointments query: " . $conn->error);
} else {
    $recent_appointments_stmt->bind_param("i", $user_id);
    $recent_appointments_stmt->execute();
    $result = $recent_appointments_stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $recent_appointments[] = $row;
    }
    $recent_appointments_stmt->close();
    log_message("Fetched " . count($recent_appointments) . " recent appointments");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard - CareSync Clinic</title>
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
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px); box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }
        .stat-card i { font-size: 1.5rem; color: #2563EB; margin-bottom: 0.5rem; }
        .stat-card h3 { font-size: 1.5rem; color: #2563EB; }
        .stat-card p { font-size: 1rem; color: #666; }
        .table-container {
            background: #FFFFFF; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 1.5rem; margin-bottom: 2rem;
        }
        table {
            width: 100%; border-collapse: collapse;
        }
        th, td {
            padding: 0.75rem; text-align: left; border-bottom: 1px solid #E5E7EB;
        }
        th { background: #F9FAFB; font-weight: 600; }
        .actions { display: flex; gap: 1rem; }
        .btn {
            background-color: #2563EB; color: #FFFFFF; padding: 0.5rem 1rem;
            border: none; border-radius: 8px; cursor: pointer; font-size: 0.9rem;
            text-decoration: none; display: inline-block;
        }
        .btn:hover { background-color: #1D4ED8; }
        .error { color: #DC2626; margin-bottom: 1rem; }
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
            table { font-size: 0.9rem; }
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
            <h1>Welcome, <?php echo htmlspecialchars($user_full_name); ?></h1>
            <p>Manage your healthcare needs efficiently.</p>
        </div>

        <!-- Debug Information -->
        <?php if ($total_appointments === 0): ?>
            <div class="error fade-in">
                No booked appointments found. Possible reasons: No appointments booked, incorrect patient ID (<?php echo $user_id; ?>), or all appointments are completed/cancelled.
            </div>
        <?php endif; ?>
        <?php if ($total_prescriptions === 0): ?>
            <div class="error fade-in">
                No active prescriptions found. Possible reasons: No prescriptions issued or incorrect patient ID (<?php echo $user_id; ?>).
            </div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Overview</h2>
            <div class="stats-container fade-in">
                <div class="stat-card">
                    <i class="fas fa-calendar-check"></i>
                    <h3><?php echo $total_appointments; ?></h3>
                    <p>Booked Appointments</p>
                </div>
                <div class="stat-card">
                    <i class="fas fa-prescription-bottle"></i>
                    <h3><?php echo $total_prescriptions; ?></h3>
                    <p>Active Prescriptions</p>
                </div>
            </div>
        </div>

        <!-- Recent Appointments -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Recent Appointments</h2>
            <div class="table-container fade-in">
                <?php if (empty($recent_appointments)): ?>
                    <p>No recent appointments.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Doctor</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_appointments as $appt): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($appt['doctor_name']); ?></td>
                                    <td><?php echo date('F j, Y, g:i A', strtotime($appt['appointment_date'])); ?></td>
                                    <td><?php echo htmlspecialchars(ucfirst($appt['status'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Quick Actions</h2>
            <div class="actions fade-in">
                <a href="<?php echo BASE_URL; ?>patient/appointments.php" class="btn">Book Appointment</a>
                <a href="<?php echo BASE_URL; ?>patient/prescriptions.php" class="btn">View Prescriptions</a>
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