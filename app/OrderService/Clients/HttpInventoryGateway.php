<?php

namespace App\OrderService\Clients;

use App\OrderService\Contracts\InventoryGateway;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HttpInventoryGateway implements InventoryGateway
{
    public function reserve(int $orderId, array $items): array
    {
        $response = $this->send(
            '/internal/inventory/reservations',
            [
                'order_id' => $orderId,
                'items' => $items,
            ],
        );

        $reservedItems = $response->json('data.items');

        return is_array($reservedItems) ? $reservedItems : [];
    }

    public function confirm(int $orderId): void
    {
        $this->send("/internal/inventory/reservations/{$orderId}/confirm");
    }

    public function assertReserved(int $orderId): string
    {
        $token = (string) config('services.internal.token', '');
        if ($token === '') {
            throw new RuntimeException('Internal service authentication is not configured.');
        }

        $response = Http::acceptJson()
            ->timeout((int) config('services.inventory_service.timeout', 5))
            ->withHeaders(['X-Internal-Service-Token' => $token])
            ->get($this->baseUrl()."/internal/inventory/reservations/{$orderId}");

        if (! $response->successful()) {
            throw new RuntimeException(
                (string) ($response->json('message') ?? 'Inventory reservation is unavailable.'),
                $response->status(),
            );
        }

        $expiresAt = $response->json('data.expires_at');
        if (! is_string($expiresAt) || $expiresAt === '') {
            throw new RuntimeException('Inventory Service returned an invalid reservation expiry.');
        }

        return $expiresAt;
    }

    public function release(int $orderId): void
    {
        $this->send("/internal/inventory/reservations/{$orderId}/release");
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function send(string $path, ?array $payload = null): Response
    {
        $token = (string) config('services.internal.token', '');
        if ($token === '') {
            throw new RuntimeException('Internal service authentication is not configured.');
        }

        $request = Http::acceptJson()
            ->asJson()
            ->timeout((int) config('services.inventory_service.timeout', 5))
            ->withHeaders(['X-Internal-Service-Token' => $token]);

        $response = $payload === null
            ? $request->post($this->baseUrl().$path)
            : $request->post($this->baseUrl().$path, $payload);

        if (! $response->successful()) {
            throw new RuntimeException(
                (string) ($response->json('message') ?? 'Inventory Service request failed.'),
                $response->status(),
            );
        }

        return $response;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.inventory_service.url'), '/');
    }
}
