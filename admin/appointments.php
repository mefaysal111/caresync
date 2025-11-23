
<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

// Initialize logging
$log_file = __DIR__ . '/../logs/app.log';
if (!file_exists(dirname($log_file))) {
    mkdir(dirname($log_file), 0755, true);
}
function log_message($message) {
    global $log_file;
    error_log(date('Y-m-d H:i:s') . " [admin/appointments.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check if user is logged in and is admin
if (!is_logged_in() || $_SESSION['role'] !== 'admin') {
    log_message("Unauthorized access attempt, redirecting to index.php");
    header("Location: " . BASE_URL . "index.php");
    exit();
}

// Fetch appointments
$result = $conn->query("
    SELECT a.id, a.appointment_date, a.status, u1.username as patient_name, u2.username as doctor_name
    FROM appointments a
    LEFT JOIN users u1 ON a.patient_id = u1.id
    LEFT JOIN users u2 ON a.doctor_id = u2.id
    ORDER BY a.created_at DESC
");
if ($result === false) {
    log_message("Query failed: " . $conn->error);
    die("Query failed: " . $conn->error);
}
$appointments = $result->fetch_all(MYSQLI_ASSOC);
log_message("Fetched " . count($appointments) . " appointments");

// Update status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $appointment_id = (int)$_POST['appointment_id'];
    $new_status = $_POST['status'];
    if (in_array($new_status, ['pending', 'scheduled', 'completed', 'cancelled'])) {
        $stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE id = ?");
        if ($stmt === false) {
            log_message("Prepare failed for status update: " . $conn->error);
            die("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("si", $new_status, $appointment_id);
        if ($stmt->execute()) {
            log_message("Updated status for appointment ID $appointment_id to $new_status");
            header("Location: " . BASE_URL . "admin/appointments.php?success=Status updated");
        } else {
            log_message("Status update failed for appointment ID $appointment_id: " . $stmt->error);
        }
        $stmt->close();
    } else {
        log_message("Invalid status attempted for appointment ID $appointment_id: $new_status");
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Appointments - CareSync Clinic</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Inter', sans-serif;
            background-color: #F7F7F7;
            color: #333333;
            line-height: 1.6;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }
        .sidebar {
            width: 250px;
            background: linear-gradient(180deg, #2563EB, #1D4ED8);
            color: #FFFFFF;
            padding: 2rem;
            position: fixed;
            top: 0;
            left: 0;
            height: 100%;
            overflow-y: auto;
            transform: translateX(0);
            transition: transform 0.3s ease;
            z-index: 1000;
        }
        .sidebar.hidden {
            transform: translateX(-100%);
        }
        .sidebar h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 2rem;
        }
        .sidebar a {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #FFFFFF;
            text-decoration: none;
            font-size: 1rem;
            padding: 0.75rem;
            margin-bottom: 0.5rem;
            border-radius: 8px;
            transition: background-color 0.3s ease;
        }
        .sidebar a:hover {
            background-color: rgba(255, 255, 255, 0.2);
        }
        .sidebar-toggle {
            display: none;
            font-size: 1.5rem;
            color: #333333;
            cursor: pointer;
            position: fixed;
            top: 1rem;
            left: 1rem;
            z-index: 1001;
            background: #FFFFFF;
            padding: 0.5rem;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .main-content {
            margin-left: 250px;
            padding: 2rem;
            width: calc(100% - 250px);
            min-height: 100vh;
            transition: all 0.3s ease;
        }
        .main-content.full-width {
            margin-left: 0;
            width: 100%;
        }
        .card {
            background: #FFFFFF;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            padding: 2rem;
            margin-bottom: 2rem;
        }
        h1 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
        }
        .table-responsive {
            border-radius: 12px;
            overflow: hidden;
        }
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        th, td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid #E5E7EB;
        }
        th {
            background: #2563EB;
            color: #FFFFFF;
            font-weight: 600;
        }
        tr:last-child td {
            border-bottom: none;
        }
        .success {
            color: #16A34A;
            font-size: 0.9rem;
            text-align: center;
            margin-bottom: 1rem;
            background: #DCFCE7;
            padding: 0.75rem;
            border-radius: 8px;
        }
        select, button.btn-sm {
            font-size: 0.9rem;
            padding: 0.5rem;
            border-radius: 6px;
        }
        button.btn-sm {
            background-color: #2563EB;
            border: none;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        button.btn-sm:hover {
            background-color: #1D4ED8;
            transform: scale(1.05);
        }
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .sidebar-toggle {
                display: block;
            }
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            .main-content.sidebar-active {
                margin-left: 250px;
                width: calc(100% - 250px);
            }
            .container {
                padding: 1rem;
            }
            h1 {
                font-size: 1.5rem;
            }
            th, td {
                font-size: 0.85rem;
                padding: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Toggle -->
    <div class="sidebar-toggle" id="sidebar-toggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <h3>CareSync Admin</h3>
        <a href="<?php echo BASE_URL; ?>admin/dashboard.php">
            <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>
        <a href="<?php echo BASE_URL; ?>admin/appointments.php">
            <i class="fas fa-calendar-check"></i> Appointments
        </a>
        <a href="<?php echo BASE_URL; ?>logout.php">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <div class="container">
            <div class="card">
                <h1>Manage Appointments</h1>
                <?php if (isset($_GET['success'])): ?>
                    <div class="success"><?php echo htmlspecialchars($_GET['success']); ?></div>
                <?php endif; ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Patient</th>
                                <th>Doctor</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($appointments)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center;">No appointments available.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($appointments as $appt): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($appt['id']); ?></td>
                                        <td><?php echo htmlspecialchars($appt['patient_name'] ?? 'Unknown'); ?></td>
                                        <td><?php echo htmlspecialchars($appt['doctor_name'] ?? 'Unknown'); ?></td>
                                        <td><?php echo htmlspecialchars($appt['appointment_date']); ?></td>
                                        <td><?php echo htmlspecialchars($appt['status']); ?></td>
                                        <td>
                                            <form method="post" style="display: flex; gap: 0.5rem;">
                                                <input type="hidden" name="appointment_id" value="<?php echo $appt['id']; ?>">
                                                <select name="status">
                                                    <option value="pending" <?php echo $appt['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                    <option value="scheduled" <?php echo $appt['status'] === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                                    <option value="completed" <?php echo $appt['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                                    <option value="cancelled" <?php echo $appt['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                                </select>
                                                <button type="submit" name="update_status" class="btn btn-primary btn-sm">Update</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Sidebar toggle functionality
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const mainContent = document.getElementById('main-content');

        sidebarToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
            mainContent.classList.toggle('sidebar-active');
        });
    </script>
</body>
</html>
<?php log_message("Page rendering complete"); ?>
