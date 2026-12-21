
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    // ==========================================
    // 1. DOM ELEMENTS
    // ==========================================

    const tableBody = document.getElementById('ordersTableBody');
    const messageBox = document.getElementById('ordersMessage');

    const totalOrdersElement = document.getElementById('totalOrders');
    const processingOrdersElement =
        document.getElementById('processingOrders');
    const completedOrdersElement =
        document.getElementById('completedOrders');

    const ordersTotalElement =
        document.getElementById('ordersTotal');

    if (!tableBody) return;

    // ==========================================
    // 2. API CONFIGURATION
    // ==========================================

    const ORDER_BASE_URL = (
        window.API_CONFIG?.ORDER_URL ||
        'http://127.0.0.1:8004/api'
    ).replace(/\/+$/, '');

    const PRODUCT_BASE_URL = (
        window.API_CONFIG?.PRODUCT_URL ||
        'http://127.0.0.1:8002/api'
    ).replace(/\/+$/, '');

    const PAYMENT_BASE_URL = (
        window.API_CONFIG?.PAYMENT_URL ||
        'http://127.0.0.1:8005/api'
    ).replace(/\/+$/, '');

    const ORDERS_URL = ORDER_BASE_URL + '/orders';
    const PRODUCTS_URL = PRODUCT_BASE_URL + '/products';

    let productMap = new Map();

    // ==========================================
    // 3. HELPER FUNCTIONS
    // ==========================================

    function formatMoney(value) {
        const amount = Number(value);

        if (!Number.isFinite(amount)) return '0 đ';

        return new Intl.NumberFormat('vi-VN', {
            maximumFractionDigits: 0
        }).format(amount) + ' đ';
    }

    function formatDate(value) {
        if (!value) return 'Chưa có thông tin';

        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return new Intl.DateTimeFormat('vi-VN', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        }).format(date);
    }

    function getStatusInfo(status) {
        const statuses = {
            pending_payment: {
                label: 'Chờ thanh toán',
                className: 'status-pending'
            },
            processing: {
                label: 'Đang xử lý',
                className: 'status-processing'
            },
            completed: {
                label: 'Đã hoàn thành',
                className: 'status-completed'
            },
            cancelled: {
                label: 'Đã hủy',
                className: 'status-cancelled'
            },
            expired: {
                label: 'Hết hạn thanh toán',
                className: 'status-expired'
            }
        };

        return statuses[status] || {
            label: status || 'Chưa xác định',
            className: 'status-unknown'
        };
    }

    function getStoredUser() {
        try {
            let user = JSON.parse(
                localStorage.getItem('auth_user') || 'null'
            );

            if (user?.user) {
                user = user.user;
            }

            if (user?.data?.user) {
                user = user.data.user;
            } else if (user?.data && !user?.id) {
                user = user.data;
            }

            return user;
        } catch (error) {
            console.error('Không đọc được auth_user:', error);
            return null;
        }
    }

    function getUserIdFromToken(token) {
        try {
            const parts = String(token).split('.');

            if (parts.length !== 3) return null;

            const base64 = parts[1]
                .replace(/-/g, '+')
                .replace(/_/g, '/');

            const padded = base64.padEnd(
                Math.ceil(base64.length / 4) * 4,
                '='
            );

            const claims = JSON.parse(atob(padded));

            return (
                claims.user_id ||
                claims.userId ||
                claims.id ||
                claims.sub ||
                null
            );
        } catch (error) {
            return null;
        }
    }

    function getAuthInfo() {
        const token = localStorage.getItem('auth_token');
        const user = getStoredUser();

        const userId =
            user?.id ??
            user?.user_id ??
            user?.userId ??
            user?.userID ??
            getUserIdFromToken(token);

        return {
            token,
            userId
        };
    }

    async function readJsonResponse(response) {
        const raw = await response.text();

        try {
            return raw ? JSON.parse(raw) : {};
        } catch (error) {
            throw new Error(
                'Máy chủ trả về dữ liệu không đúng định dạng JSON.'
            );
        }
    }

    function showMessage(message, type = 'info') {
        messageBox.textContent = message;
        messageBox.className = `orders-message is-${type}`;
        messageBox.hidden = false;
    }

    function hideMessage() {
        messageBox.hidden = true;
        messageBox.textContent = '';
    }

    function showEmptyState(title, description) {
        tableBody.replaceChildren();

        const row = document.createElement('tr');

        const cell = document.createElement('td');
        cell.colSpan = 5;
        cell.className = 'orders-empty';

        const content = document.createElement('div');
        content.className = 'orders-empty-content';

        const icon = document.createElement('div');
        icon.className = 'orders-empty-icon';

        icon.innerHTML = '<i class="bi bi-bag-x"></i>';

        const heading = document.createElement('h3');
        heading.textContent = title;

        const paragraph = document.createElement('p');
        paragraph.textContent = description;

        const link = document.createElement('a');
        link.href = '/customer/store';
        link.innerHTML =
            '<i class="bi bi-basket2"></i> Khám phá cửa hàng';

        content.append(
            icon,
            heading,
            paragraph,
            link
        );

        cell.appendChild(content);
        row.appendChild(cell);
        tableBody.appendChild(row);
    }

    // ==========================================
    // 4. LOAD PRODUCT NAMES
    // ==========================================

    async function loadProductNames() {
        try {
            const response = await fetch(PRODUCTS_URL, {
                method: 'GET',
                headers: {
                    Accept: 'application/json'
                }
            });

            if (!response.ok) {
                throw new Error(
                    `Không tải được sản phẩm: HTTP ${response.status}`
                );
            }

            const result = await readJsonResponse(response);

            const products = Array.isArray(result.data)
                ? result.data
                : Array.isArray(result.data?.data)
                    ? result.data.data
                    : [];

            products.forEach(function (product) {
                productMap.set(
                    String(product.id),
                    product.name || `Sản phẩm #${product.id}`
                );
            });

        } catch (error) {
            console.warn(
                'Không tải được tên sản phẩm:',
                error.message
            );
        }
    }

    // ==========================================
    // 5. GET ITEM INFORMATION
    // ==========================================

    function getOrderItems(order) {
        if (Array.isArray(order.items)) {
            return order.items;
        }

        if (Array.isArray(order.order_items)) {
            return order.order_items;
        }

        return [];
    }

    function renderOrderItems(order) {
        const items = getOrderItems(order);

        const container = document.createElement('div');
        container.className = 'order-product-list';

        if (items.length === 0) {
            container.textContent = 'Chưa có chi tiết sản phẩm';
            return container;
        }

        items.forEach(function (item) {
            const itemRow = document.createElement('div');
            itemRow.className = 'order-product-item';

            const fruitId =
                item.fruit_id ??
                item.product_id;

            const productName =
                item.fruit_name ||
                item.product_name ||
                productMap.get(String(fruitId)) ||
                `Sản phẩm #${fruitId ?? '?'}`;

            const quantity = Number(item.quantity_kg);

            const quantityText = Number.isFinite(quantity)
                ? `${quantity} kg`
                : 'Chưa rõ số lượng';

            const name = document.createElement('span');
            name.className = 'order-product-name';
            name.textContent = productName;

            const quantityElement = document.createElement('small');
            quantityElement.textContent = quantityText;

            itemRow.append(name, quantityElement);
            container.appendChild(itemRow);
        });

        return container;
    }

    // ==========================================
    // 6. RENDER ORDER ROW
    // ==========================================

    function renderOrder(order) {
        const row = document.createElement('tr');

        const idCell = document.createElement('td');

        const orderId = document.createElement('strong');
        orderId.className = 'order-code';
        orderId.textContent = `Đơn hàng #${order.id}`;

        idCell.appendChild(orderId);

        // Ngày đặt
        const dateCell = document.createElement('td');
        dateCell.textContent = formatDate(order.created_at);

        // Sản phẩm
        const itemsCell = document.createElement('td');
        itemsCell.appendChild(renderOrderItems(order));

        // Tổng tiền
        const totalCell = document.createElement('td');

        const total = document.createElement('strong');
        total.className = 'order-total-price';
        total.textContent = formatMoney(order.total_amount);

        totalCell.appendChild(total);

        // Trạng thái
        const statusCell = document.createElement('td');

        const statusInfo = getStatusInfo(order.status);

        const badge = document.createElement('span');
        badge.className =
            `order-status ${statusInfo.className}`;

        badge.textContent = statusInfo.label;

        statusCell.appendChild(badge);

        if (order.status === 'pending_payment') {
            const payButton = document.createElement('button');
            payButton.type = 'button';
            payButton.className = 'btn btn-success btn-sm';
            payButton.textContent = 'Thanh toán';
            payButton.addEventListener('click', function () {
                startPayment(order.id, payButton);
            });
            statusCell.appendChild(payButton);
        } else if (['cancelled', 'expired'].includes(order.status)) {
            const reorderButton = document.createElement('button');
            reorderButton.type = 'button';
            reorderButton.className = 'btn btn-outline-success btn-sm';
            reorderButton.textContent = 'Đặt lại';
            reorderButton.addEventListener('click', function () {
                reorderOrder(order, reorderButton);
            });
            statusCell.appendChild(reorderButton);
        }

        row.append(
            idCell,
            dateCell,
            itemsCell,
            totalCell,
            statusCell
        );

        return row;
    }

    async function startPayment(orderId, button) {
        const auth = getAuthInfo();
        button.disabled = true;
        button.textContent = 'Đang tạo liên kết...';
        let shouldRefreshOrders = false;

        try {
            const response = await fetch(`${PAYMENT_BASE_URL}/payments`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    Authorization: `Bearer ${auth.token}`
                },
                body: JSON.stringify({ order_id: orderId })
            });
            const result = await readJsonResponse(response);

            if (!response.ok) {
                shouldRefreshOrders = response.status === 409;
                throw new Error(
                    result.message ||
                    `Không thể bắt đầu thanh toán (HTTP ${response.status}).`
                );
            }

            const checkoutUrl = result.data?.checkout_url;
            if (!checkoutUrl) {
                throw new Error('Payment Service không trả về liên kết thanh toán.');
            }

            window.location.assign(checkoutUrl);
        } catch (error) {
            if (shouldRefreshOrders) {
                await loadOrders();
            }

            showMessage(error.message || 'Không thể bắt đầu thanh toán.', 'error');
            button.disabled = false;
            button.textContent = 'Thanh toán';
        }
    }

    async function reorderOrder(order, button) {
        const auth = getAuthInfo();
        const items = getOrderItems(order).map(function (item) {
            return {
                fruit_id: Number(item.fruit_id ?? item.product_id),
                quantity_kg: Number(item.quantity_kg)
            };
        });

        button.disabled = true;
        button.textContent = 'Đang đặt lại...';

        try {
            if (!auth.token) {
                throw new Error('Phiên đăng nhập không hợp lệ. Vui lòng đăng nhập lại.');
            }

            if (
                items.length === 0 ||
                items.some(function (item) {
                    return !Number.isInteger(item.fruit_id) ||
                        item.fruit_id < 1 ||
                        !Number.isFinite(item.quantity_kg) ||
                        item.quantity_kg <= 0;
                })
            ) {
                throw new Error('Không thể đặt lại vì đơn hàng thiếu thông tin sản phẩm.');
            }

            const response = await fetch(ORDERS_URL, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    Authorization: `Bearer ${auth.token}`
                },
                body: JSON.stringify({ items })
            });
            const result = await readJsonResponse(response);

            if (!response.ok) {
                throw new Error(
                    result.message ||
                    `Không thể đặt lại đơn hàng (HTTP ${response.status}).`
                );
            }

            await loadOrders();
            showMessage(
                'Đã tạo đơn mới. Vui lòng thanh toán trong thời gian giữ hàng.',
                'success'
            );
        } catch (error) {
            showMessage(error.message || 'Không thể đặt lại đơn hàng.', 'error');
        } finally {
            button.disabled = false;
            button.textContent = 'Đặt lại';
        }
    }

    // ==========================================
    // 7. RENDER ORDER LIST AND STATISTICS
    // ==========================================

    function renderOrders(orders) {
        tableBody.replaceChildren();

        const total = orders.length;

        const processing = orders.filter(function (order) {
            return [
                'pending_payment',
                'processing'
            ].includes(order.status);
        }).length;

        const completed = orders.filter(function (order) {
            return order.status === 'completed';
        }).length;

        totalOrdersElement.textContent = total;
        processingOrdersElement.textContent = processing;
        completedOrdersElement.textContent = completed;

        ordersTotalElement.textContent =
            `${total} đơn hàng`;

        if (total === 0) {
            showEmptyState(
                'Bạn chưa có đơn hàng nào',
                'Những đơn hàng bạn đặt sẽ được hiển thị tại đây. Hãy khám phá cửa hàng và chọn những loại trái cây yêu thích nhé!'
            );

            return;
        }

        orders.forEach(function (order) {
    tableBody.appendChild(
        renderOrder(order)
    );
});
    }

    // ==========================================
    // 8. LOAD ORDERS FROM ORDER SERVICE
    // ==========================================

    async function loadOrders() {
        hideMessage();

        const auth = getAuthInfo();

        if (!auth.token) {
            showMessage(
                'Bạn chưa đăng nhập. Vui lòng đăng nhập để xem lịch sử đơn hàng.',
                'error'
            );

            showEmptyState(
                'Vui lòng đăng nhập',
                'Bạn cần đăng nhập tài khoản để xem các đơn hàng của mình.'
            );

            return;
        }

        if (
            auth.userId === null ||
            auth.userId === undefined ||
            auth.userId === ''
        ) {
            showMessage(
                'Không tìm thấy ID người dùng. Vui lòng đăng xuất và đăng nhập lại.',
                'error'
            );

            showEmptyState(
                'Không xác định được tài khoản',
                'Không lấy được ID người dùng từ thông tin đăng nhập.'
            );

            console.error(
                'auth_user:',
                localStorage.getItem('auth_user')
            );

            return;
        }

        try {
            showMessage('Đang tải lịch sử đơn hàng...', 'info');

            // Lấy tên sản phẩm và đơn hàng
            await loadProductNames();

            const url =
                `${ORDERS_URL}?user_id=${encodeURIComponent(auth.userId)}`;

            const response = await fetch(url, {
                method: 'GET',

                headers: {
                    Accept: 'application/json',
                    Authorization: `Bearer ${auth.token}`
                }
            });

            const result = await readJsonResponse(response);

            if (!response.ok) {
                throw new Error(
                    result.message ||
                    `Không lấy được đơn hàng (HTTP ${response.status}).`
                );
            }

            const orders = Array.isArray(result.data)
                ? result.data
                : Array.isArray(result.data?.data)
                    ? result.data.data
                    : [];

            // Sắp xếp đơn mới nhất lên đầu
            orders.sort(function (a, b) {
                return new Date(b.created_at || 0) -
                    new Date(a.created_at || 0);
            });

            hideMessage();
            renderOrders(orders);

            const paymentResult = new URLSearchParams(window.location.search)
                .get('payment_result');
            const paymentMessages = {
                paid: ['Thanh toán thành công. Đơn hàng đã được chuyển sang xử lý.', 'success'],
                failed: ['Thanh toán chưa thành công. Bạn có thể thử lại khi đơn còn hiệu lực.', 'error'],
                invalid: ['Không thể xác minh phản hồi thanh toán.', 'error'],
                mismatch: ['Thông tin thanh toán không khớp với đơn hàng.', 'error'],
                not_found: ['Không tìm thấy giao dịch thanh toán.', 'error']
            };

            if (paymentMessages[paymentResult]) {
                showMessage(...paymentMessages[paymentResult]);
            }

            console.log('User ID:', auth.userId);
            console.log('Số đơn hàng:', orders.length);
            console.log('Danh sách đơn hàng:', orders);

        } catch (error) {
            console.error('Lỗi tải lịch sử đơn hàng:', error);

            showMessage(
                error.message ||
                'Không thể tải lịch sử đơn hàng.',
                'error'
            );

            showEmptyState(
                'Không tải được đơn hàng',
                'Vui lòng kiểm tra OrderService và thử tải lại trang.'
            );

            const retryRow = document.createElement('tr');
            const retryCell = document.createElement('td');

            retryCell.colSpan = 5;
            retryCell.className = 'orders-retry-cell';

            const retryButton = document.createElement('button');
            retryButton.type = 'button';
            retryButton.className = 'orders-retry-button';
            retryButton.textContent = 'Thử tải lại';

            retryButton.addEventListener('click', loadOrders);

            retryCell.appendChild(retryButton);
            retryRow.appendChild(retryCell);
            tableBody.appendChild(retryRow);
        }
    }

    // ==========================================
    // 9. INITIALIZE
    // ==========================================

    loadOrders();
});
