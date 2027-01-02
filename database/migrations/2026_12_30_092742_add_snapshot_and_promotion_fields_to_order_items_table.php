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
        Schema::connection('order_sqlite')->table('order_items', function (Blueprint $table): void {
            $table->string('product_name', 255)->nullable();
            $table->decimal('original_unit_price', 12, 2)->nullable();
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('cost_price_per_kg', 12, 2)->nullable();
            $table->decimal('total_cost_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->boolean('is_promotion')->default(false);
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->unsignedBigInteger('promotion_batch_id')->nullable();
            $table->json('reserved_batches')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('order_sqlite')->table('order_items', function (Blueprint $table): void {
            $table->dropColumn([
                'product_name',
                'original_unit_price',
                'discount_amount',
                'cost_price_per_kg',
                'total_cost_amount',
                'line_total',
                'is_promotion',
                'promotion_id',
                'promotion_batch_id',
                'reserved_batches',
            ]);
        });
    }
};
