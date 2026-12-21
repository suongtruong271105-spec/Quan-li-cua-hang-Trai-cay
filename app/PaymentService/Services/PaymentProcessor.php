<?php

namespace App\PaymentService\Services;

use App\PaymentService\Contracts\OrderServiceClient;
use App\PaymentService\Contracts\PaymentGateway;
use App\PaymentService\Data\PaymentIntent;
use App\PaymentService\Models\Payment;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class PaymentProcessor
{
    public function __construct(
        private readonly OrderServiceClient $orders,
        private readonly PaymentGateway $gateway,
    ) {}

    public function createForOrder(int $orderId, int $userId, string $ipAddress): Payment
    {
        $order = $this->orders->getPaymentContext($orderId);

        if ($order->userId !== $userId) {
            throw new AuthorizationException('You cannot pay for this order.');
        }

        if ($order->status !== 'pending_payment') {
            throw new DomainException('This order is not awaiting payment.');
        }

        if ($order->reservationExpiresAt <= now()->toDateTimeImmutable()) {
            throw new DomainException('The inventory reservation has expired.');
        }

        $existingPayment = Payment::query()
            ->where('order_id', $order->id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        if (
            $existingPayment
            && $existingPayment->payment_url
            && $existingPayment->created_at
                ->addMinutes((int) config('payments.reservation_minutes', 15))
                ->isFuture()
        ) {
            return $existingPayment;
        }

        $payment = Payment::create([
            'user_id' => $order->userId,
            'order_id' => $order->id,
            'provider' => (string) config('payments.default', 'vnpay'),
            'transaction_ref' => (string) Str::uuid(),
            'amount' => $order->amount,
            'currency' => 'VND',
            'status' => 'pending',
        ]);

        try {
            $paymentUrl = $this->gateway->createCheckoutUrl(new PaymentIntent(
                transactionReference: $payment->transaction_ref,
                amount: $payment->amount,
                orderInfo: "Thanh toan don hang #{$order->id}",
                returnUrl: (string) config('payments.vnpay.return_url'),
                ipAddress: $ipAddress,
                expiresAt: $order->reservationExpiresAt,
            ));
        } catch (LogicException $exception) {
            $payment->update([
                'status' => 'failed',
                'provider_response_code' => 'CONFIG_ERROR',
            ]);

            throw $exception;
        }

        $payment->update(['payment_url' => $paymentUrl]);

        return $payment;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function processCallback(array $parameters): Payment
    {
        $result = $this->gateway->parseCallback($parameters);
        $payment = DB::connection('payment_sqlite')->transaction(function () use ($result): Payment {
            $payment = Payment::query()
                ->where('transaction_ref', $result->transactionReference)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                throw (new ModelNotFoundException)->setModel(Payment::class);
            }

            if ($result->amountSubunits !== $payment->amount * 100) {
                throw new DomainException('VNPAY callback amount does not match the payment.');
            }

            if (
                $payment->status === 'paid'
                && $payment->provider_transaction_id !== $result->providerTransactionId
            ) {
                throw new DomainException('Payment was already completed by a different transaction.');
            }

            if ($payment->status !== 'paid') {
                $payment->update([
                    'status' => $result->succeeded() ? 'paid' : 'failed',
                    'provider_transaction_id' => $result->providerTransactionId,
                    'provider_response_code' => $result->responseCode,
                    'gateway_response' => [
                        'transaction_status' => $result->transactionStatus,
                        'bank_code' => $result->bankCode,
                        'card_type' => $result->cardType,
                        'paid_at' => $result->paidAt,
                    ],
                    'paid_at' => $result->succeeded() ? now() : null,
                ]);
            }

            return $payment;
        });

        $this->orders->notifyPayment(
            orderId: $payment->order_id,
            paymentId: $payment->id,
            amount: $payment->amount,
            status: $payment->status,
            transactionReference: $payment->transaction_ref,
        );

        return $payment->refresh();
    }

    public function findForUser(int $paymentId, int $userId): Payment
    {
        $payment = Payment::query()->find($paymentId);

        if (! $payment || $payment->user_id !== $userId) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$paymentId]);
        }

        return $payment;
    }
}
