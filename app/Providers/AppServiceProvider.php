<?php

namespace App\Providers;

use App\InventoryService\Services\InventoryReservationManager;
use App\OrderService\Clients\HttpInventoryGateway;
use App\OrderService\Contracts\InventoryGateway;
use App\PaymentService\Clients\HttpOrderServiceClient;
use App\PaymentService\Contracts\OrderServiceClient;
use App\PaymentService\Contracts\PaymentGateway;
use App\PaymentService\Gateways\VnpayGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, VnpayGateway::class);
        $this->app->bind(OrderServiceClient::class, HttpOrderServiceClient::class);
        $this->app->bind(InventoryGateway::class, HttpInventoryGateway::class);
        $this->app->singleton(InventoryReservationManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
