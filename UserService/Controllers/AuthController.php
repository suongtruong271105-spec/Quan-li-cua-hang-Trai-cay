<?php

namespace UserService\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Tymon\JWTAuth\Facades\JWTAuth;
use UserService\Mail\EmailVerificationOtpMail;
use UserService\Models\EmailVerificationOtp;
use UserService\Models\User;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('user_sqlite.users', 'email'),
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['sometimes', Rule::in(['customer', 'inventory_manager', 'admin'])],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => $validated['role'] ?? 'customer',
        ]);

        $this->sendVerificationOtp($user);

        return response()->json([
            'message' => 'Mã xác nhận đã được gửi tới Gmail của bạn.',
            'verification_required' => true,
            'email' => $user->email,
            'expires_in_minutes' => 10,
        ], 201);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'digits:6'],
        ]);

        /** @var User|null $user */
        $user = User::query()->where('email', $validated['email'])->first();
        if (! $user) {
            return response()->json([
                'message' => 'Không tìm thấy tài khoản với Gmail này.',
            ], 422);
        }

        if ($user->email_verified_at) {
            return response()->json([
                'message' => 'Gmail này đã được xác nhận.',
            ], 422);
        }

        /** @var EmailVerificationOtp|null $record */
        $record = EmailVerificationOtp::query()
            ->where('email', $validated['email'])
            ->latest('id')
            ->first();
        if (! $record) {
            return response()->json([
                'message' => 'Mã xác nhận không tồn tại hoặc đã hết hạn.',
            ], 422);
        }

        if ($record->expires_at->isPast()) {
            $record->delete();

            return response()->json([
                'message' => 'Mã xác nhận đã hết hạn. Vui lòng gửi lại mã mới.',
            ], 422);
        }

        if ($record->attempts >= 5) {
            return response()->json([
                'message' => 'Bạn đã nhập sai mã quá nhiều lần. Vui lòng gửi lại mã mới.',
            ], 429);
        }

        if (! Hash::check($validated['otp'], $record->otp_hash)) {
            $record->increment('attempts');

            return response()->json([
                'message' => 'Mã xác nhận không đúng.',
                'attempts_remaining' => max(0, 5 - $record->attempts),
            ], 422);
        }

        $user->forceFill([
            'email_verified_at' => now(),
        ])->save();
        $record->delete();

        $token = JWTAuth::fromUser($user);

        return response()->json([
            'token' => $token,
            'token_type' => 'bearer',
            'role' => $user->role,
            'user' => $user,
            'message' => 'Xác nhận Gmail thành công.',
        ]);
    }

    public function resendVerificationOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        /** @var User|null $user */
        $user = User::query()->where('email', $validated['email'])->first();
        if (! $user) {
            return response()->json([
                'message' => 'Không tìm thấy tài khoản với Gmail này.',
            ], 422);
        }

        if ($user->email_verified_at) {
            return response()->json([
                'message' => 'Gmail này đã được xác nhận.',
            ], 422);
        }

        $this->sendVerificationOtp($user);

        return response()->json([
            'message' => 'Đã gửi lại mã xác nhận tới Gmail của bạn.',
            'verification_required' => true,
            'email' => $user->email,
            'expires_in_minutes' => 10,
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        /** @var User|null $user */
        $user = User::query()->where('email', $credentials['email'])->first();
        if ($user && ! $user->email_verified_at) {
            return response()->json([
                'message' => 'Tài khoản chưa được xác nhận Gmail.',
                'verification_required' => true,
                'email' => $user->email,
            ], 403);
        }

        $token = Auth::guard('api')->attempt($credentials);

        if (! $token) {
            return response()->json([
                'message' => 'Email hoặc mật khẩu không đúng.',
            ], 401);
        }

        $user = Auth::guard('api')->user();

        return response()->json([
            'token' => $token,
            'token_type' => 'bearer',
            'role' => $user->role,
            'user' => $user,
        ]);
    }

    private function sendVerificationOtp(User $user): void
    {
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresInMinutes = 10;

        EmailVerificationOtp::where('email', $user->email)->delete();
        EmailVerificationOtp::create([
            'email' => $user->email,
            'otp_hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => now()->addMinutes($expiresInMinutes),
        ]);

        Mail::to($user->email)->send(
            new EmailVerificationOtpMail($user, $otp, $expiresInMinutes),
        );
    }
}
