<?php

namespace App\PaymentService\Data;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class PaymentOrderContext
{
    public function __construct(
        public int $id,
        public int $userId,
        public int $amount,
        public string $status,
        public DateTimeImmutable $reservationExpiresAt,
    ) {
        if ($this->id < 1 || $this->userId < 1 || $this->amount < 1) {
            throw new InvalidArgumentException('Order payment context is invalid.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) ($data['id'] ?? 0),
            userId: (int) ($data['user_id'] ?? 0),
            amount: (int) round((float) ($data['total_amount'] ?? 0)),
            status: (string) ($data['status'] ?? ''),
            reservationExpiresAt: new DateTimeImmutable((string) ($data['reservation_expires_at'] ?? '')),
        );
    }
}
