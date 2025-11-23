<?php
$response = file_get_contents('https://api.razorpay.com');
echo $response ? "Connected to Razorpay API" : "Failed to connect";
?>