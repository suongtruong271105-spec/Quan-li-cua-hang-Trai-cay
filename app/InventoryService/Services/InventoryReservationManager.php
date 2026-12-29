<?php

namespace App\InventoryService\Services;

use App\InventoryService\Models\InventoryReservation;
use App\InventoryService\Models\InventoryReservationItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InventoryService\Models\InventoryBatch;
use InventoryService\Models\InventoryMovement;
use RuntimeException;

class InventoryReservationManager
{
    /**
     * @param  array<int, array{fruit_id: int, quantity_kg: float|int, promotion_id?: int|null}>  $items
     */
    public function reserve(int $orderId, array $items): InventoryReservation
    {
        $today = Carbon::today()->toDateString();

        return DB::connection('inventory_sqlite')->transaction(function () use ($orderId, $items, $today): InventoryReservation {
            // Nhóm theo fruit_id + promotion_id để tách riêng hàng thường và hàng khuyến mãi
            $requested = collect($items)
                ->groupBy(fn(array $item): string => (int) $item['fruit_id'] . ':' . ($item['promotion_id'] ?? 'null'))
                ->map(fn($group): array => [
                    'fruit_id' => (int) $group->first()['fruit_id'],
                    'promotion_id' => isset($group->first()['promotion_id']) ? (int) $group->first()['promotion_id'] : null,
                    'quantity_kg' => round((float) $group->sum('quantity_kg'), 2),
                ]);

            $existing = InventoryReservation::query()->where('order_id', $orderId)->first();
            if ($existing) {
                $existingItems = $existing->items()
                    ->get()
                    ->groupBy(fn($item): string => (int) $item->fruit_id . ':' . ($item->promotion_id ?? 'null'))
                    ->map(fn($group): float => round((float) $group->sum('quantity_kg'), 2))
                    ->all();

                $requestedQuantities = $requested
                    ->map(fn(array $entry): float => $entry['quantity_kg'])
                    ->all();

                ksort($requestedQuantities);
                ksort($existingItems);

                if ($existingItems !== $requestedQuantities) {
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

            foreach ($requested as $entry) {
                $fruitId = $entry['fruit_id'];
                $promotionId = $entry['promotion_id'];
                $quantityKg = $entry['quantity_kg'];

                $batchQuery = InventoryBatch::query()
                    ->where('fruit_id', $fruitId)
                    ->where('quantity_kg', '>', 0)
                    ->where('status', '!=', 'disposed')
                    ->whereDate('expiry_date', '>=', $today)
                    ->orderBy('expiry_date') // FEFO: hết hạn trước ưu tiên trước
                    ->orderBy('import_date')
                    ->orderBy('id');

                if ($promotionId !== null) {
                    $batchQuery->where('promotion_id', $promotionId);
                } else {
                    $batchQuery->whereNull('promotion_id');
                }

                $batches = $batchQuery->lockForUpdate()->get();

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
                    fn(InventoryBatch $batch): float => max(
                        0,
                        (float) $batch->quantity_kg - (float) ($reservedByBatch[$batch->id] ?? 0),
                    ),
                ), 2);

                if ($availableKg < $quantityKg) {
                    $label = $promotionId !== null ? "ưu đãi #{$promotionId}" : 'thông thường';
                    throw new RuntimeException(
                        "Trái cây ID {$fruitId} ({$label}) không đủ tồn kho khả dụng (Cần: {$quantityKg} kg, Hiện còn: {$availableKg} kg).",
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

                    $reservedKg = round($reservedKg, 2);
                    $unitCost = round((float) $batch->unit_cost, 2);

                    InventoryReservationItem::create([
                        'reservation_id' => $reservation->id,
                        'inventory_batch_id' => $batch->id,
                        'fruit_id' => $fruitId,
                        'quantity_kg' => $reservedKg,
                        'unit_cost' => $unitCost,
                        'promotion_id' => $promotionId,
                    ]);

                    InventoryMovement::create([
                        'inventory_batch_id' => $batch->id,
                        'fruit_id' => $fruitId,
                        'type' => 'reserve',
                        'quantity_change' => 0,
                        'quantity_before' => round((float) $batch->quantity_kg, 2),
                        'quantity_after' => round((float) $batch->quantity_kg, 2),
                        'unit_cost' => $unitCost,
                        'reference_type' => 'order',
                        'reference_id' => $orderId,
                        'note' => "Giữ {$reservedKg} kg cho đơn #{$orderId}" . ($promotionId !== null ? " (KM #{$promotionId})" : ''),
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

                $beforeQty = round((float) $batch->quantity_kg, 2);
                $exportQty = round((float) $item->quantity_kg, 2);

                if ($beforeQty < $exportQty) {
                    throw new RuntimeException('Reserved inventory is no longer available.', 409);
                }

                $afterQty = round($beforeQty - $exportQty, 2);
                $batch->quantity_kg = $afterQty;
                if ($afterQty <= 0) {
                    $batch->status = 'depleted';
                }
                $batch->save();

                InventoryMovement::create([
                    'inventory_batch_id' => $batch->id,
                    'fruit_id' => (int) $item->fruit_id,
                    'type' => 'export',
                    'quantity_change' => -$exportQty,
                    'quantity_before' => $beforeQty,
                    'quantity_after' => $afterQty,
                    'unit_cost' => round((float) ($item->unit_cost ?? $batch->unit_cost), 2),
                    'reference_type' => 'order',
                    'reference_id' => $orderId,
                    'note' => "Xuất kho xác nhận đơn #{$orderId}" . ($item->promotion_id ? " (KM #{$item->promotion_id})" : ''),
                ]);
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

            foreach ($reservation->items as $item) {
                $batch = InventoryBatch::query()->whereKey($item->inventory_batch_id)->first();
                if (! $batch) {
                    continue;
                }

                InventoryMovement::create([
                    'inventory_batch_id' => $batch->id,
                    'fruit_id' => (int) $item->fruit_id,
                    'type' => 'release',
                    'quantity_change' => 0,
                    'quantity_before' => round((float) $batch->quantity_kg, 2),
                    'quantity_after' => round((float) $batch->quantity_kg, 2),
                    'unit_cost' => round((float) ($item->unit_cost ?? $batch->unit_cost), 2),
                    'reference_type' => 'order',
                    'reference_id' => $orderId,
                    'note' => "Giải phóng {$item->quantity_kg} kg từ đơn hủy/hết hạn #{$orderId}",
                ]);
            }

            $reservation->update([
                'status' => 'released',
                'released_at' => now(),
            ]);

            return $reservation;
        });
    }
}
