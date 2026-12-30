<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('order_sqlite')->create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 255);
            $table->string('category', 64)->default('operating')->index();
            $table->decimal('amount', 12, 2);
            $table->date('expense_date')->index();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('order_sqlite')->dropIfExists('expenses');
    }
};
