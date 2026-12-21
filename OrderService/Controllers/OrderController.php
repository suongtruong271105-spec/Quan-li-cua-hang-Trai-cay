<?php

namespace OrderService\Controllers;

use App\OrderService\Contracts\InventoryGateway;
use App\OrderService\Services\OrderPaymentHandler;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OrderService\Models\Order;
use OrderService\Models\OrderItem;
use RuntimeException;

class OrderController
{
    public function __construct(
        private readonly InventoryGateway $inventory,
        private readonly OrderPaymentHandler $paymentHandler,
    ) {}

    /**
     * POST /api/orders
     * API tạo đơn hàng, xác nhận giá với ProductService và giữ hàng qua InventoryService.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.fruit_id' => 'required|integer|min:1',
            'items.*.quantity_kg' => 'required|numeric|gt:0',
        ]);

        $userId = (int) $request->user('api')->getAuthIdentifier();
        $itemsData = $validated['items'];

        $calculatedItems = [];
        $totalAmount = 0.0;

        // 1. Gọi HTTP sang ProductService để lấy giá cho từng sản phẩm
        foreach ($itemsData as $item) {
            $fruitId = (int) $item['fruit_id'];
            $quantityKg = (float) $item['quantity_kg'];

            try {
                $unitPrice = $this->fetchFruitPriceFromProductService($fruitId);
            } catch (RuntimeException $exception) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], $exception->getCode() === 404 ? 422 : 502);
            }

            $lineTotal = round($unitPrice * $quantityKg, 2);
            $totalAmount += $lineTotal;

            $calculatedItems[] = [
                'fruit_id' => $fruitId,
                'quantity_kg' => $quantityKg,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
            ];
        }

        $totalAmount = round($totalAmount);

        $order = DB::connection('order_sqlite')->transaction(function () use ($userId, $totalAmount, $calculatedItems): Order {
            $order = Order::create([
                'user_id' => $userId,
                'total_amount' => $totalAmount,
                'status' => 'pending_payment',
                'payment_status' => 'unpaid',
            ]);

            foreach ($calculatedItems as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'fruit_id' => $item['fruit_id'],
                    'quantity_kg' => $item['quantity_kg'],
                    'unit_price' => $item['unit_price'],
                ]);
            }

            return $order;
        });

        try {
            $this->inventory->reserve(
                (int) $order->id,
                array_map(
                    static fn (array $item): array => [
                        'fruit_id' => (int) $item['fruit_id'],
                        'quantity_kg' => (float) $item['quantity_kg'],
                    ],
                    $calculatedItems,
                ),
            );
        } catch (RuntimeException $exception) {
            $order->update(['status' => 'cancelled']);

            return response()->json([
                'message' => $exception->getMessage(),
                'order_id' => $order->id,
            ], $exception->getCode() === 422 ? 422 : 503);
        }

        $order->load('items');

        return response()->json([
            'message' => 'Tạo đơn hàng thành công',
            'data' => $order,
        ], 201);
    }

    /**
     * GET /api/orders
     * API xem danh sách đơn hàng (hỗ trợ lọc theo trạng thái, user_id).
     */
    public function index(Request $request)
    {
        $query = Order::query()->with('items')->orderBy('id', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->query('user_id'));
        }

        $orders = $query->get();

        return response()->json([
            'message' => 'Lấy danh sách đơn hàng thành công',
            'total' => $orders->count(),
            'data' => $orders,
        ], 200);
    }

    /**
     * GET /api/orders/{id}
     * API xem chi tiết đơn hàng.
     */
    public function show($id)
    {
        $order = Order::with('items')->find($id);

        if (! $order) {
            return response()->json([
                'message' => "Không tìm thấy đơn hàng #{$id}",
            ], 404);
        }

        return response()->json([
            'message' => 'Lấy chi tiết đơn hàng thành công',
            'data' => $order,
        ], 200);
    }

    /**
     * PUT/PATCH /api/orders/{id}/status
     * API cập nhật trạng thái đơn hàng.
     */
    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|string|in:pending_payment,processing,completed,cancelled',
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

        if ($validated['status'] === 'cancelled' && $order->status === 'pending_payment') {
            try {
                $this->inventory->release((int) $order->id);
            } catch (RuntimeException $exception) {
                return response()->json([
                    'message' => 'Không thể giải phóng lượng hàng đang giữ: '.$exception->getMessage(),
                ], 503);
            }
        }

        $order->status = $validated['status'];
        $order->save();

        return response()->json([
            'message' => "Cập nhật trạng thái đơn hàng #{$id} thành công",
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
     * GET /api/orders/statistics
     * API thống kê cơ bản: tổng số đơn, tổng doanh thu, số đơn theo trạng thái.
     */
    public function statistics()
    {
        $totalOrders = Order::count();
        $totalRevenue = (float) Order::whereNotIn('status', ['cancelled', 'expired'])->sum('total_amount');
        $completedRevenue = (float) Order::where('status', 'completed')->sum('total_amount');

        $statusCounts = [
            'pending_payment' => Order::where('status', 'pending_payment')->count(),
            'processing' => Order::where('status', 'processing')->count(),
            'completed' => Order::where('status', 'completed')->count(),
            'cancelled' => Order::where('status', 'cancelled')->count(),
            'expired' => Order::where('status', 'expired')->count(),
        ];

        return response()->json([
            'message' => 'Thống kê cơ bản tình hình kinh doanh',
            'data' => [
                'total_orders' => $totalOrders,
                'total_revenue' => $totalRevenue,
                'completed_revenue' => $completedRevenue,
                'status_counts' => $statusCounts,
                'formatted_total_revenue' => number_format($totalRevenue, 0, ',', '.').' đ',
                'formatted_completed_revenue' => number_format($completedRevenue, 0, ',', '.').' đ',
            ],
        ], 200);
    }

    /**
     * Gọi HTTP sang ProductService lấy giá trái cây theo ID
     */
    protected function fetchFruitPriceFromProductService(int $fruitId): float
    {
        $serviceUrl = rtrim((string) config('services.product_service.url'), '/');
        $response = Http::timeout((int) config('services.product_service.timeout', 5))
            ->acceptJson()
            ->get("{$serviceUrl}/{$fruitId}");

        if ($response->status() === 404) {
            throw new RuntimeException("Không tìm thấy trái cây #{$fruitId}.", 404);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Product Service không thể cung cấp giá sản phẩm.');
        }

        $price = $response->json('data.price_per_kg')
            ?? $response->json('price_per_kg');

        if (! is_numeric($price) || (float) $price <= 0) {
            throw new RuntimeException('Product Service trả về giá sản phẩm không hợp lệ.');
        }

        return (float) $price;
    }
}
