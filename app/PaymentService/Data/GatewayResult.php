<?php

namespace App\PaymentService\Data;

final readonly class GatewayResult
{
    public function __construct(
        public string $transactionReference,
        public int $amountSubunits,
        public string $providerTransactionId,
        public string $responseCode,
        public string $transactionStatus,
        public ?string $bankCode,
        public ?string $cardType,
        public ?string $paidAt,
    ) {}

    public function succeeded(): bool
    {
        return $this->responseCode === '00' && $this->transactionStatus === '00';
    }
}
