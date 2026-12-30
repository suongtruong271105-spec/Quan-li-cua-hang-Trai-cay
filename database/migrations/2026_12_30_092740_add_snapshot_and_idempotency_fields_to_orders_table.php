<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('order_sqlite')->table('orders', function (Blueprint $table): void {
            $table->decimal('subtotal_amount', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total_cost_amount', 12, 2)->default(0);
            $table->string('recipient_name', 255)->nullable();
            $table->string('recipient_phone', 32)->nullable();
            $table->text('shipping_address')->nullable();
            $table->text('customer_note')->nullable();
            $table->string('idempotency_key', 128)->nullable();

            $table->unique(['user_id', 'idempotency_key'], 'orders_user_idempotency_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('order_sqlite')->table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_user_idempotency_unique');
            $table->dropColumn([
                'subtotal_amount',
                'discount_amount',
                'total_cost_amount',
                'recipient_name',
                'recipient_phone',
                'shipping_address',
                'customer_note',
                'idempotency_key',
            ]);
        });
    }
};
