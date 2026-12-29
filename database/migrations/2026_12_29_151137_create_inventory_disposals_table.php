<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('inventory_sqlite')->create('inventory_disposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_batch_id')
                ->constrained('inventory_batches')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('fruit_id')->index();
            $table->decimal('quantity_kg', 10, 2);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->decimal('loss_value', 15, 2)->default(0);
            $table->string('reason', 32); // expired | damaged | other
            $table->text('note')->nullable();
            $table->unsignedBigInteger('disposed_by')->nullable(); // user_id
            $table->timestamp('disposed_at')->useCurrent();
            $table->timestamps();

            $table->index(['fruit_id', 'disposed_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('inventory_sqlite')->dropIfExists('inventory_disposals');
    }
};
