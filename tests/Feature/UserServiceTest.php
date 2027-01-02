<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;
use UserService\Mail\EmailVerificationOtpMail;
use UserService\Models\EmailVerificationOtp;
use UserService\Models\User;

class UserServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.user_sqlite.database' => ':memory:']);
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
        Schema::connection('user_sqlite')->create('email_verification_otps', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->string('otp_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function test_registration_requires_email_verification_before_login(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Test Customer',
            'email' => 'customer@example.com',
            'password' => 'correct-password',
            'password_confirmation' => 'correct-password',
        ])
            ->assertCreated()
            ->assertJsonPath('verification_required', true)
            ->assertJsonPath('email', 'customer@example.com');

        Mail::assertNothingSent();

        $this->postJson('/api/resend-verification-otp', [
            'email' => 'customer@example.com',
        ])->assertOk();

        Mail::assertSent(EmailVerificationOtpMail::class, function (EmailVerificationOtpMail $mail): bool {
            return $mail->hasTo('customer@example.com')
                && strlen($mail->otp) === 6;
        });

        $this->postJson('/api/login', [
            'email' => 'customer@example.com',
            'password' => 'correct-password',
        ])
            ->assertForbidden()
            ->assertJsonPath('verification_required', true);
    }

    public function test_valid_email_otp_returns_authentication_token(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Verified Customer',
            'email' => 'verified@example.com',
            'password' => 'correct-password',
            'password_confirmation' => 'correct-password',
        ])->assertCreated();

        $this->postJson('/api/resend-verification-otp', [
            'email' => 'verified@example.com',
        ])->assertOk();

        $otp = null;
        Mail::assertSent(EmailVerificationOtpMail::class, function (EmailVerificationOtpMail $mail) use (&$otp): bool {
            $otp = $mail->otp;

            return $mail->hasTo('verified@example.com');
        });

        $this->postJson('/api/verify-email', [
            'email' => 'verified@example.com',
            'otp' => $otp,
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'role', 'user'])
            ->assertJsonPath('token_type', 'bearer')
            ->assertJsonPath('role', 'customer');

        $this->postJson('/api/login', [
            'email' => 'verified@example.com',
            'password' => 'correct-password',
        ])->assertOk()
            ->assertJsonPath('role', 'customer');
    }

    public function test_incorrect_email_otp_is_rejected_and_attempt_is_recorded(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Unverified Customer',
            'email' => 'unverified@example.com',
            'password' => 'correct-password',
            'password_confirmation' => 'correct-password',
        ])->assertCreated();

        $this->postJson('/api/resend-verification-otp', [
            'email' => 'unverified@example.com',
        ])->assertOk();

        $otp = null;
        Mail::assertSent(EmailVerificationOtpMail::class, function (EmailVerificationOtpMail $mail) use (&$otp): bool {
            $otp = $mail->otp;

            return $mail->hasTo('unverified@example.com');
        });
        $incorrectOtp = $otp === '000001' ? '000000' : '000001';

        $this->postJson('/api/verify-email', [
            'email' => 'unverified@example.com',
            'otp' => $incorrectOtp,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('attempts_remaining', 4);

        $this->assertSame(
            1,
            EmailVerificationOtp::where('email', 'unverified@example.com')->value('attempts'),
        );
    }

    public function test_missing_or_invalid_api_token_returns_json_401(): void
    {
        $this->get('/api/admin/users', ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);

        $this->get('/api/admin/users', [
            'Accept' => 'text/html',
            'Authorization' => 'Bearer invalid-token',
        ])
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_non_admin_roles_cannot_manage_users(): void
    {
        $target = User::factory()->create();

        foreach (['customer', 'inventory_manager'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $headers = ['Authorization' => 'Bearer '.JWTAuth::fromUser($user)];

            $this->withHeaders($headers)->getJson('/api/admin/users')->assertForbidden();
            $this->withHeaders($headers)->patchJson("/api/admin/users/{$target->id}/role", [
                'role' => 'admin',
            ])->assertForbidden();
            $this->withHeaders($headers)->deleteJson("/api/admin/users/{$target->id}")->assertForbidden();
        }
    }

    public function test_admin_can_manage_users_but_cannot_delete_themselves(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.JWTAuth::fromUser($admin)];

        $this->withHeaders($headers)->getJson('/api/admin/users')->assertOk();

        $this->withHeaders($headers)->patchJson("/api/admin/users/{$target->id}/role", [
            'role' => 'inventory_manager',
        ])
            ->assertOk()
            ->assertJsonPath('user.role', 'inventory_manager');

        $this->withHeaders($headers)->patchJson("/api/admin/users/{$target->id}/role", [
            'role' => 'unknown',
        ])->assertUnprocessable();

        $this->withHeaders($headers)->deleteJson("/api/admin/users/{$target->id}")->assertOk();
        $this->withHeaders($headers)->deleteJson("/api/admin/users/{$admin->id}")->assertUnprocessable();
    }
}
