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
            $table->boolean('is_promotion')->default(false);
            $table->decimal('cost_price_per_kg', 12, 2)->nullable();
            $table->decimal('promotion_price_per_kg', 12, 2)->nullable();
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
            $table->boolean('is_promotion')->default(false);
            $table->decimal('unit_cost_per_kg', 12, 2)->nullable();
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
                'is_promotion' => false,
                'cost_price_per_kg' => 50000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'fruit_id' => 1,
                'quantity_kg' => 5,
                'import_date' => '2026-01-02',
                'expiry_date' => '2027-01-02',
                'is_promotion' => false,
                'cost_price_per_kg' => 55000,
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
            ->assertJsonPath('data.status', 'reserved')
            ->assertJsonPath('data.items.0.inventory_batch_id', 1)
            ->assertJsonPath('data.items.0.unit_cost_per_kg', 50000)
            ->assertJsonPath('data.items.1.inventory_batch_id', 2)
            ->assertJsonPath('data.items.1.unit_cost_per_kg', 55000);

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

    public function test_promotional_reservation_targets_only_matching_promotion_batch(): void
    {
        DB::connection('inventory_sqlite')->table('inventory_batches')->insert([
            [
                'fruit_id' => 1,
                'quantity_kg' => 10,
                'import_date' => '2026-01-01',
                'expiry_date' => '2027-01-01',
                'is_promotion' => false,
                'cost_price_per_kg' => 60000,
                'promotion_price_per_kg' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'fruit_id' => 1,
                'quantity_kg' => 4,
                'import_date' => '2026-01-02',
                'expiry_date' => '2026-12-31',
                'is_promotion' => true,
                'cost_price_per_kg' => 42000,
                'promotion_price_per_kg' => 70000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations', [
                'order_id' => 200,
                'items' => [
                    [
                        'fruit_id' => 1,
                        'quantity_kg' => 3,
                        'is_promotion' => true,
                        'promotion_batch_id' => 2,
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.items.0.inventory_batch_id', 2)
            ->assertJsonPath('data.items.0.is_promotion', true)
            ->assertJsonPath('data.items.0.unit_cost_per_kg', 42000);

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations/200/confirm')
            ->assertOk();

        // Lô thường không bị trừ, chỉ trừ đúng lô khuyến mãi #2
        $this->assertDatabaseHas('inventory_batches', ['id' => 1, 'quantity_kg' => 10], 'inventory_sqlite');
        $this->assertDatabaseHas('inventory_batches', ['id' => 2, 'quantity_kg' => 1], 'inventory_sqlite');
    }

    public function test_promotional_reservation_rejects_insufficient_promo_stock_without_falling_back_to_regular(): void
    {
        DB::connection('inventory_sqlite')->table('inventory_batches')->insert([
            [
                'fruit_id' => 1,
                'quantity_kg' => 20,
                'import_date' => '2026-01-01',
                'expiry_date' => '2027-01-01',
                'is_promotion' => false,
                'cost_price_per_kg' => 60000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'fruit_id' => 1,
                'quantity_kg' => 1,
                'import_date' => '2026-01-02',
                'expiry_date' => '2026-12-31',
                'is_promotion' => true,
                'cost_price_per_kg' => 42000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations', [
                'order_id' => 201,
                'items' => [
                    [
                        'fruit_id' => 1,
                        'quantity_kg' => 3,
                        'is_promotion' => true,
                        'promotion_batch_id' => 2,
                    ],
                ],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('inventory_reservations', 0, 'inventory_sqlite');
        $this->assertDatabaseHas('inventory_batches', ['id' => 1, 'quantity_kg' => 20], 'inventory_sqlite');
        $this->assertDatabaseHas('inventory_batches', ['id' => 2, 'quantity_kg' => 1], 'inventory_sqlite');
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

    public function test_release_reservation_is_idempotent_and_rejects_confirmed_reservation(): void
    {
        DB::connection('inventory_sqlite')->table('inventory_batches')->insert([
            'fruit_id' => 1,
            'quantity_kg' => 5,
            'import_date' => '2026-01-01',
            'expiry_date' => '2027-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations', [
                'order_id' => 300,
                'items' => [['fruit_id' => 1, 'quantity_kg' => 2]],
            ])
            ->assertCreated();

        // Giải phóng lần 1
        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations/300/release')
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        // Giải phóng lần 2 (retry/idempotent)
        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations/300/release')
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        // Reservation đã confirm không được release -> 409
        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations', [
                'order_id' => 301,
                'items' => [['fruit_id' => 1, 'quantity_kg' => 1]],
            ])
            ->assertCreated();
        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations/301/confirm')
            ->assertOk();
        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/inventory/reservations/301/release')
            ->assertStatus(409);
    }
}
