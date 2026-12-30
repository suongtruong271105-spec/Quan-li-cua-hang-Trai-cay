<?php

namespace App\InventoryService\Services;

use App\InventoryService\Models\InventoryReservation;
use App\InventoryService\Models\InventoryReservationItem;
use Illuminate\Support\Facades\DB;
use InventoryService\Models\InventoryBatch;
use RuntimeException;

class InventoryReservationManager
{
    /**
     * @param  array<int, array{fruit_id: int, quantity_kg: float|int, is_promotion?: bool, promotion_batch_id?: int|null}>  $items
     */
    public function reserve(int $orderId, array $items): InventoryReservation
    {
        return DB::connection('inventory_sqlite')->transaction(function () use ($orderId, $items): InventoryReservation {
            $requestedGroups = collect($items)
                ->groupBy(function (array $item): string {
                    $fruitId = (int) $item['fruit_id'];
                    $isPromotion = (bool) ($item['is_promotion'] ?? false) || ! empty($item['promotion_batch_id']);
                    $batchId = ! empty($item['promotion_batch_id']) ? (int) $item['promotion_batch_id'] : 0;

                    return "{$fruitId}:".($isPromotion ? '1' : '0').":{$batchId}";
                })
                ->map(function ($groupItems): array {
                    $first = $groupItems->first();
                    $isPromotion = (bool) ($first['is_promotion'] ?? false) || ! empty($first['promotion_batch_id']);
                    $batchId = ! empty($first['promotion_batch_id']) ? (int) $first['promotion_batch_id'] : null;

                    return [
                        'fruit_id' => (int) $first['fruit_id'],
                        'is_promotion' => $isPromotion,
                        'promotion_batch_id' => $batchId,
                        'quantity_kg' => round((float) $groupItems->sum('quantity_kg'), 2),
                    ];
                });

            $requestedByFruit = collect($items)
                ->groupBy(fn (array $item): int => (int) $item['fruit_id'])
                ->map(fn ($fruitItems): float => round((float) $fruitItems->sum('quantity_kg'), 2));

            $existing = InventoryReservation::query()->where('order_id', $orderId)->first();
            if ($existing) {
                $existingItems = $existing->items()
                    ->get()
                    ->groupBy('fruit_id')
                    ->map(fn ($fruitItems): float => round((float) $fruitItems->sum('quantity_kg'), 2));

                $requestedQuantities = $requestedByFruit->all();
                $existingQuantities = $existingItems->all();
                ksort($requestedQuantities);
                ksort($existingQuantities);

                if ($existingQuantities !== $requestedQuantities) {
                    throw new RuntimeException('Reservation already exists with different items.');
                }

                if (in_array($existing->status, ['reserved', 'confirmed'], true)) {
                    return $existing->load('items');
                }

                throw new RuntimeException('Inventory reservation is no longer active.');
            }

            $reservation = InventoryReservation::create([
                'order_id' => $orderId,
                'status' => 'reserved',
                'expires_at' => now()->addMinutes(
                    (int) config('payments.reservation_minutes', 15),
                ),
            ]);

            foreach ($requestedGroups as $group) {
                $fruitId = $group['fruit_id'];
                $quantityKg = $group['quantity_kg'];
                $isPromotion = $group['is_promotion'];
                $promotionBatchId = $group['promotion_batch_id'];

                $batchesQuery = InventoryBatch::query()
                    ->where('fruit_id', $fruitId)
                    ->where('quantity_kg', '>', 0);

                if ($promotionBatchId !== null) {
                    $batchesQuery->whereKey($promotionBatchId);
                    if ($isPromotion) {
                        $batchesQuery->where('is_promotion', true);
                    }
                } else {
                    $batchesQuery->where('is_promotion', $isPromotion);
                }

                $batches = $batchesQuery
                    ->orderBy('import_date')
                    ->orderBy('expiry_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($promotionBatchId !== null && $batches->isEmpty()) {
                    throw new RuntimeException(
                        "Không tìm thấy lô khuyến mãi #{$promotionBatchId} khả dụng cho trái cây ID {$fruitId}.",
                        422,
                    );
                }

                $reservedByBatch = DB::connection('inventory_sqlite')
                    ->table('inventory_reservation_items as items')
                    ->join('inventory_reservations as reservations', 'reservations.id', '=', 'items.reservation_id')
                    ->whereIn('items.inventory_batch_id', $batches->pluck('id'))
                    ->where('reservations.status', 'reserved')
                    ->where('reservations.expires_at', '>', now())
                    ->groupBy('items.inventory_batch_id')
                    ->selectRaw('items.inventory_batch_id, SUM(items.quantity_kg) as reserved_kg')
                    ->pluck('reserved_kg', 'inventory_batch_id');

                $availableKg = round((float) $batches->sum(
                    fn (InventoryBatch $batch): float => max(
                        0,
                        (float) $batch->quantity_kg - (float) ($reservedByBatch[$batch->id] ?? 0),
                    ),
                ), 2);

                if ($availableKg < $quantityKg) {
                    $label = $isPromotion ? 'tồn kho khuyến mãi khả dụng' : 'tồn kho khả dụng';

                    throw new RuntimeException(
                        "Trái cây ID {$fruitId} không đủ {$label} (Cần: {$quantityKg} kg, Hiện còn: {$availableKg} kg).",
                        422,
                    );
                }

                $remainingKg = $quantityKg;
                foreach ($batches as $batch) {
                    if ($remainingKg <= 0) {
                        break;
                    }

                    $batchAvailableKg = max(
                        0,
                        (float) $batch->quantity_kg - (float) ($reservedByBatch[$batch->id] ?? 0),
                    );
                    $reservedKg = min($batchAvailableKg, $remainingKg);

                    if ($reservedKg <= 0) {
                        continue;
                    }

                    InventoryReservationItem::create([
                        'reservation_id' => $reservation->id,
                        'inventory_batch_id' => $batch->id,
                        'fruit_id' => $fruitId,
                        'quantity_kg' => round($reservedKg, 2),
                        'is_promotion' => (bool) $batch->is_promotion,
                        'unit_cost_per_kg' => $batch->cost_price_per_kg !== null ? (float) $batch->cost_price_per_kg : null,
                    ]);

                    $remainingKg = round($remainingKg - $reservedKg, 2);
                }
            }

            return $reservation->load('items');
        });
    }

    public function confirm(int $orderId): InventoryReservation
    {
        return DB::connection('inventory_sqlite')->transaction(function () use ($orderId): InventoryReservation {
            $reservation = InventoryReservation::query()
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($reservation->status === 'confirmed') {
                return $reservation->load('items');
            }

            if ($reservation->status !== 'reserved' || $reservation->expires_at->isPast()) {
                throw new RuntimeException('Inventory reservation is expired or inactive.', 409);
            }

            foreach ($reservation->items as $item) {
                $batch = InventoryBatch::query()
                    ->whereKey($item->inventory_batch_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((float) $batch->quantity_kg < (float) $item->quantity_kg) {
                    throw new RuntimeException('Reserved inventory is no longer available.', 409);
                }

                $batch->quantity_kg = round(
                    (float) $batch->quantity_kg - (float) $item->quantity_kg,
                    2,
                );
                $batch->save();
            }

            $reservation->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
            ]);

            return $reservation->load('items');
        });
    }

    public function assertReserved(int $orderId): InventoryReservation
    {
        $reservation = InventoryReservation::query()
            ->where('order_id', $orderId)
            ->where('status', 'reserved')
            ->where('expires_at', '>', now())
            ->first();

        if (! $reservation) {
            throw new RuntimeException('No active inventory reservation exists for this order.', 409);
        }

        return $reservation;
    }

    public function release(int $orderId): ?InventoryReservation
    {
        return DB::connection('inventory_sqlite')->transaction(function () use ($orderId): ?InventoryReservation {
            $reservation = InventoryReservation::query()
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $reservation || $reservation->status === 'released') {
                return $reservation;
            }

            if ($reservation->status === 'confirmed') {
                throw new RuntimeException('Confirmed inventory cannot be released.', 409);
            }

            $reservation->update([
                'status' => 'released',
                'released_at' => now(),
            ]);

            return $reservation;
        });
    }
}
