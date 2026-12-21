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
        Schema::connection('inventory_sqlite')->create('inventory_reservation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')
                ->constrained('inventory_reservations')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('inventory_batch_id');
            $table->unsignedBigInteger('fruit_id');
            $table->decimal('quantity_kg', 10, 2);
            $table->timestamps();

            $table->index(['inventory_batch_id', 'reservation_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('inventory_sqlite')->dropIfExists('inventory_reservation_items');
    }
};
