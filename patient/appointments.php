<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../vendor/autoload.php';
use Razorpay\Api\Api;


if (!is_logged_in() || $_SESSION['role'] !== 'patient') {
    header("Location: " . BASE_URL . "/patient/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$error = '';
$razorpay_order_id = '';

// Fetch patient's full_name and email
$result = $conn->query("SELECT full_name, email FROM users WHERE id = $user_id AND role = 'patient'");
if ($result === false) {
    die("Query failed: " . $conn->error);
}
$patient_data = $result->fetch_assoc();
$user_full_name = $patient_data['full_name'] ?? 'Patient';
$patient_email = $patient_data['email'] ?? 'patient@example.com';

// Fetch active doctors
$result = $conn->query("SELECT id, full_name FROM users WHERE role = 'doctor' AND is_active = TRUE ORDER BY full_name");
if ($result === false) {
    die("Query failed: " . $conn->error);
}
$doctors = $result->fetch_all(MYSQLI_ASSOC);

// Fetch available time slots for selected doctor
$available_slots = [];
$selected_doctor_id = isset($_GET['doctor_id']) ? (int)$_GET['doctor_id'] : 0;
if ($selected_doctor_id) {
    $stmt = $conn->prepare("SELECT id, available_time, recurrence_rule FROM doctor_availability WHERE doctor_id = ? AND status = 'available'");
    if ($stmt === false) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("i", $selected_doctor_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $raw_slots = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $now = new DateTime();
    $end_date = (clone $now)->modify('+30 days');
    foreach ($raw_slots as $slot) {
        if ($slot['recurrence_rule']) {
            $recurring_slots = generate_recurring_slots($slot['recurrence_rule'], $now->format('Y-m-d'), $end_date->format('Y-m-d'));
            foreach ($recurring_slots as $time) {
                if (new DateTime($time) > $now) {
                    $available_slots[] = ['id' => $slot['id'], 'available_time' => $time, 'is_recurring' => true];
                }
            }
        } elseif ($slot['available_time'] && new DateTime($slot['available_time']) > $now) {
            $available_slots[] = ['id' => $slot['id'], 'available_time' => $slot['available_time'], 'is_recurring' => false];
        }
    }
    usort($available_slots, function($a, $b) {
        return strtotime($a['available_time']) <=> strtotime($b['available_time']);
    });
}

// Fetch patient's booked appointments
$stmt = $conn->prepare("
    SELECT a.id, a.appointment_date, a.status, u.full_name AS doctor_name
    FROM appointments a
    JOIN users u ON a.doctor_id = u.id
    WHERE a.patient_id = ? AND a.status IN ('scheduled', 'completed', 'cancelled')
");
if ($stmt === false) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$appointments = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Handle Razorpay order creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_order'])) {
    $availability_id = (int)$_POST['availability_id'];
    $doctor_id = (int)$_POST['doctor_id'];
    $appointment_date = $_POST['appointment_date'];
    
    if (empty($availability_id) || empty($doctor_id) || empty($appointment_date)) {
        $error = "Please select a valid slot.";
    } else {
        // Verify doctor
        $stmt = $conn->prepare("SELECT id, email, full_name FROM users WHERE id = ? AND role = 'doctor' AND is_active = TRUE");
        if ($stmt === false) {
            $error = "Failed to verify doctor.";
        } else {
            $stmt->bind_param("i", $doctor_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 0) {
                $error = "Selected doctor is not available.";
            } else {
                $doctor_data = $result->fetch_assoc();
                $doctor_email = $doctor_data['email'] ?? 'doctor@example.com';
                $doctor_full_name = $doctor_data['full_name'];
                $stmt->close();
                
                // Verify slot
                $stmt = $conn->prepare("SELECT available_time, recurrence_rule FROM doctor_availability WHERE id = ? AND status = 'available'");
                if ($stmt === false) {
                    $error = "Failed to verify slot.";
                } else {
                    $stmt->bind_param("i", $availability_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($result->num_rows === 0) {
                        $error = "Selected slot is no longer available.";
                    } else {
                        $slot = $result->fetch_assoc();
                        $stmt->close();
                        
                        $selected_time = new DateTime($appointment_date);
                        $now = new DateTime();
                        if ($selected_time <= $now) {
                            $error = "Selected time must be in the future.";
                        } else {
                            // Check for duplicate appointment
                            $stmt = $conn->prepare("SELECT id FROM appointments WHERE doctor_id = ? AND appointment_date = ? AND status = 'scheduled'");
                            if ($stmt === false) {
                                $error = "Failed to verify appointment availability.";
                            } else {
                                $stmt->bind_param("is", $doctor_id, $appointment_date);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                if ($result->num_rows > 0) {
                                    $error = "This slot is already booked.";
                                } else {
                                    $stmt->close();
                                    
                                    if ($slot['recurrence_rule']) {
                                        $recurring_slots = generate_recurring_slots($slot['recurrence_rule'], $now->format('Y-m-d'), (clone $now)->modify('+30 days')->format('Y-m-d'));
                                        if (!in_array($appointment_date, $recurring_slots)) {
                                            $error = "Selected time does not match the schedule.";
                                        }
                                    } elseif ($slot['available_time'] !== $appointment_date) {
                                        $error = "Selected time does not match the slot.";
                                    }
                                    
                                    if (!$error) {
                                        // Create Razorpay order
                                        try {
                                            $api = new Api($_ENV['RAZORPAY_KEY_ID'], $_ENV['RAZORPAY_KEY_SECRET']);
                                            $order_data = [
                                                'amount' => 50000, 
                                                'currency' => 'INR',
                                                'receipt' => 'appt_' . time(),
                                                'payment_capture' => 1
                                            ];
                                            $order = $api->order->create($order_data);
                                            $razorpay_order_id = $order->id;
                                            $_SESSION['booking_data'] = [
                                                'availability_id' => $availability_id,
                                                'doctor_id' => $doctor_id,
                                                'appointment_date' => $appointment_date,
                                                'patient_email' => $patient_email,
                                                'doctor_email' => $doctor_email,
                                                'doctor_full_name' => $doctor_full_name,
                                                'razorpay_order_id' => $razorpay_order_id
                                            ];
                                        } catch (Exception $e) {
                                            $error = "Failed to create payment order: " . $e->getMessage();
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    // Output JSON response for JavaScript
    header('Content-Type: application/json');
    echo json_encode(['error' => $error, 'order_id' => $razorpay_order_id]);
    exit();
}

// Handle Razorpay payment verification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['razorpay_payment_id'])) {
    error_log("Payment verification reached for order: " . $_POST['razorpay_order_id']);
    $razorpay_payment_id = $_POST['razorpay_payment_id'];
    $razorpay_order_id = $_POST['razorpay_order_id'];
    $razorpay_signature = $_POST['razorpay_signature'];
    $booking_data = $_SESSION['booking_data'] ?? [];
    
    if (empty($booking_data)) {
        $error = "Booking session expired.";
        error_log("Error: Booking session expired for order: $razorpay_order_id");
    } else {
        try {
            $api = new Api($_ENV['RAZORPAY_KEY_ID'], $_ENV['RAZORPAY_KEY_SECRET']);
            $api->utility->verifyPaymentSignature([
                'razorpay_order_id' => $razorpay_order_id,
                'razorpay_payment_id' => $razorpay_payment_id,
                'razorpay_signature' => $razorpay_signature
            ]);
            error_log("Payment verified successfully for order: $razorpay_order_id");
            
            $availability_id = $booking_data['availability_id'];
            $doctor_id = $booking_data['doctor_id'];
            $appointment_date = $booking_data['appointment_date'];
            $patient_email = $booking_data['patient_email'];
            $doctor_email = $booking_data['doctor_email'];
            $doctor_full_name = $booking_data['doctor_full_name'];
            
            $conn->begin_transaction();
            try {
                // Verify slot with lock
                $stmt = $conn->prepare("SELECT available_time, recurrence_rule FROM doctor_availability WHERE id = ? AND status = 'available' FOR UPDATE");
                if ($stmt === false) {
                    throw new Exception("Slot check failed: " . $conn->error);
                }
                $stmt->bind_param("i", $availability_id);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result->num_rows === 0) {
                    throw new Exception("Slot no longer available.");
                }
                $slot = $result->fetch_assoc();
                $stmt->close();
                
                // Insert appointment
                $stmt = $conn->prepare("INSERT INTO appointments (patient_id, doctor_id, availability_id, appointment_date, status) VALUES (?, ?, ?, ?, 'pending')");
                if ($stmt === false) {
                    throw new Exception("Insert appointment failed: " . $conn->error);
                }
                $stmt->bind_param("iiis", $user_id, $doctor_id, $availability_id, $appointment_date);
                $stmt->execute();
                $appointment_id = $conn->insert_id;
                $stmt->close();
                error_log("Appointment inserted: ID $appointment_id for order: $razorpay_order_id");
                
                // Insert payment into payments table
                $stmt = $conn->prepare("INSERT INTO payments (appointment_id, razorpay_order_id, amount, status) VALUES (?, ?, ?, ?)");
                if ($stmt === false) {
                    throw new Exception("Insert payment failed: " . $conn->error);
                }
                $amount = 500; // ₹5 in paise
                $status = 'captured';
                $stmt->bind_param("isis", $appointment_id, $razorpay_order_id, $amount, $status);
                $stmt->execute();
                $stmt->close();
                error_log("Payment inserted for appointment ID: $appointment_id, order: $razorpay_order_id");
                
                // Update slot status (non-recurring only)
                if (!$slot['recurrence_rule']) {
                    $stmt = $conn->prepare("UPDATE doctor_availability SET status = 'booked' WHERE id = ?");
                    if ($stmt === false) {
                        throw new Exception("Update slot failed: " . $conn->error);
                    }
                    $stmt->bind_param("i", $availability_id);
                    $stmt->execute();
                    $stmt->close();
                    error_log("Slot status updated to booked for availability ID: $availability_id");
                }
                
                $conn->commit();
                error_log("Transaction committed for order: $razorpay_order_id");
                unset($_SESSION['booking_data']);
                header("Location: " . BASE_URL . "/patient/appointments.php?doctor_id=$doctor_id&success=Appointment booked successfully!");
                exit();
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Failed to book appointment: " . $e->getMessage();
                error_log("Transaction rolled back for order: $razorpay_order_id, error: " . $e->getMessage());
            }
        } catch (Exception $e) {
            $error = "Payment verification failed: " . $e->getMessage();
            error_log("Payment verification failed for order: $razorpay_order_id, error: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Appointments - CareSync Clinic</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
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
        .success { color: #2ECC71; font-size: 0.9rem; margin-bottom: 1rem; }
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

    <div class="main-content">
        <div class="header fade-in">
            <h1>Welcome, <?php echo htmlspecialchars($user_full_name); ?> - My Appointments</h1>
            <p>Book and manage your appointments.</p>
        </div>

        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">Book an Appointment</h2>
            <div class="table-container fade-in">
                <?php if ($error): ?>
                    <p class="error"><?php echo htmlspecialchars($error); ?></p>
                <?php endif; ?>
                <?php if (isset($_GET['success'])): ?>
                    <p class="success"><?php echo htmlspecialchars($_GET['success']); ?></p>
                <?php endif; ?>
                <form method="GET" action="">
                    <div class="form-group">
                        <label for="doctor_id">Select Doctor</label>
                        <select name="doctor_id" id="doctor_id" onchange="this.form.submit()">
                            <option value="">Select a Doctor</option>
                            <?php foreach ($doctors as $doctor): ?>
                                <option value="<?php echo $doctor['id']; ?>" <?php echo $selected_doctor_id == $doctor['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($doctor['full_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
                <?php if ($selected_doctor_id): ?>
                    <?php if (empty($available_slots)): ?>
                        <p style="font-size: 0.9rem; color: #666;">No available time slots for this doctor.</p>
                    <?php else: ?>
                        <form method="POST" action="" id="booking-form">
                            <input type="hidden" name="create_order" value="1">
                            <input type="hidden" name="doctor_id" value="<?php echo $selected_doctor_id; ?>">
                            <div class="form-group">
                                <label for="availability_id">Select Available Time Slot</label>
                                <select name="availability_id" id="availability_id" required>
                                    <option value="">Select a Time Slot</option>
                                    <?php foreach ($available_slots as $slot): ?>
                                        <option value="<?php echo $slot['id']; ?>" data-time="<?php echo $slot['available_time']; ?>">
                                            <?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($slot['available_time']))); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="hidden" name="appointment_date" id="appointment_date">
                            </div>
                            <button type="button" class="btn" id="pay-btn">Pay and Book Appointment (₹500)</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="section">
            <h2 style="font-size: 1.8rem; margin-bottom: 1.5rem;">My Appointments</h2>
            <div class="table-container fade-in">
                <?php if (empty($appointments)): ?>
                    <p style="font-size: 0.9rem; color: #666;">No appointments booked.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Doctor</th>
                                <th>Appointment Time</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $appointment): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($appointment['id']); ?></td>
                                    <td><?php echo htmlspecialchars($appointment['doctor_name'] ?? 'Unknown'); ?></td>
                                    <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($appointment['appointment_date']))); ?></td>
                                    <td><?php echo htmlspecialchars($appointment['status']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        console.log('Script loaded');
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebar-toggle');
        sidebarToggle.addEventListener('click', () => {
            console.log('Sidebar toggled');
            sidebar.classList.toggle('active');
        });

        const select = document.getElementById('availability_id');
        const hiddenTime = document.getElementById('appointment_date');
        if (select && hiddenTime) {
            select.addEventListener('change', () => {
                const selectedOption = select.options[select.selectedIndex];
                hiddenTime.value = selectedOption ? selectedOption.getAttribute('data-time') : '';
                console.log('Selected time:', hiddenTime.value);
            });
        }

        document.getElementById('pay-btn').onclick = function(e) {
            console.log('Pay button clicked');
            const form = document.getElementById('booking-form');
            const appointmentDate = document.getElementById('appointment_date').value;
            if (!appointmentDate) {
                console.log('Error: No time slot selected');
                alert('Please select a time slot.');
                return;
            }
            console.log('Submitting form with data:', new FormData(form));
            fetch(window.location.href, {
                method: 'POST',
                body: new FormData(form)
            })
            .then(response => {
                console.log('Fetch response status:', response.status);
                return response.json();
            })
            .then(data => {
                console.log('Server response:', data);
                if (data.error) {
                    console.log('Error from server:', data.error);
                    alert(data.error);
                    return;
                }
                if (!data.order_id) {
                    console.log('Error: No order_id received');
                    alert('Failed to create payment order.');
                    return;
                }
                console.log('Opening Razorpay checkout with order_id:', data.order_id);
                const options = {
                    key: '<?php echo $_ENV['RAZORPAY_KEY_ID']; ?>',
                    amount: 500,
                    currency: 'INR',
                    name: 'CareSync Clinic',
                    description: 'Appointment Payment',
                    order_id: data.order_id,
                    handler: function(response) {
                        console.log('Payment response:', response);
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = window.location.href;
                        const inputs = [
                            { name: 'razorpay_payment_id', value: response.razorpay_payment_id },
                            { name: 'razorpay_order_id', value: response.razorpay_order_id },
                            { name: 'razorpay_signature', value: response.razorpay_signature }
                        ];
                        inputs.forEach(input => {
                            const el = document.createElement('input');
                            el.type = 'hidden';
                            el.name = input.name;
                            el.value = input.value;
                            form.appendChild(el);
                        });
                        document.body.appendChild(form);
                        console.log('Submitting payment verification form');
                        form.submit();
                    },
                    prefill: {
                        name: '<?php echo addslashes($user_full_name); ?>',
                        email: '<?php echo addslashes($patient_email); ?>'
                    },
                    theme: { color: '#2563EB' }
                };
                const rzp = new Razorpay(options);
                rzp.on('payment.failed', function(response) {
                    console.log('Payment failed:', response.error);
                    alert('Payment failed: ' + response.error.description);
                });
                rzp.open();
            })
            .catch(error => {
                console.error('Fetch error:', error);
                alert('Error processing payment. Please try again.');
            });
            e.preventDefault();
        };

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