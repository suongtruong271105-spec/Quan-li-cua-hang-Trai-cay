<?php

namespace App\OrderService\Services;

use App\OrderService\Contracts\InventoryGateway;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use OrderService\Models\Order;
use RuntimeException;

class OrderPaymentHandler
{
    public function __construct(
        private readonly InventoryGateway $inventory,
        private readonly OrderStateMachine $stateMachine,
    ) {}

    /**
     * @return array{id: int, user_id: int, total_amount: int, status: string, reservation_expires_at: string}
     */
    public function paymentContext(int $orderId): array
    {
        $order = Order::query()->find($orderId);
        if (! $order) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
        }

        if ($order->status !== OrderStateMachine::STATUS_PENDING_PAYMENT) {
            throw new DomainException('This order is not awaiting payment.');
        }

        try {
            $reservationExpiresAt = $this->inventory->assertReserved($orderId);
        } catch (RuntimeException $exception) {
            if ($exception->getCode() !== 409) {
                throw $exception;
            }

            $this->expireOrder($order);

            throw new DomainException('The payment reservation for this order has expired.');
        }

        return [
            'id' => $order->id,
            'user_id' => $order->user_id,
            'total_amount' => (int) round($order->total_amount),
            'status' => $order->status,
            'reservation_expires_at' => $reservationExpiresAt,
        ];
    }

    public function applyPaymentStatus(
        int $orderId,
        int $amount,
        string $paymentStatus,
    ): Order {
        $order = Order::query()->find($orderId);
        if (! $order) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
        }

        if ((int) round($order->total_amount) !== $amount) {
            throw new DomainException('Payment amount does not match the order.');
        }

        if ($paymentStatus === 'paid') {
            if (in_array($order->status, [OrderStateMachine::STATUS_CANCELLED, OrderStateMachine::STATUS_EXPIRED], true)) {
                throw new DomainException('A cancelled or expired order cannot be marked as paid.');
            }

            if ($order->payment_status !== 'paid') {
                $this->stateMachine->assertCanTransition($order->status, OrderStateMachine::STATUS_PROCESSING);
                $this->inventory->confirm($orderId);
                $order->payment_status = 'paid';
                $order->status = OrderStateMachine::STATUS_PROCESSING;
                $order->save();
            }
        } elseif ($order->payment_status !== 'paid') {
            $order->payment_status = 'failed';
            $order->save();
        }

        return $order->refresh();
    }

    public function expirePendingOrders(): int
    {
        $expiredCount = 0;

        foreach (
            Order::query()
                ->where('status', OrderStateMachine::STATUS_PENDING_PAYMENT)
                ->lazyById(100) as $order
        ) {
            try {
                $this->inventory->assertReserved((int) $order->id);
            } catch (RuntimeException $exception) {
                if ($exception->getCode() !== 409) {
                    throw $exception;
                }

                $this->expireOrder($order);
                $expiredCount++;
            }
        }

        return $expiredCount;
    }

    private function expireOrder(Order $order): void
    {
        $this->inventory->release((int) $order->id);

        if ($this->stateMachine->canTransition($order->status, OrderStateMachine::STATUS_EXPIRED)) {
            $order->update(['status' => OrderStateMachine::STATUS_EXPIRED]);
        }
    }
}
