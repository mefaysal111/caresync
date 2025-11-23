<?php
require_once 'config.php';
require_once 'functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CareSync - Healthcare Management</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/<?php echo check_role('doctor') ? 'doctor.css' : (check_role('lab_technician') ? 'lab_technician.css' : 'patient.css'); ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .navbar {
            background-color: #1B609F !important;
            min-height: 70px !important;
            position: sticky !important;
            top: 0 !important;
            z-index: 1100 !important;
            display: flex !important;
        }
        .navbar-brand img {
            width: 80px;
            height: 40px;
            object-fit: contain;
        }
        .navbar-brand {
            margin-right: 1rem;
        }
        .navbar-nav {
            background-color: transparent !important;
        }
        .navbar-nav .nav-link {
            color: #E0E0E0 !important;
            padding: 0.25rem 0.5rem;
            white-space: nowrap;
            font-size: 0.9rem;
            opacity: 1 !important;
        }
        .navbar-nav .nav-link:hover {
            color: #80CC2B !important;
            background-color: rgba(128, 204, 43, 0.2);
            border-radius: 4px;
        }
        .navbar-collapse {
            background-color: transparent !important;
            flex-grow: 0;
            display: flex !important;
        }
        @media (max-width: 991px) {
            .navbar {
                min-height: 70px !important;
            }
            .navbar-nav {
                overflow-x: auto;
                background-color: #1B609F !important;
                padding: 0.5rem 0;
            }
            .navbar-collapse {
                background-color: #1B609F !important;
            }
            .navbar-nav .nav-link {
                font-size: 0.85rem;
                padding: 0.25rem 0.4rem;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg sticky-top">
        <div class="container d-flex align-items-center">
            <a class="navbar-brand" href="<?php echo BASE_URL; ?>">
                <img src="<?php echo BASE_URL; ?>assets/images/logo.png" alt="CareSync Logo">
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse d-flex align-items-center" id="navbarNav">
                <ul class="navbar-nav ms-auto flex-nowrap">
                    <li class="nav-item">
                        <a class="nav-link px-2 fs-6" href="<?php echo BASE_URL; ?>">Home</a>
                    </li>
                    <?php if (is_logged_in()): ?>
                        <li class="nav-item">
                            <a class="nav-link px-2 fs-6" href="<?php echo BASE_URL . (check_role('doctor') ? 'doctor' : (check_role('lab_technician') ? 'lab_technician' : 'patient')); ?>/dashboard.php">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-2 fs-6" href="<?php echo BASE_URL; ?>logout.php">Logout</a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link px-2 fs-6" href="<?php echo BASE_URL; ?>patient/login.php">Patient Login</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-2 fs-6" href="<?php echo BASE_URL; ?>doctor/login.php">Doctor Login</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-2 fs-6" href="<?php echo BASE_URL; ?>lab_technician/login.php">Lab Technician Login</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-2 fs-6" href="<?php echo BASE_URL; ?>patient/register.php">Register</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
    <main class="container <?php echo check_role('doctor') ? 'doctor-container' : (check_role('lab_technician') ? 'lab-technician-container' : 'patient-container'); ?>">