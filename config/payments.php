<?php

return [
    'default' => env('PAYMENT_PROVIDER', 'vnpay'),

    'frontend_return_url' => env(
        'PAYMENT_FRONTEND_RETURN_URL',
        'http://127.0.0.1:8000/customer/orders',
    ),

    'reservation_minutes' => (int) env('INVENTORY_RESERVATION_MINUTES', 15),

    'vnpay' => [
        'tmn_code' => env('VNPAY_TMN_CODE'),
        'hash_secret' => env('VNPAY_HASH_SECRET'),
        'payment_url' => env(
            'VNPAY_PAYMENT_URL',
            'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html',
        ),
        'return_url' => env(
            'VNPAY_RETURN_URL',
            'http://127.0.0.1:8005/api/payments/vnpay/return',
        ),
        'version' => env('VNPAY_VERSION', '2.1.0'),
        'command' => env('VNPAY_COMMAND', 'pay'),
        'order_type' => env('VNPAY_ORDER_TYPE', 'other'),
        'locale' => env('VNPAY_LOCALE', 'vn'),
    ],
];
