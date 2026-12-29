<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('inventory_sqlite')->table('inventory_reservation_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 12, 2)->nullable()->after('quantity_kg');
            $table->unsignedBigInteger('promotion_id')->nullable()->after('unit_cost')->index();
        });
    }

    public function down(): void
    {
        Schema::connection('inventory_sqlite')->table('inventory_reservation_items', function (Blueprint $table) {
            $table->dropColumn(['unit_cost', 'promotion_id']);
        });
    }
};
