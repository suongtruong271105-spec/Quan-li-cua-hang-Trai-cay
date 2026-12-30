<?php

namespace Tests\Feature;

use App\PaymentService\Contracts\OrderServiceClient;
use App\PaymentService\Models\Payment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;
use UserService\Models\User;

class Phase3AnalyticsTest extends TestCase
{
    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.user_sqlite.database' => ':memory:',
            'database.connections.product_sqlite.database' => ':memory:',
            'database.connections.order_sqlite.database' => ':memory:',
            'database.connections.payment_sqlite.database' => ':memory:',
        ]);

        foreach (['user_sqlite', 'product_sqlite', 'order_sqlite', 'payment_sqlite'] as $conn) {
            DB::purge($conn);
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

        Schema::connection('order_sqlite')->create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 255);
            $table->string('category', 64)->default('operating');
            $table->decimal('amount', 12, 2);
            $table->date('expense_date');
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::connection('payment_sqlite')->create('payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('order_id');
            $table->string('provider', 32);
            $table->string('transaction_ref', 100)->unique();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('VND');
            $table->string('status', 24)->default('pending');
            $table->string('provider_transaction_id')->nullable();
            $table->string('provider_response_code', 16)->nullable();
            $table->text('payment_url')->nullable();
            $table->json('gateway_response')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('order_synced_at')->nullable();
            $table->text('order_sync_error')->nullable();
            $table->timestamps();
        });

        $this->customer = User::factory()->create(['email' => 'cust@example.com', 'role' => 'customer']);
        $this->admin = User::factory()->create(['email' => 'admin@example.com', 'role' => 'admin']);
    }

    public function test_revenue_excludes_unpaid_cancelled_expired_and_refunded_orders(): void
    {
        // Recognized #1: completed + paid (promo item)
        $o1 = $this->seedOrder([
            'subtotal_amount' => 400000,
            'discount_amount' => 80000,
            'total_amount' => 320000,
            'total_cost_amount' => 180000,
            'status' => 'completed',
            'payment_status' => 'paid',
            'created_at' => Carbon::create(2026, 12, 10, 18, 0, 0, 'UTC'), // 2026-12-11 01:00 +07
        ]);
        $this->seedItem($o1, [
            'fruit_id' => 1,
            'product_name' => 'Xoài Cát',
            'category_name' => 'Trái cây nội địa',
            'quantity_kg' => 4,
            'original_unit_price' => 100000,
            'unit_price' => 80000,
            'discount_amount' => 80000,
            'cost_price_per_kg' => 45000,
            'total_cost_amount' => 180000,
            'line_total' => 320000,
            'is_promotion' => true,
            'promotion_id' => 5,
        ]);

        // Recognized #2: processing + paid (normal item)
        $o2 = $this->seedOrder([
            'subtotal_amount' => 200000,
            'discount_amount' => 0,
            'total_amount' => 200000,
            'total_cost_amount' => 120000,
            'status' => 'processing',
            'payment_status' => 'paid',
            'created_at' => Carbon::create(2026, 12, 10, 9, 0, 0, 'UTC'), // 2026-12-10 16:00 +07
        ]);
        $this->seedItem($o2, [
            'fruit_id' => 2,
            'product_name' => 'Táo Envy Mỹ',
            'category_name' => 'Trái cây nhập khẩu',
            'quantity_kg' => 1,
            'original_unit_price' => 200000,
            'unit_price' => 200000,
            'discount_amount' => 0,
            'cost_price_per_kg' => 120000,
            'total_cost_amount' => 120000,
            'line_total' => 200000,
            'is_promotion' => false,
        ]);

        // Excluded orders
        $this->seedOrder(['total_amount' => 999000, 'status' => 'pending_payment', 'payment_status' => 'unpaid']);
        $this->seedOrder(['total_amount' => 888000, 'status' => 'cancelled', 'payment_status' => 'unpaid']);
        $this->seedOrder(['total_amount' => 777000, 'status' => 'expired', 'payment_status' => 'unpaid']);
        $this->seedOrder(['total_amount' => 666000, 'status' => 'completed', 'payment_status' => 'refunded']);
        $this->seedOrder(['total_amount' => 555000, 'status' => 'processing', 'payment_status' => 'failed']);

        // Expense
        DB::connection('order_sqlite')->table('expenses')->insert([
            'title' => 'Chi phí vận chuyển',
            'category' => 'shipping',
            'amount' => 50000,
            'expense_date' => '2026-12-10',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->admin, 'api');
        $res = $this->getJson('/api/orders/statistics?tz=Asia/Ho_Chi_Minh')->assertOk();

        // 1. Orders group
        $res->assertJsonPath('data.orders.total', 7)
            ->assertJsonPath('data.orders.recognized', 2)
            ->assertJsonPath('data.orders.pending_payment', 1)
            ->assertJsonPath('data.orders.processing', 2)
            ->assertJsonPath('data.orders.completed', 2)
            ->assertJsonPath('data.orders.cancelled', 1)
            ->assertJsonPath('data.orders.expired', 1)
            ->assertJsonPath('data.orders.refunded', 1);

        // 2. Revenue group (only 320k + 200k = 520k)
        $res->assertJsonPath('data.revenue.net_revenue', 520000)
            ->assertJsonPath('data.revenue.completed', 320000)
            ->assertJsonPath('data.revenue.discount', 80000);

        // Timezone boundary: 2026-12-10 18:00 UTC MUST bucket into 2026-12-11 in Asia/Ho_Chi_Minh
        $byDay = collect($res->json('data.revenue.by_day'))->keyBy('period');
        $this->assertEquals(200000, $byDay['2026-12-10']['net_revenue']);
        $this->assertEquals(320000, $byDay['2026-12-11']['net_revenue']);

        // 3. Products group
        $res->assertJsonPath('data.products.best_sellers.0.fruit_id', 1)
            ->assertJsonPath('data.products.slow_movers.0.fruit_id', 2);

        // 4. Categories group
        $this->assertCount(2, $res->json('data.categories'));
        $res->assertJsonPath('data.categories.0.category_name', 'Trái cây nội địa');

        // 5. Profit group (net 520k - COGS 300k = gross 220k; gross 220k - expense 50k = net 170k)
        $res->assertJsonPath('data.profit.net_revenue', 520000)
            ->assertJsonPath('data.profit.cost_of_goods_sold', 300000)
            ->assertJsonPath('data.profit.gross_profit', 220000)
            ->assertJsonPath('data.profit.total_expenses', 50000)
            ->assertJsonPath('data.profit.net_profit', 170000);

        // 6. Promotions group
        $res->assertJsonPath('data.promotions.order_count', 1)
            ->assertJsonPath('data.promotions.gross_amount', 400000)
            ->assertJsonPath('data.promotions.discount_amount', 80000)
            ->assertJsonPath('data.promotions.net_revenue', 320000)
            ->assertJsonPath('data.promotions.gross_profit', 140000)
            ->assertJsonPath('data.promotions.discount_rate_percent', 20);
    }

    public function test_analytics_handles_empty_dataset_without_division_by_zero(): void
    {
        $this->actingAs($this->admin, 'api');

        $this->getJson('/api/orders/analytics?tz=Asia/Ho_Chi_Minh')
            ->assertOk()
            ->assertJsonPath('data.orders.total', 0)
            ->assertJsonPath('data.revenue.net_revenue', 0)
            ->assertJsonPath('data.profit.gross_margin_percent', 0)
            ->assertJsonPath('data.profit.net_margin_percent', 0)
            ->assertJsonPath('data.promotions.discount_rate_percent', 0)
            ->assertJsonPath('data.promotions.gross_margin_percent', 0);
    }

    public function test_expense_crud_api_requires_admin_and_reconciles_properly(): void
    {
        $this->actingAs($this->customer, 'api');
        $this->getJson('/api/expenses')->assertForbidden();
        $this->postJson('/api/expenses', [])->assertForbidden();

        $this->actingAs($this->admin, 'api');

        $created = $this->postJson('/api/expenses', [
            'title' => 'Bao bì hộp quà',
            'category' => 'packaging',
            'amount' => 150000,
            'expense_date' => '2026-12-15',
            'note' => '100 hộp carton',
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->getJson('/api/expenses')
            ->assertOk()
            ->assertJsonPath('summary.total_count', 1)
            ->assertJsonPath('summary.total_amount', 150000);

        $this->putJson("/api/expenses/{$id}", [
            'amount' => 200000,
        ])->assertOk()->assertJsonPath('data.amount', 200000);

        $this->deleteJson("/api/expenses/{$id}")->assertOk();
        $this->getJson('/api/expenses')->assertOk()->assertJsonPath('summary.total_count', 0);
    }

    public function test_payment_reconciliation_and_resync_api(): void
    {
        $payment = Payment::create([
            'user_id' => $this->customer->id,
            'order_id' => 99,
            'provider' => 'vnpay',
            'transaction_ref' => 'REF-TEST-99',
            'amount' => 250000,
            'currency' => 'VND',
            'status' => 'paid',
            'paid_at' => now(),
            'order_sync_error' => 'Temporary timeout',
        ]);

        $this->actingAs($this->customer, 'api');
        $this->getJson('/api/payments/reconciliation')->assertForbidden();

        $mockOrderClient = Mockery::mock(OrderServiceClient::class);
        $mockOrderClient->shouldReceive('recordPaymentStatus')
            ->once()
            ->with(99, $payment->id, 250000, 'paid', 'REF-TEST-99');
        $this->app->instance(OrderServiceClient::class, $mockOrderClient);

        $this->actingAs($this->admin, 'api');
        $this->getJson('/api/payments/reconciliation?sync_status=failed_sync')
            ->assertOk()
            ->assertJsonPath('summary.sync_error_count', 1)
            ->assertJsonPath('data.0.sync_status', 'failed_sync');

        $this->postJson("/api/payments/{$payment->id}/resync")
            ->assertOk()
            ->assertJsonPath('data.sync_status', 'synced');
    }

    public function test_phase_4_admin_views_render_successfully(): void
    {
        $this->get('/admin/orders')->assertOk()->assertSee('State Machine');
        $this->get('/admin/payments')->assertOk()->assertSee('VNPay');
        $this->get('/admin/expenses')->assertOk()->assertSee('Chi phí');
        $this->get('/admin/analytics')->assertOk()->assertSee('Dashboard Thống kê Kinh doanh');
    }

    private function seedOrder(array $overrides): int
    {
        return (int) DB::connection('order_sqlite')->table('orders')->insertGetId([
            'user_id' => $this->customer->id,
            'subtotal_amount' => $overrides['total_amount'] ?? 0,
            'discount_amount' => 0,
            'total_amount' => 0,
            'total_cost_amount' => 0,
            'status' => 'pending_payment',
            'payment_status' => 'unpaid',
            'created_at' => now(),
            'updated_at' => now(),
            ...$overrides,
        ]);
    }

    private function seedItem(int $orderId, array $overrides): void
    {
        DB::connection('order_sqlite')->table('order_items')->insert([
            'order_id' => $orderId,
            'fruit_id' => 1,
            'quantity_kg' => 1,
            'original_unit_price' => 100000,
            'unit_price' => 100000,
            'discount_amount' => 0,
            'cost_price_per_kg' => 50000,
            'total_cost_amount' => 50000,
            'line_total' => 100000,
            'is_promotion' => false,
            'created_at' => now(),
            'updated_at' => now(),
            ...$overrides,
        ]);
    }
}
