<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use UserService\Models\User;

class OrderServiceTest extends TestCase
{
    private User $customer;

    private User $otherCustomer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.user_sqlite.database' => ':memory:',
            'database.connections.product_sqlite.database' => ':memory:',
            'database.connections.inventory_sqlite.database' => ':memory:',
            'database.connections.order_sqlite.database' => ':memory:',
            'services.internal.token' => 'test-internal-token',
            'services.product_service.url' => 'http://product-service.test/api/fruits',
            'services.inventory_service.url' => 'http://inventory-service.test/api',
        ]);

        foreach (['user_sqlite', 'product_sqlite', 'inventory_sqlite', 'order_sqlite'] as $connection) {
            DB::purge($connection);
        }

        Schema::connection('user_sqlite')->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('customer');
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });
        Schema::connection('product_sqlite')->create('fruits', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->decimal('price_per_kg', 10, 2);
            $table->timestamps();
        });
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
        Schema::connection('order_sqlite')->create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->decimal('subtotal_amount', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2);
            $table->decimal('total_cost_amount', 12, 2)->default(0);
            $table->string('status')->default('pending_payment');
            $table->string('payment_status', 24)->default('unpaid');
            $table->string('recipient_name', 255)->nullable();
            $table->string('recipient_phone', 32)->nullable();
            $table->text('shipping_address')->nullable();
            $table->text('customer_note')->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'orders_user_idempotency_unique');
        });
        Schema::connection('order_sqlite')->create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('fruit_id');
            $table->string('product_name', 255)->nullable();
            $table->string('category_name', 120)->nullable();
            $table->decimal('quantity_kg', 10, 2);
            $table->decimal('original_unit_price', 12, 2)->nullable();
            $table->decimal('unit_price', 10, 2);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('cost_price_per_kg', 12, 2)->nullable();
            $table->decimal('total_cost_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->boolean('is_promotion')->default(false);
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->unsignedBigInteger('promotion_batch_id')->nullable();
            $table->json('reserved_batches')->nullable();
            $table->timestamps();
        });

        $this->customer = User::factory()->create(['email' => 'test@example.com']);
        $this->otherCustomer = User::factory()->create(['email' => 'other@example.com']);
        $this->admin = User::factory()->create([
            'email' => 'admin@example.com',
            'role' => 'admin',
        ]);

        foreach ([
            ['user_id' => 1, 'total_amount' => 360000, 'status' => 'completed', 'payment_status' => 'paid'],
            ['user_id' => 2, 'total_amount' => 290000, 'status' => 'processing', 'payment_status' => 'paid'],
            ['user_id' => 3, 'total_amount' => 130000, 'status' => 'pending_payment', 'payment_status' => 'unpaid'],
        ] as $seedOrder) {
            $orderId = DB::connection('order_sqlite')->table('orders')->insertGetId([
                ...$seedOrder,
                'subtotal_amount' => $seedOrder['total_amount'],
                'discount_amount' => 0,
                'total_cost_amount' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::connection('order_sqlite')->table('order_items')->insert([
                'order_id' => $orderId,
                'fruit_id' => 1,
                'quantity_kg' => 1,
                'original_unit_price' => $seedOrder['total_amount'],
                'unit_price' => $seedOrder['total_amount'],
                'discount_amount' => 0,
                'line_total' => $seedOrder['total_amount'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($this->customer, 'api');
    }

    /**
     * Test API thống kê kinh doanh: /api/orders/statistics
     */
    public function test_can_get_order_statistics(): void
    {
        $this->actingAs($this->admin, 'api');

        $response = $this->getJson('/api/orders/statistics');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'total_orders',
                    'total_revenue',
                    'completed_revenue',
                    'status_counts' => [
                        'pending_payment',
                        'processing',
                        'completed',
                        'cancelled',
                        'expired',
                    ],
                    'formatted_total_revenue',
                    'formatted_completed_revenue',
                ],
            ]);

        $this->assertGreaterThanOrEqual(3, $response->json('data.total_orders'));
    }

    /**
     * Test API lấy danh sách đơn hàng: /api/orders
     */
    public function test_can_list_orders(): void
    {
        $response = $this->getJson('/api/orders');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'total',
                'data' => [
                    '*' => [
                        'id',
                        'user_id',
                        'total_amount',
                        'status',
                        'items',
                    ],
                ],
            ]);

        $this->assertCount(1, $response->json('data'));
        $this->assertEquals($this->customer->id, $response->json('data.0.user_id'));
    }

    /**
     * Test lọc đơn hàng theo status: /api/orders?status=completed
     */
    public function test_can_filter_orders_by_status(): void
    {
        $response = $this->getJson('/api/orders?status=completed');

        $response->assertStatus(200);
        foreach ($response->json('data') as $order) {
            $this->assertEquals('completed', $order['status']);
        }
    }

    /**
     * Test API chi tiết đơn hàng: /api/orders/{id}
     */
    public function test_can_get_order_detail(): void
    {
        $response = $this->getJson('/api/orders/1');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'user_id',
                    'total_amount',
                    'status',
                    'items' => [
                        '*' => [
                            'id',
                            'order_id',
                            'fruit_id',
                            'quantity_kg',
                            'unit_price',
                        ],
                    ],
                ],
            ]);
    }

    /**
     * Test API cập nhật trạng thái đơn hợp lệ: PUT /api/orders/{id}/status
     */
    public function test_can_update_order_status(): void
    {
        $this->actingAs($this->admin, 'api');

        $response = $this->putJson('/api/orders/3/status', [
            'status' => 'processing',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'processing');

        $this->assertDatabaseHas('orders', [
            'id' => 3,
            'status' => 'processing',
        ], 'order_sqlite');
    }

    public function test_state_machine_allows_valid_full_transition_chain(): void
    {
        $this->actingAs($this->admin, 'api');

        $this->putJson('/api/orders/3/status', ['status' => 'processing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'processing');

        $this->putJson('/api/orders/3/status', ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_state_machine_rejects_invalid_status_transitions(): void
    {
        $this->actingAs($this->admin, 'api');

        // completed -> processing
        $this->putJson('/api/orders/1/status', ['status' => 'processing'])
            ->assertStatus(409)
            ->assertJsonPath('current_status', 'completed')
            ->assertJsonPath('requested_status', 'processing');

        $this->assertDatabaseHas('orders', ['id' => 1, 'status' => 'completed'], 'order_sqlite');

        // pending_payment -> completed (phải qua processing)
        $this->putJson('/api/orders/3/status', ['status' => 'completed'])
            ->assertStatus(409)
            ->assertJsonPath('current_status', 'pending_payment')
            ->assertJsonPath('requested_status', 'completed');

        $this->assertDatabaseHas('orders', ['id' => 3, 'status' => 'pending_payment'], 'order_sqlite');

        // cancelled -> processing
        DB::connection('order_sqlite')->table('orders')->where('id', 3)->update(['status' => 'cancelled']);
        $this->putJson('/api/orders/3/status', ['status' => 'processing'])
            ->assertStatus(409)
            ->assertJsonPath('current_status', 'cancelled');

        // expired -> processing
        DB::connection('order_sqlite')->table('orders')->where('id', 3)->update(['status' => 'expired']);
        $this->putJson('/api/orders/3/status', ['status' => 'processing'])
            ->assertStatus(409)
            ->assertJsonPath('current_status', 'expired');
    }

    public function test_authorization_checks_for_order_endpoints(): void
    {
        // Chưa đăng nhập
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/orders')->assertUnauthorized();
        $this->getJson('/api/orders/1')->assertUnauthorized();
        $this->getJson('/api/orders/statistics')->assertUnauthorized();
        $this->postJson('/api/orders', ['items' => [['fruit_id' => 1, 'quantity_kg' => 1]]])->assertUnauthorized();
        $this->putJson('/api/orders/3/status', ['status' => 'processing'])->assertUnauthorized();

        // Khách hàng thường không xem được đơn của người khác, thống kê, hay đổi trạng thái
        $this->actingAs($this->customer, 'api');
        $this->getJson('/api/orders/2')->assertForbidden();
        $this->getJson('/api/orders?user_id=2')->assertForbidden();
        $this->getJson('/api/orders/statistics')->assertForbidden();
        $this->putJson('/api/orders/3/status', ['status' => 'processing'])->assertForbidden();

        // Admin có quyền xem mọi đơn và thống kê
        $this->actingAs($this->admin, 'api');
        $this->getJson('/api/orders')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/api/orders/2')->assertOk();
        $this->getJson('/api/orders/statistics')->assertOk();
    }

    /**
     * Test API tạo đơn hàng mới: gọi HTTP sang ProductService lấy giá và InventoryService giữ hàng FIFO
     */
    public function test_can_create_order_with_http_calls_to_product_and_inventory_service(): void
    {
        Http::fake([
            '*/api/fruits/1' => Http::response([
                'message' => 'Lấy thông tin trái cây thành công',
                'data' => [
                    'id' => 1,
                    'name' => 'Táo Envy Mỹ',
                    'price_per_kg' => 120000,
                    'cost_price_per_kg' => 70000,
                ],
            ], 200),
            '*/api/internal/inventory/reservations' => Http::response([
                'message' => 'Đã giữ hàng cho đơn hàng.',
                'data' => [
                    'order_id' => 4,
                    'status' => 'reserved',
                    'items' => [
                        [
                            'inventory_batch_id' => 10,
                            'fruit_id' => 1,
                            'quantity_kg' => 2.5,
                            'is_promotion' => false,
                            'unit_cost_per_kg' => 68000,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $payload = [
            'items' => [
                [
                    'fruit_id' => 1,
                    'quantity_kg' => 2.5,
                ],
            ],
            'recipient_name' => 'Nguyễn Văn A',
            'recipient_phone' => '0901234567',
            'shipping_address' => '123 Lê Lợi, Quận 1, TP.HCM',
            'customer_note' => 'Giao giờ hành chính',
        ];

        $response = $this->postJson('/api/orders', $payload);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'user_id',
                    'subtotal_amount',
                    'discount_amount',
                    'total_amount',
                    'total_cost_amount',
                    'status',
                    'recipient_name',
                    'recipient_phone',
                    'shipping_address',
                    'customer_note',
                    'items',
                ],
            ]);

        // 2.5kg * 120.000 = 300.000đ; giá vốn thực tế từ lô kho: 2.5kg * 68.000 = 170.000đ
        $this->assertEquals(300000, $response->json('data.subtotal_amount'));
        $this->assertEquals(0, $response->json('data.discount_amount'));
        $this->assertEquals(300000, $response->json('data.total_amount'));
        $this->assertEquals(170000, $response->json('data.total_cost_amount'));
        $this->assertEquals('pending_payment', $response->json('data.status'));
        $this->assertEquals('Nguyễn Văn A', $response->json('data.recipient_name'));
        $this->assertEquals('0901234567', $response->json('data.recipient_phone'));
        $this->assertEquals('123 Lê Lợi, Quận 1, TP.HCM', $response->json('data.shipping_address'));
        $this->assertEquals('Giao giờ hành chính', $response->json('data.customer_note'));

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/api/fruits/1'));
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/api/internal/inventory/reservations')
            && $request['order_id'] > 0
            && $request['items'][0]['fruit_id'] === 1
            && $request['items'][0]['quantity_kg'] == 2.5);

        $this->assertDatabaseHas('orders', [
            'user_id' => $this->customer->id,
            'total_amount' => 300000,
            'total_cost_amount' => 170000,
            'status' => 'pending_payment',
            'payment_status' => 'unpaid',
            'recipient_name' => 'Nguyễn Văn A',
        ], 'order_sqlite');
    }

    public function test_can_create_promotional_order_and_store_full_snapshots(): void
    {
        Http::fake([
            '*/api/fruits/1' => Http::response([
                'data' => [
                    'id' => 1,
                    'name' => 'Xoài Cát Hòa Lộc',
                    'price_per_kg' => 100000,
                    'is_promotion' => true,
                    'promotion_id' => 77,
                    'promotion_price_per_kg' => 75000,
                    'promotion_batch_id' => 9,
                    'promotion_starts_at' => now()->subDay()->toIso8601String(),
                    'promotion_ends_at' => now()->addDay()->toIso8601String(),
                    'cost_price_per_kg' => 55000,
                ],
            ], 200),
            '*/api/internal/inventory/reservations' => Http::response([
                'message' => 'Đã giữ hàng cho đơn hàng.',
                'data' => [
                    'order_id' => 4,
                    'status' => 'reserved',
                    'items' => [
                        [
                            'inventory_batch_id' => 9,
                            'fruit_id' => 1,
                            'quantity_kg' => 2.0,
                            'is_promotion' => true,
                            'unit_cost_per_kg' => 52000,
                        ],
                    ],
                ],
            ], 201),
        ]);

        $response = $this->postJson('/api/orders', [
            'items' => [
                [
                    'fruit_id' => 1,
                    'quantity_kg' => 2.0,
                    'is_promotion' => true,
                    'promotion_batch_id' => 9,
                ],
            ],
            'recipient_name' => 'Trần Thị B',
            'recipient_phone' => '0912345678',
            'shipping_address' => '45 Nguyễn Huệ, Quận 1, TP.HCM',
            'customer_note' => 'Chọn trái chín vừa',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.subtotal_amount', 200000)
            ->assertJsonPath('data.discount_amount', 50000)
            ->assertJsonPath('data.total_amount', 150000)
            ->assertJsonPath('data.total_cost_amount', 104000)
            ->assertJsonPath('data.items.0.is_promotion', true)
            ->assertJsonPath('data.items.0.promotion_id', 77)
            ->assertJsonPath('data.items.0.promotion_batch_id', 9)
            ->assertJsonPath('data.items.0.original_unit_price', 100000)
            ->assertJsonPath('data.items.0.unit_price', 75000)
            ->assertJsonPath('data.items.0.discount_amount', 50000)
            ->assertJsonPath('data.items.0.cost_price_per_kg', 52000)
            ->assertJsonPath('data.items.0.total_cost_amount', 104000)
            ->assertJsonPath('data.items.0.reserved_batches.0.inventory_batch_id', 9);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/api/internal/inventory/reservations')
            && $request['items'][0]['is_promotion'] === true
            && $request['items'][0]['promotion_batch_id'] === 9);
    }

    public function test_cannot_claim_promotion_when_product_service_has_no_active_promotion(): void
    {
        Http::fake([
            '*/api/fruits/1' => Http::response([
                'data' => [
                    'id' => 1,
                    'name' => 'Cam sành',
                    'price_per_kg' => 50000,
                    'is_promotion' => false,
                ],
            ], 200),
        ]);

        $this->postJson('/api/orders', [
            'items' => [
                [
                    'fruit_id' => 1,
                    'quantity_kg' => 2.0,
                    'is_promotion' => true,
                    'promotion_batch_id' => 5,
                ],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseCount('orders', 3, 'order_sqlite');
    }

    public function test_idempotency_key_prevents_duplicate_orders_and_replays_existing_order(): void
    {
        Http::fake([
            '*/api/fruits/1' => Http::response([
                'data' => ['id' => 1, 'name' => 'Táo', 'price_per_kg' => 100000],
            ], 200),
            '*/api/internal/inventory/reservations' => Http::response([
                'message' => 'Đã giữ hàng cho đơn hàng.',
                'data' => ['order_id' => 4, 'status' => 'reserved', 'items' => []],
            ], 201),
        ]);

        $payload = [
            'items' => [['fruit_id' => 1, 'quantity_kg' => 1]],
            'recipient_name' => 'Idempotent User',
        ];

        $first = $this->withHeader('Idempotency-Key', 'order-key-001')
            ->postJson('/api/orders', $payload)
            ->assertCreated();

        $second = $this->withHeader('Idempotency-Key', 'order-key-001')
            ->postJson('/api/orders', $payload)
            ->assertOk()
            ->assertHeader('X-Idempotency-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('orders', 4, 'order_sqlite');

        Http::assertSentCount(2);
    }

    public function test_different_users_can_use_same_idempotency_key(): void
    {
        Http::fake([
            '*/api/fruits/1' => Http::response([
                'data' => ['id' => 1, 'name' => 'Táo', 'price_per_kg' => 100000],
            ], 200),
            '*/api/internal/inventory/reservations' => Http::response([
                'message' => 'Đã giữ hàng cho đơn hàng.',
                'data' => ['status' => 'reserved', 'items' => []],
            ], 201),
        ]);

        $payload = ['items' => [['fruit_id' => 1, 'quantity_kg' => 1]]];

        $first = $this->actingAs($this->customer, 'api')
            ->withHeader('Idempotency-Key', 'shared-key-1')
            ->postJson('/api/orders', $payload)
            ->assertCreated();

        $second = $this->actingAs($this->otherCustomer, 'api')
            ->withHeader('Idempotency-Key', 'shared-key-1')
            ->postJson('/api/orders', $payload)
            ->assertCreated();

        $this->assertNotSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('orders', 5, 'order_sqlite');
    }

    /**
     * Test khi InventoryService trả về lỗi hết hàng/không đủ kho FIFO
     */
    public function test_cannot_create_order_when_inventory_service_returns_out_of_stock(): void
    {
        Http::fake([
            '*/api/fruits/1' => Http::response([
                'data' => ['price_per_kg' => 120000],
            ], 200),
            '*/api/internal/inventory/reservations' => Http::response([
                'message' => 'Không đủ tồn kho cho trái cây #1',
            ], 422),
        ]);

        $payload = [
            'items' => [
                [
                    'fruit_id' => 1,
                    'quantity_kg' => 500.0,
                ],
            ],
        ];

        $response = $this->postJson('/api/orders', $payload);

        $response->assertStatus(422)
            ->assertJsonFragment([
                'message' => 'Không đủ tồn kho cho trái cây #1',
            ]);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('order_id'),
            'status' => 'cancelled',
        ], 'order_sqlite');
    }

    public function test_order_creation_fails_when_product_service_cannot_confirm_price(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/api/fruits/1' => Http::response(['message' => 'Unavailable'], 503),
        ]);

        $this->postJson('/api/orders', [
            'items' => [['fruit_id' => 1, 'quantity_kg' => 2]],
        ])->assertStatus(502);

        $this->assertDatabaseCount('orders', 3, 'order_sqlite');
    }

    public function test_order_is_cancelled_when_inventory_service_is_unavailable(): void
    {
        Http::fake([
            '*/api/fruits/1' => Http::response([
                'data' => ['price_per_kg' => 120000],
            ]),
            '*/api/internal/inventory/reservations' => Http::response([
                'message' => 'Inventory Service unavailable.',
            ], 503),
        ]);

        $response = $this->postJson('/api/orders', [
            'items' => [['fruit_id' => 1, 'quantity_kg' => 2]],
        ]);

        $response->assertStatus(503);
        $this->assertDatabaseHas('orders', [
            'id' => $response->json('order_id'),
            'status' => 'cancelled',
        ], 'order_sqlite');
    }

    public function test_payment_context_returns_409_and_expires_order_without_active_reservation(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://inventory-service.test/api/internal/inventory/reservations/3' => Http::response([
                'message' => 'No active inventory reservation exists for this order.',
            ], 409),
            'http://inventory-service.test/api/internal/inventory/reservations/3/release' => Http::response([
                'message' => 'Đã giải phóng lượng hàng giữ cho đơn hàng.',
            ]),
        ]);

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->getJson('/api/internal/orders/3/payment-context')
            ->assertStatus(409)
            ->assertJsonPath('message', 'The payment reservation for this order has expired.');

        $this->assertDatabaseHas('orders', [
            'id' => 3,
            'status' => 'expired',
        ], 'order_sqlite');
        Http::assertSent(fn ($request): bool => str_ends_with(
            $request->url(),
            '/internal/inventory/reservations/3/release',
        ));
    }

    public function test_expiration_command_marks_orders_expired_without_active_reservations(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://inventory-service.test/api/internal/inventory/reservations/3' => Http::response([
                'message' => 'No active inventory reservation exists for this order.',
            ], 409),
            'http://inventory-service.test/api/internal/inventory/reservations/3/release' => Http::response([
                'message' => 'Đã giải phóng lượng hàng giữ cho đơn hàng.',
            ]),
        ]);

        $this->artisan('orders:expire-pending-payments')->assertExitCode(0);

        $this->assertDatabaseHas('orders', [
            'id' => 3,
            'status' => 'expired',
        ], 'order_sqlite');
    }

    public function test_expiration_command_keeps_orders_with_active_reservations_pending(): void
    {
        $this->travelTo(now()->startOfSecond());
        Http::preventStrayRequests();
        Http::fake([
            'http://inventory-service.test/api/internal/inventory/reservations/3' => Http::response([
                'data' => [
                    'order_id' => 3,
                    'status' => 'reserved',
                    'expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
        ]);

        $this->artisan('orders:expire-pending-payments')->assertExitCode(0);

        $this->assertDatabaseHas('orders', [
            'id' => 3,
            'status' => 'pending_payment',
        ], 'order_sqlite');
        Http::assertNotSent(fn ($request): bool => str_ends_with(
            $request->url(),
            '/internal/inventory/reservations/3/release',
        ));
    }

    public function test_customer_can_cancel_unpaid_order_and_release_inventory_idempotently(): void
    {
        $unpaidOrderId = DB::connection('order_sqlite')->table('orders')->insertGetId([
            'user_id' => $this->customer->id,
            'subtotal_amount' => 150000,
            'discount_amount' => 0,
            'total_amount' => 150000,
            'total_cost_amount' => 0,
            'status' => 'pending_payment',
            'payment_status' => 'unpaid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Http::preventStrayRequests();
        Http::fake([
            "http://inventory-service.test/api/internal/inventory/reservations/{$unpaidOrderId}/release" => Http::response([
                'message' => 'Đã giải phóng lượng hàng giữ cho đơn hàng.',
            ]),
        ]);

        $this->actingAs($this->customer, 'api')
            ->postJson("/api/orders/{$unpaidOrderId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('orders', [
            'id' => $unpaidOrderId,
            'status' => 'cancelled',
        ], 'order_sqlite');

        // Retry hủy đơn lần 2 vẫn trả 200 idempotent
        $this->actingAs($this->customer, 'api')
            ->postJson("/api/orders/{$unpaidOrderId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        Http::assertSent(fn ($request): bool => str_ends_with(
            $request->url(),
            "/internal/inventory/reservations/{$unpaidOrderId}/release",
        ));
    }

    public function test_cannot_cancel_paid_or_other_users_order(): void
    {
        // Khách khác không được hủy đơn #3
        $this->actingAs($this->customer, 'api')
            ->postJson('/api/orders/3/cancel')
            ->assertForbidden();

        // Admin không được hủy đơn đã hoàn tất (#1)
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/orders/1/cancel')
            ->assertStatus(409);

        // Admin không được hủy đơn đã thanh toán (#2)
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/orders/2/cancel')
            ->assertStatus(409);
    }

    public function test_record_payment_status_paid_is_idempotent_and_rejects_expired_order(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://inventory-service.test/api/internal/inventory/reservations/3/confirm' => Http::response([
                'message' => 'Đã xác nhận lượng hàng giữ cho đơn hàng.',
            ]),
        ]);

        $payload = [
            'payment_id' => 10,
            'amount' => 130000,
            'status' => 'paid',
            'transaction_reference' => 'ref-3',
        ];

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/orders/3/payment-status', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.payment_status', 'paid');

        // Gọi lặp status=paid không confirm tồn kho lần 2
        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/orders/3/payment-status', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.payment_status', 'paid');

        Http::assertSentCount(1);

        // Callback failed đến sau không ghi đè paid
        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/orders/3/payment-status', [
                'payment_id' => 10,
                'amount' => 130000,
                'status' => 'failed',
                'transaction_reference' => 'ref-3',
            ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'paid');

        // Đơn đã expired từ chối payment paid
        DB::connection('order_sqlite')->table('orders')->where('id', 3)->update([
            'status' => 'expired',
            'payment_status' => 'unpaid',
        ]);

        $this->withHeader('X-Internal-Service-Token', 'test-internal-token')
            ->postJson('/api/internal/orders/3/payment-status', $payload)
            ->assertStatus(409);
    }

    /**
     * Test trang Web Frontend Admin OrderService tải thành công
     */
    public function test_admin_orders_frontend_page_loads_successfully(): void
    {
        $response = $this->get('/admin/orders');
        $response->assertStatus(200);
        $response->assertSee('OrderService');
    }
}
