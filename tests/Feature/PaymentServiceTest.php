<?php

namespace Tests\Feature;

use App\PaymentService\Models\Payment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;
use UserService\Models\User;

class PaymentServiceTest extends TestCase
{
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.user_sqlite.database' => ':memory:',
            'database.connections.payment_sqlite.database' => ':memory:',
            'services.internal.token' => 'test-internal-token',
            'services.order_service.url' => 'http://order-service.test/api',
            'payments.vnpay.tmn_code' => 'TESTTMNCODE',
            'payments.vnpay.hash_secret' => 'test-vnpay-secret',
            'payments.vnpay.payment_url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html',
            'payments.vnpay.return_url' => 'http://localhost:8005/api/payments/vnpay/return',
            'payments.frontend_return_url' => 'http://localhost:8000/customer/orders',
        ]);
        DB::purge('user_sqlite');
        DB::purge('payment_sqlite');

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
        Schema::connection('payment_sqlite')->create('payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('order_id')->index();
            $table->string('provider', 32);
            $table->string('transaction_ref', 100)->unique();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('VND');
            $table->string('status', 24)->default('pending')->index();
            $table->string('provider_transaction_id')->nullable()->index();
            $table->string('provider_response_code', 16)->nullable();
            $table->text('payment_url')->nullable();
            $table->json('gateway_response')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('order_synced_at')->nullable()->index();
            $table->text('order_sync_error')->nullable();
            $table->timestamps();
        });

        $this->customer = User::factory()->create();
    }

    public function test_customer_can_create_vnpay_checkout_using_order_service_amount(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'data' => [
                    'id' => 42,
                    'user_id' => $this->customer->id,
                    'total_amount' => 325000,
                    'status' => 'pending_payment',
                    'reservation_expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
        ]);

        $response = $this->withHeaders($this->customerHeaders())
            ->postJson('/api/payments', ['order_id' => 42]);

        $response->assertCreated()
            ->assertJsonPath('data.order_id', 42)
            ->assertJsonPath('data.amount', 325000)
            ->assertJsonPath('data.currency', 'VND')
            ->assertJsonPath('data.status', 'pending');

        $payment = Payment::query()->firstOrFail();
        parse_str((string) parse_url($payment->payment_url, PHP_URL_QUERY), $query);

        $this->assertSame('32500000', (string) $query['vnp_Amount']);
        $this->assertSame('TESTTMNCODE', $query['vnp_TmnCode']);
        $this->assertSame($payment->transaction_ref, $query['vnp_TxnRef']);
        $this->assertNotEmpty($query['vnp_SecureHash']);
    }

    public function test_customer_cannot_create_payment_for_another_users_order(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'data' => [
                    'id' => 42,
                    'user_id' => $this->customer->id + 1,
                    'total_amount' => 325000,
                    'status' => 'pending_payment',
                    'reservation_expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
        ]);

        $this->withHeaders($this->customerHeaders())
            ->postJson('/api/payments', ['order_id' => 42])
            ->assertForbidden();

        $this->assertDatabaseCount('payments', 0, 'payment_sqlite');
    }

    public function test_customer_receives_order_expiration_conflict_when_reservation_is_inactive(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'message' => 'The payment reservation for this order has expired.',
            ], 409),
        ]);

        $this->withHeaders($this->customerHeaders())
            ->postJson('/api/payments', ['order_id' => 42])
            ->assertStatus(409)
            ->assertJsonPath('message', 'The payment reservation for this order has expired.');

        $this->assertDatabaseCount('payments', 0, 'payment_sqlite');
    }

    public function test_vnpay_ipn_requires_a_valid_signature_and_amount(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'data' => [
                    'id' => 42,
                    'user_id' => $this->customer->id,
                    'total_amount' => 325000,
                    'status' => 'pending_payment',
                    'reservation_expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
        ]);
        $payment = $this->createPayment();
        $callback = $this->signedCallback($payment, ['vnp_Amount' => '1']);

        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($callback))
            ->assertOk()
            ->assertJsonPath('RspCode', '04');

        $payment->refresh();
        $this->assertSame('pending', $payment->status);

        $callback = $this->signedCallback($payment);
        $callback['vnp_SecureHash'] = str_repeat('0', 128);

        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($callback))
            ->assertOk()
            ->assertJsonPath('RspCode', '97');

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
    }

    public function test_successful_vnpay_ipn_persists_payment_and_notifies_order_service(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'data' => [
                    'id' => 42,
                    'user_id' => $this->customer->id,
                    'total_amount' => 325000,
                    'status' => 'pending_payment',
                    'reservation_expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
            'http://order-service.test/api/internal/orders/42/payment-status' => Http::response([
                'message' => 'Đã cập nhật trạng thái thanh toán.',
            ]),
        ]);
        $payment = $this->createPayment();
        $callback = $this->signedCallback($payment);

        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($callback))
            ->assertOk()
            ->assertJsonPath('RspCode', '00');

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('VNPTXN123', $payment->provider_transaction_id);
        $this->assertNotNull($payment->paid_at);
        $this->assertNotNull($payment->order_synced_at);
        $this->assertNull($payment->order_sync_error);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/payment-status')
            && $request['payment_id'] === $payment->id
            && $request['status'] === 'paid');
    }

    public function test_duplicate_vnpay_ipn_returns_already_confirmed_without_double_notifying_order_service(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'data' => [
                    'id' => 42,
                    'user_id' => $this->customer->id,
                    'total_amount' => 325000,
                    'status' => 'pending_payment',
                    'reservation_expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
            'http://order-service.test/api/internal/orders/42/payment-status' => Http::response([
                'message' => 'Đã cập nhật trạng thái thanh toán.',
            ]),
        ]);

        $payment = $this->createPayment();
        $callback = $this->signedCallback($payment);

        // Lần 1: Xác nhận thành công
        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($callback))
            ->assertOk()
            ->assertJsonPath('RspCode', '00');

        // Lần 2: Callback trùng -> RspCode 02, không gọi lại Order Service
        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($callback))
            ->assertOk()
            ->assertJsonPath('RspCode', '02')
            ->assertJsonPath('Message', 'Order already confirmed');

        Http::assertSentCount(2); // 1 payment-context + 1 payment-status
    }

    public function test_vnpay_prevents_double_charge_when_order_already_paid(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'data' => [
                    'id' => 42,
                    'user_id' => $this->customer->id,
                    'total_amount' => 325000,
                    'status' => 'pending_payment',
                    'reservation_expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
            'http://order-service.test/api/internal/orders/42/payment-status' => Http::response([
                'message' => 'Đã cập nhật trạng thái thanh toán.',
            ]),
        ]);

        $payment = $this->createPayment();
        $firstCallback = $this->signedCallback($payment, ['vnp_TransactionNo' => 'TXN-FIRST']);
        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($firstCallback))
            ->assertOk()
            ->assertJsonPath('RspCode', '00');

        // Tạo payment mới cho đơn đã paid -> 409
        $this->withHeaders($this->customerHeaders())
            ->postJson('/api/payments', ['order_id' => 42])
            ->assertStatus(409);

        // Callback khác transaction_no cho payment đã paid -> RspCode 04
        $secondCallback = $this->signedCallback($payment, ['vnp_TransactionNo' => 'TXN-SECOND']);
        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($secondCallback))
            ->assertOk()
            ->assertJsonPath('RspCode', '04');

        $payment->refresh();
        $this->assertSame('TXN-FIRST', $payment->provider_transaction_id);
        $this->assertSame('paid', $payment->status);
    }

    public function test_vnpay_ipn_retries_order_sync_after_transient_order_service_failure(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'data' => [
                    'id' => 42,
                    'user_id' => $this->customer->id,
                    'total_amount' => 325000,
                    'status' => 'pending_payment',
                    'reservation_expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
            'http://order-service.test/api/internal/orders/42/payment-status' => Http::sequence()
                ->push(['message' => 'Temporary outage'], 503)
                ->push(['message' => 'Đã cập nhật trạng thái thanh toán.'], 200),
        ]);

        $payment = $this->createPayment();
        $callback = $this->signedCallback($payment);

        // Lần 1: OrderService lỗi 503 -> IPN trả 99 để VNPay retry
        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($callback))
            ->assertOk()
            ->assertJsonPath('RspCode', '99');

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertNull($payment->order_synced_at);
        $this->assertNotNull($payment->order_sync_error);

        // Lần 2: Retry -> đồng bộ thành công, xóa lỗi, ghi order_synced_at
        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($callback))
            ->assertOk()
            ->assertJsonPath('RspCode', '00');

        $payment->refresh();
        $this->assertNotNull($payment->order_synced_at);
        $this->assertNull($payment->order_sync_error);
    }

    public function test_vnpay_ipn_handles_order_service_conflict_when_order_expired_or_cancelled(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'http://order-service.test/api/internal/orders/42/payment-context' => Http::response([
                'data' => [
                    'id' => 42,
                    'user_id' => $this->customer->id,
                    'total_amount' => 325000,
                    'status' => 'pending_payment',
                    'reservation_expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
            ]),
            'http://order-service.test/api/internal/orders/42/payment-status' => Http::response([
                'message' => 'A cancelled or expired order cannot be marked as paid.',
            ], 409),
        ]);

        $payment = $this->createPayment();
        $callback = $this->signedCallback($payment);

        $this->getJson('/api/payments/vnpay/ipn?'.http_build_query($callback))
            ->assertOk()
            ->assertJsonPath('RspCode', '02');

        $payment->refresh();
        $this->assertNull($payment->order_synced_at);
        $this->assertNotNull($payment->order_sync_error);
    }

    /**
     * @return array<string, string>
     */
    private function customerHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.JWTAuth::fromUser($this->customer),
        ];
    }

    private function createPayment(): Payment
    {
        $this->withHeaders($this->customerHeaders())
            ->postJson('/api/payments', ['order_id' => 42])
            ->assertCreated();

        return Payment::query()->firstOrFail();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function signedCallback(Payment $payment, array $overrides = []): array
    {
        $parameters = array_merge([
            'vnp_TmnCode' => 'TESTTMNCODE',
            'vnp_Amount' => (string) ($payment->amount * 100),
            'vnp_TxnRef' => $payment->transaction_ref,
            'vnp_TransactionNo' => 'VNPTXN123',
            'vnp_ResponseCode' => '00',
            'vnp_TransactionStatus' => '00',
            'vnp_BankCode' => 'NCB',
            'vnp_PayDate' => '20261221093000',
        ], $overrides);
        ksort($parameters);

        $hashData = implode('&', array_map(
            static fn (string $key, string $value): string => urlencode($key).'='.urlencode($value),
            array_keys($parameters),
            array_values($parameters),
        ));
        $parameters['vnp_SecureHash'] = hash_hmac(
            'sha512',
            $hashData,
            'test-vnpay-secret',
        );

        return $parameters;
    }
}
