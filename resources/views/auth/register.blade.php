@extends('layouts.app')

@section('title', 'Đăng ký')

@section('content')
    <section class="panel">
        <div class="panel-heading">
            <span class="eyebrow">Bắt đầu mua sắm</span>
            <h1>Tạo tài khoản</h1>
            <p class="subtitle">Đăng ký nhanh chóng để khám phá trái cây tươi và theo dõi đơn hàng của bạn.</p>
        </div>
        <form id="register-form" class="form-grid">
            <label>Họ và tên
                <input type="text" name="name" autocomplete="name" maxlength="255" placeholder="Nguyễn Văn An" required>
            </label>
            <label>Email
                <input type="email" name="email" autocomplete="email" placeholder="ban@email.com" required>
            </label>
            <label>Mật khẩu
                <input type="password" name="password" autocomplete="new-password" minlength="8" placeholder="Ít nhất 8 ký tự" required>
            </label>
            <label>Xác nhận mật khẩu
                <input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" placeholder="Nhập lại mật khẩu" required>
            </label>
            <button class="primary" type="submit">Đăng ký</button>
            <p class="notice notice-error" id="register-message" role="status" aria-live="polite"></p>
        </form>
        <button class="button button-secondary" id="show-verification-form" type="button">
            Đã đăng ký? Xác nhận Gmail
        </button>
        <form id="verify-email-form" class="form-grid" hidden>
            <p class="notice notice-info" id="verify-email-message" role="status" aria-live="polite">
                Nhập Gmail rồi bấm “Gửi mã xác nhận”. Sau khi nhận mã, nhập OTP để xác nhận.
            </p>
            <label>Email đã đăng ký
                <input type="email" name="email" autocomplete="email" placeholder="ban@gmail.com" required>
            </label>
            <label>Mã xác nhận Gmail
                <input type="text" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required disabled>
            </label>
            <button class="primary" id="verify-email-button" type="submit" disabled>Xác nhận Gmail</button>
            <button class="button-secondary" id="send-verification-otp" type="button">Gửi mã xác nhận</button>
            <p class="notice notice-error" id="verify-error-message" role="status" aria-live="polite"></p>
        </form>
        <p class="form-footer">Đã có tài khoản? <a href="/login">Đăng nhập</a></p>
    </section>
@endsection

@push('scripts')
    <script>
        const verifyForm = document.getElementById('verify-email-form');
        const verifyMessage = document.getElementById('verify-email-message');
        const otpInput = verifyForm.elements.otp;
        const verifyButton = document.getElementById('verify-email-button');

        document.getElementById('show-verification-form').addEventListener('click', () => {
            verifyForm.hidden = false;
            verifyForm.elements.email.value = document.querySelector('#register-form [name="email"]').value;
            verifyForm.elements.email.focus();
        });

        document.getElementById('register-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            const form = event.currentTarget;
            const button = form.querySelector('button[type="submit"]');
            const message = document.getElementById('register-message');
            button.disabled = true;
            message.textContent = '';

            try {
               const payload = await window.Auth.apiFetch(`${window.API_CONFIG.USER_URL}/register`, {
                    method: 'POST',
                    body: {
                        name: form.elements.name.value,
                        email: form.elements.email.value,
                        password: form.elements.password.value,
                        password_confirmation: form.elements.password_confirmation.value,
                    },
                });
                document.getElementById('register-form').hidden = true;
                verifyForm.elements.email.value = payload.email;
                verifyForm.hidden = false;
                verifyForm.elements.email.focus();
            } catch (error) {
                const emailErrors = error.payload?.errors?.email || [];
                const emailIsAlreadyRegistered = emailErrors.some((emailError) =>
                    /already been taken|đã được đăng ký/i.test(emailError)
                );

                if (emailIsAlreadyRegistered) {
                    message.textContent = 'Email này đã đăng ký. Nếu tài khoản chưa xác minh, hãy gửi mã OTP bên dưới.';
                    verifyForm.elements.email.value = form.elements.email.value;
                    verifyForm.hidden = false;
                    verifyForm.elements.email.focus();
                } else {
                    message.textContent = error.message;
                }
            } finally {
                button.disabled = false;
            }
        });

        verifyForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = verifyForm.querySelector('button[type="submit"]');
            const message = document.getElementById('verify-error-message');
            button.disabled = true;
            message.textContent = '';

            try {
                const payload = await window.Auth.apiFetch(`${window.API_CONFIG.USER_URL}/verify-email`, {
                    method: 'POST',
                    body: {
                        email: verifyForm.elements.email.value,
                        otp: verifyForm.elements.otp.value,
                    },
                });
                window.Auth.saveAuth(payload);
                window.location.assign('/customer/store');
            } catch (error) {
                message.textContent = error.message;
            } finally {
                button.disabled = false;
            }
        });

        document.getElementById('send-verification-otp').addEventListener('click', async (event) => {
            const button = event.currentTarget;
            const message = document.getElementById('verify-error-message');
            button.disabled = true;
            message.textContent = '';
            verifyMessage.classList.remove('notice-error');

            try {
                await window.Auth.apiFetch(`${window.API_CONFIG.USER_URL}/resend-verification-otp`, {
                    method: 'POST',
                    body: { email: verifyForm.elements.email.value },
                });
                message.textContent = '';
                otpInput.disabled = false;
                verifyButton.disabled = false;
                button.textContent = 'Gửi lại mã';
                verifyMessage.textContent = 'Mã xác nhận đã được gửi. Mã có hiệu lực trong 10 phút.';
                otpInput.focus();
            } catch (error) {
                verifyMessage.textContent = error.message;
                verifyMessage.classList.add('notice-error');
            } finally {
                button.disabled = false;
            }
        });
    </script>
@endpush
