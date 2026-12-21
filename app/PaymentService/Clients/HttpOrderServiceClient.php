<?php

namespace App\PaymentService\Clients;

use App\PaymentService\Contracts\OrderServiceClient;
use App\PaymentService\Data\PaymentOrderContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HttpOrderServiceClient implements OrderServiceClient
{
    public function getPaymentContext(int $orderId): PaymentOrderContext
    {
        $response = $this->request()
            ->get($this->baseUrl()."/internal/orders/{$orderId}/payment-context");

        if ($response->status() === 404) {
            throw (new ModelNotFoundException)
                ->setModel('Order', [$orderId]);
        }

        if (! $response->successful()) {
            $message = $response->status() === 409
                ? (string) ($response->json('message') ?? 'Order is not available for payment.')
                : 'Order Service could not provide payment details.';

            throw new RuntimeException(
                $message,
                $response->status(),
            );
        }

        $data = $response->json('data');
        if (! is_array($data)) {
            throw new RuntimeException('Order Service returned an invalid payment context.');
        }

        return PaymentOrderContext::fromArray($data);
    }

    public function notifyPayment(
        int $orderId,
        int $paymentId,
        int $amount,
        string $status,
        string $transactionReference,
    ): void {
        $response = $this->request()->post(
            $this->baseUrl()."/internal/orders/{$orderId}/payment-status",
            [
                'payment_id' => $paymentId,
                'amount' => $amount,
                'status' => $status,
                'transaction_reference' => $transactionReference,
            ],
        );

        if (! $response->successful()) {
            throw new RuntimeException(
                'Order Service could not record the payment result.',
                $response->status(),
            );
        }
    }

    private function request(): PendingRequest
    {
        $token = (string) config('services.internal.token', '');
        if ($token === '') {
            throw new RuntimeException('Internal service authentication is not configured.');
        }

        return Http::acceptJson()
            ->asJson()
            ->timeout((int) config('services.order_service.timeout', 5))
            ->withHeaders(['X-Internal-Service-Token' => $token]);
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.order_service.url'), '/');
    }
}
