<?php

namespace App\PaymentService\Contracts;

use App\PaymentService\Data\PaymentOrderContext;

interface OrderServiceClient
{
    public function getPaymentContext(int $orderId): PaymentOrderContext;

    public function notifyPayment(
        int $orderId,
        int $paymentId,
        int $amount,
        string $status,
        string $transactionReference,
    ): void;
}
