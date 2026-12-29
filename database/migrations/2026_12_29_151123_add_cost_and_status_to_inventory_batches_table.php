<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('inventory_sqlite')->table('inventory_batches', function (Blueprint $table) {
            $table->string('batch_code', 50)->nullable()->after('fruit_id')->index();
            $table->decimal('initial_quantity_kg', 10, 2)->default(0)->after('fruit_id');
            $table->decimal('unit_cost', 12, 2)->default(0)->after('quantity_kg');
            $table->decimal('total_cost', 15, 2)->default(0)->after('unit_cost');
            $table->string('status', 24)->default('active')->after('expiry_date')->index();
            $table->unsignedBigInteger('promotion_id')->nullable()->after('status')->index();
        });

        // Đồng bộ dữ liệu cũ: initial_quantity_kg = quantity_kg hiện có
        DB::connection('inventory_sqlite')
            ->table('inventory_batches')
            ->where('initial_quantity_kg', 0)
            ->update(['initial_quantity_kg' => DB::raw('quantity_kg')]);
    }

    public function down(): void
    {
        Schema::connection('inventory_sqlite')->table('inventory_batches', function (Blueprint $table) {
            $table->dropColumn([
                'batch_code',
                'initial_quantity_kg',
                'unit_cost',
                'total_cost',
                'status',
                'promotion_id',
            ]);
        });
    }
};
