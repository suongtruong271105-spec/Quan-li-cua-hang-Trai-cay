
@extends('layouts.customer')

@section('title', 'Giỏ hàng - FruitStore')

@section('content')

<div class="cart-page">

    <div class="cart-page-header">
        <div>
            <span class="section-label">YOUR SHOPPING CART</span>
            <h1>Giỏ hàng của bạn</h1>
            <p>Kiểm tra sản phẩm và thông tin giao hàng trước khi đặt.</p>
        </div>

        <a href="{{ url('/customer/store') }}" class="cart-continue-link">
            <i class="bi bi-arrow-left"></i>
            Tiếp tục mua sắm
        </a>
    </div>

    <div id="cartNotice" class="cart-notice" hidden></div>

    <div class="cart-layout" id="cartContent">

        {{-- DANH SÁCH SẢN PHẨM --}}
        <section class="cart-products-panel">

            <div class="cart-panel-heading">
                <h2>Sản phẩm đã chọn</h2>
                <span id="cartProductCount">0 sản phẩm</span>
            </div>

            <div id="cartItemsList" class="cart-items-list"></div>

            <div id="cartEmptyState" class="cart-empty" hidden>
                <div class="cart-empty-icon">
                    <i class="bi bi-basket"></i>
                </div>

                <h3>Giỏ hàng đang trống</h3>

                <p>Hãy chọn những loại trái cây bạn yêu thích.</p>

                <a href="{{ url('/customer/store') }}" class="cart-primary-link">
                    Khám phá cửa hàng
                </a>
            </div>

        </section>

        {{-- THÔNG TIN ĐƠN HÀNG --}}
        <aside class="cart-checkout-panel">

            <section class="cart-summary-card">

                <h2>Tổng đơn hàng</h2>

                <div class="cart-total-row">
                    <span>Tạm tính</span>
                    <strong id="cartSubtotal">0 đ</strong>
                </div>

                <div class="cart-total-row">
                    <span>Giảm giá</span>
                    <strong id="cartDiscount">0 đ</strong>
                </div>

                <div class="cart-total-row">
                    <span>Phí vận chuyển</span>
                    <span class="cart-pending">Xác nhận sau</span>
                </div>

                <div class="cart-total-row cart-grand-total">
                    <span>Tổng tiền tạm tính</span>
                    <strong id="cartTotal">0 đ</strong>
                </div>

                <p class="cart-shipping-note">
                    Tổng tiền chưa bao gồm phí vận chuyển.
                </p>

            </section>

            {{-- MÃ GIẢM GIÁ --}}
            <section class="cart-form-card">

                <h2>
                    <i class="bi bi-ticket-perforated"></i>
                    Mã giảm giá
                </h2>

                <div class="coupon-control">
                    <input
                        type="text"
                        id="couponInput"
                        placeholder="Nhập mã giảm giá"
                        autocomplete="off">

                    <button type="button" id="applyCouponButton">
                        Áp dụng
                    </button>
                </div>

                <p id="couponMessage" class="coupon-message"></p>

                <p class="coupon-demo-note">
                    Mã thử nghiệm trên giao diện: FRESH10 (giảm 10%).
                </p>

            </section>

            {{-- THÔNG TIN GIAO HÀNG --}}
            <section class="cart-form-card">

                <h2>
                    <i class="bi bi-geo-alt"></i>
                    Thông tin giao hàng
                </h2>

                <form id="checkoutForm">

                    <div class="checkout-field">
                        <label for="recipientName">
                            Họ và tên người nhận
                        </label>

                        <input
                            type="text"
                            id="recipientName"
                            placeholder="Nhập họ và tên"
                            required>
                    </div>

                    <div class="checkout-field">
                        <label for="recipientPhone">
                            Số điện thoại
                        </label>

                        <input
                            type="tel"
                            id="recipientPhone"
                            placeholder="Nhập số điện thoại"
                            required>
                    </div>

                    <div class="checkout-field">
                        <label for="shippingAddress">
                            Địa chỉ giao hàng
                        </label>

                        <textarea
                            id="shippingAddress"
                            rows="3"
                            placeholder="Số nhà, đường, phường/xã, quận/huyện, tỉnh/thành phố"
                            required></textarea>
                    </div>

                    <div class="checkout-field">
                        <label for="shippingNote">
                            Ghi chú
                            <span>(Không bắt buộc)</span>
                        </label>

                        <textarea
                            id="shippingNote"
                            rows="2"
                            placeholder="Ghi chú thêm cho người giao hàng"></textarea>
                    </div>

                    <button
                        type="submit"
                        id="checkoutButton"
                        class="btn-checkout">

                        <i class="bi bi-bag-check"></i>
                        Xác nhận đặt hàng

                    </button>

                    <p id="checkoutMessage" class="checkout-message"></p>

                </form>

            </section>

        </aside>

    </div>

</div>

@endsection

@push('scripts')
<script src="{{ asset('js/config.js') }}"></script>
<script src="{{ asset('js/customer-cart.js') }}"></script>
@endpush
