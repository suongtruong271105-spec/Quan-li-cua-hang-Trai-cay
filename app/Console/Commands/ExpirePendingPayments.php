<?php

namespace App\Console\Commands;

use App\OrderService\Services\OrderPaymentHandler;
use Illuminate\Console\Command;

class ExpirePendingPayments extends Command
{
    protected $signature = 'orders:expire-pending-payments';

    protected $description = 'Expire pending orders whose inventory reservations are inactive';

    public function handle(OrderPaymentHandler $orderPaymentHandler): int
    {
        $expiredCount = $orderPaymentHandler->expirePendingOrders();

        $this->info("Expired {$expiredCount} pending order(s).");

        return self::SUCCESS;
    }
}
