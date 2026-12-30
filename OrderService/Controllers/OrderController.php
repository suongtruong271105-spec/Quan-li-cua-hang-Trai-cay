<?php

namespace OrderService\Controllers;

use App\OrderService\Contracts\InventoryGateway;
use App\OrderService\Services\OrderAnalyticsService;
use App\OrderService\Services\OrderPaymentHandler;
use App\OrderService\Services\OrderPricingService;
use App\OrderService\Services\OrderStateMachine;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OrderService\Models\Order;
use OrderService\Models\OrderItem;
use RuntimeException;

class OrderController
{
    public function __construct(
        private readonly InventoryGateway $inventory,
        private readonly OrderPaymentHandler $paymentHandler,
        private readonly OrderPricingService $pricingService,
        private readonly OrderStateMachine $stateMachine,
        private readonly OrderAnalyticsService $analyticsService,
    ) {}

    /**
     * POST /api/orders
     * API tạo đơn hàng thường và đơn có sản phẩm khuyến mãi,
     * xác nhận giá với ProductService, giữ hàng đúng lô qua InventoryService,
     * lưu snapshot và chống tạo trùng bằng idempotency key.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.fruit_id' => 'required|integer|min:1',
            'items.*.quantity_kg' => 'required|numeric|gt:0',
            'items.*.is_promotion' => 'sometimes|boolean',
            'items.*.promotion_batch_id' => 'sometimes|nullable|integer|min:1',
            'recipient_name' => 'sometimes|nullable|string|max:255',
            'recipient_phone' => 'sometimes|nullable|string|max:32',
            'shipping_address' => 'sometimes|nullable|string|max:1000',
            'customer_note' => 'sometimes|nullable|string|max:1000',
            'idempotency_key' => 'sometimes|nullable|string|max:128',
        ]);

        $userId = (int) $request->user('api')->getAuthIdentifier();
        $idempotencyKey = $this->resolveIdempotencyKey($request, $validated['idempotency_key'] ?? null);

        if ($idempotencyKey !== null) {
            $existingOrder = Order::query()
                ->with('items')
                ->where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingOrder) {
                return response()->json([
                    'message' => 'Đơn hàng đã được tạo trước đó (idempotent replay).',
                    'data' => $existingOrder,
                ], 200)->header('X-Idempotency-Replayed', 'true');
            }
        }

        $calculatedItems = [];
        $subtotalAmount = 0.0;
        $discountAmount = 0.0;
        $totalAmount = 0.0;
        $totalCostAmount = 0.0;

        foreach ($validated['items'] as $item) {
            try {
                $resolvedItem = $this->pricingService->resolveItem($item);
            } catch (RuntimeException $exception) {
                $status = in_array($exception->getCode(), [404, 422], true) ? 422 : 502;

                return response()->json([
                    'message' => $exception->getMessage(),
                ], $status);
            }

            $subtotalAmount += round($resolvedItem['original_unit_price'] * $resolvedItem['quantity_kg'], 2);
            $discountAmount += $resolvedItem['discount_amount'];
            $totalAmount += $resolvedItem['line_total'];
            $totalCostAmount += $resolvedItem['total_cost_amount'];

            $calculatedItems[] = $resolvedItem;
        }

        $subtotalAmount = round($subtotalAmount, 2);
        $discountAmount = round($discountAmount, 2);
        $totalAmount = round($totalAmount);
        $totalCostAmount = round($totalCostAmount, 2);

        try {
            $order = DB::connection('order_sqlite')->transaction(
                function () use ($userId, $idempotencyKey, $validated, $subtotalAmount, $discountAmount, $totalAmount, $totalCostAmount, $calculatedItems): Order {
                    $order = Order::create([
                        'user_id' => $userId,
                        'subtotal_amount' => $subtotalAmount,
                        'discount_amount' => $discountAmount,
                        'total_amount' => $totalAmount,
                        'total_cost_amount' => $totalCostAmount,
                        'status' => OrderStateMachine::STATUS_PENDING_PAYMENT,
                        'payment_status' => 'unpaid',
                        'recipient_name' => $validated['recipient_name'] ?? null,
                        'recipient_phone' => $validated['recipient_phone'] ?? null,
                        'shipping_address' => $validated['shipping_address'] ?? null,
                        'customer_note' => $validated['customer_note'] ?? null,
                        'idempotency_key' => $idempotencyKey,
                    ]);

                    foreach ($calculatedItems as $item) {
                        OrderItem::create([
                            'order_id' => $order->id,
                            'fruit_id' => $item['fruit_id'],
                            'product_name' => $item['product_name'],
                            'category_name' => $item['category_name'],
                            'quantity_kg' => $item['quantity_kg'],
                            'original_unit_price' => $item['original_unit_price'],
                            'unit_price' => $item['unit_price'],
                            'discount_amount' => $item['discount_amount'],
                            'cost_price_per_kg' => $item['cost_price_per_kg'],
                            'total_cost_amount' => $item['total_cost_amount'],
                            'line_total' => $item['line_total'],
                            'is_promotion' => $item['is_promotion'],
                            'promotion_id' => $item['promotion_id'],
                            'promotion_batch_id' => $item['promotion_batch_id'],
                        ]);
                    }

                    return $order;
                },
            );
        } catch (UniqueConstraintViolationException|QueryException $exception) {
            if ($idempotencyKey !== null && $this->isUniqueConstraintError($exception)) {
                $existingOrder = Order::query()
                    ->with('items')
                    ->where('user_id', $userId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingOrder) {
                    return response()->json([
                        'message' => 'Đơn hàng đã được tạo trước đó (idempotent replay).',
                        'data' => $existingOrder,
                    ], 200)->header('X-Idempotency-Replayed', 'true');
                }
            }

            throw $exception;
        }

        try {
            $reservedBatches = $this->inventory->reserve(
                (int) $order->id,
                array_map(
                    static function (array $item): array {
                        $payload = [
                            'fruit_id' => (int) $item['fruit_id'],
                            'quantity_kg' => (float) $item['quantity_kg'],
                        ];

                        if ($item['is_promotion']) {
                            $payload['is_promotion'] = true;
                        }

                        if ($item['promotion_batch_id'] !== null) {
                            $payload['promotion_batch_id'] = (int) $item['promotion_batch_id'];
                        }

                        return $payload;
                    },
                    $calculatedItems,
                ),
            );
        } catch (RuntimeException $exception) {
            if ($this->stateMachine->canTransition($order->status, OrderStateMachine::STATUS_CANCELLED)) {
                $order->update(['status' => OrderStateMachine::STATUS_CANCELLED]);
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'order_id' => $order->id,
            ], $exception->getCode() === 422 ? 422 : 503);
        }

        $order->load('items');

        if ($reservedBatches !== []) {
            $this->applyReservedBatchSnapshots($order, $reservedBatches);
            $order->load('items');
        }

        return response()->json([
            'message' => 'Tạo đơn hàng thành công',
            'data' => $order,
        ], 201);
    }

    /**
     * GET /api/orders
     * API xem danh sách đơn hàng (admin xem tất cả, customer chỉ xem đơn của mình).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('api');
        $userId = (int) $user->getAuthIdentifier();
        $isAdmin = $user->role === 'admin';

        if (! $isAdmin && $request->filled('user_id') && (int) $request->query('user_id') !== $userId) {
            return response()->json([
                'message' => 'Bạn không có quyền xem đơn hàng của người dùng khác.',
            ], 403);
        }

        $query = Order::query()->with('items')->orderBy('id', 'desc');

        if (! $isAdmin) {
            $query->where('user_id', $userId);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->query('user_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $orders = $query->get()->map(fn (Order $order): array => $this->presentOrder($order));

        return response()->json([
            'message' => 'Lấy danh sách đơn hàng thành công',
            'total' => $orders->count(),
            'data' => $orders,
        ], 200);
    }

    /**
     * GET /api/orders/{id}
     * API xem chi tiết đơn hàng (chỉ chủ đơn hoặc admin).
     */
    public function show(Request $request, int|string $id): JsonResponse
    {
        $order = Order::with('items')->find($id);

        if (! $order) {
            return response()->json([
                'message' => "Không tìm thấy đơn hàng #{$id}",
            ], 404);
        }

        $user = $request->user('api');
        $isAdmin = $user->role === 'admin';
        $userId = (int) $user->getAuthIdentifier();

        if (! $isAdmin && (int) $order->user_id !== $userId) {
            return response()->json([
                'message' => 'Bạn không có quyền xem đơn hàng này.',
            ], 403);
        }

        return response()->json([
            'message' => 'Lấy chi tiết đơn hàng thành công',
            'data' => $this->presentOrder($order),
        ], 200);
    }

    /**
     * PUT/PATCH /api/orders/{id}/status
     * API cập nhật trạng thái đơn hàng theo state machine (chỉ admin).
     */
    public function updateStatus(Request $request, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:'.implode(',', $this->stateMachine->allStatuses()),
        ]);

        $order = Order::find($id);

        if (! $order) {
            return response()->json([
                'message' => "Không tìm thấy đơn hàng #{$id}",
            ], 404);
        }

        if ($request->user('api')?->role !== 'admin') {
            return response()->json([
                'message' => 'Bạn không có quyền cập nhật trạng thái đơn hàng.',
            ], 403);
        }

        $targetStatus = (string) $validated['status'];

        try {
            $this->stateMachine->assertCanTransition((string) $order->status, $targetStatus);
        } catch (DomainException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'current_status' => $order->status,
                'requested_status' => $targetStatus,
                'allowed_transitions' => $this->stateMachine->allowedTransitions((string) $order->status),
            ], 409);
        }

        if (
            in_array($targetStatus, [OrderStateMachine::STATUS_CANCELLED, OrderStateMachine::STATUS_EXPIRED], true)
            && $order->status === OrderStateMachine::STATUS_PENDING_PAYMENT
        ) {
            try {
                $this->inventory->release((int) $order->id);
            } catch (RuntimeException $exception) {
                return response()->json([
                    'message' => 'Không thể giải phóng lượng hàng đang giữ: '.$exception->getMessage(),
                ], 503);
            }
        }

        $order->status = $targetStatus;
        $order->save();

        return response()->json([
            'message' => "Cập nhật trạng thái đơn hàng #{$id} thành công",
            'data' => $order->load('items'),
        ], 200);
    }

    /**
     * POST /api/orders/{id}/cancel
     * Hủy đơn hàng chưa thanh toán (chủ đơn hoặc admin) và giải phóng tồn kho giữ (idempotent).
     */
    public function cancel(Request $request, int|string $id): JsonResponse
    {
        $order = Order::find($id);

        if (! $order) {
            return response()->json([
                'message' => "Không tìm thấy đơn hàng #{$id}",
            ], 404);
        }

        $user = $request->user('api');
        $isAdmin = $user?->role === 'admin';
        $userId = (int) $user?->getAuthIdentifier();

        if (! $isAdmin && (int) $order->user_id !== $userId) {
            return response()->json([
                'message' => 'Bạn không có quyền hủy đơn hàng này.',
            ], 403);
        }

        if (in_array($order->status, [OrderStateMachine::STATUS_CANCELLED, OrderStateMachine::STATUS_EXPIRED], true)) {
            try {
                $this->inventory->release((int) $order->id);
            } catch (RuntimeException $exception) {
                if ($exception->getCode() !== 409) {
                    return response()->json([
                        'message' => 'Không thể giải phóng lượng hàng đang giữ: '.$exception->getMessage(),
                    ], 503);
                }
            }

            return response()->json([
                'message' => "Đơn hàng #{$id} đã ở trạng thái '{$order->status}'.",
                'data' => $order->load('items'),
            ], 200);
        }

        if ($order->payment_status === 'paid' || ! $this->stateMachine->canTransition($order->status, OrderStateMachine::STATUS_CANCELLED)) {
            return response()->json([
                'message' => 'Chỉ có thể hủy đơn hàng chưa thanh toán đang chờ thanh toán.',
                'current_status' => $order->status,
                'payment_status' => $order->payment_status,
            ], 409);
        }

        try {
            $this->inventory->release((int) $order->id);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => 'Không thể giải phóng lượng hàng đang giữ: '.$exception->getMessage(),
            ], $exception->getCode() === 409 ? 409 : 503);
        }

        $order->status = OrderStateMachine::STATUS_CANCELLED;
        $order->save();

        return response()->json([
            'message' => "Hủy đơn hàng #{$id} và giải phóng tồn kho thành công.",
            'data' => $order->load('items'),
        ], 200);
    }

    public function paymentContext(int $id): JsonResponse
    {
        try {
            return response()->json([
                'data' => $this->paymentHandler->paymentContext($id),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Không tìm thấy đơn hàng.'], 404);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (RuntimeException $exception) {
            return response()->json(
                ['message' => $exception->getMessage()],
                $exception->getCode() === 409 ? 409 : 503,
            );
        }
    }

    public function recordPaymentStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'payment_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:paid,failed'],
            'transaction_reference' => ['required', 'string', 'max:100'],
        ]);

        try {
            $order = $this->paymentHandler->applyPaymentStatus(
                $id,
                (int) $validated['amount'],
                $validated['status'],
            );
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Không tìm thấy đơn hàng.'], 404);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'message' => 'Đã cập nhật trạng thái thanh toán.',
            'data' => $order,
        ]);
    }

    /**
     * GET /api/orders/statistics (và alias /api/orders/analytics)
     * API thống kê kinh doanh đầy đủ 6 nhóm chỉ tiêu (chỉ admin).
     */
    public function statistics(Request $request): JsonResponse
    {
        if ($request->user('api')?->role !== 'admin') {
            return response()->json([
                'message' => 'Bạn không có quyền xem thống kê đơn hàng.',
            ], 403);
        }

        $validated = $request->validate([
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'tz' => ['sometimes', 'nullable', 'string', 'max:64'],
            'top_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $dashboard = $this->analyticsService->buildDashboard([
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'timezone' => $validated['tz'] ?? null,
            'top_limit' => $validated['top_limit'] ?? 10,
        ]);

        return response()->json([
            'message' => 'Thống kê tình hình kinh doanh',
            'data' => $dashboard,
        ], 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentOrder(Order $order): array
    {
        $profit = $this->analyticsService->calculateOrderProfit($order);
        $data = $order->toArray();
        $data['is_revenue_recognized'] = $profit['is_recognized'];
        $data['gross_profit'] = $profit['gross_profit'];
        $data['gross_margin_percent'] = $profit['gross_margin_percent'];
        $data['has_missing_cost_snapshot'] = $profit['has_missing_cost_snapshot'];
        $data['allowed_transitions'] = $this->stateMachine->allowedTransitions((string) $order->status);

        return $data;
    }

    private function resolveIdempotencyKey(Request $request, ?string $bodyKey): ?string
    {
        $rawKey = $request->header('Idempotency-Key') ?? $bodyKey;
        if (! is_string($rawKey)) {
            return null;
        }

        $trimmed = trim($rawKey);

        return $trimmed !== '' ? mb_substr($trimmed, 0, 128) : null;
    }

    private function isUniqueConstraintError(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'unique constraint failed')
            || str_contains($message, 'duplicate entry');
    }

    /**
     * Cập nhật snapshot lô hàng và giá vốn thực tế do Inventory Service trả về.
     *
     * @param  array<int, array{
     *     inventory_batch_id: int,
     *     fruit_id: int,
     *     quantity_kg: float,
     *     is_promotion?: bool,
     *     unit_cost_per_kg?: float|null
     * }>  $reservedBatches
     */
    private function applyReservedBatchSnapshots(Order $order, array $reservedBatches): void
    {
        $batchesByFruit = collect($reservedBatches)->groupBy(fn (array $batch): int => (int) $batch['fruit_id']);

        DB::connection('order_sqlite')->transaction(function () use ($order, $batchesByFruit): void {
            $orderTotalCost = 0.0;

            foreach ($order->items as $item) {
                $fruitBatches = $batchesByFruit->get((int) $item->fruit_id, collect());
                $matchingBatches = $fruitBatches
                    ->filter(function (array $batch) use ($item): bool {
                        if ($item->promotion_batch_id !== null) {
                            return (int) $batch['inventory_batch_id'] === (int) $item->promotion_batch_id;
                        }

                        if (array_key_exists('is_promotion', $batch)) {
                            return (bool) $batch['is_promotion'] === (bool) $item->is_promotion;
                        }

                        return true;
                    })
                    ->values();

                if ($matchingBatches->isEmpty()) {
                    $orderTotalCost += (float) $item->total_cost_amount;

                    continue;
                }

                $item->reserved_batches = $matchingBatches->all();

                if ($item->is_promotion && $item->promotion_batch_id === null) {
                    $firstPromoBatch = $matchingBatches->first();
                    if ($firstPromoBatch && isset($firstPromoBatch['inventory_batch_id'])) {
                        $item->promotion_batch_id = (int) $firstPromoBatch['inventory_batch_id'];
                    }
                }

                $totalAllocatedQty = 0.0;
                $totalAllocatedCost = 0.0;
                $hasAnyCost = false;

                foreach ($matchingBatches as $batch) {
                    if (! isset($batch['unit_cost_per_kg']) || ! is_numeric($batch['unit_cost_per_kg'])) {
                        continue;
                    }

                    $hasAnyCost = true;
                    $batchQty = (float) ($batch['quantity_kg'] ?? 0);
                    $totalAllocatedQty += $batchQty;
                    $totalAllocatedCost += $batchQty * (float) $batch['unit_cost_per_kg'];
                }

                if ($hasAnyCost && $totalAllocatedQty > 0) {
                    $weightedUnitCost = round($totalAllocatedCost / $totalAllocatedQty, 2);
                    $item->cost_price_per_kg = $weightedUnitCost;
                    $item->total_cost_amount = round($weightedUnitCost * (float) $item->quantity_kg, 2);
                }

                $item->save();
                $orderTotalCost += (float) $item->total_cost_amount;
            }

            $order->total_cost_amount = round($orderTotalCost, 2);
            $order->save();
        });
    }
}
