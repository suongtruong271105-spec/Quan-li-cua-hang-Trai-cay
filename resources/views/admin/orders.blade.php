@extends('layouts.admin')

@section('title', 'Quản lý Đơn hàng - OrderService | FruitStoreAdmin')

@section('styles')
<style>
    .badge-pending_payment { background-color: #FEF3C7; color: #92400E; border: 1px solid #FCD34D; font-weight: 600; padding: 0.3rem 0.65rem; border-radius: 20px; font-size: 0.78rem; display: inline-block; white-space: nowrap; }
    .badge-processing { background-color: #DBEAFE; color: #1E40AF; border: 1px solid #93C5FD; font-weight: 600; padding: 0.3rem 0.65rem; border-radius: 20px; font-size: 0.78rem; display: inline-block; white-space: nowrap; }
    .badge-completed { background-color: #D1FAE5; color: #065F46; border: 1px solid #6EE7B7; font-weight: 600; padding: 0.3rem 0.65rem; border-radius: 20px; font-size: 0.78rem; display: inline-block; white-space: nowrap; }
    .badge-cancelled { background-color: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; font-weight: 600; padding: 0.3rem 0.65rem; border-radius: 20px; font-size: 0.78rem; display: inline-block; white-space: nowrap; }
    .badge-expired { background-color: #FFEDD5; color: #9A3412; border: 1px solid #FDBA74; font-weight: 600; padding: 0.3rem 0.65rem; border-radius: 20px; font-size: 0.78rem; display: inline-block; white-space: nowrap; }

    .badge-pay-paid { background-color: #D1FAE5; color: #065F46; font-weight: 600; font-size: 0.72rem; padding: 0.2rem 0.55rem; border-radius: 999px; }
    .badge-pay-unpaid { background-color: #F1F5F9; color: #475569; font-weight: 600; font-size: 0.72rem; padding: 0.2rem 0.55rem; border-radius: 999px; }
    .badge-pay-failed { background-color: #FEE2E2; color: #991B1B; font-weight: 600; font-size: 0.72rem; padding: 0.2rem 0.55rem; border-radius: 999px; }
    .badge-pay-refunded { background-color: #EDE9FE; color: #5B21B6; font-weight: 600; font-size: 0.72rem; padding: 0.2rem 0.55rem; border-radius: 999px; }

    .stat-card {
        background: #fff;
        border-radius: 14px;
        padding: 1.25rem 1.4rem;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
        border: 1px solid #edf2f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0, 0, 0, 0.07); }
    .stat-icon { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
    .banner-system { background: linear-gradient(135deg, #e8f5ee 0%, #f0fdf4 100%); border: 1px solid #ccebd7; border-radius: 12px; padding: 1rem 1.25rem; }
    .recipient-cell { max-width: 240px; font-size: 0.82rem; line-height: 1.35; }
    .recipient-note { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; border-radius: 6px; padding: 2px 6px; font-size: 0.72rem; margin-top: 4px; display: inline-block; max-width: 100%; }
    .status-locked { font-size: 0.75rem; color: #64748b; background: #f1f5f9; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 4px 8px; display: inline-flex; align-items: center; gap: 4px; }
    .toast-container-custom { position: fixed; bottom: 24px; right: 24px; z-index: 1080; }
</style>
@endsection

@section('content')
<!-- Banner Thông tin Phân hệ -->
<div class="banner-system d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div class="d-flex align-items-center gap-3">
        <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; flex-shrink: 0;">
            <i class="bi bi-check-circle-fill"></i>
        </div>
        <div>
            <h6 class="mb-0 fw-bold text-dark">Phân hệ Xử lý Đơn hàng (OrderService)</h6>
            <small class="text-muted">Hiển thị snapshot người nhận, giá vốn &amp; khóa các chuyển đổi trạng thái không hợp lệ theo State Machine.</small>
        </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="/admin/analytics" class="btn btn-sm btn-outline-success bg-white d-flex align-items-center gap-1 shadow-sm">
            <i class="bi bi-graph-up-arrow"></i> Dashboard Thống kê
        </a>
        <a href="/admin/payments" class="btn btn-sm btn-outline-success bg-white d-flex align-items-center gap-1 shadow-sm">
            <i class="bi bi-credit-card"></i> Đối soát VNPay
        </a>
        <button onclick="loadAllData()" class="btn btn-sm btn-outline-secondary bg-white d-flex align-items-center gap-1 shadow-sm">
            <i class="bi bi-arrow-repeat"></i> Làm mới
        </button>
    </div>
</div>

<!-- Error Alert -->
<div id="ordersErrorAlert" class="alert alert-danger d-none align-items-center justify-content-between mb-4" role="alert">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-octagon-fill"></i>
        <span id="ordersErrorText">Không thể tải dữ liệu đơn hàng.</span>
    </div>
    <button type="button" class="btn btn-sm btn-outline-danger" onclick="loadAllData()">Thử lại</button>
</div>

<!-- 4 Thẻ thống kê nhanh -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem; letter-spacing: 0.5px;">Tổng số đơn hàng</span>
                <h3 id="statTotalOrders" class="fw-bold mb-0 mt-1 text-dark">--</h3>
                <small id="statRecognizedHint" class="text-muted" style="font-size: 0.74rem;">-- đơn ghi nhận DT</small>
            </div>
            <div class="stat-icon" style="background-color: #eff6ff; color: #2563eb;">
                <i class="bi bi-receipt"></i>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem; letter-spacing: 0.5px;">Doanh thu thuần</span>
                <h3 id="statTotalRevenue" class="fw-bold mb-0 mt-1 text-success">-- đ</h3>
                <small class="text-success" style="font-size: 0.74rem;"><i class="bi bi-shield-check"></i> Đã TT &amp; không hủy/hết hạn</small>
            </div>
            <div class="stat-icon" style="background-color: #ecfdf5; color: #059669;">
                <i class="bi bi-cash-stack"></i>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem; letter-spacing: 0.5px;">Lợi nhuận gộp</span>
                <h3 id="statGrossProfit" class="fw-bold mb-0 mt-1" style="color: #0f766e;">-- đ</h3>
                <small id="statGrossMargin" class="text-muted" style="font-size: 0.74rem;">Biên LN: --%</small>
            </div>
            <div class="stat-icon" style="background-color: #f0fdfa; color: #0f766e;">
                <i class="bi bi-graph-up"></i>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem; letter-spacing: 0.5px;">Chờ TT / Đang xử lý</span>
                <h3 id="statPendingOrders" class="fw-bold mb-0 mt-1 text-warning">--</h3>
                <small id="statCompletedHint" class="text-muted" style="font-size: 0.74rem;">Hoàn thành: --</small>
            </div>
            <div class="stat-icon" style="background-color: #fffbeb; color: #d97706;">
                <i class="bi bi-clock-history"></i>
            </div>
        </div>
    </div>
</div>

<!-- Bảng Quản lý đơn hàng -->
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 py-3">
        <div class="d-flex align-items-center gap-2">
            <h5 class="mb-0 fw-bold text-success">Danh sách Đơn hàng</h5>
            <span id="orderCountBadge" class="badge rounded-pill bg-light text-dark border">0 đơn</span>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <label for="statusFilter" class="small text-muted fw-semibold mb-0 text-nowrap">Trạng thái:</label>
            <select id="statusFilter" onchange="fetchOrders()" class="form-select form-select-sm" style="width: auto; min-width: 190px;">
                <option value="">Tất cả trạng thái</option>
                <option value="pending_payment">Chờ thanh toán</option>
                <option value="processing">Đang xử lý</option>
                <option value="completed">Đã hoàn thành</option>
                <option value="cancelled">Đã hủy</option>
                <option value="expired">Hết hạn thanh toán</option>
            </select>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4">Mã đơn</th>
                        <th>Người nhận / Địa chỉ / Ghi chú</th>
                        <th>Mặt hàng</th>
                        <th>Tổng tiền &amp; LN gộp</th>
                        <th>Trạng thái &amp; TT</th>
                        <th>Ngày tạo</th>
                        <th class="text-end pe-4">Thao tác (State Machine)</th>
                    </tr>
                </thead>
                <tbody id="ordersTableBody">
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <div class="spinner-border text-success spinner-border-sm mb-2" role="status"></div>
                            <div>Đang tải dữ liệu đơn hàng...</div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Xem Chi Tiết Đơn Hàng -->
<div class="modal fade" id="detailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle bg-success-subtle text-success p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                        <i class="bi bi-file-earmark-text-fill"></i>
                    </div>
                    <div>
                        <h6 class="modal-title fw-bold text-dark" id="modalOrderId">Chi tiết Đơn hàng #</h6>
                        <small class="text-muted" id="modalOrderDate"></small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3 mb-4">
                    <div class="col-12 col-lg-6">
                        <div class="p-3 bg-light rounded-3 h-100 border">
                            <h6 class="fw-bold text-dark small text-uppercase mb-2"><i class="bi bi-geo-alt-fill text-danger me-1"></i>Thông tin người nhận &amp; giao hàng</h6>
                            <div class="small">
                                <div class="mb-1"><span class="text-muted">Tài khoản đặt:</span> <strong id="modalUserId">User #</strong></div>
                                <div class="mb-1"><span class="text-muted">Người nhận:</span> <strong id="modalRecipientName">—</strong></div>
                                <div class="mb-1"><span class="text-muted">Số điện thoại:</span> <strong id="modalRecipientPhone">—</strong></div>
                                <div class="mb-1"><span class="text-muted">Địa chỉ giao:</span> <span id="modalShippingAddress">—</span></div>
                                <div><span class="text-muted">Ghi chú khách:</span> <span id="modalCustomerNote" class="fst-italic text-secondary">—</span></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="p-3 bg-light rounded-3 h-100 border">
                            <h6 class="fw-bold text-dark small text-uppercase mb-2"><i class="bi bi-calculator-fill text-success me-1"></i>Tổng kết tài chính &amp; trạng thái</h6>
                            <div class="row g-2 small">
                                <div class="col-6"><span class="text-muted d-block">Trạng thái đơn</span><div id="modalOrderStatus" class="mt-1"></div></div>
                                <div class="col-6"><span class="text-muted d-block">Thanh toán</span><div id="modalPaymentStatus" class="mt-1"></div></div>
                                <div class="col-6"><span class="text-muted">Tạm tính:</span> <strong id="modalSubtotal">0 đ</strong></div>
                                <div class="col-6"><span class="text-muted">Giảm giá:</span> <strong class="text-danger" id="modalDiscount">0 đ</strong></div>
                                <div class="col-6"><span class="text-muted">Tổng thanh toán:</span> <strong class="text-success" id="modalTotalAmount">0 đ</strong></div>
                                <div class="col-6"><span class="text-muted">Giá vốn (COGS):</span> <strong id="modalTotalCost">0 đ</strong></div>
                                <div class="col-12 pt-1 border-top">
                                    <span class="text-muted">Lợi nhuận gộp:</span>
                                    <strong id="modalGrossProfit" class="ms-1">0 đ</strong>
                                    <span id="modalGrossMargin" class="badge bg-white text-dark border ms-1">0%</span>
                                    <span id="modalRevenueFlag" class="ms-2"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <h6 class="fw-bold text-dark mb-2 text-uppercase small" style="letter-spacing: 0.5px;">Danh sách mặt hàng (Snapshot)</h6>
                <div class="table-responsive border rounded-3 overflow-hidden">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Sản phẩm</th>
                                <th class="text-end">SL (Kg)</th>
                                <th class="text-end">Giá gốc / Bán</th>
                                <th class="text-end">Giá vốn / Kg</th>
                                <th class="text-end">Thành tiền</th>
                                <th class="text-end pe-3">LN gộp</th>
                            </tr>
                        </thead>
                        <tbody id="modalItemsTableBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<!-- Toast Thông báo -->
<div class="toast-container-custom">
    <div id="liveToast" class="toast align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2">
                <i id="toastIcon" class="bi fs-6"></i>
                <span id="toastMessage"></span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const ORDER_API_BASE = (window.API_CONFIG && window.API_CONFIG.ORDER_URL) ? window.API_CONFIG.ORDER_URL : '/api';

    const STATUS_META = {
        pending_payment: { label: 'Chờ thanh toán', class: 'badge-pending_payment' },
        processing: { label: 'Đang xử lý', class: 'badge-processing' },
        completed: { label: 'Đã hoàn thành', class: 'badge-completed' },
        cancelled: { label: 'Đã hủy', class: 'badge-cancelled' },
        expired: { label: 'Hết hạn TT', class: 'badge-expired' },
    };

    const PAYMENT_META = {
        paid: { label: 'Đã thanh toán', class: 'badge-pay-paid' },
        unpaid: { label: 'Chưa thanh toán', class: 'badge-pay-unpaid' },
        failed: { label: 'TT thất bại', class: 'badge-pay-failed' },
        refunded: { label: 'Đã hoàn tiền', class: 'badge-pay-refunded' },
    };

    const ALLOWED_TRANSITIONS = {
        pending_payment: ['processing', 'cancelled', 'expired'],
        processing: ['completed', 'cancelled'],
        completed: [],
        cancelled: [],
        expired: [],
    };

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    function formatCurrency(amount) {
        return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(Number(amount || 0));
    }

    async function orderApiFetch(path, options = {}) {
        const url = `${ORDER_API_BASE}${path}`;
        if (window.Auth && typeof window.Auth.apiFetch === 'function') {
            return window.Auth.apiFetch(url, options);
        }
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');
        const token = localStorage.getItem('auth_token');
        if (token) headers.set('Authorization', `Bearer ${token}`);
        let body = options.body;
        if (body && typeof body === 'object') {
            headers.set('Content-Type', 'application/json');
            body = JSON.stringify(body);
        }
        const res = await fetch(url, { ...options, headers, body });
        const payload = await res.json();
        if (!res.ok) {
            const err = new Error(payload.message || 'Yêu cầu thất bại.');
            err.status = res.status;
            err.payload = payload;
            throw err;
        }
        return payload;
    }

    function showToast(message, isSuccess = true) {
        const toastEl = document.getElementById('liveToast');
        document.getElementById('toastMessage').innerText = message;
        toastEl.className = isSuccess
            ? 'toast align-items-center text-white bg-success border-0'
            : 'toast align-items-center text-white bg-danger border-0';
        document.getElementById('toastIcon').className = isSuccess
            ? 'bi bi-check-circle-fill'
            : 'bi bi-exclamation-triangle-fill';
        new bootstrap.Toast(toastEl, { delay: 4500 }).show();
    }

    function setError(message) {
        const el = document.getElementById('ordersErrorAlert');
        if (!message) {
            el.classList.add('d-none');
            el.classList.remove('d-flex');
            return;
        }
        document.getElementById('ordersErrorText').textContent = message;
        el.classList.remove('d-none');
        el.classList.add('d-flex');
    }

    async function fetchStatistics() {
        try {
            const result = await orderApiFetch('/orders/statistics');
            const d = result.data || {};
            document.getElementById('statTotalOrders').innerText = d.orders?.total ?? d.total_orders ?? 0;
            document.getElementById('statRecognizedHint').innerText = `${d.orders?.recognized ?? 0} đơn ghi nhận DT`;
            document.getElementById('statTotalRevenue').innerText = d.revenue?.formatted_net_revenue ?? d.formatted_total_revenue ?? '0 đ';
            document.getElementById('statGrossProfit').innerText = d.profit?.formatted_gross_profit ?? '0 đ';
            document.getElementById('statGrossMargin').innerText = `Biên LN: ${d.profit?.gross_margin_percent ?? 0}%`;
            const pending = (d.orders?.pending_payment ?? d.status_counts?.pending_payment ?? 0)
                + (d.orders?.processing ?? d.status_counts?.processing ?? 0);
            document.getElementById('statPendingOrders').innerText = pending;
            document.getElementById('statCompletedHint').innerText = `Hoàn thành: ${d.orders?.completed ?? d.status_counts?.completed ?? 0}`;
        } catch (err) {
            console.error('Lỗi lấy thống kê:', err);
        }
    }

    async function fetchOrders() {
        const tbody = document.getElementById('ordersTableBody');
        const status = document.getElementById('statusFilter').value;
        const path = status ? `/orders?status=${encodeURIComponent(status)}` : '/orders';

        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-5 text-muted"><div class="spinner-border text-success spinner-border-sm mb-2"></div><div>Đang tải dữ liệu đơn hàng...</div></td></tr>`;
        setError('');

        try {
            const result = await orderApiFetch(path);
            const orders = result.data || [];
            document.getElementById('orderCountBadge').innerText = `${orders.length} đơn`;

            if (orders.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-2 d-block mb-2 text-secondary"></i>
                            Không có đơn hàng nào phù hợp với bộ lọc.
                        </td>
                    </tr>`;
                return;
            }

            tbody.innerHTML = orders.map((order) => {
                const st = STATUS_META[order.status] || { label: order.status, class: 'badge bg-secondary' };
                const pm = PAYMENT_META[order.payment_status] || { label: order.payment_status || 'unpaid', class: 'badge-pay-unpaid' };
                const allowed = Array.isArray(order.allowed_transitions)
                    ? order.allowed_transitions
                    : (ALLOWED_TRANSITIONS[order.status] || []);

                const itemCount = order.items ? order.items.length : 0;
                const totalKg = order.items ? order.items.reduce((s, it) => s + Number(it.quantity_kg || 0), 0).toFixed(1) : '0.0';
                const createdAt = order.created_at ? new Date(order.created_at).toLocaleString('vi-VN') : '—';

                const recipientHtml = `
                    <div class="recipient-cell">
                        <div class="fw-semibold text-dark">
                            ${escapeHtml(order.recipient_name || `Khách hàng #${order.user_id}`)}
                            ${order.recipient_phone ? `<span class="text-muted fw-normal">· ${escapeHtml(order.recipient_phone)}</span>` : ''}
                        </div>
                        <div class="text-muted text-truncate" title="${escapeHtml(order.shipping_address || '')}">
                            <i class="bi bi-geo-alt me-1"></i>${escapeHtml(order.shipping_address || 'Chưa cập nhật địa chỉ')}
                        </div>
                        ${order.customer_note ? `<span class="recipient-note text-truncate" title="${escapeHtml(order.customer_note)}"><i class="bi bi-sticky me-1"></i>${escapeHtml(order.customer_note)}</span>` : ''}
                    </div>`;

                const profitValue = Number(order.gross_profit || 0);
                const profitColor = profitValue >= 0 ? 'text-teal' : 'text-danger';
                const profitText = order.is_revenue_recognized
                    ? `<small class="d-block ${profitColor}">LN gộp: ${formatCurrency(profitValue)} (${order.gross_margin_percent ?? 0}%)</small>`
                    : `<small class="d-block text-muted">Không ghi nhận DT</small>`;

                const transitionControl = allowed.length === 0
                    ? `<span class="status-locked" title="Trạng thái cuối, không thể chuyển đổi tiếp"><i class="bi bi-lock-fill"></i> Đã khóa</span>`
                    : `<select onchange="updateOrderStatus(${order.id}, '${order.status}', this)" class="form-select form-select-sm" style="width: auto; min-width: 145px;">
                            <option value="" selected disabled>Chuyển trạng thái...</option>
                            ${allowed.map((next) => `<option value="${next}">→ ${(STATUS_META[next]?.label) || next}</option>`).join('')}
                       </select>`;

                return `
                    <tr>
                        <td class="ps-4 fw-bold text-dark text-nowrap">#ORD-${String(order.id).padStart(4, '0')}</td>
                        <td>${recipientHtml}</td>
                        <td class="text-nowrap">
                            <span class="fw-medium">${itemCount} loại</span>
                            <small class="text-muted d-block">${totalKg} kg</small>
                        </td>
                        <td class="text-nowrap">
                            <strong class="text-success">${formatCurrency(order.total_amount)}</strong>
                            ${profitText}
                        </td>
                        <td>
                            <div><span class="${st.class}">${st.label}</span></div>
                            <div class="mt-1"><span class="${pm.class}">${pm.label}</span></div>
                        </td>
                        <td class="text-muted small text-nowrap">${createdAt}</td>
                        <td class="text-end pe-4">
                            <div class="d-inline-flex align-items-center gap-2">
                                <button onclick="viewOrderDetail(${order.id})" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-eye"></i> Chi tiết
                                </button>
                                ${transitionControl}
                            </div>
                        </td>
                    </tr>`;
            }).join('');
        } catch (err) {
            setError(err.message || 'Không thể tải danh sách đơn hàng. Hãy đảm bảo bạn đã đăng nhập bằng tài khoản admin.');
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-5 text-danger"><i class="bi bi-exclamation-triangle fs-2 d-block mb-2"></i>Lỗi tải dữ liệu.</td></tr>`;
        }
    }

    async function updateOrderStatus(orderId, currentStatus, selectEl) {
        const newStatus = selectEl.value;
        if (!newStatus) return;

        const allowed = ALLOWED_TRANSITIONS[currentStatus] || [];
        if (!allowed.includes(newStatus)) {
            showToast(`Không thể chuyển từ "${STATUS_META[currentStatus]?.label || currentStatus}" sang "${STATUS_META[newStatus]?.label || newStatus}".`, false);
            selectEl.value = '';
            return;
        }

        try {
            await orderApiFetch(`/orders/${orderId}/status`, {
                method: 'PUT',
                body: { status: newStatus },
            });
            showToast(`Đã chuyển đơn #ORD-${String(orderId).padStart(4, '0')} sang "${STATUS_META[newStatus]?.label || newStatus}".`, true);
            await loadAllData();
        } catch (err) {
            const allowedList = (err.payload && Array.isArray(err.payload.allowed_transitions))
                ? err.payload.allowed_transitions.map((s) => STATUS_META[s]?.label || s).join(', ')
                : '';
            const extra = allowedList ? ` (Chỉ cho phép: ${allowedList})` : '';
            showToast((err.message || 'Không thể cập nhật trạng thái') + extra, false);
            selectEl.value = '';
        }
    }

    async function viewOrderDetail(orderId) {
        try {
            const result = await orderApiFetch(`/orders/${orderId}`);
            const o = result.data;
            const st = STATUS_META[o.status] || { label: o.status, class: 'badge bg-secondary' };
            const pm = PAYMENT_META[o.payment_status] || { label: o.payment_status || 'unpaid', class: 'badge-pay-unpaid' };

            document.getElementById('modalOrderId').innerText = `Chi tiết Đơn hàng #ORD-${String(o.id).padStart(4, '0')}`;
            document.getElementById('modalOrderDate').innerText = `Ngày tạo: ${o.created_at ? new Date(o.created_at).toLocaleString('vi-VN') : '—'}`;
            document.getElementById('modalUserId').innerText = `User #${o.user_id}`;
            document.getElementById('modalRecipientName').innerText = o.recipient_name || '—';
            document.getElementById('modalRecipientPhone').innerText = o.recipient_phone || '—';
            document.getElementById('modalShippingAddress').innerText = o.shipping_address || '—';
            document.getElementById('modalCustomerNote').innerText = o.customer_note || 'Không có ghi chú';

            document.getElementById('modalOrderStatus').innerHTML = `<span class="${st.class}">${st.label}</span>`;
            document.getElementById('modalPaymentStatus').innerHTML = `<span class="${pm.class}">${pm.label}</span>`;
            document.getElementById('modalSubtotal').innerText = formatCurrency(o.subtotal_amount || o.total_amount);
            document.getElementById('modalDiscount').innerText = `-${formatCurrency(o.discount_amount || 0)}`;
            document.getElementById('modalTotalAmount').innerText = formatCurrency(o.total_amount);
            document.getElementById('modalTotalCost').innerText = formatCurrency(o.total_cost_amount || 0);
            document.getElementById('modalGrossProfit').innerText = formatCurrency(o.gross_profit || 0);
            document.getElementById('modalGrossProfit').className = Number(o.gross_profit || 0) >= 0 ? 'ms-1 text-success' : 'ms-1 text-danger';
            document.getElementById('modalGrossMargin').innerText = `${o.gross_margin_percent ?? 0}%`;
            document.getElementById('modalRevenueFlag').innerHTML = o.is_revenue_recognized
                ? '<span class="badge bg-success-subtle text-success">Được ghi nhận DT</span>'
                : '<span class="badge bg-secondary-subtle text-secondary">Loại trừ khỏi DT</span>';

            const tbody = document.getElementById('modalItemsTableBody');
            if (!o.items || o.items.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center py-3 text-muted">Không có mặt hàng nào.</td></tr>';
            } else {
                tbody.innerHTML = o.items.map((it) => {
                    const qty = Number(it.quantity_kg || 0);
                    const lineTotal = Number(it.line_total || qty * Number(it.unit_price || 0));
                    const cost = Number(it.total_cost_amount || 0);
                    const profit = lineTotal - cost;
                    const promoTag = it.is_promotion ? ' <span class="badge bg-warning-subtle text-warning-emphasis border ms-1">KM</span>' : '';
                    return `
                        <tr>
                            <td class="ps-3">
                                <div class="fw-semibold">${escapeHtml(it.product_name || `Trái cây #${it.fruit_id}`)}${promoTag}</div>
                                <small class="text-muted">${escapeHtml(it.category_name || 'Chưa phân loại')}</small>
                            </td>
                            <td class="text-end">${qty} kg</td>
                            <td class="text-end">
                                ${it.original_unit_price && Number(it.original_unit_price) > Number(it.unit_price)
                                    ? `<small class="text-decoration-line-through text-muted d-block">${formatCurrency(it.original_unit_price)}</small>`
                                    : ''}
                                <span class="fw-medium">${formatCurrency(it.unit_price)}</span>
                            </td>
                            <td class="text-end text-muted">${it.cost_price_per_kg !== null && it.cost_price_per_kg !== undefined ? formatCurrency(it.cost_price_per_kg) : '<em>Chưa có</em>'}</td>
                            <td class="text-end fw-semibold text-success">${formatCurrency(lineTotal)}</td>
                            <td class="text-end pe-3 fw-semibold ${profit >= 0 ? 'text-dark' : 'text-danger'}">${formatCurrency(profit)}</td>
                        </tr>`;
                }).join('');
            }

            new bootstrap.Modal(document.getElementById('detailModal')).show();
        } catch (err) {
            showToast(err.message || 'Lỗi tải chi tiết đơn hàng', false);
        }
    }

    function loadAllData() {
        fetchStatistics();
        fetchOrders();
    }

    document.addEventListener('DOMContentLoaded', loadAllData);
</script>
@endsection
