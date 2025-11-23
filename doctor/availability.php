<?php
require_once '../includes/config.php';
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

if (!is_logged_in()) {
    header("Location: " . BASE_URL . "doctor/login.php");
    exit();
}

$role = $_SESSION['role'];
$user_id = $_SESSION['user_id'];

if ($role !== 'doctor' && $role !== 'admin') {
    header("Location: " . BASE_URL . "index.php");
    exit();
}


// Fetch doctor's availability (specific slots)
$availability_query = "
    SELECT id, available_time, status, recurrence_rule 
    FROM doctor_availability 
    WHERE doctor_id = ? 
    ORDER BY available_time ASC";
$stmt = $conn->prepare($availability_query);
if ($stmt === false) {
    error_log("Prepare failed for availability query: " . $conn->error);
    $availability = [];
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $availability = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Generate recurring slots for display (next 30 days)
$all_slots = [];
$now = new DateTime();
$end_date = (clone $now)->modify('+30 days');
foreach ($availability as $slot) {
    if ($slot['recurrence_rule']) {
        $recurring_slots = generate_recurring_slots($slot['recurrence_rule'], $now->format('Y-m-d'), $end_date->format('Y-m-d'));
        foreach ($recurring_slots as $time) {
            $all_slots[] = ['id' => $slot['id'], 'available_time' => $time, 'status' => $slot['status'], 'is_recurring' => true];
        }
    } elseif ($slot['available_time']) {
        $all_slots[] = ['id' => $slot['id'], 'available_time' => $slot['available_time'], 'status' => $slot['status'], 'is_recurring' => false];
    }
}
usort($all_slots, function($a, $b) {
    return strtotime($a['available_time']) <=> strtotime($b['available_time']);
});

// Handle adding specific availability
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_specific'])) {
    $available_time = sanitize_input($_POST['available_time']);
    
    if (empty($available_time)) {
        $error = "Please select a valid date and time.";
    } else {
        $selected_time = new DateTime($available_time);
        $now = new DateTime();
        if ($selected_time <= $now) {
            $error = "Selected time must be in the future.";
        } else {
            $insert_query = "INSERT INTO doctor_availability (doctor_id, available_time, status) VALUES (?, ?, 'available')";
            $insert_stmt = $conn->prepare($insert_query);
            if ($insert_stmt === false) {
                error_log("Insert prepare failed: " . $conn->error);
                $error = "Failed to add availability. Please try again.";
            } else {
                $insert_stmt->bind_param("is", $user_id, $available_time);
                $insert_stmt->execute();
                $insert_stmt->close();
                header("Location: " . BASE_URL . "doctor/availability.php");
                exit();
            }
        }
    }
}

// Handle adding recurring availability
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_recurring'])) {
    $days = isset($_POST['days']) ? implode(',', array_map('sanitize_input', $_POST['days'])) : '';
    $start_time = sanitize_input($_POST['start_time']);
    $end_time = sanitize_input($_POST['end_time']);
    $duration = (int)$_POST['duration'];
    
    if (empty($days) || empty($start_time) || empty($end_time) || !$duration) {
        $error = "Please fill all recurring schedule fields.";
    } else {
        $recurrence_rule = "$days;$start_time-$end_time;$duration";
        $insert_query = "INSERT INTO doctor_availability (doctor_id, recurrence_rule, status) VALUES (?, ?, 'available')";
        $insert_stmt = $conn->prepare($insert_query);
        if ($insert_stmt === false) {
            error_log("Insert prepare failed: " . $conn->error);
            $error = "Failed to add recurring availability. Please try again.";
        } else {
            $insert_stmt->bind_param("is", $user_id, $recurrence_rule);
            $insert_stmt->execute();
            $insert_stmt->close();
            header("Location: " . BASE_URL . "doctor/availability.php");
            exit();
        }
    }
}

// Handle deleting availability
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_availability'])) {
    $availability_id = (int)$_POST['availability_id'];
    
    $delete_query = "DELETE FROM doctor_availability WHERE id = ? AND doctor_id = ? AND status = 'available'";
    $delete_stmt = $conn->prepare($delete_query);
    if ($delete_stmt === false) {
        error_log("Delete prepare failed: " . $conn->error);
        $error = "Failed to delete availability. Please try again.";
    } else {
        $delete_stmt->bind_param("ii", $availability_id, $user_id);
        $delete_stmt->execute();
        $delete_stmt->close();
        header("Location: " . BASE_URL . "doctor/availability.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Availability - CareSync Clinic</title>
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
        .table-container {
            background: #FFFFFF; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 1.5rem; overflow-x: auto;
        }
        table {
            width: 100%; border-collapse: collapse; font-size: 0.9rem;
        }
        th, td {
            padding: 0.75rem; text-align: left; border-bottom: 1px solid #E5E7EB;
        }
        th { background-color: #F9FAFB; font-weight: 600; }
        .btn {
            display: inline-block; background-color: #2563EB; color: #FFFFFF;
            padding: 0.5rem 1rem; border-radius: 8px; text-decoration: none;
            font-size: 0.9rem; transition: background-color 0.3s ease;
        }
        .btn:hover { background-color: #1D4ED8; }
        .btn-danger {
            background-color: #DC2626;
        }
        .btn-danger:hover { background-color: #B91C1C; }
        input[type="datetime-local"], input[type="time"], select {
            padding: 0.5rem; border-radius: 8px; border: 1px solid #CCC; width: 100%; font-size: 0.9rem;
        }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; font-size: 0.9rem; color: #666; margin-bottom: 0.5rem; }
        .checkbox-group { display: flex; flex-wrap: wrap; gap: 1rem; }
        .checkbox-group label { display: flex; align-items: center; gap: 0.5rem; }
        .error { color: #DC2626; font-size: 0.9rem; margin-bottom: 1rem; }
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
            table { font-size: 0.8rem; }
            th, td { padding: 0.5rem; }
            .checkbox-group { flex-direction: column; }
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
            <h1>Manage Availability</h1>
            <p>Add or remove your available time slots.</p>
        </div>

        <!-- Add Specific Availability Form -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Add Specific Time Slot</h2>
            <div class="table-container fade-in">
                <?php if ($error): ?>
                    <p class="error"><?php echo htmlspecialchars($error); ?></p>
                <?php endif; ?>
                <form method="POST" action="">
                    <input type="hidden" name="add_specific" value="1">
                    <div class="form-group">
                        <label for="available_time">Select Date and Time</label>
                        <input type="datetime-local" name="available_time" id="available_time">
                    </div>
                    <button type="submit" class="btn">Add Specific Slot</button>
                </form>
            </div>
        </div>

        <!-- Add Recurring Availability Form -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Add Recurring Schedule</h2>
            <div class="table-container fade-in">
                <form method="POST" action="">
                    <input type="hidden" name="add_recurring" value="1">
                    <div class="form-group">
                        <label>Days of the Week</label>
                        <div class="checkbox-group">
                            <?php $weekdays = ['MON' => 'Monday', 'TUE' => 'Tuesday', 'WED' => 'Wednesday', 'THU' => 'Thursday', 'FRI' => 'Friday', 'SAT' => 'Saturday', 'SUN' => 'Sunday']; ?>
                            <?php foreach ($weekdays as $day => $label): ?>
                                <label><input type="checkbox" name="days[]" value="<?php echo $day; ?>"> <?php echo $label; ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="start_time">Start Time</label>
                        <input type="time" name="start_time" id="start_time" required>
                    </div>
                    <div class="form-group">
                        <label for="end_time">End Time</label>
                        <input type="time" name="end_time" id="end_time" required>
                    </div>
                    <div class="form-group">
                        <label for="duration">Slot Duration (minutes)</label>
                        <select name="duration" id="duration" required>
                            <option value="15">15 minutes</option>
                            <option value="30">30 minutes</option>
                            <option value="60">60 minutes</option>
                        </select>
                    </div>
                    <button type="submit" class="btn">Add Recurring Schedule</button>
                </form>
            </div>
        </div>

        <!-- Availability Table -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">My Availability</h2>
            <div class="table-container fade-in">
                <?php if (empty($all_slots)): ?>
                    <p style="font-size: 0.9rem; color: #666;">No availability slots added.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Date and Time</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($all_slots as $slot): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($slot['id']); ?></td>
                                    <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($slot['available_time']))); ?></td>
                                    <td><?php echo $slot['is_recurring'] ? 'Recurring' : 'Specific'; ?></td>
                                    <td><?php echo htmlspecialchars($slot['status']); ?></td>
                                    <td>
                                        <?php if ($slot['status'] === 'available'): ?>
                                            <form method="POST" action="">
                                                <input type="hidden" name="delete_availability" value="1">
                                                <input type="hidden" name="availability_id" value="<?php echo $slot['id']; ?>">
                                                <button type="submit" class="btn btn-danger">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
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