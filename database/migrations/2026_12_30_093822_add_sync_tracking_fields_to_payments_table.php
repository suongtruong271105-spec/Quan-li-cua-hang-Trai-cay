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
        Schema::connection('payment_sqlite')->table('payments', function (Blueprint $table): void {
            $table->timestamp('order_synced_at')->nullable()->index();
            $table->text('order_sync_error')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('payment_sqlite')->table('payments', function (Blueprint $table): void {
            $table->dropIndex(['order_synced_at']);
            $table->dropColumn([
                'order_synced_at',
                'order_sync_error',
            ]);
        });
    }
};
