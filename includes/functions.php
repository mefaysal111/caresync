<?php
function sanitize_input($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

function is_logged_in() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

function get_user_role($conn, $user_id) {
    $query = "SELECT role FROM users WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc()['role'] ?? null;
}

function create_appointment($conn, $patient_id, $doctor_id, $appointment_date) {
    $query = "INSERT INTO appointments (patient_id, doctor_id, appointment_date, status) VALUES (?, ?, ?, 'pending')";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iis", $patient_id, $doctor_id, $appointment_date);
    return $stmt->execute();
}

function update_appointment_status($conn, $appointment_id, $status) {
    $query = "UPDATE appointments SET status = ? WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("si", $status, $appointment_id);
    return $stmt->execute();
}

function create_prescription($conn, $appointment_id, $patient_id, $doctor_id, $medication, $dosage, $instructions) {
    $query = "INSERT INTO prescriptions (appointment_id, patient_id, doctor_id, medication, dosage, instructions) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iiisss", $appointment_id, $patient_id, $doctor_id, $medication, $dosage, $instructions);
    return $stmt->execute();
}

// Get list of active doctors
function get_doctors($conn) {
    $query = "SELECT u.id, u.full_name, d.specialization 
              FROM users u 
              JOIN doctors d ON u.id = d.user_id 
              WHERE u.role = 'doctor' AND u.is_active = TRUE";
    $result = $conn->query($query);
    return $result->fetch_all(MYSQLI_ASSOC);
}
// Function to generate slots from recurrence rule
function generate_recurring_slots($recurrence_rule, $start_date, $end_date) {
    $slots = [];
    if (!$recurrence_rule) return $slots;
    
    // Parse recurrence rule (e.g., 'MON-SAT;09:00-17:00;30')
    list($days, $time_range, $duration) = explode(';', $recurrence_rule);
    list($start_time, $end_time) = explode('-', $time_range);
    $days = explode(',', str_replace(['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'], [1, 2, 3, 4, 5, 6, 7], $days));
    
    $current_date = new DateTime($start_date);
    $end_date = new DateTime($end_date);
    
    while ($current_date <= $end_date) {
        if (in_array((int)$current_date->format('N'), $days)) {
            $current_time = new DateTime($current_date->format('Y-m-d') . ' ' . $start_time);
            $end_time_dt = new DateTime($current_date->format('Y-m-d') . ' ' . $end_time);
            
            while ($current_time < $end_time_dt) {
                $slots[] = $current_time->format('Y-m-d H:i:s');
                $current_time->modify("+{$duration} minutes");
            }
        }
        $current_date->modify('+1 day');
    }
    
    return $slots;
}

?>