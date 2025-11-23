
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
    error_log(date('Y-m-d H:i:s') . " [lab_technician/patient_details.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check session
if (!is_logged_in() || !in_array($_SESSION['role'], ['doctor', 'lab_technician'])) {
    log_message("Not logged in or invalid role, redirecting to index.php");
    redirect(BASE_URL . '/index.php');
}

$patient_id = (int)($_GET['patient_id'] ?? 0);
$role = $_SESSION['role'] ?? 'unknown';
log_message("Fetching details for patient_id: $patient_id, role: $role");

$stmt = $conn->prepare("SELECT full_name, email FROM users WHERE id = ? AND role = 'patient'");
if ($stmt === false) {
    log_message("Prepare failed for patient query: " . $conn->error);
    die("Database error: Failed to prepare query. Check logs for details.");
}
$stmt->bind_param("i", $patient_id);
if (!$stmt->execute()) {
    log_message("Execute failed for patient_id: $patient_id: " . $stmt->error);
    die("Database error: Failed to execute query.");
}
$patient = $stmt->get_result()->fetch_assoc();
$stmt->close();
log_message($patient ? "Fetched patient details for patient_id: $patient_id" : "No patient found for patient_id: $patient_id");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Details - CareSync Clinic</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background-color: #F7F7F7; color: #333333; }
        .container { padding: 2rem; max-width: 800px; margin: 0 auto; }
        .header {
            background: linear-gradient(90deg, #2563EB, #60A5FA); color: #FFFFFF;
            padding: 2rem; border-radius: 12px; margin-bottom: 2rem; text-align: center;
        }
        .header h1 { font-size: 2rem; font-weight: 700; }
        .card {
            background: #FFFFFF; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 1.5rem; margin-bottom: 2rem;
        }
        .card p { font-size: 1rem; margin-bottom: 1rem; }
        .btn {
            background-color: #2563EB; color: #FFFFFF; padding: 0.5rem 1rem; border-radius: 8px;
            text-decoration: none; font-size: 0.9rem; display: inline-block;
        }
        .btn:hover { background-color: #1D4ED8; }
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; background-color: #FEE2E2; color: #991B1B; }
        .fade-in {
            opacity: 0; transform: translateY(20px); animation: fadeIn 0.8s ease forwards;
        }
        @keyframes fadeIn { to { opacity: 1; transform: translateY(0); } }
        @media (max-width: 768px) {
            .container { padding: 1rem; }
            .header h1 { font-size: 1.5rem; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header fade-in">
            <h1>Patient Details</h1>
        </div>
        <div class="card fade-in">
            <?php if ($patient): ?>
                <p><strong>Name:</strong> <?php echo htmlspecialchars($patient['full_name']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($patient['email']); ?></p>
            <?php else: ?>
                <div class="alert">Patient not found.</div>
            <?php endif; ?>
            <a href="<?php echo $role === 'doctor' ? BASE_URL . '/doctor/dashboard.php' : BASE_URL . '/lab_technician/reports.php'; ?>" class="btn">Back</a>
        </div>
    </div>
</body>
</html>
<?php log_message("Page rendering complete"); ?>