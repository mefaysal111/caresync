<?php
require_once 'includes/db_connect.php';
require_once 'includes/functions.php';


// Redirect to appropriate dashboard if already logged in
if (is_logged_in()) {
    if (check_role('lab_technician')) {
        redirect('lab_technician/dashboard.php');
    } elseif (check_role('patient')) {
        redirect('patient/dashboard.php');
    } elseif (check_role('doctor')) {
        redirect('doctor/dashboard.php');
    } elseif (check_role('admin')) {
        redirect('admin/dashboard.php');
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login'])) {
    $username = sanitize_input($_POST['username']);
    $password = $_POST['password'];

    if (empty($username) || empty($password)) {
        $error = "Username and password are required.";
    } else {
        // Query to verify user credentials
        $stmt = $conn->prepare("SELECT user_id, role, password FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['role'] = $user['role'];
            // Redirect based on role
            if ($user['role'] == 'lab_technician') {
                redirect('lab_technician/dashboard.php');
            } elseif ($user['role'] == 'patient') {
                redirect('patient/dashboard.php');
            } elseif ($user['role'] == 'doctor') {
                redirect('doctor/dashboard.php');
            } elseif ($user['role'] == 'admin') {
                redirect('admin/dashboard.php');
            }
        } else {
            $error = "Invalid username or password.";
            error_log("Login failed for username: $username");
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CareSync - Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #e6f0fa, #f8f9fa);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Arial', sans-serif;
        }
        .login-container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            padding: 2rem;
            max-width: 400px;
            width: 100%;
        }
        .login-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        .login-header h1 {
            color: #1B609F;
            font-size: 2rem;
            font-weight: bold;
        }
        .btn-primary {
            background-color: #1B609F;
            border-color: #1B609F;
            transition: background-color 0.3s;
        }
        .btn-primary:hover {
            background-color: #80CC2B;
            border-color: #80CC2B;
        }
        .form-control:focus {
            border-color: #1B609F;
            box-shadow: 0 0 5px rgba(27, 96, 159, 0.3);
        }
        .alert {
            margin-bottom: 1rem;
        }
        .forgot-password {
            text-align: right;
            margin-top: 0.5rem;
        }
        .forgot-password a {
            color: #1B609F;
            text-decoration: none;
        }
        .forgot-password a:hover {
            color: #80CC2B;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-header">
            <h1>CareSync</h1>
            <p>Hospital Management System</p>
        </div>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <form method="POST" action="">
            <div class="mb-3">
                <label for="username" class="form-label">Username</label>
                <input type="text" class="form-control" id="username" name="username" required>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <input type="password" class="form-control" id="password" name="password" required>
            </div>
            <button type="submit" class="btn btn-primary w-100" name="login">Login</button>
            <div class="forgot-password">
                <a href="forgot_password.php">Forgot Password?</a>
            </div>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>