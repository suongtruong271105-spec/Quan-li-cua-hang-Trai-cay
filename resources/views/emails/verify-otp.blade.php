<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <title>Xác nhận tài khoản</title>
</head>
<body style="margin:0;padding:24px;background:#f6f9f4;font-family:Arial,Helvetica,sans-serif;color:#173b2a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:540px;margin:0 auto;background:#ffffff;border:1px solid #dce8dd;border-radius:16px;overflow:hidden;">
        <tr>
            <td style="padding:28px 32px;background:#166534;color:#ffffff;">
                <h1 style="margin:0;font-size:20px;line-height:1.3;">Cửa hàng Trái cây</h1>
                <p style="margin:6px 0 0;font-size:14px;opacity:0.9;">Xác nhận địa chỉ Gmail của bạn</p>
            </td>
        </tr>
        <tr>
            <td style="padding:28px 32px;">
                <p style="margin:0 0 14px;font-size:15px;line-height:1.6;">
                    Xin chào <strong>{{ $user->name }}</strong>,
                </p>
                <p style="margin:0 0 20px;font-size:15px;line-height:1.6;color:#365847;">
                    Cảm ơn bạn đã đăng ký tài khoản. Vui lòng nhập mã OTP 6 số dưới đây để hoàn tất xác nhận Gmail:
                </p>
                <div style="margin:24px 0;padding:18px;text-align:center;background:#effaf1;border:1px dashed #45a35f;border-radius:12px;">
                    <span style="font-size:32px;font-weight:700;letter-spacing:8px;color:#14532d;">{{ $otp }}</span>
                </div>
                <p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#587064;">
                    Mã có hiệu lực trong <strong>{{ $expiresInMinutes }} phút</strong>. Không chia sẻ mã này với bất kỳ ai.
                </p>
                <p style="margin:0;font-size:13px;line-height:1.6;color:#718779;">
                    Nếu bạn không thực hiện yêu cầu đăng ký này, bạn có thể bỏ qua email này.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
