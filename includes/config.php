<?php

require_once __DIR__ . '/../vendor/autoload.php';
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'];
$base_path = '/caresync'; 
define('BASE_URL', $protocol . $host . $base_path . '/');

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'caresync_db');

// Razorpay configuration
define('RAZORPAY_KEY_ID', 'rzp_test_R5wLVJgvMlPseu
'); 
define('RAZORPAY_KEY_SECRET', 'qBaeyNVWH60zoWFbsZHzIVjK
'); 

// Error reporting for debugging 
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Session settings (set only if no session is active)
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_path', '/caresync');
    ini_set('session.use_strict_mode', 1);
    session_start();
}

// Database connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>