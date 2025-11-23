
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
    error_log(date('Y-m-d H:i:s') . " [lab_technician/reports.php] $message\n", 3, $log_file);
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

// Fetch patients
$patients_query = "SELECT id, full_name FROM users WHERE role = 'patient' AND is_active = TRUE";
$patients = $conn->query($patients_query);
if ($patients === false) {
    log_message("Database query failed (patients): " . $conn->error);
    $error = "Failed to load patient list. Please check the database connection or contact the administrator.";
    $patients = [];
} else {
    log_message("Fetched " . $patients->num_rows . " patients");
}

// Handle add report
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_report'])) {
    $patient_id = (int)$_POST['patient_id'];
    $appointment_id = !empty($_POST['appointment_id']) ? (int)$_POST['appointment_id'] : null;
    $report_name = sanitize_input($_POST['report_name']);
    $status = in_array($_POST['status'], ['Pending', 'Completed']) ? $_POST['status'] : 'Pending';

    // Handle file upload
    $file_path = null;
    if (isset($_FILES['report_file']) && $_FILES['report_file']['error'] == 0) {
        $upload_dir = '../assets/uploads/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        $file_name = time() . '_' . basename($_FILES['report_file']['name']);
        $target_file = $upload_dir . $file_name;
        $file_type = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
        if ($file_type == 'pdf' && $_FILES['report_file']['size'] <= 5000000) {
            if (move_uploaded_file($_FILES['report_file']['tmp_name'], $target_file)) {
                $file_path = $file_name;
            } else {
                $error = "Failed to upload file.";
                log_message("File upload failed: " . $_FILES['report_file']['error']);
            }
        } else {
            $error = "Only PDF files up to 5MB are allowed.";
        }
    }

    if (empty($patient_id) || empty($report_name)) {
        $error = "Patient and report name are required.";
        log_message("Add report failed: Missing required fields");
    } else {
        $stmt = $conn->prepare("INSERT INTO lab_reports (patient_id, appointment_id, lab_technician_id, report_name, status, file_path, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        if ($stmt === false) {
            $error = "Database error: Failed to prepare query.";
            log_message("Insert prepare failed: " . $conn->error);
        } else {
            $stmt->bind_param("iiisss", $patient_id, $appointment_id, $user_id, $report_name, $status, $file_path);
            if ($stmt->execute()) {
                $success = "Lab report added successfully!";
                log_message("Added lab report '$report_name' for patient_id: $patient_id, appointment_id: " . ($appointment_id ?? 'NULL'));
            } else {
                $error = "Failed to add lab report.";
                log_message("Insert failed: " . $stmt->error);
            }
            $stmt->close();
        }
    }
}

// Handle update status
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $report_id = (int)$_POST['report_id'];
    $status = in_array($_POST['status'], ['Pending', 'Completed']) ? $_POST['status'] : 'Pending';
    $stmt = $conn->prepare("UPDATE lab_reports SET status = ?, lab_technician_id = ? WHERE report_id = ? AND (lab_technician_id = ? OR lab_technician_id IS NULL)");
    if ($stmt === false) {
        $error = "Database error: Failed to prepare update query.";
        log_message("Update prepare failed for report_id: $report_id: " . $conn->error);
    } else {
        $stmt->bind_param("siii", $status, $user_id, $report_id, $user_id);
        if ($stmt->execute()) {
            $success = "Report status updated successfully!";
            log_message("Updated report_id: $report_id to status: $status");
        } else {
            $error = "Failed to update report status.";
            log_message("Update failed for report_id: $report_id: " . $stmt->error);
        }
        $stmt->close();
    }
}

// Handle assign report
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign_report'])) {
    $report_id = (int)$_POST['report_id'];
    $stmt = $conn->prepare("UPDATE lab_reports SET lab_technician_id = ? WHERE report_id = ? AND lab_technician_id IS NULL");
    if ($stmt === false) {
        $error = "Database error: Failed to prepare assign query.";
        log_message("Assign prepare failed for report_id: $report_id: " . $conn->error);
    } else {
        $stmt->bind_param("ii", $user_id, $report_id);
        if ($stmt->execute()) {
            $success = "Report assigned successfully!";
            log_message("Assigned report_id: $report_id to lab_technician_id: $user_id");
        } else {
            $error = "Failed to assign report.";
            log_message("Assign failed for report_id: $report_id: " . $stmt->error);
        }
        $stmt->close();
    }
}

// Fetch reports
$reports_query = "
    SELECT lr.report_id, lr.appointment_id, lr.report_name, lr.status, lr.file_path, lr.created_at, lr.lab_technician_id, u.full_name AS patient_name, lr.patient_id 
    FROM lab_reports lr 
    LEFT JOIN users u ON lr.patient_id = u.id 
    WHERE lr.lab_technician_id = ? OR lr.lab_technician_id IS NULL";
$stmt = $conn->prepare($reports_query);
if ($stmt === false) {
    log_message("Prepare failed for reports query: " . $conn->error);
    $reports = [];
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    log_message("Fetched " . count($reports) . " reports");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Reports - CareSync Clinic</title>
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
        .form-label { font-size: 0.9rem; color: #666; margin-bottom: 0.5rem; display: block; }
        .form-control, .form-select {
            width: 100%; padding: 0.5rem; border-radius: 8px; border: 1px solid #CCC; font-size: 0.9rem;
        }
        .form-control:focus, .form-select:focus { border-color: #2563EB; outline: none; }
        .btn {
            background-color: #2563EB; color: #FFFFFF; padding: 0.5rem 1rem; border-radius: 8px;
            text-decoration: none; font-size: 0.9rem; border: none; cursor: pointer;
            transition: background-color 0.3s ease;
        }
        .btn:hover { background-color: #1D4ED8; }
        .btn-sm { padding: 0.25rem 0.5rem; font-size: 0.8rem; }
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .alert-success { background-color: #D1FAE5; color: #065F46; }
        .alert-danger { background-color: #FEE2E2; color: #991B1B; }
        .table {
            width: 100%; border-collapse: collapse; font-size: 0.9rem;
        }
        .table th, .table td {
            padding: 0.75rem; text-align: left; border-bottom: 1px solid #E5E7EB;
        }
        .table th { background-color: #F9FAFB; font-weight: 600; }
        .text-muted { color: #666; }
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
        <h3>CareSync Lab Technician</h3>
        <a href="<?php echo BASE_URL; ?>lab_technician/dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="<?php echo BASE_URL; ?>lab_technician/reports.php"><i class="fas fa-file-medical"></i> Reports</a>
        <a href="<?php echo BASE_URL; ?>logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
    <div class="sidebar-toggle" id="sidebar-toggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header fade-in">
            <h1>Lab Reports</h1>
            <p>Manage and view lab reports for patients.</p>
        </div>

        <!-- Add Report Form -->
        <div class="section">
            <div class="card fade-in">
                <div class="card-body">
                    <h3>Add Lab Report</h3>
                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php elseif (isset($success)): ?>
                        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                    <?php endif; ?>
                    <?php if ($patients->num_rows == 0 && !isset($error)): ?>
                        <div class="alert alert-danger">No active patients found. Please contact the administrator.</div>
                    <?php else: ?>
                        <form method="POST" action="" enctype="multipart/form-data">
                            <div class="form-group">
                                <label for="patient_id" class="form-label">Select Patient</label>
                                <select class="form-select" id="patient_id" name="patient_id" required>
                                    <option value="">-- Choose Patient --</option>
                                    <?php while ($patient = $patients->fetch_assoc()): ?>
                                        <option value="<?php echo (int)$patient['id']; ?>">
                                            <?php echo htmlspecialchars($patient['full_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="appointment_id" class="form-label">Appointment (Optional)</label>
                                <select class="form-select" id="appointment_id" name="appointment_id">
                                    <option value="">-- Choose Appointment --</option>
                                    <?php
                                    $appt_query = "SELECT a.id, a.appointment_date, u.full_name AS patient_name 
                                                   FROM appointments a 
                                                   JOIN users u ON a.patient_id = u.id 
                                                   WHERE a.status IN ('pending', 'completed')";
                                    $appt_result = $conn->query($appt_query);
                                    if ($appt_result) {
                                        while ($appt = $appt_result->fetch_assoc()): ?>
                                            <option value="<?php echo $appt['id']; ?>">
                                                <?php echo htmlspecialchars($appt['patient_name'] . ' - ' . date('F j, Y, g:i A', strtotime($appt['appointment_date']))); ?>
                                            </option>
                                        <?php endwhile;
                                    } else {
                                        log_message("Appointment query failed: " . $conn->error);
                                    } ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="report_name" class="form-label">Report Name</label>
                                <input type="text" class="form-control" id="report_name" name="report_name" required>
                            </div>
                            <div class="form-group">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="Pending">Pending</option>
                                    <option value="Completed">Completed</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="report_file" class="form-label">Upload Report (PDF, max 5MB)</label>
                                <input type="file" class="form-control" id="report_file" name="report_file" accept=".pdf">
                            </div>
                            <button type="submit" class="btn" name="add_report">Add Report</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Lab Reports Table -->
        <div class="section">
            <div class="card fade-in">
                <div class="card-body">
                    <h3>Your Lab Reports</h3>
                    <?php if (empty($reports)): ?>
                        <p class="text-muted">No lab reports available.</p>
                    <?php else: ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Patient</th>
                                    <th>Appointment ID</th>
                                    <th>Report Name</th>
                                    <th>Status</th>
                                    <th>File</th>
                                    <th>Date</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports as $report): ?>
                                    <tr>
                                        <td>
                                            <?php
                                            if (isset($report['patient_id']) && isset($report['patient_name']) && $report['patient_id'] > 0) {
                                                echo '<a href="patient_details.php?patient_id=' . (int)$report['patient_id'] . '">' . htmlspecialchars($report['patient_name']) . '</a>';
                                            } else {
                                                log_message("Invalid patient data for report_id: " . ($report['report_id'] ?? 'unknown') . ", patient_id: " . ($report['patient_id'] ?? 'null'));
                                                echo 'Unknown Patient';
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($report['appointment_id'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($report['report_name'] ?? 'N/A'); ?></td>
                                        <td>
                                            <?php if ($report['lab_technician_id'] == $user_id): ?>
                                                <form method="POST" action="">
                                                    <input type="hidden" name="report_id" value="<?php echo (int)$report['report_id']; ?>">
                                                    <select name="status" onchange="this.form.submit()" class="form-select">
                                                        <option value="Pending" <?php echo ($report['status'] ?? '') == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                                        <option value="Completed" <?php echo ($report['status'] ?? '') == 'Completed' ? 'selected' : ''; ?>>Completed</option>
                                                    </select>
                                                    <input type="hidden" name="update_status" value="1">
                                                </form>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($report['status'] ?? 'Pending'); ?>
                                                <?php if (is_null($report['lab_technician_id'])): ?>
                                                    <form method="POST" action="" style="display: inline;">
                                                        <input type="hidden" name="report_id" value="<?php echo (int)$report['report_id']; ?>">
                                                        <button type="submit" name="assign_report" class="btn btn-sm">Assign to Me</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $report['file_path'] ? '<a href="../assets/uploads/' . htmlspecialchars($report['file_path']) . '" download>Download</a>' : 'No file'; ?></td>
                                        <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($report['created_at'] ?? 'now'))); ?></td>
                                        <td>
                                            <?php
                                            if (isset($report['patient_id']) && $report['patient_id'] > 0) {
                                                echo '<a href="patient_details.php?patient_id=' . (int)$report['patient_id'] . '" class="btn btn-sm">View Patient</a>';
                                            } else {
                                                echo '<span class="text-muted">No action</span>';
                                                log_message("Invalid patient_id for View Patient action, report_id: " . ($report['report_id'] ?? 'unknown') . ", patient_id: " . ($report['patient_id'] ?? 'null'));
                                            }
                                            ?>
                                        </td>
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
