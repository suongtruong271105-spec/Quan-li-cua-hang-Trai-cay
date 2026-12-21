<?php

namespace App\OrderService\Contracts;

interface InventoryGateway
{
    /**
     * @param  array<int, array{fruit_id: int, quantity_kg: float}>  $items
     */
    public function reserve(int $orderId, array $items): void;

    public function assertReserved(int $orderId): string;

    public function confirm(int $orderId): void;

    public function release(int $orderId): void;
}
