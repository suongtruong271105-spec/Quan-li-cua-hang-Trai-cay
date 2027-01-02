<?php

namespace InventoryService\Controllers;

use App\Http\Controllers\Controller;
use App\InventoryService\Services\InventoryReservationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InventoryService\Models\InventoryBatch;
use InventoryService\Models\InventoryDisposal;
use InventoryService\Models\InventoryMovement;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryReservationManager $reservations,
    ) {}

    /**
     * Tính lượng hàng đang được giữ (status = reserved) theo từng lô
     */
    private function getReservedMap(): array
    {
        return DB::connection('inventory_sqlite')
            ->table('inventory_reservation_items as iri')
            ->join('inventory_reservations as ir', 'ir.id', '=', 'iri.reservation_id')
            ->where('ir.status', 'reserved')
            ->where('ir.expires_at', '>', Carbon::now())
            ->groupBy('iri.inventory_batch_id')
            ->selectRaw('iri.inventory_batch_id, SUM(iri.quantity_kg) as reserved_kg')
            ->pluck('reserved_kg', 'inventory_batch_id')
            ->map(fn ($v) => round((float) $v, 2))
            ->toArray();
    }

    /**
     * POST /api/inventory - Nhập lô hàng mới (có giá nhập/kg, tự tính tổng chi phí)
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fruit_id' => 'required|integer|min:1',
            'batch_code' => 'nullable|string|max:50',
            'quantity_kg' => 'required|numeric|min:0.1',
            'unit_cost' => 'nullable|numeric|min:0',
            'import_date' => 'required|date',
            'expiry_date' => 'required|date|after_or_equal:import_date',
            'is_promotion' => 'sometimes|boolean',
            'cost_price_per_kg' => 'sometimes|nullable|numeric|min:0',
            'promotion_price_per_kg' => 'sometimes|nullable|numeric|min:0',
        ]);

        $qty = round((float) $validated['quantity_kg'], 2);
        $unitCost = round((float) ($validated['unit_cost'] ?? $validated['cost_price_per_kg'] ?? 0), 2);
        $totalCost = round($qty * $unitCost, 2);

        $batch = DB::connection('inventory_sqlite')->transaction(function () use ($validated, $qty, $unitCost, $totalCost, $request) {
            $batch = InventoryBatch::create([
                'fruit_id' => (int) $validated['fruit_id'],
                'batch_code' => $validated['batch_code'] ?? null,
                'initial_quantity_kg' => $qty,
                'quantity_kg' => $qty,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'import_date' => $validated['import_date'],
                'expiry_date' => $validated['expiry_date'],
                'status' => 'active',
                'promotion_id' => null,
                'is_promotion' => (bool) ($validated['is_promotion'] ?? false),
                'cost_price_per_kg' => isset($validated['cost_price_per_kg'])
                    ? round((float) $validated['cost_price_per_kg'], 2)
                    : $unitCost,
                'promotion_price_per_kg' => isset($validated['promotion_price_per_kg'])
                    ? round((float) $validated['promotion_price_per_kg'], 2)
                    : null,
            ]);

            if (! $batch->batch_code) {
                $batch->batch_code = sprintf('LO-%s-%03d', Carbon::parse($batch->import_date)->format('dm'), $batch->id);
                $batch->save();
            }

            InventoryMovement::create([
                'inventory_batch_id' => $batch->id,
                'fruit_id' => $batch->fruit_id,
                'type' => 'import',
                'quantity_change' => $qty,
                'quantity_before' => 0,
                'quantity_after' => $qty,
                'unit_cost' => $unitCost,
                'reference_type' => 'manual',
                'reference_id' => $batch->id,
                'note' => "Nhập lô mới {$batch->batch_code}",
                'created_by' => optional($request->user('api'))->id,
            ]);

            return $batch;
        });

        return response()->json([
            'message' => 'Nhập lô hàng thành công',
            'data' => $batch,
        ], 201);
    }

    /**
     * GET /api/inventory?fruit_id=1 - Danh sách lô theo FEFO & tồn kho 3 mức
     */
    public function index(Request $request): JsonResponse
    {
        $fruitId = $request->query('fruit_id');
        $includeEmpty = filter_var($request->query('include_empty', false), FILTER_VALIDATE_BOOLEAN);
        $today = Carbon::today();
        $reservedMap = $this->getReservedMap();

        $query = InventoryBatch::query()
            ->orderBy('expiry_date', 'asc')
            ->orderBy('import_date', 'asc')
            ->orderBy('id', 'asc');

        if (! $includeEmpty) {
            $query->where('quantity_kg', '>', 0);
        }

        if ($fruitId !== null && $fruitId !== '') {
            $query->where('fruit_id', (int) $fruitId);
        }

        $batches = $query->get()->map(function ($batch) use ($today, $reservedMap) {
            $expiry = Carbon::parse($batch->expiry_date)->startOfDay();
            $daysRemaining = (int) $today->diffInDays($expiry, false);

            $actualKg = round((float) $batch->quantity_kg, 2);
            $reservedKg = round((float) ($reservedMap[$batch->id] ?? 0), 2);
            $isExpired = $daysRemaining < 0;
            $isDisposed = $batch->status === 'disposed';
            $isSellable = ! $isExpired && ! $isDisposed && $actualKg > 0;

            $availableKg = $isSellable ? max(0.0, round($actualKg - $reservedKg, 2)) : 0.0;

            $expiryStatus = 'normal';
            if ($isDisposed) {
                $expiryStatus = 'disposed';
            } elseif ($isExpired) {
                $expiryStatus = 'expired';
            } elseif ($daysRemaining < 3) {
                $expiryStatus = 'expiring_soon';
            }

            $batch->days_remaining = $daysRemaining;
            $batch->is_expiring_soon = $expiryStatus === 'expiring_soon';
            $batch->is_expired = $isExpired;
            $batch->expiry_status = $expiryStatus;
            $batch->reserved_kg = $reservedKg;
            $batch->available_kg = $availableKg;
            $batch->inventory_value = round($actualKg * (float) $batch->unit_cost, 2);

            return $batch;
        });

        $actualStockKg = round((float) $batches->sum('quantity_kg'), 2);
        $reservedStockKg = round((float) $batches->sum('reserved_kg'), 2);
        $regularAvailableKg = round((float) $batches
            ->filter(fn ($batch): bool => ! $batch->is_promotion && $batch->promotion_id === null)
            ->sum('available_kg'), 2);
        $promoAvailableKg = round((float) $batches
            ->filter(fn ($batch): bool => $batch->is_promotion || $batch->promotion_id !== null)
            ->sum('available_kg'), 2);
        $totalInventoryValue = round((float) $batches->sum('inventory_value'), 2);

        return response()->json([
            'fruit_id' => ($fruitId !== null && $fruitId !== '') ? (int) $fruitId : 'all',
            'total_stock_kg' => $actualStockKg, // giữ field cũ cho tương thích
            'actual_stock_kg' => $actualStockKg,
            'reserved_stock_kg' => $reservedStockKg,
            'available_stock_kg' => $regularAvailableKg,
            'promo_available_kg' => $promoAvailableKg,
            'total_inventory_value' => $totalInventoryValue,
            'total_batches' => $batches->count(),
            'batches' => $batches->values(),
        ], 200);
    }

    /**
     * GET /api/inventory/summary - Tổng hợp tồn kho 3 mức theo từng trái cây
     */
    public function summary(): JsonResponse
    {
        $today = Carbon::today();
        $reservedMap = $this->getReservedMap();

        $batches = InventoryBatch::query()->where('quantity_kg', '>', 0)->get();

        $summary = $batches->groupBy('fruit_id')->map(function ($group, $fruitId) use ($today, $reservedMap) {
            $actual = 0.0;
            $reserved = 0.0;
            $available = 0.0;
            $promoAvailable = 0.0;
            $expiredKg = 0.0;
            $value = 0.0;

            foreach ($group as $batch) {
                $qty = (float) $batch->quantity_kg;
                $res = (float) ($reservedMap[$batch->id] ?? 0);
                $daysRemaining = (int) $today->diffInDays(Carbon::parse($batch->expiry_date)->startOfDay(), false);

                $actual += $qty;
                $reserved += $res;
                $value += $qty * (float) $batch->unit_cost;

                if ($daysRemaining < 0 || $batch->status === 'disposed') {
                    $expiredKg += $qty;
                } else {
                    $avail = max(0.0, $qty - $res);
                    if ($batch->is_promotion || $batch->promotion_id !== null) {
                        $promoAvailable += $avail;
                    } else {
                        $available += $avail;
                    }
                }
            }

            return [
                'fruit_id' => (int) $fruitId,
                'actual_stock_kg' => round($actual, 2),
                'reserved_stock_kg' => round($reserved, 2),
                'available_stock_kg' => round($available, 2),
                'promo_available_kg' => round($promoAvailable, 2),
                'expired_stock_kg' => round($expiredKg, 2),
                'inventory_value' => round($value, 2),
            ];
        })->values();

        return response()->json([
            'total_items' => $summary->count(),
            'data' => $summary,
        ]);
    }

    /**
     * GET /api/inventory/expiring?days=3 - Cảnh báo lô cận hạn (< 3 ngày) và đã hết hạn
     */
    public function expiring(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 3);
        $today = Carbon::today();
        $thresholdDate = $today->copy()->addDays($days)->toDateString();

        $batches = InventoryBatch::query()
            ->where('quantity_kg', '>', 0)
            ->where('status', '!=', 'disposed')
            ->whereDate('expiry_date', '<=', $thresholdDate)
            ->orderBy('expiry_date', 'asc')
            ->orderBy('import_date', 'asc')
            ->get()
            ->map(function ($batch) use ($today) {
                $expiry = Carbon::parse($batch->expiry_date)->startOfDay();
                $daysRemaining = (int) $today->diffInDays($expiry, false);

                $batch->days_remaining = $daysRemaining;
                $batch->is_expiring_soon = $daysRemaining >= 0;
                $batch->is_expired = $daysRemaining < 0;
                $batch->warning_status = $daysRemaining < 0 ? 'Đã hết hạn' : 'Cận hạn';
                $batch->suggested_action = $daysRemaining < 0 ? 'Khóa bán, tiêu hủy' : 'Đề xuất khuyến mãi';

                return $batch;
            });

        return response()->json([
            'filter_days' => $days,
            'total_warnings' => $batches->count(),
            'batches' => $batches->values(),
        ], 200);
    }

    /**
     * GET /api/inventory/cost-stats?fruit_id=1 - API giá nhập cho Product Service
     */
    public function costStats(Request $request): JsonResponse
    {
        $fruitId = $request->query('fruit_id');

        $query = InventoryBatch::query()
            ->orderBy('import_date', 'desc')
            ->orderBy('id', 'desc');

        if ($fruitId !== null && $fruitId !== '') {
            $query->where('fruit_id', (int) $fruitId);
        }

        $stats = $query->get()->groupBy('fruit_id')->map(function ($batches, $id) {
            $latest = $batches->first();
            $previous = $batches->skip(1)->first();

            $activeBatches = $batches->where('quantity_kg', '>', 0)->where('status', '!=', 'disposed');
            $totalQty = (float) $activeBatches->sum('quantity_kg');
            $totalVal = (float) $activeBatches->sum(fn ($b) => (float) $b->quantity_kg * (float) $b->unit_cost);
            $weightedAvgCost = $totalQty > 0 ? round($totalVal / $totalQty, 2) : round((float) $latest->unit_cost, 2);

            $latestCost = round((float) $latest->unit_cost, 2);
            $prevCost = $previous ? round((float) $previous->unit_cost, 2) : null;
            $changePercent = ($prevCost !== null && $prevCost > 0)
                ? round((($latestCost - $prevCost) / $prevCost) * 100, 2)
                : 0.0;

            return [
                'fruit_id' => (int) $id,
                'latest_unit_cost' => $latestCost,
                'previous_unit_cost' => $prevCost,
                'cost_change_percent' => $changePercent,
                'weighted_average_cost' => $weightedAvgCost,
                'active_stock_kg' => round($totalQty, 2),
                'latest_import_date' => $latest->import_date?->format('Y-m-d'),
            ];
        })->values();

        return response()->json([
            'data' => ($fruitId !== null && $fruitId !== '') ? $stats->first() : $stats,
        ]);
    }

    /**
     * PATCH /api/inventory/batches/{id}/promotion - Gắn hoặc gỡ promotion_id cho lô cận hạn
     */
    public function assignPromotion(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'promotion_id' => 'nullable|integer|min:1',
        ]);

        $batch = InventoryBatch::findOrFail($id);

        if ($validated['promotion_id'] !== null && Carbon::parse($batch->expiry_date)->startOfDay()->lt(Carbon::today())) {
            return response()->json([
                'message' => 'Không thể gắn khuyến mãi cho lô đã hết hạn.',
            ], 422);
        }

        $batch->promotion_id = $validated['promotion_id'];
        $batch->is_promotion = $validated['promotion_id'] !== null;
        $batch->save();

        return response()->json([
            'message' => $batch->promotion_id ? 'Đã gắn khuyến mãi cho lô hàng.' : 'Đã gỡ khuyến mãi khỏi lô hàng.',
            'data' => $batch,
        ]);
    }

    /**
     * POST /api/inventory/dispose - Tiêu hủy hàng hết hạn/hư hỏng (giữ nguyên bản ghi lô)
     */
    public function dispose(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'inventory_batch_id' => 'required|integer|min:1',
            'quantity_kg' => 'required|numeric|min:0.1',
            'reason' => 'required|in:expired,damaged,other',
            'note' => 'nullable|string|max:500',
        ]);

        try {
            $disposal = DB::connection('inventory_sqlite')->transaction(function () use ($validated, $request) {
                $batch = InventoryBatch::whereKey((int) $validated['inventory_batch_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $disposeQty = round((float) $validated['quantity_kg'], 2);
                $beforeQty = round((float) $batch->quantity_kg, 2);

                if ($disposeQty > $beforeQty) {
                    throw new \RuntimeException("Số lượng tiêu hủy ({$disposeQty} kg) vượt quá tồn thực tế của lô ({$beforeQty} kg).");
                }

                $afterQty = round($beforeQty - $disposeQty, 2);
                $unitCost = round((float) $batch->unit_cost, 2);
                $lossValue = round($disposeQty * $unitCost, 2);

                $batch->quantity_kg = $afterQty;
                if ($afterQty <= 0) {
                    $batch->status = 'disposed';
                    $batch->promotion_id = null;
                    $batch->is_promotion = false;
                }
                $batch->save();

                $userId = optional($request->user('api'))->id;

                $disposal = InventoryDisposal::create([
                    'inventory_batch_id' => $batch->id,
                    'fruit_id' => $batch->fruit_id,
                    'quantity_kg' => $disposeQty,
                    'unit_cost' => $unitCost,
                    'loss_value' => $lossValue,
                    'reason' => $validated['reason'],
                    'note' => $validated['note'] ?? null,
                    'disposed_by' => $userId,
                    'disposed_at' => Carbon::now(),
                ]);

                InventoryMovement::create([
                    'inventory_batch_id' => $batch->id,
                    'fruit_id' => $batch->fruit_id,
                    'type' => 'dispose',
                    'quantity_change' => -$disposeQty,
                    'quantity_before' => $beforeQty,
                    'quantity_after' => $afterQty,
                    'unit_cost' => $unitCost,
                    'reference_type' => 'disposal',
                    'reference_id' => $disposal->id,
                    'note' => "Tiêu hủy ({$validated['reason']}): ".($validated['note'] ?? ''),
                    'created_by' => $userId,
                ]);

                return $disposal;
            });

            return response()->json([
                'message' => 'Đã ghi nhận tiêu hủy hàng thành công.',
                'data' => $disposal,
            ], 201);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * GET /api/inventory/disposals - Danh sách & thống kê hao hụt tiêu hủy
     */
    public function disposals(Request $request): JsonResponse
    {
        $fruitId = $request->query('fruit_id');
        $query = InventoryDisposal::with('batch')->orderBy('disposed_at', 'desc');

        if ($fruitId !== null && $fruitId !== '') {
            $query->where('fruit_id', (int) $fruitId);
        }

        $items = $query->get();

        return response()->json([
            'total_disposed_kg' => round((float) $items->sum('quantity_kg'), 2),
            'total_loss_value' => round((float) $items->sum('loss_value'), 2),
            'total_records' => $items->count(),
            'data' => $items,
        ]);
    }

    /**
     * GET /api/inventory/movements - Lịch sử biến động tồn kho
     */
    public function movements(Request $request): JsonResponse
    {
        $fruitId = $request->query('fruit_id');
        $batchId = $request->query('inventory_batch_id');

        $query = InventoryMovement::query()->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        if ($fruitId !== null && $fruitId !== '') {
            $query->where('fruit_id', (int) $fruitId);
        }
        if ($batchId !== null && $batchId !== '') {
            $query->where('inventory_batch_id', (int) $batchId);
        }

        return response()->json([
            'data' => $query->limit(200)->get(),
        ]);
    }

    /**
     * POST /api/inventory/deduct - Trừ kho theo FEFO (chặn hết hạn, hỗ trợ đúng lô khuyến mãi)
     */
    public function deduct(Request $request): JsonResponse
    {
        if ($request->has('items')) {
            $validated = $request->validate([
                'items' => 'required|array|min:1',
                'items.*.fruit_id' => 'required|integer|min:1',
                'items.*.quantity_kg' => 'required|numeric|min:0.1',
                'items.*.promotion_id' => 'nullable|integer|min:1',
            ]);
            $items = $validated['items'];
        } else {
            $single = $request->validate([
                'fruit_id' => 'required|integer|min:1',
                'quantity_kg' => 'required|numeric|min:0.1',
                'promotion_id' => 'nullable|integer|min:1',
            ]);
            $items = [$single];
        }

        $today = Carbon::today()->toDateString();

        try {
            $deductionLogs = DB::connection('inventory_sqlite')->transaction(function () use ($items, $today, $request) {
                $logs = [];

                foreach ($items as $item) {
                    $fruitId = (int) $item['fruit_id'];
                    $neededKg = round((float) $item['quantity_kg'], 2);
                    $promotionId = isset($item['promotion_id']) ? (int) $item['promotion_id'] : null;

                    $batchQuery = InventoryBatch::where('fruit_id', $fruitId)
                        ->where('quantity_kg', '>', 0)
                        ->where('status', '!=', 'disposed')
                        ->whereDate('expiry_date', '>=', $today)
                        ->orderBy('expiry_date', 'asc') // FEFO: hết hạn trước xuất trước
                        ->orderBy('import_date', 'asc')
                        ->orderBy('id', 'asc');

                    if ($promotionId) {
                        $batchQuery->where('promotion_id', $promotionId);
                    } else {
                        $batchQuery->whereNull('promotion_id');
                    }

                    $batches = $batchQuery->lockForUpdate()->get();
                    $availableKg = round((float) $batches->sum('quantity_kg'), 2);

                    if ($availableKg < $neededKg) {
                        $label = $promotionId ? "khuyến mãi #{$promotionId}" : 'thông thường';
                        throw new \RuntimeException(
                            "Trái cây ID {$fruitId} ({$label}) không đủ tồn kho khả dụng (Cần: {$neededKg} kg, Hiện còn: {$availableKg} kg)."
                        );
                    }

                    $remainingToDeduct = $neededKg;
                    $affectedBatches = [];
                    $totalCogs = 0.0;

                    foreach ($batches as $batch) {
                        if ($remainingToDeduct <= 0) {
                            break;
                        }

                        $batchQty = (float) $batch->quantity_kg;
                        $takeKg = min($batchQty, $remainingToDeduct);
                        $newQty = round($batchQty - $takeKg, 2);
                        $unitCost = round((float) $batch->unit_cost, 2);

                        $batch->quantity_kg = $newQty;
                        if ($newQty <= 0) {
                            $batch->status = 'depleted';
                        }
                        $batch->save();

                        InventoryMovement::create([
                            'inventory_batch_id' => $batch->id,
                            'fruit_id' => $fruitId,
                            'type' => 'export',
                            'quantity_change' => -$takeKg,
                            'quantity_before' => $batchQty,
                            'quantity_after' => $newQty,
                            'unit_cost' => $unitCost,
                            'reference_type' => 'manual',
                            'note' => $promotionId ? "Xuất lô khuyến mãi #{$promotionId}" : 'Xuất kho bán thường (FEFO)',
                            'created_by' => optional($request->user('api'))->id,
                        ]);

                        $totalCogs += $takeKg * $unitCost;
                        $remainingToDeduct = round($remainingToDeduct - $takeKg, 2);

                        $affectedBatches[] = [
                            'batch_id' => $batch->id,
                            'batch_code' => $batch->batch_code,
                            'expiry_date' => $batch->expiry_date->format('Y-m-d'),
                            'deducted_kg' => $takeKg,
                            'unit_cost' => $unitCost,
                            'remaining_kg' => $newQty,
                        ];
                    }

                    $logs[] = [
                        'fruit_id' => $fruitId,
                        'promotion_id' => $promotionId,
                        'total_deducted' => $neededKg,
                        'total_cost' => round($totalCogs, 2),
                        'affected_batches' => $affectedBatches,
                    ];
                }

                return $logs;
            });

            return response()->json([
                'message' => 'Trừ kho thành công (FEFO)',
                'details' => $deductionLogs,
            ], 200);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function reserve(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.fruit_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity_kg' => ['required', 'numeric', 'gt:0'],
            'items.*.promotion_id' => ['nullable', 'integer', 'min:1'],
            'items.*.is_promotion' => ['sometimes', 'boolean'],
            'items.*.promotion_batch_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        try {
            $reservation = $this->reservations->reserve(
                (int) $validated['order_id'],
                $validated['items'],
            );
        } catch (\RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->getCode() === 422 ? 422 : 409);
        }

        return response()->json([
            'message' => 'Đã giữ hàng cho đơn hàng.',
            'data' => [
                'order_id' => $reservation->order_id,
                'status' => $reservation->status,
                'expires_at' => $reservation->expires_at,
                'items' => $reservation->items->map(static fn ($item): array => [
                    'inventory_batch_id' => (int) $item->inventory_batch_id,
                    'fruit_id' => (int) $item->fruit_id,
                    'quantity_kg' => (float) $item->quantity_kg,
                    'promotion_id' => $item->promotion_id !== null ? (int) $item->promotion_id : null,
                    'is_promotion' => (bool) $item->is_promotion,
                    'unit_cost' => $item->unit_cost !== null ? (float) $item->unit_cost : null,
                    'unit_cost_per_kg' => $item->unit_cost_per_kg !== null ? (float) $item->unit_cost_per_kg : null,
                ])->values()->all(),
            ],
        ], 201);
    }

    public function showReservation(int $orderId): JsonResponse
    {
        try {
            $reservation = $this->reservations->assertReserved($orderId);
        } catch (\RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'data' => [
                'order_id' => $reservation->order_id,
                'status' => $reservation->status,
                'expires_at' => $reservation->expires_at,
            ],
        ]);
    }

    public function confirmReservation(int $orderId): JsonResponse
    {
        try {
            $reservation = $this->reservations->confirm($orderId);
        } catch (\RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'message' => 'Đã xác nhận lượng hàng giữ cho đơn hàng.',
            'data' => [
                'order_id' => $reservation->order_id,
                'status' => $reservation->status,
            ],
        ]);
    }

    public function releaseReservation(int $orderId): JsonResponse
    {
        try {
            $reservation = $this->reservations->release($orderId);
        } catch (\RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'message' => 'Đã giải phóng lượng hàng giữ cho đơn hàng.',
            'data' => [
                'order_id' => $reservation?->order_id,
                'status' => $reservation?->status,
            ],
        ]);
    }
}
