<?php
require_once 'includes/config.php';
require_once 'includes/db_connect.php';
require_once 'includes/functions.php';

// Fetch doctors for showcase
$doctors = get_doctors($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CareSync Clinic - Your Healthcare Partner</title>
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
            background-color: #FFFFFF;
            color: #333333;
            line-height: 1.6;
            scroll-behavior: smooth;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }
        .navbar {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            background-color: #FFFFFF;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            z-index: 1000;
            padding: 15px 0;
        }
        .navbar .container {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .navbar-logo {
            font-size: 1.8rem;
            font-weight: 700;
            color: #333333;
            text-decoration: none;
        }
        .nav-links {
            display: flex;
            gap: 20px;
        }
        .nav-links a {
            color: #333333;
            text-decoration: none;
            font-size: 1rem;
            position: relative;
        }
        .nav-links a::after {
            content: '';
            position: absolute;
            width: 0;
            height: 2px;
            bottom: -2px;
            left: 0;
            background-color: #2563EB;
            transition: width 0.3s ease;
        }
        .nav-links a:hover::after {
            width: 100%;
        }
        .mobile-menu {
            display: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #333333;
        }
        .hero {
            background: url('assets/images/bg3.jpg') no-repeat center/cover;
            position: relative;
            padding: 11rem 0;
            text-align: center;
        }
        .hero-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(141, 180, 211, 0.5);
        }
        .hero-content {
            position: relative;
            z-index: 1;
        }
        .hero h1 {
            font-size: 3rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
        }
        .hero p {
            font-size: 1.2rem;
            max-width: 600px;
            margin: 0 auto 2rem;
        }
        .btn {
            display: inline-block;
            background-color: #2563EB;
            color: #FFFFFF;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            text-decoration: none;
            font-size: 1.1rem;
            font-weight: 600;
            transition: transform 0.3s ease, background-color 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        .btn:hover {
            background-color: #1D4ED8;
            transform: scale(1.05);
        }
        .btn::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            transform: translate(-50%, -50%);
            transition: width 0.5s ease, height 0.5s ease;
        }
        .btn:hover::after {
            width: 200px;
            height: 200px;
        }
        .section {
            padding: 5rem 0;
        }
        .section.bg-gray {
            background-color: #F7F7F7;
        }
        .section h2 {
            font-size: 2.5rem;
            font-weight: 700;
            text-align: center;
            margin-bottom: 3rem;
        }
        .card {
            background: #FFFFFF;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 2rem;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .card:hover {
            transform: translateY(-5px) rotate(1deg);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }
        .grid {
            display: grid;
            gap: 2rem;
        }
        .grid-2 {
            grid-template-columns: repeat(2, 1fr);
        }
        .grid-3 {
            grid-template-columns: repeat(3, 1fr);
        }
        .grid-4 {
            grid-template-columns: repeat(4, 1fr);
        }
        .grid-5 {
            grid-template-columns: repeat(5, 1fr);
        }
        .doctor-card img, .facility-card img{
            border-radius: 50%;
            object-fit: cover;
        }
        .facility-card img {
            border-radius: 8px;
            width: 100%;
            height: 160px;
        }
        /* Departments Section Styling */
        .department-card {
            position: relative;
            overflow: hidden;
            text-align: center;
            padding: 1.5rem;
        }
        .department-card img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 8px;
            transition: transform 0.3s ease;
        }
        .department-card:hover img {
            transform: scale(1.05);
        }
        .department-card .icon {
            font-size: 2rem;
            color: #2563EB;
            margin-bottom: 1rem;
            display: block;
        }
        .department-card h3 {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 0.75rem;
        }
        .department-card p {
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 1rem;
        }
        .department-card .overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(37, 99, 235, 0.8);
            opacity: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            transition: opacity 0.3s ease;
            border-radius: 12px;
        }
        .department-card:hover .overlay {
            opacity: 1;
        }
        .department-card .overlay a {
            color: #FFFFFF;
            font-size: 1rem;
            font-weight: 600;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border: 2px solid #FFFFFF;
            border-radius: 6px;
            transition: background-color 0.3s ease;
        }
        .department-card .overlay a:hover {
            background-color: #FFFFFF;
            color: #2563EB;
        }
        .department-card:hover {
            border: 2px solid #2563EB;
        }
        .fade-in {
            opacity: 0;
            transform: translateY(20px);
            animation: fadeIn 0.8s ease forwards;
        }
        .fade-in-delay-1 { animation-delay: 0.1s; }
        .fade-in-delay-2 { animation-delay: 0.2s; }
        .fade-in-delay-3 { animation-delay: 0.3s; }
        .fade-in-delay-4 { animation-delay: 0.4s; }
        @keyframes fadeIn {
            to { opacity: 1; transform: translateY(0); }
        }
        footer {
            background-color: #333333;
            color: #FFFFFF;
            padding: 3rem 0;
            text-align: center;
        }
        footer a {
            color: #CCCCCC;
            text-decoration: none;
            margin: 0 1rem;
        }
        footer a:hover {
            color: #2563EB;
        }
        @media (max-width: 1024px) {
            .grid-4 {
                grid-template-columns: repeat(2, 1fr);
            }
            .department-card img {
                height: 180px;
            }
        }
        @media (max-width: 768px) {
            .nav-links {
                display: none;
                flex-direction: column;
                position: absolute;
                top: 60px;
                left: 0;
                width: 100%;
                background-color: #FFFFFF;
                padding: 1rem;
                box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            }
            .nav-links.active {
                display: flex;
                animation: slideIn 0.3s ease;
            }
            @keyframes slideIn {
                from { transform: translateY(-100%); }
                to { transform: translateY(0); }
            }
            .mobile-menu {
                display: block;
            }
            .hero {
                padding: 6rem 1rem;
            }
            .hero h1 {
                font-size: 2.2rem;
            }
            .hero p {
                font-size: 1rem;
            }
            .section {
                padding: 3rem 1rem;
            }
            .section h2 {
                font-size: 2rem;
            }
            .grid-2, .grid-3, .grid-4, .grid-5 {
                grid-template-columns: 1fr;
            }
            .department-card img {
                height: 200px;
            }
            .department-card h3 {
                font-size: 1.2rem;
            }
            .department-card p {
                font-size: 0.85rem;
            }
            .department-card .icon {
                font-size: 1.8rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar">
        <div class="container">
            <a href="<?php echo BASE_URL; ?>index.php" class="navbar-logo">CareSync Clinic</a>
            <div class="mobile-menu">
                <i class="fas fa-bars" id="menu-toggle"></i>
            </div>
            <div class="nav-links">
                <a href="#home">Home</a>
                <a href="#about">About</a>
                <a href="#doctors">Doctors</a>
                <a href="#facilities">Facilities</a>
                <a href="#why-us">Why Us</a>
                <a href="#departments">Departments</a>
                <a href="#login-register">Login/Register</a>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="hero">
        <div class="hero-overlay"></div>
        <div class="hero-content container">
            <h1>Your Trusted Clinic Partner</h1>
            <p>CareSync Clinic offers seamless healthcare with expert doctors and modern facilities.</p>
            <a href="#login-register" class="btn">Get Started</a>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="section">
        <div class="container">
            <h2>About Our Clinic</h2>
            <div class="grid grid-2 fade-in">
                <div>
                    <img src="assets/images/clinic1.jpg" alt="Clinic Team" style="width: 100%; border-radius: 8px;">
                </div>
                <div>
                    <p style="margin-bottom: 1rem; line-height:2rem">

                    CareSync Clinic is committed to revolutionizing healthcare by seamlessly blending cutting-edge technology with compassionate patient care. Our mission is to empower individuals with accessible, high-quality medical services tailored to their unique needs. Through our innovative platform, we connect patients with a team of highly skilled doctors, specialists, and healthcare professionals dedicated to improving lives. From effortless appointment scheduling to secure access to prescriptions and lab reports, CareSync ensures a streamlined experience that prioritizes your health, convenience, and peace of mind. With a focus on trust, excellence, and innovation, we strive to be your lifelong partner in wellness, delivering personalized care every step of the way.
                    </p>
                </div>
            </div>
        </div>
    </section>

      <!-- Doctors Section -->
    <section id="doctors" class="section bg-gray">
        <div class="container">
            <h2>Our Expert Doctors</h2>
            <div class="grid grid-3">
                <?php if (empty($doctors)): ?>
                    <p style="text-align: center; grid-column: 1 / -1;">No doctors available.</p>
                <?php else: ?>
                    <?php foreach ($doctors as $index => $doctor): ?>
                        <div class="card doctor-card fade-in fade-in-delay-<?php echo $index % 3 + 1; ?>">
                           
                            <h3 style="font-size: 1.2rem; text-align: center;"><?php echo htmlspecialchars($doctor['full_name']); ?></h3>
                            <p style="text-align: center; color: #666;">
                                Specialist in <?php echo htmlspecialchars($doctor['specialization'] ?? 'General Medicine'); ?>
                            </p>
                          
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>


    <!-- Facilities Section -->
    <section id="facilities" class="section">
        <div class="container">
            <h2>Clinic Facilities</h2>
            <div class="grid grid-4">
                <div class="card facility-card fade-in">
                    <img src="assets/images/appointment.jpg" alt="Appointment">
                    <h3 style="font-size: 1.1rem;">Appointments</h3>
                    <p style="font-size: 0.9rem; color: #666;">Book with ease and flexibility.</p>
                </div>
                <div class="card facility-card fade-in fade-in-delay-1">
                    <img src="assets/images/prescription.jpg" alt="Prescription">
                    <h3 style="font-size: 1.1rem;">Prescriptions</h3>
                    <p style="font-size: 0.9rem; color: #666;">Manage prescriptions online.</p>
                </div>
                <div class="card facility-card fade-in fade-in-delay-2">
                    <img src="assets/images/lab1.jpg" alt="Lab">
                    <h3 style="font-size: 1.1rem;">Lab Services</h3>
                    <p style="font-size: 0.9rem; color: #666;">Access lab reports securely.</p>
                </div>
                <div class="card facility-card fade-in fade-in-delay-3">
                    <img src="assets/images/payment.jpg" alt="Payment">
                    <h3 style="font-size: 1.1rem;">Payments</h3>
                    <p style="font-size: 0.9rem; color: #666;">Secure payments via Razorpay.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Why Choose Us Section -->
    <section id="why-us" class="section bg-gray">
        <div class="container">
            <h2>Why CareSync Clinic?</h2>
            <div class="grid grid-3">
                <div class="card fade-in">
                    <i class="fas fa-heartbeat" style="font-size: 2.5rem; color: #2563EB; margin-bottom: 1rem;"></i>
                    <h3 style="font-size: 1.1rem; text-align: center;">Patient-Centered</h3>
                    <p style="font-size: 0.9rem; color: #666; text-align: center;">Your health is our priority.</p>
                </div>
                <div class="card fade-in fade-in-delay-1">
                    <i class="fas fa-laptop-medical" style="font-size: 2.5rem; color: #2563EB; margin-bottom: 1rem;"></i>
                    <h3 style="font-size: 1.1rem; text-align: center;">Advanced Technology</h3>
                    <p style="font-size: 0.9rem; color: #666; text-align: center;">Streamlined services with modern tools.</p>
                </div>
                <div class="card fade-in fade-in-delay-2">
                    <i class="fas fa-user-md" style="font-size: 2.5rem; color: #2563EB; margin-bottom: 1rem;"></i>
                    <h3 style="font-size: 1.1rem; text-align: center;">Expert Team</h3>
                    <p style="font-size: 0.9rem; color: #666; text-align: center;">Trusted doctors and staff.</p>
                </div>
            </div>
        </div>
    </section>


    <!-- Departments Section -->
    <section id="departments" class="section bg-gray">
        <div class="container">
            <h2>Our Departments</h2>
            <div class="grid grid-4">
                <div class="card department-card fade-in">
                    <img src="assets/images/cardiology.jpg" alt="Cardiology">
                    <div class="overlay">
                        <a href="#departments">Learn More</a>
                    </div>
                    <i class="fas fa-heart icon"></i>
                    <h3>Cardiology</h3>
                    <p>Expert heart care with advanced diagnostics.</p>
                </div>
                <div class="card department-card fade-in fade-in-delay-1">
                    <img src="assets/images/orthopedics.jpg" alt="Orthopedics">
                    <div class="overlay">
                        <a href="#departments">Learn More</a>
                    </div>
                    <i class="fas fa-bone icon"></i>
                    <h3>Orthopedics</h3>
                    <p>Specialized treatment for bones and joints.</p>
                </div>
                <div class="card department-card fade-in fade-in-delay-2">
                    <img src="assets/images/pediatrics.jpg" alt="Pediatrics">
                    <div class="overlay">
                        <a href="#departments">Learn More</a>
                    </div>
                    <i class="fas fa-child icon"></i>
                    <h3>Pediatrics</h3>
                    <p>Compassionate care for children.</p>
                </div>
                <div class="card department-card fade-in fade-in-delay-3">
                    <img src="assets/images/dermatology.jpg" alt="Dermatology">
                    <div class="overlay">
                        <a href="#departments">Learn More</a>
                    </div>
                    <i class="fas fa-hand-holding-medical icon"></i>
                    <h3>Dermatology</h3>
                    <p>Advanced skin care solutions.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Login/Register Section -->
        <section id="login-register" class="section">
            <div class="container">
                <h2>Access Your Account</h2>
                <div class="grid grid-5">
                    <div class="card fade-in">
                        <h3 style="font-size: 1.1rem; text-align: center; margin-bottom: 1rem;">Patient</h3>
                        <a href="<?php echo BASE_URL; ?>patient/login.php" class="btn" style="display: block; text-align: center; margin-bottom: 0.5rem; font-size: 0.9rem;">Login</a>
                        <a href="<?php echo BASE_URL; ?>patient/register.php" class="btn" style="display: block; text-align: center; font-size: 0.9rem;">Register</a>
                    </div>
                    <div class="card fade-in fade-in-delay-1">
                        <h3 style="font-size: 1.1rem; text-align: center; margin-bottom: 1rem;">Doctor</h3>
                        <a href="<?php echo BASE_URL; ?>doctor/login.php" class="btn" style="display: block; text-align: center; margin-bottom: 0.5rem; font-size: 0.9rem;">Login</a>
                        <a href="<?php echo BASE_URL; ?>doctor/register.php" class="btn" style="display: block; text-align: center; font-size: 0.9rem;">Register</a>
                    </div>
                    <div class="card fade-in fade-in-delay-2">
                        <h3 style="font-size: 1.1rem; text-align: center; margin-bottom: 1rem;">Chemist</h3>
                        <a href="<?php echo BASE_URL; ?>chemist/login.php" class="btn" style="display: block; text-align: center; margin-bottom: 0.5rem; font-size: 0.9rem;">Login</a>
                        <a href="<?php echo BASE_URL; ?>chemist/register.php" class="btn" style="display: block; text-align: center; font-size: 0.9rem;">Register</a>
                    </div>
                    <div class="card fade-in fade-in-delay-3">
                        <h3 style="font-size: 1.1rem; text-align: center; margin-bottom: 1rem;">Lab Technician</h3>
                        <a href="<?php echo BASE_URL; ?>lab_technician/login.php" class="btn" style="display: block; text-align: center; margin-bottom: 0.5rem; font-size: 0.9rem;">Login</a>
                        <a href="<?php echo BASE_URL; ?>lab_technician/register.php" class="btn" style="display: block; text-align: center; font-size: 0.9rem;">Register</a>
                    </div>
                    <div class="card fade-in fade-in-delay-4">
                        <h3 style="font-size: 1.1rem; text-align: center; margin-bottom: 1rem;">Admin</h3>
                        <a href="<?php echo BASE_URL; ?>admin/login.php" class="btn" style="display: block; text-align: center; margin-bottom: 0.5rem; font-size: 0.9rem;">Login</a>
                        <a href="<?php echo BASE_URL; ?>admin/register.php" class="btn" style="display: block; text-align: center; font-size: 0.9rem;">Register</a>
                    </div>
                </div>
            </div>
        </section>

    <!-- Footer -->
    <footer>
        <div class="container">
            <h3 style="font-size: 1.5rem; margin-bottom: 1rem;">CareSync Clinic</h3>
            <div style="margin-bottom: 1rem;">
                <a href="#about">About</a>
                <a href="#doctors">Doctors</a>
                <a href="#facilities">Facilities</a>
                <a href="#departments">Departments</a>
            </div>
            <p style="font-size: 0.9rem;">&copy; 2025 CareSync Clinic. All rights reserved.</p>
        </div>
    </footer>

    <script>
        // Mobile menu toggle
        const menuToggle = document.getElementById('menu-toggle');
        const navLinks = document.querySelector('.nav-links');
        menuToggle.addEventListener('click', () => {
            navLinks.classList.toggle('active');
        });

        // Smooth scrolling
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', (e) => {
                e.preventDefault();
                document.querySelector(anchor.getAttribute('href')).scrollIntoView({ behavior: 'smooth' });
                if (navLinks.classList.contains('active')) {
                    navLinks.classList.remove('active');
                }
            });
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