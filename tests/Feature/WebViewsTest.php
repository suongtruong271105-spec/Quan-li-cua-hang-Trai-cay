<?php

namespace Tests\Feature;

use Tests\TestCase;

class WebViewsTest extends TestCase
{
    public function test_home_page_displays_email_registration_and_verification_form(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Tạo tài khoản')
            ->assertSee('id="verify-email-form"', false);
    }

    public function test_registration_page_offers_a_resend_verification_form(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('Đã đăng ký? Xác nhận Gmail')
            ->assertSee('Gửi mã xác nhận')
            ->assertSee('id="verify-email-button" type="submit" disabled', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="otp"', false);
    }

    public function test_login_page_does_not_offer_gmail_verification_actions(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Xác nhận Gmail')
            ->assertDontSee('Gửi mã OTP')
            ->assertDontSee('/verify-email');
    }

    public function test_frontend_pages_share_the_auth_navigation_layout(): void
    {
        foreach ([
            '/',
            '/login',
            '/register',
            '/fruits',
            '/my-orders',
            '/inventory',
            '/orders',
            '/admin/users',
        ] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('js/auth.js')
                ->assertSee('data-auth-roles="admin"', false);
        }
    }
}
