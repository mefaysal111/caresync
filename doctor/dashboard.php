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
    error_log(date('Y-m-d H:i:s') . " [doctor/dashboard.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check session
if (!is_logged_in()) {
    log_message("Not logged in, redirecting to doctor/login.php");
    header("Location: " . BASE_URL . "doctor/login.php");
    exit();
}

$role = $_SESSION['role'] ?? 'unknown';
$user_id = $_SESSION['user_id'] ?? 0;
log_message("User ID: $user_id, Role: $role");

if ($role !== 'doctor') {
    log_message("Invalid role ($role), redirecting to index.php");
    header("Location: " . BASE_URL . "index.php");
    exit();
}

// Fetch doctor's full_name
$full_name_query = "SELECT full_name FROM users WHERE id = ? AND role = 'doctor'";
$stmt = $conn->prepare($full_name_query);
if ($stmt === false) {
    log_message("Prepare failed for full_name query: " . $conn->error);
    $user_full_name = 'Doctor';
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_full_name = $result->num_rows > 0 ? $result->fetch_assoc()['full_name'] : 'Doctor';
    $stmt->close();
    log_message("Fetched full_name: $user_full_name");
}


$availability_query = "SELECT COUNT(*) as count FROM doctor_availability WHERE doctor_id = ? AND status = 'available'";
$availability_stmt = $conn->prepare($availability_query);
$availability_count = 0;
if ($availability_stmt === false) {
    log_message("Prepare failed for availability query: " . $conn->error);
} else {
    $availability_stmt->bind_param("i", $user_id);
    $availability_stmt->execute();
    $availability_count = $availability_stmt->get_result()->fetch_assoc()['count'];
    $availability_stmt->close();
    log_message("Fetched $availability_count available slots");
}

$total_bookings_query = "SELECT COUNT(*) as count FROM appointments WHERE doctor_id = ?";
$total_bookings_stmt = $conn->prepare($total_bookings_query);
$total_bookings_count = 0;
if ($total_bookings_stmt === false) {
    log_message("Prepare failed for total bookings query: " . $conn->error);
} else {
    $total_bookings_stmt->bind_param("i", $user_id);
    $total_bookings_stmt->execute();
    $total_bookings_count = $total_bookings_stmt->get_result()->fetch_assoc()['count'];
    $total_bookings_stmt->close();
    log_message("Fetched $total_bookings_count total bookings");
    // Debug: Fetch all statuses
    $debug_total_query = "SELECT status, COUNT(*) as count FROM appointments WHERE doctor_id = ? GROUP BY status";
    $debug_total_stmt = $conn->prepare($debug_total_query);
    if ($debug_total_stmt) {
        $debug_total_stmt->bind_param("i", $user_id);
        $debug_total_stmt->execute();
        $debug_total_result = $debug_total_stmt->get_result();
        $status_counts = [];
        while ($row = $debug_total_result->fetch_assoc()) {
            $status_counts[$row['status']] = $row['count'];
        }
        log_message("Debug: Appointment status counts: " . json_encode($status_counts));
        $debug_total_stmt->close();
    }
}

// Fetch recent appointments
$recent_appointments_query = "
    SELECT a.appointment_date, a.status, u.full_name as patient_name
    FROM appointments a
    JOIN users u ON a.patient_id = u.id
    WHERE a.doctor_id = ?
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

// Fetch upcoming availability
$upcoming_availability_query = "
    SELECT available_time, recurrence_rule
    FROM doctor_availability
    WHERE doctor_id = ? AND status = 'available' AND (available_time > NOW() OR recurrence_rule IS NOT NULL)
    ORDER BY available_time ASC
    LIMIT 3";
$upcoming_availability_stmt = $conn->prepare($upcoming_availability_query);
$upcoming_slots = [];
if ($upcoming_availability_stmt === false) {
    log_message("Prepare failed for upcoming availability query: " . $conn->error);
} else {
    $upcoming_availability_stmt->bind_param("i", $user_id);
    $upcoming_availability_stmt->execute();
    $result = $upcoming_availability_stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        if ($row['recurrence_rule']) {
            $now = new DateTime();
            $end_date = (clone $now)->modify('+30 days');
            $recurring_slots = generate_recurring_slots($row['recurrence_rule'], $now->format('Y-m-d'), $end_date->format('Y-m-d'));
            foreach (array_slice($recurring_slots, 0, 3 - count($upcoming_slots)) as $slot_time) {
                if (new DateTime($slot_time) > $now) {
                    $upcoming_slots[] = ['time' => $slot_time];
                }
            }
        } else {
            $upcoming_slots[] = ['time' => $row['available_time']];
        }
    }
    $upcoming_availability_stmt->close();
    log_message("Fetched " . count($upcoming_slots) . " upcoming availability slots");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Dashboard - CareSync Clinic</title>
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
        <h3>CareSync Doctor</h3>
        <a href="<?php echo BASE_URL; ?>doctor/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="<?php echo BASE_URL; ?>doctor/prescriptions.php"><i class="fas fa-prescription-bottle"></i> Prescriptions</a>
        <a href="<?php echo BASE_URL; ?>doctor/availability.php"><i class="fas fa-clock"></i> Availability</a>
        <a href="<?php echo BASE_URL; ?>logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
    <div class="sidebar-toggle" id="sidebar-toggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header fade-in">
            <h1>Welcome, <?php echo htmlspecialchars($user_full_name); ?></h1>
            <p>Overview of your activities.</p>
        </div>

     

        <!-- Stats -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Overview</h2>
            <div class="stats-container fade-in">
                <div class="stat-card">
                    <i class="fas fa-clock"></i>
                    <h3><?php echo $availability_count; ?></h3>
                    <p>Available Slots</p>
                </div>
                <div class="stat-card">
                    <i class="fas fa-book-medical"></i>
                    <h3><?php echo $total_bookings_count; ?></h3>
                    <p>Total Bookings</p>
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
                                <th>Patient</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_appointments as $appt): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($appt['patient_name']); ?></td>
                                    <td><?php echo date('F j, Y, g:i A', strtotime($appt['appointment_date'])); ?></td>
                                    <td><?php echo htmlspecialchars(ucfirst($appt['status'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Upcoming Availability -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Upcoming Availability</h2>
            <div class="table-container fade-in">
                <?php if (empty($upcoming_slots)): ?>
                    <p>No upcoming availability slots.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcoming_slots as $slot): ?>
                                <tr>
                                    <td><?php echo date('F j, Y, g:i A', strtotime($slot['time'])); ?></td>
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
                <a href="<?php echo BASE_URL; ?>doctor/availability.php" class="btn">Add Availability</a>
                <a href="<?php echo BASE_URL; ?>doctor/prescriptions.php" class="btn">Manage Prescriptions</a>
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