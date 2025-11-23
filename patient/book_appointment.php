<?php
require_once '../includes/header.php';
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

if (!is_logged_in() || !check_role('patient')) {
    redirect('../index.php');
}

$doctors = $conn->query("SELECT user_id, full_name FROM users WHERE role = 'doctor'");
$slots = [];
$selected_doctor = isset($_POST['doctor_id']) ? (int)$_POST['doctor_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $selected_doctor) {
    $slot_id = (int)$_POST['slot_id'];
    // Check slot availability
    $stmt = $conn->prepare("SELECT booked_patients, max_patients FROM time_slots WHERE slot_id = ?");
    $stmt->bind_param("i", $slot_id);
    $stmt->execute();
    $slot = $stmt->get_result()->fetch_assoc();
    if ($slot && $slot['booked_patients'] < $slot['max_patients']) {
        // Book appointment
        $stmt = $conn->prepare("INSERT INTO appointments (patient_id, doctor_id, slot_id) VALUES (?, ?, ?)");
        $stmt->bind_param("iii", $_SESSION['user_id'], $selected_doctor, $slot_id);
        if ($stmt->execute()) {
            // Update booked patients
            $conn->query("UPDATE time_slots SET booked_patients = booked_patients + 1 WHERE slot_id = $slot_id");
            $success = "Appointment booked successfully!";
        } else {
            $error = "Failed to book appointment.";
        }
    } else {
        $error = "Slot is full or unavailable.";
    }
    $stmt->close();
}

// Fetch available slots for selected doctor
if ($selected_doctor) {
    $stmt = $conn->prepare("SELECT slot_id, slot_date, slot_time FROM time_slots WHERE doctor_id = ? AND booked_patients < max_patients AND slot_date >= CURDATE()");
    $stmt->bind_param("i", $selected_doctor);
    $stmt->execute();
    $slots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
?>

<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-body patient-form">
                <h3>Book Appointment</h3>
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php elseif (isset($success)): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>
                <form method="POST" action="">
                    <div class="mb-3">
                        <label for="doctor_id" class="form-label">Select Doctor</label>
                        <select class="form-control" id="doctor_id" name="doctor_id" onchange="this.form.submit()">
                            <option value="">-- Choose Doctor --</option>
                            <?php while ($doctor = $doctors->fetch_assoc()): ?>
                                <option value="<?php echo $doctor['user_id']; ?>" <?php echo $selected_doctor == $doctor['user_id'] ? 'selected' : ''; ?>>
                                    <?php echo $doctor['full_name']; ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <?php if ($selected_doctor && !empty($slots)): ?>
                        <div class="mb-3">
                            <label for="slot_id" class="form-label">Select Time Slot</label>
                            <select class="form-control" id="slot_id" name="slot_id" required>
                                <option value="">-- Choose Slot --</option>
                                <?php foreach ($slot as $slot): ?>
                                    <option value="<?php echo $slot['slot_id']; ?>">
                                        <?php echo $slot['slot_date'] . ' . $slot_time'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Book Appointment</button>
                    <?php elseif ($selected_doctor): ?>
                        <p class="alert alert-warning">No available slots for this doctor</p>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>