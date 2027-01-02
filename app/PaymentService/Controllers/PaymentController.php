<?php

namespace App\PaymentService\Controllers;

use App\PaymentService\Contracts\OrderServiceClient;
use App\PaymentService\Models\Payment;
use App\PaymentService\Services\PaymentProcessor;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

class PaymentController
{
    public function __construct(
        private readonly PaymentProcessor $payments,
        private readonly OrderServiceClient $orderService,
    ) {}

    /**
     * GET /api/payments (và /api/payments/reconciliation) - Admin theo dõi và đối soát thanh toán VNPay.
     */
    public function index(Request $request): JsonResponse
    {
        if ($request->user('api')?->role !== 'admin') {
            return response()->json([
                'message' => 'Bạn không có quyền xem danh sách thanh toán.',
            ], 403);
        }

        $query = Payment::query()->orderBy('id', 'desc');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('provider')) {
            $query->where('provider', (string) $request->query('provider'));
        }

        if ($request->filled('order_id')) {
            $query->where('order_id', (int) $request->query('order_id'));
        }

        if ($request->filled('sync_status')) {
            match ((string) $request->query('sync_status')) {
                'synced' => $query->whereNotNull('order_synced_at'),
                'failed_sync' => $query->whereNotNull('order_sync_error')->whereNull('order_synced_at'),
                'pending_sync' => $query->where('status', 'paid')->whereNull('order_synced_at')->whereNull('order_sync_error'),
                default => null,
            };
        }

        if ($request->filled('search')) {
            $keyword = '%'.trim((string) $request->query('search')).'%';
            $query->where(function ($sub) use ($keyword): void {
                $sub->where('transaction_ref', 'LIKE', $keyword)
                    ->orWhere('provider_transaction_id', 'LIKE', $keyword)
                    ->orWhere('order_id', 'LIKE', $keyword);
            });
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('to'));
        }

        $all = $query->get();

        $summary = [
            'total_count' => $all->count(),
            'paid_count' => $all->where('status', 'paid')->count(),
            'pending_count' => $all->where('status', 'pending')->count(),
            'failed_count' => $all->where('status', 'failed')->count(),
            'synced_count' => $all->whereNotNull('order_synced_at')->count(),
            'unsynced_paid_count' => $all->where('status', 'paid')->whereNull('order_synced_at')->count(),
            'sync_error_count' => $all->whereNotNull('order_sync_error')->whereNull('order_synced_at')->count(),
            'total_paid_amount' => (int) $all->where('status', 'paid')->sum('amount'),
            'formatted_total_paid_amount' => number_format((float) $all->where('status', 'paid')->sum('amount'), 0, ',', '.').' đ',
        ];

        $data = $all->map(fn (Payment $payment): array => $this->paymentAdminSummary($payment))->values();

        return response()->json([
            'message' => 'Lấy danh sách đối soát thanh toán thành công.',
            'data' => $data,
            'summary' => $summary,
        ]);
    }

    /**
     * POST /api/payments/{paymentId}/resync - Admin chủ động đồng bộ lại thanh toán với OrderService.
     */
    public function resync(Request $request, int $paymentId): JsonResponse
    {
        if ($request->user('api')?->role !== 'admin') {
            return response()->json([
                'message' => 'Bạn không có quyền đồng bộ lại thanh toán.',
            ], 403);
        }

        $payment = Payment::query()->find($paymentId);
        if (! $payment) {
            return response()->json(['message' => "Không tìm thấy giao dịch thanh toán #{$paymentId}."], 404);
        }

        if ($payment->status !== 'paid') {
            return response()->json([
                'message' => 'Chỉ có thể đồng bộ lại các giao dịch đã thanh toán thành công (paid).',
            ], 409);
        }

        try {
            $this->orderService->recordPaymentStatus(
                (int) $payment->order_id,
                (int) $payment->id,
                (int) $payment->amount,
                'paid',
                (string) $payment->transaction_ref,
            );

            $payment->order_synced_at = now();
            $payment->order_sync_error = null;
            $payment->save();
        } catch (\Throwable $exception) {
            $payment->order_sync_error = $exception->getMessage();
            $payment->save();

            return response()->json([
                'message' => 'Đồng bộ lại với Order Service thất bại: '.$exception->getMessage(),
                'data' => $this->paymentAdminSummary($payment),
            ], 502);
        }

        return response()->json([
            'message' => 'Đồng bộ lại trạng thái thanh toán với Order Service thành công.',
            'data' => $this->paymentAdminSummary($payment),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $payment = $this->payments->createForOrder(
                (int) $validated['order_id'],
                (int) $request->user('api')->id,
                (string) $request->ip(),
            );
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Không tìm thấy đơn hàng.'], 404);
        } catch (LogicException) {
            return response()->json([
                'message' => 'Cổng thanh toán chưa được cấu hình đầy đủ.',
            ], 503);
        } catch (RuntimeException $exception) {
            $isConflict = $exception->getCode() === 409;

            return response()->json([
                'message' => $isConflict
                    ? $exception->getMessage()
                    : 'Không thể xác minh đơn hàng với Order Service.',
            ], $isConflict ? 409 : 502);
        }

        return response()->json([
            'message' => 'Đã tạo yêu cầu thanh toán.',
            'data' => [
                'id' => $payment->id,
                'order_id' => $payment->order_id,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'status' => $payment->status,
                'checkout_url' => $payment->payment_url,
            ],
        ], 201);
    }

    public function show(Request $request, int $paymentId): JsonResponse
    {
        $payment = $this->payments->findForUser(
            $paymentId,
            (int) $request->user('api')->id,
        );

        return response()->json([
            'data' => $this->paymentSummary($payment),
        ]);
    }

    public function vnpayIpn(Request $request): JsonResponse
    {
        try {
            $outcome = $this->payments->processCallback($request->query());
        } catch (InvalidArgumentException) {
            return response()->json(['RspCode' => '97', 'Message' => 'Invalid signature']);
        } catch (ModelNotFoundException) {
            return response()->json(['RspCode' => '01', 'Message' => 'Order not found']);
        } catch (DomainException) {
            return response()->json(['RspCode' => '04', 'Message' => 'Invalid amount or transaction']);
        } catch (RuntimeException $exception) {
            if ($exception->getCode() === 409) {
                return response()->json(['RspCode' => '02', 'Message' => 'Order cannot accept this payment']);
            }

            return response()->json(['RspCode' => '99', 'Message' => 'Order sync failed, retry later']);
        }

        if ($outcome['already_confirmed']) {
            return response()->json(['RspCode' => '02', 'Message' => 'Order already confirmed']);
        }

        return response()->json(['RspCode' => '00', 'Message' => 'Confirm Success']);
    }

    public function vnpayReturn(Request $request): RedirectResponse
    {
        $result = 'pending';
        $paymentId = null;

        try {
            $outcome = $this->payments->processCallback($request->query());
            $payment = $outcome['payment'];
            $result = $payment->status;
            $paymentId = $payment->id;
        } catch (InvalidArgumentException) {
            $result = 'invalid';
        } catch (ModelNotFoundException) {
            $result = 'not_found';
        } catch (DomainException) {
            $result = 'mismatch';
        } catch (RuntimeException) {
            $result = 'sync_failed';
        }

        $url = (string) config('payments.frontend_return_url');
        $separator = str_contains($url, '?') ? '&' : '?';

        return redirect()->away($url.$separator.http_build_query([
            'payment_result' => $result,
            'payment_id' => $paymentId,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentSummary(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'order_id' => $payment->order_id,
            'provider' => $payment->provider,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'status' => $payment->status,
            'provider_transaction_id' => $payment->provider_transaction_id,
            'paid_at' => $payment->paid_at,
            'order_synced_at' => $payment->order_synced_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentAdminSummary(Payment $payment): array
    {
        $syncStatus = 'not_applicable';
        if ($payment->order_synced_at !== null) {
            $syncStatus = 'synced';
        } elseif ($payment->order_sync_error !== null) {
            $syncStatus = 'failed_sync';
        } elseif ($payment->status === 'paid') {
            $syncStatus = 'pending_sync';
        }

        return [
            ...$this->paymentSummary($payment),
            'user_id' => $payment->user_id,
            'transaction_ref' => $payment->transaction_ref,
            'provider_response_code' => $payment->provider_response_code,
            'sync_status' => $syncStatus,
            'order_sync_error' => $payment->order_sync_error,
            'created_at' => $payment->created_at,
            'updated_at' => $payment->updated_at,
        ];
    }
}
