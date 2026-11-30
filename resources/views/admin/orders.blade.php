@extends('layouts.admin')

@section('title', 'Quản lý Đơn hàng - OrderService | FruitStoreAdmin')

@section('styles')
<style>
    /* Status Badges */
    .badge-pending_payment { background-color: #FEF3C7; color: #92400E; border: 1px solid #FCD34D; font-weight: 600; padding: 0.35rem 0.65rem; border-radius: 20px; font-size: 0.8rem; display: inline-block; }
    .badge-processing { background-color: #DBEAFE; color: #1E40AF; border: 1px solid #93C5FD; font-weight: 600; padding: 0.35rem 0.65rem; border-radius: 20px; font-size: 0.8rem; display: inline-block; }
    .badge-completed { background-color: #D1FAE5; color: #065F46; border: 1px solid #6EE7B7; font-weight: 600; padding: 0.35rem 0.65rem; border-radius: 20px; font-size: 0.8rem; display: inline-block; }
    .badge-cancelled { background-color: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; font-weight: 600; padding: 0.35rem 0.65rem; border-radius: 20px; font-size: 0.8rem; display: inline-block; }

    /* Stat Cards */
    .stat-card {
        background: #fff;
        border-radius: 14px;
        padding: 1.25rem 1.5rem;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
        border: 1px solid #edf2f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.07);
    }
    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
    }
    .banner-system {
        background: linear-gradient(135deg, #e8f5ee 0%, #f0fdf4 100%);
        border: 1px solid #ccebd7;
        border-radius: 12px;
        padding: 1rem 1.25rem;
    }
    .toast-container-custom {
        position: fixed;
        bottom: 24px;
        right: 24px;
        z-index: 1080;
    }
</style>
@endsection

@section('content')
<!-- Banner Thông tin Phân hệ -->
<div class="banner-system d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div class="d-flex align-items-center gap-3">
        <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; flex-shrink: 0;">
            <i class="bi bi-check-circle-fill"></i>
        </div>
        <div>
            <h6 class="mb-0 fw-bold text-dark">Phân hệ Xử lý Đơn hàng</h6>
            <small class="text-muted">Độc lập cơ sở dữ liệu (SQLite riêng), giao tiếp HTTP lấy đơn giá và trừ kho theo FIFO.</small>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <button onclick="fetchStatistics(); fetchOrders();" class="btn btn-sm btn-outline-success bg-white d-flex align-items-center gap-1 shadow-sm">
            <i class="bi bi-arrow-repeat"></i> Làm mới dữ liệu
        </button>
        <button onclick="openCreateOrderModal()" class="btn btn-sm btn-success d-flex align-items-center gap-1 shadow-sm">
            <i class="bi bi-cart-plus-fill"></i> Tạo đơn hàng mới
        </button>
    </div>
</div>

<!-- 4 Thẻ thống kê tình hình kinh doanh -->
<div class="row g-3 mb-4">
    <!-- Thẻ 1: Tổng đơn hàng -->
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.75rem; letter-spacing: 0.5px;">Tổng số đơn hàng</span>
                <h3 id="statTotalOrders" class="fw-bold mb-0 mt-1 text-dark">--</h3>
                <small class="text-muted" style="font-size: 0.75rem;">Ghi nhận trong Order DB</small>
            </div>
            <div class="stat-icon" style="background-color: #eff6ff; color: #2563eb;">
                <i class="bi bi-receipt"></i>
            </div>
        </div>
    </div>

    <!-- Thẻ 2: Tổng doanh thu -->
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.75rem; letter-spacing: 0.5px;">Tổng doanh thu</span>
                <h3 id="statTotalRevenue" class="fw-bold mb-0 mt-1 text-success">-- đ</h3>
                <small class="text-success" style="font-size: 0.75rem;"><i class="bi bi-graph-up-arrow"></i> Các đơn không bị hủy</small>
            </div>
            <div class="stat-icon" style="background-color: #ecfdf5; color: #059669;">
                <i class="bi bi-cash-stack"></i>
            </div>
        </div>
    </div>

    <!-- Thẻ 3: Đơn chờ xử lý -->
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.75rem; letter-spacing: 0.5px;">Đơn chờ xử lý</span>
                <h3 id="statPendingOrders" class="fw-bold mb-0 mt-1 text-warning">--</h3>
                <small class="text-warning" style="font-size: 0.75rem;">Cần thanh toán / giao hàng</small>
            </div>
            <div class="stat-icon" style="background-color: #fffbeb; color: #d97706;">
                <i class="bi bi-clock-history"></i>
            </div>
        </div>
    </div>

    <!-- Thẻ 4: Đơn đã hoàn tất -->
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.75rem; letter-spacing: 0.5px;">Đơn hoàn thành</span>
                <h3 id="statCompletedOrders" class="fw-bold mb-0 mt-1 text-indigo" style="color: #4f46e5;">--</h3>
                <small class="text-muted" style="font-size: 0.75rem;">Giao dịch thành công</small>
            </div>
            <div class="stat-icon" style="background-color: #eef2ff; color: #4f46e5;">
                <i class="bi bi-check2-circle"></i>
            </div>
        </div>
    </div>
</div>

<!-- Bảng Quản lý đơn hàng -->
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 py-3">
        <div class="d-flex align-items-center gap-2">
            <h5 class="mb-0 fw-bold text-success">Danh sách Đơn hàng</h5>
            <span id="orderCountBadge" class="badge rounded-pill bg-light text-dark border">0 đơn</span>
        </div>

        <div class="d-flex align-items-center gap-2">
            <label for="statusFilter" class="small text-muted fw-semibold mb-0 text-nowrap">Trạng thái:</label>
            <select id="statusFilter" onchange="fetchOrders()" class="form-select form-select-sm" style="width: auto; min-width: 170px;">
                <option value="">Tất cả trạng thái</option>
                <option value="pending_payment">Chờ thanh toán (Pending)</option>
                <option value="processing">Đang xử lý (Processing)</option>
                <option value="completed">Đã hoàn thành (Completed)</option>
                <option value="cancelled">Đã hủy (Cancelled)</option>
            </select>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4">Mã đơn</th>
                        <th>Khách hàng</th>
                        <th>Mặt hàng</th>
                        <th>Tổng tiền</th>
                        <th>Trạng thái</th>
                        <th>Ngày tạo</th>
                        <th class="text-end pe-4">Thao tác</th>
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
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle bg-success-subtle text-success p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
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
                <div class="row g-3 mb-4 p-3 bg-light rounded-3 text-center">
                    <div class="col-4">
                        <small class="text-muted d-block">Khách hàng ID</small>
                        <strong class="text-dark" id="modalUserId">User #</strong>
                    </div>
                    <div class="col-4">
                        <small class="text-muted d-block">Trạng thái đơn</small>
                        <div id="modalOrderStatus" class="mt-1"></div>
                    </div>
                    <div class="col-4">
                        <small class="text-muted d-block">Tổng thanh toán</small>
                        <strong class="text-success fs-6" id="modalTotalAmount">0 đ</strong>
                    </div>
                </div>

                <h6 class="fw-bold text-dark mb-2 text-uppercase small" style="letter-spacing: 0.5px;">Danh sách mặt hàng</h6>
                <div class="table-responsive border rounded-3 overflow-hidden">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Trái cây (ID)</th>
                                <th class="text-end">Khối lượng (Kg)</th>
                                <th class="text-end">Đơn giá / Kg</th>
                                <th class="text-end pe-3">Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody id="modalItemsTableBody">
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tạo Đơn Hàng Mới -->
<div class="modal fade" id="createOrderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle bg-success text-white p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="bi bi-cart-plus-fill"></i>
                    </div>
                    <h6 class="modal-title fw-bold text-dark">Tạo đơn hàng mới</h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="createOrderForm" onsubmit="handleCreateOrder(event)">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Mã khách hàng (User ID)</label>
                        <input type="number" id="createUserId" min="1" value="1" required class="form-control form-control-sm">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Chọn Trái cây (ProductService)</label>
                        <select id="createFruitId" required class="form-select form-select-sm">
                            <option value="1">Trái cây ID #1 (Xoài Cát Hòa Lộc)</option>
                            <option value="2">Trái cây ID #2 (Sầu Riêng Ri6)</option>
                            <option value="3">Trái cây ID #3 (Táo Envy Mỹ)</option>
                            <option value="4">Trái cây ID #4 (Dâu Tây Đà Lạt)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Khối lượng đặt mua (Kg)</label>
                        <input type="number" step="0.1" min="0.1" id="createQuantityKg" value="2.5" required class="form-control form-control-sm">
                    </div>

                    <div class="p-3 bg-light border rounded-3 small text-muted">
                        <div class="fw-bold text-success mb-1"><i class="bi bi-lightning-charge-fill"></i> Quy trình tự động SOA:</div>
                        <ul class="mb-0 ps-3">
                            <li>OrderService gọi HTTP ProductService lấy đơn giá.</li>
                            <li>OrderService gọi HTTP InventoryService trừ kho theo FIFO.</li>
                            <li>Ghi nhận đơn vào cơ sở dữ liệu <code>order_db.sqlite</code>.</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" id="btnSubmitOrder" class="btn btn-success btn-sm d-flex align-items-center gap-1">
                        <i class="bi bi-check2"></i> Xác nhận tạo đơn
                    </button>
                </div>
            </form>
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
    const statusMap = {
        'pending_payment': { label: 'Chờ thanh toán', class: 'badge-pending_payment' },
        'processing': { label: 'Đang xử lý', class: 'badge-processing' },
        'completed': { label: 'Đã hoàn thành', class: 'badge-completed' },
        'cancelled': { label: 'Đã hủy', class: 'badge-cancelled' }
    };

    function formatCurrency(amount) {
        return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(amount || 0);
    }

    function showToast(message, isSuccess = true) {
        const toastEl = document.getElementById('liveToast');
        const toastIcon = document.getElementById('toastIcon');
        const toastMessage = document.getElementById('toastMessage');

        toastMessage.innerText = message;
        toastEl.className = isSuccess 
            ? 'toast align-items-center text-white bg-success border-0 show'
            : 'toast align-items-center text-white bg-danger border-0 show';

        toastIcon.className = isSuccess ? 'bi bi-check-circle-fill' : 'bi bi-exclamation-triangle-fill';

        const toast = new bootstrap.Toast(toastEl, { delay: 3500 });
        toast.show();
    }

    // 1. Thống kê kinh doanh
    async function fetchStatistics() {
        try {
            const res = await fetch('/api/orders/statistics');
            const result = await res.json();
            if (res.ok && result.data) {
                const data = result.data;
                document.getElementById('statTotalOrders').innerText = data.total_orders;
                document.getElementById('statTotalRevenue').innerText = data.formatted_total_revenue;
                document.getElementById('statPendingOrders').innerText = (data.status_counts.pending_payment || 0) + (data.status_counts.processing || 0);
                document.getElementById('statCompletedOrders').innerText = data.status_counts.completed || 0;
            }
        } catch (err) {
            console.error('Lỗi lấy thống kê:', err);
        }
    }

    // 2. Danh sách đơn hàng
    async function fetchOrders() {
        const status = document.getElementById('statusFilter').value;
        let url = '/api/orders';
        if (status) {
            url += `?status=${encodeURIComponent(status)}`;
        }

        try {
            const res = await fetch(url);
            const result = await res.json();
            const tbody = document.getElementById('ordersTableBody');
            const badge = document.getElementById('orderCountBadge');

            if (res.ok && result.data) {
                const orders = result.data;
                badge.innerText = `${orders.length} đơn`;

                if (orders.length === 0) {
                    tbody.innerHTML = `
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2 text-secondary"></i>
                                Không có đơn hàng nào phù hợp.
                            </td>
                        </tr>
                    `;
                    return;
                }

                tbody.innerHTML = orders.map(order => {
                    const statusInfo = statusMap[order.status] || { label: order.status, class: 'badge bg-secondary' };
                    const itemCount = order.items ? order.items.length : 0;
                    const totalKg = order.items ? order.items.reduce((sum, it) => sum + parseFloat(it.quantity_kg), 0).toFixed(1) : 0;
                    const createdAt = new Date(order.created_at).toLocaleString('vi-VN');

                    return `
                        <tr>
                            <td class="ps-4 fw-bold text-dark">
                                #ORD-${String(order.id).padStart(4, '0')}
                            </td>
                            <td>
                                <span class="d-inline-flex align-items-center gap-1 text-muted">
                                    <i class="bi bi-person"></i> Khách #${order.user_id}
                                </span>
                            </td>
                            <td>
                                <span class="fw-medium">${itemCount} loại</span>
                                <span class="text-muted small">(${totalKg} kg)</span>
                            </td>
                            <td class="fw-bold text-success">
                                ${formatCurrency(order.total_amount)}
                            </td>
                            <td>
                                <span class="${statusInfo.class}">
                                    ${statusInfo.label}
                                </span>
                            </td>
                            <td class="text-muted small">
                                ${createdAt}
                            </td>
                            <td class="text-end pe-4">
                                <div class="d-inline-flex align-items-center gap-2">
                                    <button onclick="viewOrderDetail(${order.id})" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-eye"></i> Chi tiết
                                    </button>
                                    <select onchange="updateOrderStatus(${order.id}, this.value)" class="form-select form-select-sm" style="width: auto;">
                                        <option value="" disabled selected>Đổi trạng thái...</option>
                                        <option value="pending_payment" ${order.status === 'pending_payment' ? 'disabled' : ''}>Chờ thanh toán</option>
                                        <option value="processing" ${order.status === 'processing' ? 'disabled' : ''}>Đang xử lý</option>
                                        <option value="completed" ${order.status === 'completed' ? 'disabled' : ''}>Đã hoàn thành</option>
                                        <option value="cancelled" ${order.status === 'cancelled' ? 'disabled' : ''}>Đã hủy</option>
                                    </select>
                                </div>
                            </td>
                        </tr>
                    `;
                }).join('');
            }
        } catch (err) {
            console.error('Lỗi lấy danh sách đơn:', err);
        }
    }

    // 3. Cập nhật trạng thái đơn
    async function updateOrderStatus(orderId, newStatus) {
        if (!newStatus) return;

        try {
            const res = await fetch(`/api/orders/${orderId}/status`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ status: newStatus })
            });

            const result = await res.json();
            if (res.ok) {
                showToast(`Cập nhật trạng thái đơn #${orderId} thành công!`, true);
                fetchOrders();
                fetchStatistics();
            } else {
                showToast(result.message || 'Lỗi khi cập nhật trạng thái', false);
            }
        } catch (err) {
            showToast('Không thể kết nối đến máy chủ', false);
        }
    }

    // 4. Modal chi tiết
    async function viewOrderDetail(orderId) {
        try {
            const res = await fetch(`/api/orders/${orderId}`);
            const result = await res.json();

            if (res.ok && result.data) {
                const order = result.data;
                document.getElementById('modalOrderId').innerText = `Chi tiết Đơn hàng #ORD-${String(order.id).padStart(4, '0')}`;
                document.getElementById('modalOrderDate').innerText = `Ngày tạo: ${new Date(order.created_at).toLocaleString('vi-VN')}`;
                document.getElementById('modalUserId').innerText = `User #${order.user_id}`;
                document.getElementById('modalTotalAmount').innerText = formatCurrency(order.total_amount);

                const statusInfo = statusMap[order.status] || { label: order.status, class: 'badge bg-secondary' };
                document.getElementById('modalOrderStatus').innerHTML = `<span class="${statusInfo.class}">${statusInfo.label}</span>`;

                const itemsTbody = document.getElementById('modalItemsTableBody');
                if (order.items && order.items.length > 0) {
                    itemsTbody.innerHTML = order.items.map(it => {
                        const lineTotal = it.quantity_kg * it.unit_price;
                        return `
                            <tr>
                                <td class="ps-3 fw-medium">Trái cây #${it.fruit_id}</td>
                                <td class="text-end text-muted">${parseFloat(it.quantity_kg)} kg</td>
                                <td class="text-end text-muted">${formatCurrency(it.unit_price)}</td>
                                <td class="text-end pe-3 fw-bold text-success">${formatCurrency(lineTotal)}</td>
                            </tr>
                        `;
                    }).join('');
                } else {
                    itemsTbody.innerHTML = `<tr><td colspan="4" class="text-center py-3 text-muted">Không có mặt hàng nào.</td></tr>`;
                }

                const modal = new bootstrap.Modal(document.getElementById('detailModal'));
                modal.show();
            }
        } catch (err) {
            showToast('Lỗi tải chi tiết đơn hàng', false);
        }
    }

    function openCreateOrderModal() {
        const modal = new bootstrap.Modal(document.getElementById('createOrderModal'));
        modal.show();
    }

    // 5. Tạo đơn hàng mới
    async function handleCreateOrder(e) {
        e.preventDefault();
        const btn = document.getElementById('btnSubmitOrder');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Đang xử lý...';

        const userId = parseInt(document.getElementById('createUserId').value);
        const fruitId = parseInt(document.getElementById('createFruitId').value);
        const quantityKg = parseFloat(document.getElementById('createQuantityKg').value);

        try {
            const res = await fetch('/api/orders', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    user_id: userId,
                    items: [
                        { fruit_id: fruitId, quantity_kg: quantityKg }
                    ]
                })
            });

            const result = await res.json();
            if (res.ok) {
                showToast('Tạo đơn hàng thành công! Đã trừ kho FIFO.', true);
                const modalEl = document.getElementById('createOrderModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                fetchOrders();
                fetchStatistics();
            } else {
                showToast(result.message || 'Lỗi khi tạo đơn hàng', false);
            }
        } catch (err) {
            showToast('Không thể kết nối máy chủ', false);
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check2"></i> Xác nhận tạo đơn';
        }
    }

    // Tự động load dữ liệu
    document.addEventListener('DOMContentLoaded', () => {
        fetchStatistics();
        fetchOrders();
    });
</script>
@endsection
