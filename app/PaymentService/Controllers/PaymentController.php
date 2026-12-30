<?php

namespace App\PaymentService\Controllers;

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
    ) {}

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
}
