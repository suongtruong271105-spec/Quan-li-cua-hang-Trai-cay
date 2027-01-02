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
        Schema::connection('inventory_sqlite')->table('inventory_batches', function (Blueprint $table): void {
            $table->boolean('is_promotion')->default(false)->index();
            $table->decimal('cost_price_per_kg', 12, 2)->nullable();
            $table->decimal('promotion_price_per_kg', 12, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('inventory_sqlite')->table('inventory_batches', function (Blueprint $table): void {
            $table->dropIndex(['is_promotion']);
            $table->dropColumn([
                'is_promotion',
                'cost_price_per_kg',
                'promotion_price_per_kg',
            ]);
        });
    }
};
