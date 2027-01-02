<?php

namespace App\InventoryService\Services;

use App\InventoryService\Models\InventoryReservation;
use App\InventoryService\Models\InventoryReservationItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InventoryService\Models\InventoryBatch;
use InventoryService\Models\InventoryMovement;
use RuntimeException;

class InventoryReservationManager
{
    /**
     * @param  array<int, array{fruit_id: int, quantity_kg: float|int, promotion_id?: int|null, is_promotion?: bool, promotion_batch_id?: int|null}>  $items
     */
    public function reserve(int $orderId, array $items): InventoryReservation
    {
        $today = Carbon::today()->toDateString();
        $requestedGroups = collect($items)
            ->groupBy(function (array $item): string {
                $promotionBatchId = isset($item['promotion_batch_id']) ? (int) $item['promotion_batch_id'] : null;
                $promotionId = isset($item['promotion_id']) ? (int) $item['promotion_id'] : null;
                $isPromotion = (bool) ($item['is_promotion'] ?? false) || $promotionBatchId !== null || $promotionId !== null;

                return implode(':', [
                    (int) $item['fruit_id'],
                    $promotionId ?? 'null',
                    $isPromotion ? '1' : '0',
                    $promotionBatchId ?? 'any',
                ]);
            })
            ->map(function ($groupItems): array {
                $first = $groupItems->first();
                $promotionBatchId = isset($first['promotion_batch_id']) ? (int) $first['promotion_batch_id'] : null;

                return [
                    'fruit_id' => (int) $first['fruit_id'],
                    'promotion_id' => isset($first['promotion_id']) ? (int) $first['promotion_id'] : null,
                    'is_promotion' => (bool) ($first['is_promotion'] ?? false) || $promotionBatchId !== null || isset($first['promotion_id']),
                    'promotion_batch_id' => $promotionBatchId,
                    'quantity_kg' => round((float) $groupItems->sum('quantity_kg'), 2),
                ];
            })
            ->values();

        return DB::connection('inventory_sqlite')->transaction(function () use ($orderId, $requestedGroups, $today): InventoryReservation {
            $existing = InventoryReservation::query()->where('order_id', $orderId)->first();
            if ($existing) {
                if (! $this->reservationMatches($existing, $requestedGroups)) {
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
                $promotionId = $group['promotion_id'];
                $isPromotion = $group['is_promotion'];
                $promotionBatchId = $group['promotion_batch_id'];
                $quantityKg = $group['quantity_kg'];

                $batchesQuery = InventoryBatch::query()
                    ->where('fruit_id', $fruitId)
                    ->where('quantity_kg', '>', 0)
                    ->where('status', '!=', 'disposed')
                    ->where('status', '!=', 'depleted')
                    ->whereDate('expiry_date', '>=', $today);

                if ($promotionBatchId !== null) {
                    $batchesQuery->whereKey($promotionBatchId)
                        ->where('is_promotion', true);
                } elseif ($promotionId !== null) {
                    $batchesQuery->where('promotion_id', $promotionId);
                } else {
                    $batchesQuery->where('is_promotion', $isPromotion);
                    if (! $isPromotion) {
                        $batchesQuery->whereNull('promotion_id');
                    }
                }

                $batches = $batchesQuery
                    ->orderBy('expiry_date')
                    ->orderBy('import_date')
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
                    $reservedKg = round(min($batchAvailableKg, $remainingKg), 2);
                    if ($reservedKg <= 0) {
                        continue;
                    }

                    $unitCost = round((float) ($batch->cost_price_per_kg ?? $batch->unit_cost), 2);
                    $itemPromotionId = $promotionId ?? $batch->promotion_id;

                    InventoryReservationItem::create([
                        'reservation_id' => $reservation->id,
                        'inventory_batch_id' => $batch->id,
                        'fruit_id' => $fruitId,
                        'quantity_kg' => $reservedKg,
                        'unit_cost' => $unitCost,
                        'promotion_id' => $itemPromotionId,
                        'is_promotion' => (bool) $batch->is_promotion || $itemPromotionId !== null,
                        'unit_cost_per_kg' => $unitCost,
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
                        'note' => "Giữ {$reservedKg} kg cho đơn #{$orderId}".($itemPromotionId !== null ? " (KM #{$itemPromotionId})" : ''),
                    ]);

                    $remainingKg = round($remainingKg - $reservedKg, 2);
                }
            }

            return $reservation->load('items');
        });
    }

    /**
     * @param  Collection<int, array{fruit_id: int, promotion_id: int|null, is_promotion: bool, promotion_batch_id: int|null, quantity_kg: float}>  $requestedGroups
     */
    private function reservationMatches(InventoryReservation $reservation, Collection $requestedGroups): bool
    {
        $existingItems = $reservation->items()->get();

        $requestedTotals = $requestedGroups
            ->groupBy(fn (array $item): string => $this->reservationGroupKey($item['fruit_id'], $item['promotion_id'], $item['is_promotion']))
            ->map(fn ($items): float => round((float) $items->sum('quantity_kg'), 2))
            ->all();
        $existingTotals = $existingItems
            ->groupBy(fn (InventoryReservationItem $item): string => $this->reservationGroupKey(
                (int) $item->fruit_id,
                $item->promotion_id !== null ? (int) $item->promotion_id : null,
                (bool) $item->is_promotion,
            ))
            ->map(fn ($items): float => round((float) $items->sum('quantity_kg'), 2))
            ->all();

        ksort($requestedTotals);
        ksort($existingTotals);
        if ($requestedTotals !== $existingTotals) {
            return false;
        }

        foreach ($requestedGroups->whereNotNull('promotion_batch_id') as $group) {
            $reservedForBatch = round((float) $existingItems
                ->where('fruit_id', $group['fruit_id'])
                ->where('inventory_batch_id', $group['promotion_batch_id'])
                ->where('is_promotion', true)
                ->sum('quantity_kg'), 2);

            if ($reservedForBatch < $group['quantity_kg']) {
                return false;
            }
        }

        return true;
    }

    private function reservationGroupKey(int $fruitId, ?int $promotionId, bool $isPromotion): string
    {
        return "{$fruitId}:".($promotionId ?? 'null').':'.($isPromotion ? '1' : '0');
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
                    'unit_cost' => round((float) ($item->unit_cost_per_kg ?? $item->unit_cost ?? $batch->cost_price_per_kg ?? $batch->unit_cost), 2),
                    'reference_type' => 'order',
                    'reference_id' => $orderId,
                    'note' => "Xuất kho xác nhận đơn #{$orderId}".($item->promotion_id ? " (KM #{$item->promotion_id})" : ''),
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
