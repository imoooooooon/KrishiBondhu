<?php

/*
| F26 online payments (test environment). The smallest and largest amount SSLCommerz accepts for one payment, in taka.
| The order page names these amounts in words (PaymentService::message and lang/bn.json), so change them together.
| The test store's id and password are in config/services.php ("sslcommerz").
*/
return [
    'min_amount' => '10',
    'max_amount' => '500000',
];
