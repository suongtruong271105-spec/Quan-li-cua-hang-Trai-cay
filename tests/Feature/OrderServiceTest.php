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
        Schema::connection('order_sqlite')->create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->decimal('total_amount', 12, 2);
            $table->string('status')->default('pending_payment');
            $table->string('payment_status', 24)->default('unpaid');
            $table->timestamps();
        });
        Schema::connection('order_sqlite')->create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('fruit_id');
            $table->decimal('quantity_kg', 10, 2);
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();
        });

        $this->customer = User::factory()->create(['email' => 'test@example.com']);
        User::factory()->create([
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
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::connection('order_sqlite')->table('order_items')->insert([
                'order_id' => $orderId,
                'fruit_id' => 1,
                'quantity_kg' => 1,
                'unit_price' => $seedOrder['total_amount'],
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
     * Test API cập nhật trạng thái đơn: PUT /api/orders/{id}/status
     */
    public function test_can_update_order_status(): void
    {
        $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($admin, 'api');

        $response = $this->putJson('/api/orders/1/status', [
            'status' => 'processing',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'processing');

        $this->assertDatabaseHas('orders', [
            'id' => 1,
            'status' => 'processing',
        ], 'order_sqlite');
    }

    /**
     * Test API tạo đơn hàng mới: gọi HTTP sang ProductService lấy giá và InventoryService trừ kho FIFO
     */
    public function test_can_create_order_with_http_calls_to_product_and_inventory_service(): void
    {
        // Mock HTTP responses từ ProductService và InventoryService
        Http::fake([
            '*/api/fruits/1' => Http::response([
                'message' => 'Lấy thông tin trái cây thành công',
                'data' => [
                    'id' => 1,
                    'name' => 'Táo Envy Mỹ',
                    'price_per_kg' => 120000,
                ],
            ], 200),
            '*/api/internal/inventory/reservations' => Http::response([
                'message' => 'Đã giữ hàng cho đơn hàng.',
                'data' => [
                    'order_id' => 1,
                    'status' => 'reserved',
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
        ];

        $response = $this->postJson('/api/orders', $payload);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'user_id',
                    'total_amount',
                    'status',
                    'items',
                ],
            ]);

        // 2.5kg * 120.000 = 300.000đ
        $this->assertEquals(300000, $response->json('data.total_amount'));
        $this->assertEquals('pending_payment', $response->json('data.status'));

        // Kiểm tra đã gửi HTTP request tới ProductService và InventoryService
        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/fruits/1');
        });

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/internal/inventory/reservations')
                && $request['order_id'] > 0
                && $request['items'][0]['fruit_id'] === 1
                && $request['items'][0]['quantity_kg'] == 2.5;
        });

        // Kiểm tra đơn đã được lưu vào SQLite của OrderService
        $this->assertDatabaseHas('orders', [
            'user_id' => $this->customer->id,
            'total_amount' => 300000,
            'status' => 'pending_payment',
            'payment_status' => 'unpaid',
        ], 'order_sqlite');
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
