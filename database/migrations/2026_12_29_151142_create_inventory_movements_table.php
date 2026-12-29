<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('inventory_sqlite')->create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inventory_batch_id')->index();
            $table->unsignedBigInteger('fruit_id')->index();
            $table->string('type', 24)->index(); // import | reserve | release | export | dispose | adjust
            $table->decimal('quantity_change', 10, 2); // dương (+) hoặc âm (-)
            $table->decimal('quantity_before', 10, 2);
            $table->decimal('quantity_after', 10, 2);
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->string('reference_type', 32)->nullable(); // order | disposal | manual
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['fruit_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('inventory_sqlite')->dropIfExists('inventory_movements');
    }
};
