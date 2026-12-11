
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const CART_KEY = 'fruitstore_cart';
    const COUPON_KEY = 'fruitstore_coupon';
    const CHECKOUT_KEY = 'fruitstore_checkout_info';

    const itemsList = document.getElementById('cartItemsList');
    const emptyState = document.getElementById('cartEmptyState');
    const productCount = document.getElementById('cartProductCount');

    const subtotalElement = document.getElementById('cartSubtotal');
    const discountElement = document.getElementById('cartDiscount');
    const totalElement = document.getElementById('cartTotal');

    const couponInput = document.getElementById('couponInput');
    const applyCouponButton =
        document.getElementById('applyCouponButton');
    const couponMessage = document.getElementById('couponMessage');

    const checkoutForm = document.getElementById('checkoutForm');
    const checkoutButton = document.getElementById('checkoutButton');
    const checkoutMessage = document.getElementById('checkoutMessage');

    const notice = document.getElementById('cartNotice');

    if (!itemsList || !checkoutForm) return;

    const ORDER_URL =
        (window.API_CONFIG?.ORDER_URL ||
            'http://127.0.0.1:8004/api').replace(/\/+$/, '') +
        '/orders';

    const DEFAULT_IMAGE =
        'https://images.unsplash.com/photo-1610832958506-aa56368176cf?auto=format&fit=crop&w=300&q=80';

    // Mã giảm giá thử nghiệm phía giao diện.
    // Chưa được OrderService xác nhận hoặc tính vào tổng tiền server.
    const COUPONS = {
        FRESH10: {
            type: 'percent',
            value: 10
        }
    };

    let cart = readCart();
    let appliedCoupon = localStorage.getItem(COUPON_KEY) || '';

    function formatMoney(value) {
        return new Intl.NumberFormat('vi-VN', {
            maximumFractionDigits: 0
        }).format(Math.round(Number(value) || 0)) + ' đ';
    }

    function readCart() {
        try {
            const data = JSON.parse(
                localStorage.getItem(CART_KEY) || '[]'
            );

            return Array.isArray(data) ? data : [];
        } catch (error) {
            return [];
        }
    }

    function saveCart() {
        localStorage.setItem(CART_KEY, JSON.stringify(cart));
        updateCartBadge();
        calculateTotals();
    }

    function updateCartBadge() {
        const badge = document.getElementById('cartItemCount');

        if (badge) {
            badge.textContent = cart.length;
            badge.hidden = cart.length === 0;
        }
    }

    function showNotice(message, type = 'success') {
        notice.textContent = message;
        notice.className = `cart-notice is-${type}`;
        notice.hidden = false;
    }

    function getImageUrl(url) {
        if (!url) return DEFAULT_IMAGE;

        try {
            const image = new URL(
                String(url),
                window.location.origin
            );

            if (
                image.protocol === 'https:' ||
                image.protocol === 'http:'
            ) {
                return image.href;
            }
        } catch (error) {
            console.warn('Ảnh không hợp lệ:', url);
        }

        return DEFAULT_IMAGE;
    }

    function createElement(tag, className, text) {
        const element = document.createElement(tag);

        if (className) element.className = className;

        if (text !== undefined) element.textContent = text;

        return element;
    }

    function getSubtotal() {
        return cart.reduce(function (total, item) {
            const price = Number(item.price_per_kg) || 0;
            const quantity = Number(item.quantity_kg) || 0;

            return total + price * quantity;
        }, 0);
    }

    function getDiscount(subtotal) {
        const coupon = COUPONS[appliedCoupon];

        if (!coupon) return 0;

        if (coupon.type === 'percent') {
            return subtotal * coupon.value / 100;
        }

        return Math.min(subtotal, coupon.value);
    }

    function calculateTotals() {
        const subtotal = getSubtotal();
        const discount = getDiscount(subtotal);
        const total = Math.max(0, subtotal - discount);

        subtotalElement.textContent = formatMoney(subtotal);
        discountElement.textContent = '-' + formatMoney(discount);
        totalElement.textContent = formatMoney(total);

        productCount.textContent =
            `${cart.length} sản phẩm`;

        return {
            subtotal,
            discount,
            total
        };
    }

    function renderCart() {
        itemsList.replaceChildren();

        emptyState.hidden = cart.length !== 0;

        if (cart.length === 0) {
            calculateTotals();
            updateCartBadge();
            return;
        }

        cart.forEach(function (item, index) {
            const row = createElement('article', 'cart-item');

            const image = document.createElement('img');
            image.className = 'cart-item-image';
            image.src = getImageUrl(item.image_url);
            image.alt = item.name || 'Trái cây';

            image.addEventListener('error', function () {
                this.src = DEFAULT_IMAGE;
            }, { once: true });

            const info = createElement('div', 'cart-item-info');

            const name = createElement(
                'h3',
                'cart-item-name',
                item.name || 'Sản phẩm'
            );

            const price = createElement(
                'p',
                'cart-item-price',
                formatMoney(item.price_per_kg) + '/kg'
            );

            const lineTotal =
                Number(item.price_per_kg) *
                Number(item.quantity_kg);

            const lineTotalElement = createElement(
                'strong',
                'cart-item-total',
                formatMoney(lineTotal)
            );

            info.append(name, price, lineTotalElement);

            const controls = createElement(
                'div',
                'cart-item-controls'
            );

            const quantityLabel = createElement(
                'span',
                'cart-quantity-caption',
                'Số lượng'
            );

            const quantityGroup = createElement(
                'div',
                'cart-quantity-control'
            );

            const minusButton = createElement(
                'button',
                'cart-quantity-button',
                '−'
            );

            minusButton.type = 'button';
            minusButton.setAttribute('aria-label', 'Giảm số kg');

            const quantityInput = document.createElement('input');
            quantityInput.type = 'number';
            quantityInput.min = '0.1';
            quantityInput.step = '0.1';
            quantityInput.value = Number(item.quantity_kg).toFixed(1);
            quantityInput.className = 'cart-quantity-input';
            quantityInput.setAttribute('aria-label', 'Số kg muốn mua');

            const plusButton = createElement(
                'button',
                'cart-quantity-button',
                '+'
            );

            plusButton.type = 'button';
            plusButton.setAttribute('aria-label', 'Tăng số kg');

            minusButton.addEventListener('click', function () {
                changeQuantity(index, -0.1);
            });

            plusButton.addEventListener('click', function () {
                changeQuantity(index, 0.1);
            });

            quantityInput.addEventListener('change', function () {
                const value = Number(this.value);

                if (!Number.isFinite(value) || value <= 0) {
                    this.value = Number(item.quantity_kg).toFixed(1);
                    return;
                }

                cart[index].quantity_kg =
                    Math.round(value * 10) / 10;

                saveCart();
                renderCart();
            });

            quantityGroup.append(
                minusButton,
                quantityInput,
                plusButton
            );

            const removeButton = createElement(
                'button',
                'cart-remove-button'
            );

            removeButton.type = 'button';
            removeButton.innerHTML =
                '<i class="bi bi-trash"></i> Xóa';

            removeButton.addEventListener('click', function () {
                cart.splice(index, 1);
                saveCart();
                renderCart();
            });

            controls.append(
                quantityLabel,
                quantityGroup,
                removeButton
            );

            row.append(image, info, controls);

            itemsList.appendChild(row);
        });

        calculateTotals();
        updateCartBadge();
    }

    function changeQuantity(index, amount) {
        const nextValue =
            Math.round(
                (Number(cart[index].quantity_kg) + amount) * 10
            ) / 10;

        if (nextValue < 0.1) return;

        cart[index].quantity_kg = nextValue;

        saveCart();
        renderCart();
    }

    // Áp dụng mã giảm giá
    function applyCoupon() {
        const code = couponInput.value.trim().toUpperCase();

        if (!code) {
            appliedCoupon = '';
            localStorage.removeItem(COUPON_KEY);

            couponMessage.textContent =
                'Bạn chưa nhập mã giảm giá.';

            couponMessage.className = 'coupon-message is-error';

            calculateTotals();
            return;
        }

        if (!COUPONS[code]) {
            appliedCoupon = '';
            localStorage.removeItem(COUPON_KEY);

            couponMessage.textContent =
                'Mã giảm giá không hợp lệ hoặc chưa được hỗ trợ.';

            couponMessage.className = 'coupon-message is-error';

            calculateTotals();
            return;
        }

        appliedCoupon = code;

        localStorage.setItem(COUPON_KEY, code);

        couponMessage.textContent =
            `Đã áp dụng mã ${code}. Ưu đãi đang được tính thử trên giao diện.`;

        couponMessage.className = 'coupon-message is-success';

        calculateTotals();
    }

    applyCouponButton.addEventListener('click', applyCoupon);

    couponInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            applyCoupon();
        }
    });

    // Khôi phục thông tin giao hàng đã nhập trước đó
    function restoreCheckoutInfo() {
        try {
            const info = JSON.parse(
                localStorage.getItem(CHECKOUT_KEY) || 'null'
            );

            if (!info) return;

            document.getElementById('recipientName').value =
                info.name || '';

            document.getElementById('recipientPhone').value =
                info.phone || '';

            document.getElementById('shippingAddress').value =
                info.address || '';

            document.getElementById('shippingNote').value =
                info.note || '';

        } catch (error) {
            console.warn('Không đọc được thông tin giao hàng.');
        }
    }

    function saveCheckoutInfo(info) {
        localStorage.setItem(
            CHECKOUT_KEY,
            JSON.stringify(info)
        );
    }

    function getUserId() {
        let user = null;

        try {
            user = JSON.parse(
                localStorage.getItem('auth_user') || 'null'
            );
        } catch (error) {
            user = null;
        }

        if (user?.user) user = user.user;
        if (user?.data?.user) user = user.data.user;

        if (
            user?.id !== undefined &&
            user?.id !== null
        ) {
            return Number(user.id);
        }

        const token = localStorage.getItem('auth_token');

        if (token) {
            try {
                const part = token.split('.')[1]
                    .replace(/-/g, '+')
                    .replace(/_/g, '/');

                const padded = part.padEnd(
                    Math.ceil(part.length / 4) * 4,
                    '='
                );

                const claims = JSON.parse(atob(padded));

                const id =
                    claims.user_id ||
                    claims.userId ||
                    claims.id ||
                    claims.sub;

                if (id !== undefined && id !== null) {
                    return Number(id);
                }
            } catch (error) {
                console.warn('Không đọc được thông tin JWT.');
            }
        }

        return null;
    }

    // Xác nhận đơn hàng
    checkoutForm.addEventListener('submit', async function (event) {
        event.preventDefault();

        if (cart.length === 0) {
            showNotice('Giỏ hàng đang trống.', 'error');
            return;
        }

        const token = localStorage.getItem('auth_token');

        if (!token) {
            checkoutMessage.textContent =
                'Vui lòng đăng nhập trước khi đặt hàng.';

            checkoutMessage.className = 'checkout-message is-error';
            return;
        }

        const userId = getUserId();

        if (!userId || !Number.isFinite(userId)) {
            checkoutMessage.textContent =
                'Không lấy được ID tài khoản. Bạn hãy đăng xuất và đăng nhập lại.';

            checkoutMessage.className = 'checkout-message is-error';
            return;
        }

        const info = {
            name: document.getElementById('recipientName').value.trim(),
            phone: document.getElementById('recipientPhone').value.trim(),
            address: document.getElementById('shippingAddress').value.trim(),
            note: document.getElementById('shippingNote').value.trim()
        };

        if (
            !info.name ||
            !info.phone ||
            !info.address
        ) {
            checkoutMessage.textContent =
                'Vui lòng nhập đầy đủ họ tên, số điện thoại và địa chỉ.';

            checkoutMessage.className = 'checkout-message is-error';
            return;
        }

        if (info.phone.replace(/\D/g, '').length < 9) {
            checkoutMessage.textContent =
                'Số điện thoại chưa hợp lệ.';

            checkoutMessage.className = 'checkout-message is-error';
            return;
        }

        saveCheckoutInfo(info);

        const items = cart.map(function (item) {
            return {
                fruit_id: Number(item.fruit_id),
                quantity_kg: Number(item.quantity_kg)
            };
        });

        const totals = calculateTotals();

        /*
         * OrderController hiện tại chỉ validate và lưu:
         * user_id, items[fruit_id, quantity_kg].
         *
         * Địa chỉ và mã giảm giá được giữ ở trình duyệt,
         * chưa được lưu vào database OrderService.
         */
        const payload = {
            user_id: userId,
            items: items
        };

        checkoutButton.disabled = true;
        checkoutButton.textContent = 'Đang tạo đơn hàng...';

        checkoutMessage.textContent = '';
        checkoutMessage.className = 'checkout-message';

        try {
            const response = await fetch(ORDER_URL, {
                method: 'POST',

                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + token
                },

                body: JSON.stringify(payload)
            });

            const raw = await response.text();

            let result = {};

            try {
                result = raw ? JSON.parse(raw) : {};
            } catch (error) {
                result = { message: raw };
            }

            if (!response.ok) {
                if (response.status === 401 || response.status === 403) {
                    throw new Error(
                        'Phiên đăng nhập không hợp lệ. Vui lòng đăng nhập lại.'
                    );
                }

                let message =
                    result.message ||
                    `Không thể tạo đơn hàng (HTTP ${response.status}).`;

                if (result.errors) {
                    const first = Object.values(result.errors).flat()[0];
                    if (first) message = first;
                }

                throw new Error(message);
            }

            const order = result.data || {};
            const orderId = order.id || order.order_id || '';

            const serverTotal = Number(order.total_amount);

            cart = [];
            localStorage.removeItem(CART_KEY);
            localStorage.removeItem(COUPON_KEY);

            appliedCoupon = '';

            couponInput.value = '';
            couponMessage.textContent = '';

            renderCart();

            showNotice(
                orderId
                    ? `Tạo đơn hàng #${orderId} thành công. Đơn đang chờ thanh toán.`
                    : 'Tạo đơn hàng thành công. Đơn đang chờ thanh toán.',
                'success'
            );

            let message =
                'Đơn hàng đã được tạo. ';

            if (Number.isFinite(serverTotal)) {
                message +=
                    'Tổng tiền OrderService ghi nhận: ' +
                    formatMoney(serverTotal) + '. ';
            }

            if (totals.discount > 0) {
                message +=
                    'Lưu ý: mã giảm giá mới tính thử trên giao diện, OrderService chưa trừ voucher. ';
            }

            message +=
                'Địa chỉ giao hàng hiện được lưu tạm trên trình duyệt, chưa được lưu trong đơn hàng trên máy chủ.';

            checkoutMessage.textContent = message;
            checkoutMessage.className =
                'checkout-message is-success';

        } catch (error) {
            console.error('Lỗi tạo đơn:', error);

            checkoutMessage.textContent =
                error.message || 'Có lỗi xảy ra khi tạo đơn hàng.';

            checkoutMessage.className =
                'checkout-message is-error';

        } finally {
            checkoutButton.disabled = false;

            checkoutButton.innerHTML =
                '<i class="bi bi-bag-check"></i> Xác nhận đặt hàng';
        }
    });

    if (appliedCoupon) {
        couponInput.value = appliedCoupon;
        applyCoupon();
    }

    restoreCheckoutInfo();
    renderCart();

    window.addEventListener('storage', function (event) {
        if (event.key === CART_KEY) {
            cart = readCart();
            renderCart();
        }
    });
});
