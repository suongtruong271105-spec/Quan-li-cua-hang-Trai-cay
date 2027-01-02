<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('order_sqlite')->table('order_items', function (Blueprint $table): void {
            $table->string('category_name', 120)->nullable()->after('product_name');
        });
    }

    public function down(): void
    {
        Schema::connection('order_sqlite')->table('order_items', function (Blueprint $table): void {
            $table->dropColumn('category_name');
        });
    }
};
