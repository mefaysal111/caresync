<?php
// Start output buffering to prevent headers already sent
ob_start();

// Include config
require_once 'includes/config.php';

// Ensure session is active before destroying
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION = [];
    session_unset();
    session_destroy();
    // Clear session cookie
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/caresync');
    }
}

// Clear output buffer
ob_end_clean();

// Redirect with debugging headers
header("Location: " . BASE_URL . "/index.php", true, 302);
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
header("X-Debug-Info: Logout executed at " . date('Y-m-d H:i:s'));
exit();
?>