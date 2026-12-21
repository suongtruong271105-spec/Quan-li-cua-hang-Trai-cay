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
     * @param  array<int, array{fruit_id: int, quantity_kg: float|int}>  $items
     */
    public function reserve(int $orderId, array $items): InventoryReservation
    {
        return DB::connection('inventory_sqlite')->transaction(function () use ($orderId, $items): InventoryReservation {
            $requested = collect($items)
                ->groupBy(fn (array $item): int => (int) $item['fruit_id'])
                ->map(fn ($fruitItems): float => round((float) $fruitItems->sum('quantity_kg'), 2));

            $existing = InventoryReservation::query()->where('order_id', $orderId)->first();
            if ($existing) {
                $existingItems = $existing->items()
                    ->get()
                    ->groupBy('fruit_id')
                    ->map(fn ($fruitItems): float => round((float) $fruitItems->sum('quantity_kg'), 2));

                $requestedQuantities = $requested->all();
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

            foreach ($requested as $fruitId => $quantityKg) {
                $batches = InventoryBatch::query()
                    ->where('fruit_id', (int) $fruitId)
                    ->where('quantity_kg', '>', 0)
                    ->orderBy('import_date')
                    ->orderBy('expiry_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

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
                    throw new RuntimeException(
                        "Trái cây ID {$fruitId} không đủ tồn kho khả dụng (Cần: {$quantityKg} kg, Hiện còn: {$availableKg} kg).",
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
                        'fruit_id' => (int) $fruitId,
                        'quantity_kg' => round($reservedKg, 2),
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
