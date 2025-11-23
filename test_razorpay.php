<?php
require_once 'lib/razorpay/Razorpay.php';
use Razorpay\Api\Api;
$api = new Api('rzp_test_R58XmEHuPvt3G7
', 'npUO84Ar2whEDvrJhq9xNX2M
');
try {
    $order = $api->order->create([
        'amount' => 500,
        'currency' => 'INR',
        'receipt' => 'test_' . time(),
        'payment_capture' => 1
    ]);
    echo "Order created: " . $order['id'];
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>