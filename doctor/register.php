
<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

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
    error_log(date('Y-m-d H:i:s') . " [doctor/register.php] $message\n", 3, $log_file);
}
log_message("Page accessed");

// Check if already logged in
if (is_logged_in() && ($_SESSION['role'] ?? '') === 'doctor') {
    log_message("User already logged in, redirecting to dashboard.php");
    header("Location: dashboard.php");
    exit();
}

$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = sanitize_input($_POST['full_name'] ?? '');
    $username = sanitize_input($_POST['username'] ?? '');
    $email = sanitize_input($_POST['email'] ?? '');
    $phone = sanitize_input($_POST['phone'] ?? '');
    $specialization = sanitize_input($_POST['specialization'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Handle file upload
    $image_path = null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/../assets/uploads/doctors/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        $image_name = uniqid() . '_' . basename($_FILES['image']['name']);
        $image_path = 'doctors/' . $image_name;
        if (!move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $image_name)) {
            $error = "Failed to upload image.";
            log_message("Image upload failed: " . $_FILES['image']['error']);
        }
    }

    // Validate inputs
    if (empty($full_name) || empty($username) || empty($email) || empty($specialization) || empty($password)) {
        $error = "All required fields must be filled.";
        log_message("Registration failed: Missing required fields");
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
        log_message("Registration failed: Passwords do not match");
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
        log_message("Registration failed: Password too short");
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
        log_message("Registration failed: Invalid email format");
    } else {
        $conn->begin_transaction();
        try {
            // Check for existing username or email
            $query = "SELECT id FROM users WHERE username = ? OR email = ?";
            $stmt = $conn->prepare($query);
            if ($stmt === false) {
                throw new Exception("Prepare failed for check query: " . $conn->error);
            }
            $stmt->bind_param("ss", $username, $email);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                throw new Exception("Username or email already exists.");
            }
            $stmt->close();

            // Insert into users
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $query = "INSERT INTO users (full_name, username, password, role, email, phone, is_active, created_at) VALUES (?, ?, ?, 'doctor', ?, ?, TRUE, NOW())";
            $stmt = $conn->prepare($query);
            if ($stmt === false) {
                throw new Exception("Prepare failed for user insert: " . $conn->error);
            }
            $stmt->bind_param("sssss", $full_name, $username, $hashed_password, $email, $phone);
            if (!$stmt->execute()) {
                throw new Exception("User insert failed: " . $stmt->error);
            }
            $user_id = $conn->insert_id;
            $stmt->close();
            log_message("Inserted user: $username, user_id: $user_id");

            // Insert into doctors
            $query = "INSERT INTO doctors (user_id, specialization, image) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($query);
            if ($stmt === false) {
                throw new Exception("Prepare failed for doctor insert: " . $conn->error);
            }
            $stmt->bind_param("iss", $user_id, $specialization, $image_path);
            if (!$stmt->execute()) {
                throw new Exception("Doctor insert failed: " . $stmt->error);
            }
            $stmt->close();
            log_message("Inserted doctor details for user_id: $user_id, specialization: $specialization");

            $conn->commit();
            $success = "Registration successful! Please "; //<a href='login.php'>log in</a>;
            log_message("Doctor registration successful for user_id: $user_id");
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Registration failed: " . $e->getMessage();
            log_message("Registration failed: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Registration - CareSync Clinic</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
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
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        .container {
            max-width: 400px;
            padding: 2rem;
            background: #FFFFFF;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        h2 {
            font-size: 1.8rem;
            font-weight: 700;
            text-align: center;
            margin-bottom: 1.5rem;
        }
        .form-group {
            margin-bottom: 1.5rem;
        }
        label {
            display: block;
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 0.5rem;
        }
        input, select {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #CCC;
            border-radius: 8px;
            font-size: 1rem;
        }
        .btn {
            display: block;
            width: 100%;
            background-color: #2563EB;
            color: #FFFFFF;
            padding: 0.75rem;
            border-radius: 8px;
            text-decoration: none;
            font-size: 1.1rem;
            font-weight: 600;
            text-align: center;
            transition: background-color 0.3s ease, transform 0.3s ease;
        }
        .btn:hover {
            background-color: #1D4ED8;
            transform: scale(1.05);
        }
        .error {
            color: #DC2626;
            font-size: 0.9rem;
            text-align: center;
            margin-bottom: 1rem;
        }
        .success {
            color: #16A34A;
            font-size: 0.9rem;
            text-align: center;
            margin-bottom: 1rem;
        }
        .link {
            text-align: center;
            margin-top: 1rem;
        }
        .link a {
            color: #2563EB;
            text-decoration: none;
            font-size: 0.9rem;
        }
        .link a:hover {
            text-decoration: underline;
        }
        @media (max-width: 768px) {
            .container {
                margin: 1rem;
                padding: 1.5rem;
            }
            h2 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Doctor Registration</h2>
        <?php if ($error): ?>
            <p class="error"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <?php if ($success): ?>
            <p class="success"><?php echo htmlspecialchars($success); ?></p>
        <?php endif; ?>
        <form method="POST" action="" enctype="multipart/form-data">
            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input type="text" id="full_name" name="full_name" required value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>">
            </div>
            <div class="form-group">
                <label for="username">Username *</label>
                <input type="text" id="username" name="username" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
            </div>
            <div class="form-group">
                <label for="email">Email *</label>
                <input type="email" id="email" name="email" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
            </div>
            <div class="form-group">
                <label for="phone">Phone</label>
                <input type="text" id="phone" name="phone" value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>">
            </div>
            <div class="form-group">
                <label for="specialization">Specialization *</label>
                <select id="specialization" name="specialization" required>
                    <option value="">Select Specialization</option>
                    <option value="Cardiology" <?php echo isset($_POST['specialization']) && $_POST['specialization'] === 'Cardiology' ? 'selected' : ''; ?>>Cardiology</option>
                    <option value="Orthopedics" <?php echo isset($_POST['specialization']) && $_POST['specialization'] === 'Orthopedics' ? 'selected' : ''; ?>>Orthopedics</option>
                    <option value="Pediatrics" <?php echo isset($_POST['specialization']) && $_POST['specialization'] === 'Pediatrics' ? 'selected' : ''; ?>>Pediatrics</option>
                    <option value="Dermatology" <?php echo isset($_POST['specialization']) && $_POST['specialization'] === 'Dermatology' ? 'selected' : ''; ?>>Dermatology</option>
                </select>
            </div>
            <div class="form-group">
                <label for="image">Profile Image</label>
                <input type="file" id="image" name="image" accept="image/*">
            </div>
            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm Password *</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            <button type="submit" class="btn">Register</button>
        </form>
        <div class="link">
            <a href="login.php">Already have an account? Login here</a>
        </div>
        <div class="link">
            <a href="<?php echo BASE_URL; ?>index.php">Back to Home</a>
        </div>
    </div>
</body>
</html>
<?php log_message("Page rendering complete"); ?>