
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
    error_log(date('Y-m-d H:i:s') . " [doctor/prescriptions.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check session
if (!is_logged_in()) {
    log_message("Not logged in, redirecting to doctor/login.php");
    header("Location: " . BASE_URL . "/doctor/login.php");
    exit();
}

$role = $_SESSION['role'] ?? 'unknown';
$user_id = $_SESSION['user_id'] ?? 0;
log_message("User ID: $user_id, Role: $role");

if ($role !== 'doctor') {
    log_message("Invalid role ($role), redirecting to index.php");
    header("Location: " . BASE_URL . "/index.php");
    exit();
}

// Fetch pending appointments for the doctor
$pending_appointments_query = "
    SELECT a.id, a.appointment_date, u.full_name AS patient_name
    FROM appointments a
    JOIN users u ON a.patient_id = u.id
    WHERE a.doctor_id = ? AND a.status = 'pending'
    ORDER BY a.appointment_date ASC";
$stmt = $conn->prepare($pending_appointments_query);
if ($stmt === false) {
    log_message("Prepare failed for pending appointments query: " . $conn->error);
    $pending_appointments = [];
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $pending_appointments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    log_message("Fetched " . count($pending_appointments) . " pending appointments");
}

// Fetch chemists for the create form
$chemists_query = "SELECT id, full_name FROM users WHERE role = 'chemist' AND is_active = TRUE";
$chemists_result = $conn->query($chemists_query);
if ($chemists_result === false) {
    log_message("Query failed for chemists: " . $conn->error);
    $chemists = [];
} else {
    $chemists = $chemists_result->fetch_all(MYSQLI_ASSOC);
    log_message("Fetched " . count($chemists) . " chemists");
}

// Fetch prescriptions for the doctor
$prescriptions_query = "
    SELECT p.id, p.appointment_id, p.medication_details, p.created_at, p.status, 
           u1.full_name AS patient_name, u2.full_name AS chemist_name, a.appointment_date
    FROM prescriptions p
    LEFT JOIN users u1 ON p.patient_id = u1.id
    LEFT JOIN users u2 ON p.chemist_id = u2.id
    LEFT JOIN appointments a ON p.appointment_id = a.id
    WHERE p.doctor_id = ? AND p.status IN ('pending', 'dispensed', 'cancelled')";
$stmt = $conn->prepare($prescriptions_query);
if ($stmt === false) {
    log_message("Prepare failed for prescriptions query: " . $conn->error);
    $prescriptions = [];
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $prescriptions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    log_message("Fetched " . count($prescriptions) . " prescriptions");
}

// Fetch lab reports for the doctor's patients
$lab_reports_query = "
    SELECT lr.report_id, lr.appointment_id, lr.report_name, lr.status, lr.file_path, lr.created_at, 
           u.full_name AS patient_name, lr.patient_id
    FROM lab_reports lr
    JOIN appointments a ON lr.appointment_id = a.id
    JOIN users u ON lr.patient_id = u.id
    WHERE a.doctor_id = ?";
$stmt = $conn->prepare($lab_reports_query);
if ($stmt === false) {
    log_message("Prepare failed for lab reports query: " . $conn->error);
    $lab_reports = [];
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $lab_reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    log_message("Fetched " . count($lab_reports) . " lab reports");
}

// Handle create prescription
$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_prescription'])) {
    $appointment_id = (int)$_POST['appointment_id'];
    $chemist_id = !empty($_POST['chemist_id']) ? (int)$_POST['chemist_id'] : null;
    $medication_details = sanitize_input($_POST['medication_details']);
    $request_report = isset($_POST['request_report']) && $_POST['request_report'] === '1';
    $report_name = $request_report ? sanitize_input($_POST['report_name']) : null;

    if (empty($appointment_id) || empty($medication_details)) {
        $error = "Appointment and medication details are required.";
        log_message("Create prescription failed: Missing required fields");
    } elseif ($request_report && empty($report_name)) {
        $error = "Report name is required when requesting a lab report.";
        log_message("Create prescription failed: Missing report name");
    } else {
        $conn->begin_transaction();
        try {
            // Fetch patient_id from appointment
            $patient_query = "SELECT patient_id FROM appointments WHERE id = ? AND doctor_id = ? AND status = 'pending'";
            $patient_stmt = $conn->prepare($patient_query);
            if ($patient_stmt === false) {
                throw new Exception("Prepare failed for patient query: " . $conn->error);
            }
            $patient_stmt->bind_param("ii", $appointment_id, $user_id);
            $patient_stmt->execute();
            $patient_result = $patient_stmt->get_result();
            if ($patient_result->num_rows === 0) {
                throw new Exception("Invalid or non-pending appointment ID.");
            }
            $patient_id = $patient_result->fetch_assoc()['patient_id'];
            $patient_stmt->close();
            log_message("Fetched patient_id: $patient_id for appointment_id: $appointment_id");

            // Insert prescription
            $insert_query = "INSERT INTO prescriptions (patient_id, doctor_id, appointment_id, chemist_id, medication_details, status, created_at) VALUES (?, ?, ?, ?, ?, 'pending', NOW())";
            $insert_stmt = $conn->prepare($insert_query);
            if ($insert_stmt === false) {
                throw new Exception("Insert prepare failed for prescription: " . $conn->error);
            }
            $insert_stmt->bind_param("iiiss", $patient_id, $user_id, $appointment_id, $chemist_id, $medication_details);
            $insert_stmt->execute();
            $insert_stmt->close();
            log_message("Inserted prescription for appointment_id: $appointment_id");

            // Insert lab report if requested
            if ($request_report) {
                $report_status = 'Pending';
                $insert_report_query = "INSERT INTO lab_reports (patient_id, appointment_id, report_name, status, created_at) VALUES (?, ?, ?, ?, NOW())";
                $report_stmt = $conn->prepare($insert_report_query);
                if ($report_stmt === false) {
                    throw new Exception("Insert prepare failed for lab report: " . $conn->error);
                }
                $report_stmt->bind_param("iiss", $patient_id, $appointment_id, $report_name, $report_status);
                $report_stmt->execute();
                $report_stmt->close();
                log_message("Inserted lab report '$report_name' for appointment_id: $appointment_id");
            }

            // Update appointment status to 'completed'
            $update_query = "UPDATE appointments SET status = 'completed' WHERE id = ? AND doctor_id = ?";
            $update_stmt = $conn->prepare($update_query);
            if ($update_stmt === false) {
                throw new Exception("Update prepare failed for appointment: " . $conn->error);
            }
            $update_stmt->bind_param("ii", $appointment_id, $user_id);
            $update_stmt->execute();
            $update_stmt->close();
            log_message("Updated appointment_id: $appointment_id to status 'completed'");

            $conn->commit();
            $success = "Prescription created" . ($request_report ? " and lab report requested" : "") . ". Appointment marked as completed.";
            log_message("Prescription created successfully for appointment_id: $appointment_id" . ($request_report ? ", lab report requested: $report_name" : ""));
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to create prescription: " . $e->getMessage();
            log_message("Create prescription failed: " . $e->getMessage());
        }
    }
}

// Handle prescription status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['prescription_id']) && isset($_POST['status'])) {
    $prescription_id = (int)$_POST['prescription_id'];
    $status = in_array($_POST['status'], ['pending', 'dispensed', 'cancelled']) ? $_POST['status'] : 'pending';
    
    $update_query = "UPDATE prescriptions SET status = ? WHERE id = ? AND doctor_id = ?";
    $update_stmt = $conn->prepare($update_query);
    if ($update_stmt === false) {
        log_message("Update prepare failed for prescription_id: $prescription_id: " . $conn->error);
    } else {
        $update_stmt->bind_param("sii", $status, $prescription_id, $user_id);
        $update_stmt->execute();
        $update_stmt->close();
        log_message("Updated prescription_id: $prescription_id to status: $status");
        header("Location: " . BASE_URL . "/doctor/prescriptions.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prescriptions - CareSync Clinic</title>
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
        td form { display: inline-block; }
        .btn {
            display: inline-block; background-color: #2563EB; color: #FFFFFF;
            padding: 0.5rem 1rem; border-radius: 8px; text-decoration: none;
            font-size: 0.9rem; transition: background-color 0.3s ease;
        }
        .btn:hover { background-color: #1D4ED8; }
        select, input, textarea {
            padding: 0.5rem; border-radius: 8px; border: 1px solid #CCC; width: 100%; font-size: 0.9rem;
        }
        textarea { resize: vertical; min-height: 100px; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; font-size: 0.9rem; color: #666; margin-bottom: 0.5rem; }
        .checkbox-group { display: flex; align-items: center; margin-bottom: 1rem; }
        .checkbox-group input { width: auto; margin-right: 0.5rem; }
        .error { color: #DC2626; font-size: 0.9rem; margin-bottom: 1rem; }
        .success { color: #16A34A; font-size: 0.9rem; margin-bottom: 1rem; }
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
            table { font-size: 0.8rem; }
            th, td { padding: 0.5rem; }
        }
    </style>
    <script>
        // Toggle report name field visibility
        function toggleReportField() {
            const checkbox = document.getElementById('request_report');
            const reportField = document.getElementById('report_name_group');
            reportField.style.display = checkbox.checked ? 'block' : 'none';
        }
    </script>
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
            <h1>Prescriptions & Lab Reports</h1>
            <p>Create and manage prescriptions and view lab reports for your patients.</p>
        </div>

        <!-- Create Prescription Form -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Create New Prescription</h2>
            <div class="table-container fade-in">
                <?php if ($error): ?>
                    <p class="error"><?php echo htmlspecialchars($error); ?></p>
                <?php endif; ?>
                <?php if ($success): ?>
                    <p class="success"><?php echo htmlspecialchars($success); ?></p>
                <?php endif; ?>
                <?php if (empty($pending_appointments)): ?>
                    <p class="error">No pending appointments available. Please wait for patients to book appointments.</p>
                <?php else: ?>
                    <form method="POST" action="">
                        <input type="hidden" name="create_prescription" value="1">
                        <div class="form-group">
                            <label for="appointment_id">Pending Appointment</label>
                            <select name="appointment_id" id="appointment_id" required>
                                <option value="">Select Appointment</option>
                                <?php foreach ($pending_appointments as $appt): ?>
                                    <option value="<?php echo $appt['id']; ?>">
                                        <?php echo htmlspecialchars($appt['patient_name'] . ' - ' . date('F j, Y, g:i A', strtotime($appt['appointment_date']))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="chemist_id">Chemist (Optional)</label>
                            <select name="chemist_id" id="chemist_id">
                                <option value="">Select Chemist</option>
                                <?php foreach ($chemists as $chemist): ?>
                                    <option value="<?php echo $chemist['id']; ?>"><?php echo htmlspecialchars($chemist['full_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="medication_details">Medication Details</label>
                            <textarea name="medication_details" id="medication_details" required></textarea>
                        </div>
                        <div class="checkbox-group">
                            <input type="checkbox" id="request_report" name="request_report" value="1" onclick="toggleReportField()">
                            <label for="request_report">Request Lab Report</label>
                        </div>
                        <div class="form-group" id="report_name_group" style="display: none;">
                            <label for="report_name">Lab Report Name</label>
                            <input type="text" name="report_name" id="report_name" placeholder="e.g., Blood Test">
                        </div>
                        <button type="submit" class="btn">Create Prescription</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Prescriptions Table -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Prescription List</h2>
            <div class="table-container fade-in">
                <?php if (empty($prescriptions)): ?>
                    <p class="text-muted">No prescriptions available.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Appointment ID</th>
                                <th>Patient</th>
                                <th>Appointment Date</th>
                                <th>Chemist</th>
                                <th>Medication Details</th>
                                <th>Created At</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($prescriptions as $prescription): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($prescription['id']); ?></td>
                                    <td><?php echo htmlspecialchars($prescription['appointment_id'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($prescription['patient_name'] ?? 'Unknown'); ?></td>
                                    <td><?php echo $prescription['appointment_date'] ? date('F j, Y, g:i A', strtotime($prescription['appointment_date'])) : 'N/A'; ?></td>
                                    <td><?php echo htmlspecialchars($prescription['chemist_name'] ?? 'Not Assigned'); ?></td>
                                    <td><?php echo htmlspecialchars($prescription['medication_details']); ?></td>
                                    <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($prescription['created_at']))); ?></td>
                                    <td><?php echo htmlspecialchars(ucfirst($prescription['status'])); ?></td>
                                    <td>
                                        <form method="POST" action="">
                                            <input type="hidden" name="prescription_id" value="<?php echo $prescription['id']; ?>">
                                            <select name="status" onchange="this.form.submit()">
                                                <option value="pending" <?php echo $prescription['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                <option value="dispensed" <?php echo $prescription['status'] === 'dispensed' ? 'selected' : ''; ?>>Dispensed</option>
                                                <option value="cancelled" <?php echo $prescription['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                            </select>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Lab Reports Table -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Lab Reports</h2>
            <div class="table-container fade-in">
                <?php if (empty($lab_reports)): ?>
                    <p class="text-muted">No lab reports available.</p>
                <?php else: ?>
                    <table>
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
                            <?php foreach ($lab_reports as $report): ?>
                                <tr>
                                    <td>
                                        <?php echo $report['patient_id'] > 0 ? 
                                            '<a href="../lab_technician/patient_details.php?patient_id=' . (int)$report['patient_id'] . '">' . htmlspecialchars($report['patient_name'] ?? 'Unknown') . '</a>' : 
                                            'Unknown'; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($report['appointment_id'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($report['report_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($report['status'] ?? 'Pending'); ?></td>
                                    <td>
                                        <?php echo $report['file_path'] ? 
                                            '<a href="' . BASE_URL . 'assets/uploads/' . htmlspecialchars($report['file_path']) . '" download class="btn">Download</a>' : 
                                            'No file'; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($report['created_at'] ?? 'now'))); ?></td>
                                    <td>
                                        <?php echo $report['patient_id'] > 0 ? 
                                            '<a href="../lab_technician/patient_details.php?patient_id=' . (int)$report['patient_id'] . '" class="btn">View Patient</a>' : 
                                            '<span class="text-muted">No action</span>'; ?>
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
<?php log_message("Page rendering complete"); ?>
