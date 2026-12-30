<?php

namespace App\OrderService\Contracts;

interface InventoryGateway
{
    /**
     * @param  array<int, array{fruit_id: int, quantity_kg: float, is_promotion?: bool, promotion_batch_id?: int|null}>  $items
     * @return array<int, array{
     *     inventory_batch_id: int,
     *     fruit_id: int,
     *     quantity_kg: float,
     *     is_promotion?: bool,
     *     unit_cost_per_kg?: float|null
     * }>
     */
    public function reserve(int $orderId, array $items): array;

    public function assertReserved(int $orderId): string;

    public function confirm(int $orderId): void;

    public function release(int $orderId): void;
}
