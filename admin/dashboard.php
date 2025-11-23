<?php
session_start();
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';
use Razorpay\Api\Api;

// Initialize logging
$log_file = __DIR__ . '/../logs/app.log';
if (!file_exists(dirname($log_file))) {
    mkdir(dirname($log_file), 0755, true);
}
function log_message($message) {
    global $log_file;
    error_log(date('Y-m-d H:i:s') . " [admin/dashboard.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check session
if (!is_logged_in() || ($_SESSION['role'] ?? 'unknown') !== 'admin') {
    log_message("Not logged in or invalid role, redirecting to index.php");
    header("Location: " . BASE_URL . "/index.php");
    exit();
}

$role = $_SESSION['role'] ?? 'unknown';
$user_id = $_SESSION['user_id'] ?? 0;
log_message("User ID: $user_id, Role: $role");

// Fetch admin's full_name
$full_name_query = "SELECT full_name FROM users WHERE id = ? AND role = 'admin'";
$stmt = $conn->prepare($full_name_query);
if ($stmt === false) {
    log_message("Prepare failed for full_name query: " . $conn->error);
    $user_full_name = 'Admin';
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_full_name = $result->num_rows > 0 ? $result->fetch_assoc()['full_name'] : 'Admin';
    $stmt->close();
    log_message("Fetched full_name: $user_full_name");
}

// Razorpay API
$totalRevenue = 0;
$successfulPayments = 0;
$error = null;
try {
    $api = new Api($_ENV['RAZORPAY_KEY_ID'], $_ENV['RAZORPAY_KEY_SECRET']);
    $orders = $api->order->all(['count' => 10, 'from' => strtotime('-30 days')]);
    foreach ($orders['items'] as $order) {
        $totalRevenue += $order->amount / 100; // Convert paise to rupees
        if ($order->status === 'paid') {
            $successfulPayments++;
        }
    }
    log_message("Fetched Razorpay data: totalRevenue=₹$totalRevenue, successfulPayments=$successfulPayments");
} catch (Exception $e) {
    $error = 'Razorpay Error: ' . $e->getMessage();
    log_message("Razorpay error: " . $e->getMessage());
}

// Database stats
$total_users_query = "SELECT COUNT(*) as total FROM users WHERE is_active = TRUE";
$result = $conn->query($total_users_query);
if ($result === false) {
    log_message("Query failed for total_users: " . $conn->error);
    $total_users = 0;
} else {
    $total_users = $result->fetch_assoc()['total'];
    log_message("Fetched total_users: $total_users");
}

$total_doctors_query = "SELECT COUNT(*) as total FROM users WHERE role = 'doctor' AND is_active = TRUE";
$result = $conn->query($total_doctors_query);
if ($result === false) {
    log_message("Query failed for total_doctors: " . $conn->error);
    $total_doctors = 0;
} else {
    $total_doctors = $result->fetch_assoc()['total'];
    log_message("Fetched total_doctors: $total_doctors");
}

$total_patients_query = "SELECT COUNT(*) as total FROM users WHERE role = 'patient' AND is_active = TRUE";
$result = $conn->query($total_patients_query);
if ($result === false) {
    log_message("Query failed for total_patients: " . $conn->error);
    $total_patients = 0;
} else {
    $total_patients = $result->fetch_assoc()['total'];
    log_message("Fetched total_patients: $total_patients");
}

$total_appointments_query = "SELECT COUNT(*) as total FROM appointments WHERE status = 'pending'";
$result = $conn->query($total_appointments_query);
if ($result === false) {
    log_message("Query failed for total_appointments: " . $conn->error);
    $total_appointments = 0;
} else {
    $total_appointments = $result->fetch_assoc()['total'];
    log_message("Fetched total_appointments: $total_appointments");
    // Debug: Fetch status counts
    $debug_query = "SELECT status, COUNT(*) as count FROM appointments GROUP BY status";
    $debug_result = $conn->query($debug_query);
    if ($debug_result) {
        $status_counts = [];
        while ($row = $debug_result->fetch_assoc()) {
            $status_counts[$row['status']] = $row['count'];
        }
        log_message("Debug: Appointment status counts: " . json_encode($status_counts));
    }
}

$total_all_appointments_query = "SELECT COUNT(*) as total FROM appointments";
$result = $conn->query($total_all_appointments_query);
if ($result === false) {
    log_message("Query failed for total_all_appointments: " . $conn->error);
    $total_all_appointments = 0;
} else {
    $total_all_appointments = $result->fetch_assoc()['total'];
    log_message("Fetched total_all_appointments: $total_all_appointments");
}

$recent_appointments_query = "
    SELECT a.id, a.appointment_date, a.status, u1.full_name as patient_name, u2.full_name as doctor_name
    FROM appointments a
    LEFT JOIN users u1 ON a.patient_id = u1.id
    LEFT JOIN users u2 ON a.doctor_id = u2.id
    ORDER BY a.created_at DESC LIMIT 5";
$result = $conn->query($recent_appointments_query);
if ($result === false) {
    log_message("Query failed for recent_appointments: " . $conn->error);
    $appointments = [];
} else {
    $appointments = $result->fetch_all(MYSQLI_ASSOC);
    log_message("Fetched " . count($appointments) . " recent appointments");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - CareSync Clinic</title>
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
        <h3>CareSync Admin</h3>
        <a href="<?php echo BASE_URL; ?>admin/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="<?php echo BASE_URL; ?>admin/appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a>
        <!-- <a href="<?php echo BASE_URL; ?>admin/users.php"><i class="fas fa-users"></i> Users</a> -->
        <a href="<?php echo BASE_URL; ?>logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
    <div class="sidebar-toggle" id="sidebar-toggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header fade-in">
            <h1>Welcome, <?php echo htmlspecialchars($user_full_name); ?></h1>
            <p>Manage your clinic operations efficiently.</p>
        </div>

        <!-- Debug Information -->
        <?php if (isset($error)): ?>
            <div class="error fade-in"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if ($total_users === 0): ?>
            <div class="error fade-in">No active users found. Possible reasons: No users registered or incorrect database data.</div>
        <?php endif; ?>
        <?php if ($total_appointments === 0): ?>
            <div class="error fade-in">No pending appointments found. Possible reasons: No appointments booked or all are completed/cancelled.</div>
        <?php endif; ?>
        <?php if ($successfulPayments === 0): ?>
            <div class="error fade-in">No successful payments found in the last 30 days.</div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Overview</h2>
            <div class="stats-container fade-in">
                <div class="stat-card">
                    <i class="fas fa-users"></i>
                    <h3><?php echo $total_users; ?></h3>
                    <p>Total Users</p>
                </div>
                <div class="stat-card">
                    <i class="fas fa-user-md"></i>
                    <h3><?php echo $total_doctors; ?></h3>
                    <p>Active Doctors</p>
                </div>
                <div class="stat-card">
                    <i class="fas fa-user"></i>
                    <h3><?php echo $total_patients; ?></h3>
                    <p>Active Patients</p>
                </div>
                <div class="stat-card">
                    <i class="fas fa-calendar-check"></i>
                    <h3><?php echo $total_appointments; ?></h3>
                    <p>Booked Appointments</p>
                </div>
                <div class="stat-card">
                    <i class="fas fa-book-medical"></i>
                    <h3><?php echo $total_all_appointments; ?></h3>
                    <p>Total Appointments</p>
                </div>
                <div class="stat-card">
                    <i class="fas fa-rupee-sign"></i>
                    <h3>₹<?php echo number_format($totalRevenue, 2); ?></h3>
                    <p>Total Revenue</p>
                </div>
                <div class="stat-card">
                    <i class="fas fa-check-circle"></i>
                    <h3><?php echo $successfulPayments; ?></h3>
                    <p>Successful Payments</p>
                </div>
            </div>
        </div>

        <!-- Recent Appointments -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Recent Appointments</h2>
            <div class="table-container fade-in">
                <?php if (empty($appointments)): ?>
                    <p>No recent appointments.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Patient</th>
                                <th>Doctor</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $appt): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($appt['id']); ?></td>
                                    <td><?php echo htmlspecialchars($appt['patient_name'] ?? 'Unknown'); ?></td>
                                    <td><?php echo htmlspecialchars($appt['doctor_name'] ?? 'Unknown'); ?></td>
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
        <!-- <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Quick Actions</h2>
            <div class="actions fade-in">
                <a href="<?php echo BASE_URL; ?>admin/appointments.php" class="btn">View Appointments</a>
                <a href="<?php echo BASE_URL; ?>admin/users.php" class="btn">Manage Users</a>
            </div>
        </div>
    </div> -->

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