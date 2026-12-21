<?php

namespace App\PaymentService\Data;

use DateTimeImmutable;

final readonly class PaymentIntent
{
    public function __construct(
        public string $transactionReference,
        public int $amount,
        public string $orderInfo,
        public string $returnUrl,
        public string $ipAddress,
        public DateTimeImmutable $expiresAt,
    ) {}
}
