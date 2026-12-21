<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InventoryReservationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.inventory_sqlite.database' => ':memory:',
            'services.internal.token' => 'test-internal-token',
        ]);
        DB::purge('inventory_sqlite');

        Schema::connection('inventory_sqlite')->create('inventory_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('fruit_id');
            $table->decimal('quantity_kg', 10, 2);
            $table->date('import_date');
            $table->date('expiry_date');
            $table->timestamps();
        });
        Schema::connection('inventory_sqlite')->create('inventory_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->string('status')->default('reserved');
            $table->timestamp('expires_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('inventory_sqlite')->create('inventory_reservation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_id')
                ->constrained('inventory_reservations')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('inventory_batch_id');
            $table->unsignedBigInteger('fruit_id');
            $table->decimal('quantity_kg', 10, 2);
            $table->timestamps();
        });
    }

    public function test_reservation_uses_fifo_and_confirmation_deducts_held_stock(): void
    {
        DB::connection('inventory_sqlite')->table('inventory_batches')->insert([
            [
                'fruit_id' => 1,
                'quantity_kg' => 3,
                'import_date' => '2026-01-01',
                'expiry_date' => '2027-01-01',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'fruit_id' => 1,
                'quantity_kg' => 5,
                'import_date' => '2026-01-02',
                'expiry_date' => '2027-01-02',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations', [
                'order_id' => 100,
                'items' => [['fruit_id' => 1, 'quantity_kg' => 4]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'reserved');

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations/100/confirm')
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        $this->assertDatabaseHas('inventory_batches', [
            'id' => 1,
            'quantity_kg' => 0,
        ], 'inventory_sqlite');
        $this->assertDatabaseHas('inventory_batches', [
            'id' => 2,
            'quantity_kg' => 4,
        ], 'inventory_sqlite');
    }

    public function test_reservation_rejects_insufficient_stock_without_partial_changes(): void
    {
        DB::connection('inventory_sqlite')->table('inventory_batches')->insert([
            'fruit_id' => 1,
            'quantity_kg' => 1.5,
            'import_date' => '2026-01-01',
            'expiry_date' => '2027-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations', [
                'order_id' => 101,
                'items' => [['fruit_id' => 1, 'quantity_kg' => 2]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Trái cây ID 1 không đủ tồn kho khả dụng (Cần: 2 kg, Hiện còn: 1.5 kg).');

        $this->assertDatabaseCount('inventory_reservations', 0, 'inventory_sqlite');
        $this->assertDatabaseHas('inventory_batches', [
            'id' => 1,
            'quantity_kg' => 1.5,
        ], 'inventory_sqlite');
    }

    public function test_internal_reservation_routes_require_the_service_token(): void
    {
        $this->postJson('/api/internal/inventory/reservations', [
            'order_id' => 102,
            'items' => [['fruit_id' => 1, 'quantity_kg' => 1]],
        ])->assertUnauthorized();
    }
}
