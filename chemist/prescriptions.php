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

// Fetch prescriptions assigned to the chemist
$prescriptions_query = "
    SELECT p.id, p.medication_details, p.created_at, p.status, u.full_name AS patient_name, d.full_name AS doctor_name
    FROM prescriptions p
    JOIN users u ON p.patient_id = u.id
    JOIN users d ON p.doctor_id = d.id
    WHERE p.chemist_id = ? AND p.status IN ('pending', 'dispensed', 'cancelled')";
$stmt = $conn->prepare($prescriptions_query);
if ($stmt === false) {
    error_log("Prepare failed for prescriptions query: " . $conn->error);
    $prescriptions = [];
} else {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $prescriptions = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Handle prescription status update
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $prescription_id = (int)$_POST['prescription_id'];
    $new_status = sanitize_input($_POST['status']);
    
    if (!in_array($new_status, ['dispensed', 'cancelled'])) {
        $error = "Invalid status selected.";
    } else {
        $update_query = "UPDATE prescriptions SET status = ? WHERE id = ? AND chemist_id = ?";
        $update_stmt = $conn->prepare($update_query);
        if ($update_stmt === false) {
            error_log("Update prepare failed: " . $conn->error);
            $error = "Failed to update prescription status. Please try again.";
        } else {
            $update_stmt->bind_param("sii", $new_status, $prescription_id, $user_id);
            $update_stmt->execute();
            $update_stmt->close();
            header("Location: " . BASE_URL . "chemist/prescriptions.php");
            exit();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Prescriptions - CareSync Clinic</title>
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
        select {
            padding: 0.5rem; border-radius: 8px; border: 1px solid #CCC; width: 100%; font-size: 0.9rem;
        }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; font-size: 0.9rem; color: #666; margin-bottom: 0.5rem; }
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
            <h1>My Prescriptions</h1>
            <p>Manage prescriptions assigned to you.</p>
        </div>

        <!-- Prescriptions Table -->
        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Prescriptions</h2>
            <div class="table-container fade-in">
                <?php if ($error): ?>
                    <p class="error"><?php echo htmlspecialchars($error); ?></p>
                <?php endif; ?>
                <?php if (empty($prescriptions)): ?>
                    <p style="font-size: 0.9rem; color: #666;">No prescriptions assigned.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Patient</th>
                                <th>Doctor</th>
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
                                    <td><?php echo htmlspecialchars($prescription['patient_name'] ?? 'Unknown'); ?></td>
                                    <td><?php echo htmlspecialchars($prescription['doctor_name'] ?? 'Unknown'); ?></td>
                                    <td><?php echo htmlspecialchars($prescription['medication_details']); ?></td>
                                    <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($prescription['created_at']))); ?></td>
                                    <td><?php echo htmlspecialchars($prescription['status']); ?></td>
                                    <td>
                                        <?php if ($prescription['status'] === 'pending'): ?>
                                            <form method="POST" action="">
                                                <input type="hidden" name="update_status" value="1">
                                                <input type="hidden" name="prescription_id" value="<?php echo $prescription['id']; ?>">
                                                <div class="form-group">
                                                    <select name="status" required>
                                                        <option value="dispensed">Mark as Dispensed</option>
                                                        <option value="cancelled">Cancel</option>
                                                    </select>
                                                </div>
                                                <button type="submit" class="btn">Update</button>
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