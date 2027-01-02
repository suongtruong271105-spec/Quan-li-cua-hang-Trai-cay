<?php

use App\PaymentService\Controllers\PaymentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use InventoryService\Controllers\InventoryController;
use OrderService\Controllers\ExpenseController;
use OrderService\Controllers\OrderController;
use ProductService\Controllers\ProductController;
use UserService\Controllers\AuthController;
use UserService\Controllers\UserController;

/*
|--------------------------------------------------------------------------
| API Routes - Fruit Store SOA Architecture
|--------------------------------------------------------------------------
*/

// ==========================================
// 1. USER SERVICE (Xác thực & Người dùng)
// ==========================================
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1');
Route::post('/resend-verification-otp', [AuthController::class, 'resendVerificationOtp'])->middleware('throttle:3,1');

Route::middleware('auth:api')->group(function () {
    Route::get('/me', fn (Request $request) => response()->json([
        'user' => $request->user('api'),
    ]));

    Route::middleware('auth:api')->prefix('admin')->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::patch('/users/{id}/role', [UserController::class, 'updateRole'])->whereNumber('id');
        Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereNumber('id');
    });
});

// ==========================================
// 2. ORDER SERVICE (Phân hệ Xử lý Đơn hàng)
// ==========================================
Route::middleware('auth:api')->prefix('orders')->group(function () {
    Route::get('/statistics', [OrderController::class, 'statistics']);
    Route::get('/analytics', [OrderController::class, 'statistics']);
    Route::get('/', [OrderController::class, 'index']);
    Route::post('/', [OrderController::class, 'store']);
    Route::get('/{id}', [OrderController::class, 'show']);
    Route::post('/{id}/cancel', [OrderController::class, 'cancel']);
    Route::match(['put', 'patch'], '/{id}/status', [OrderController::class, 'updateStatus']);
});

Route::middleware('auth:api')->prefix('expenses')->group(function () {
    Route::get('/', [ExpenseController::class, 'index']);
    Route::post('/', [ExpenseController::class, 'store']);
    Route::match(['put', 'patch'], '/{id}', [ExpenseController::class, 'update'])->whereNumber('id');
    Route::delete('/{id}', [ExpenseController::class, 'destroy'])->whereNumber('id');
});

Route::middleware('internal.service')->prefix('internal')->group(function () {
    Route::get('/orders/{id}/payment-context', [OrderController::class, 'paymentContext'])
        ->whereNumber('id');
    Route::post('/orders/{id}/payment-status', [OrderController::class, 'recordPaymentStatus'])
        ->whereNumber('id');

    Route::post('/inventory/reservations', [InventoryController::class, 'reserve']);
    Route::get('/inventory/reservations/{orderId}', [InventoryController::class, 'showReservation'])
        ->whereNumber('orderId');
    Route::post('/inventory/reservations/{orderId}/confirm', [InventoryController::class, 'confirmReservation'])
        ->whereNumber('orderId');
    Route::post('/inventory/reservations/{orderId}/release', [InventoryController::class, 'releaseReservation'])
        ->whereNumber('orderId');
});

Route::prefix('payments')->group(function () {
    Route::get('/vnpay/return', [PaymentController::class, 'vnpayReturn']);
    Route::get('/vnpay/ipn', [PaymentController::class, 'vnpayIpn']);

    Route::middleware('auth:api')->group(function () {
        Route::get('/', [PaymentController::class, 'index']);
        Route::get('/reconciliation', [PaymentController::class, 'index']);
        Route::post('/', [PaymentController::class, 'store']);
        Route::get('/{paymentId}', [PaymentController::class, 'show'])->whereNumber('paymentId');
        Route::post('/{paymentId}/resync', [PaymentController::class, 'resync'])->whereNumber('paymentId');
    });
});

// ==========================================
// 3. PRODUCT SERVICE (Quản lý Trái cây)
// ==========================================
Route::apiResource('products', ProductController::class);
Route::post('/products/import', [ProductController::class, 'import']);
// Alias cho ProductService (hỗ trợ cả /api/fruits/{id} cho OrderService gọi HTTP)
Route::prefix('fruits')->group(function () {
    Route::get('/', [ProductController::class, 'index']);
    Route::get('/{id}', [ProductController::class, 'show']);
    Route::post('/', [ProductController::class, 'store']);
    Route::put('/{id}', [ProductController::class, 'update']);
    Route::delete('/{id}', [ProductController::class, 'destroy']);
});

// ==========================================
// 4. INVENTORY SERVICE (Quản lý kho, FEFO, giá nhập & tiêu hủy)
// ==========================================
Route::prefix('inventory')->group(function () {
    Route::get('/', [InventoryController::class, 'index']);
    Route::get('/summary', [InventoryController::class, 'summary']);
    Route::get('/expiring', [InventoryController::class, 'expiring']);
    Route::get('/cost-stats', [InventoryController::class, 'costStats']);
    Route::get('/disposals', [InventoryController::class, 'disposals']);
    Route::get('/movements', [InventoryController::class, 'movements']);
    Route::post('/', [InventoryController::class, 'store']);
    Route::post('/deduct', [InventoryController::class, 'deduct']);
    Route::post('/dispose', [InventoryController::class, 'dispose']);
    Route::patch('/batches/{id}/promotion', [InventoryController::class, 'assignPromotion'])->whereNumber('id');
});
