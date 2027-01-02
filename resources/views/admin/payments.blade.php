@extends('layouts.admin')

@section('title', 'Theo dõi & Đối soát Thanh toán VNPay | FruitStoreAdmin')

@section('styles')
<style>
    .stat-card { background: #fff; border-radius: 14px; padding: 1.2rem 1.4rem; box-shadow: 0 4px 15px rgba(0,0,0,0.04); border: 1px solid #edf2f0; display: flex; align-items: center; justify-content: space-between; }
    .stat-icon { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
    .badge-status-paid { background: #D1FAE5; color: #065F46; border: 1px solid #6EE7B7; padding: 0.25rem 0.6rem; border-radius: 999px; font-size: 0.76rem; font-weight: 600; }
    .badge-status-pending { background: #FEF3C7; color: #92400E; border: 1px solid #FCD34D; padding: 0.25rem 0.6rem; border-radius: 999px; font-size: 0.76rem; font-weight: 600; }
    .badge-status-failed { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; padding: 0.25rem 0.6rem; border-radius: 999px; font-size: 0.76rem; font-weight: 600; }
    .badge-sync-synced { background: #DBEAFE; color: #1E40AF; padding: 0.25rem 0.6rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600; }
    .badge-sync-pending_sync { background: #FFEDD5; color: #9A3412; padding: 0.25rem 0.6rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600; }
    .badge-sync-failed_sync { background: #FEE2E2; color: #991B1B; padding: 0.25rem 0.6rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600; }
    .toast-container-custom { position: fixed; bottom: 24px; right: 24px; z-index: 1080; }
</style>
@endsection

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold text-success mb-1"><i class="bi bi-credit-card-2-front-fill me-2"></i>Theo dõi &amp; Đối soát Thanh toán VNPay</h4>
        <small class="text-muted">Giám sát trạng thái giao dịch cổng VNPay và tiến độ đồng bộ sang OrderService.</small>
    </div>
    <button onclick="fetchPayments()" class="btn btn-sm btn-outline-success bg-white shadow-sm">
        <i class="bi bi-arrow-repeat me-1"></i>Làm mới đối soát
    </button>
</div>

<div id="paymentsErrorAlert" class="alert alert-danger d-none align-items-center justify-content-between mb-4">
    <span id="paymentsErrorText">Không thể tải dữ liệu thanh toán.</span>
    <button class="btn btn-sm btn-outline-danger" onclick="fetchPayments()">Thử lại</button>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem;">Tổng giao dịch</span>
                <h3 id="sumTotal" class="fw-bold mb-0 mt-1">--</h3>
            </div>
            <div class="stat-icon" style="background:#eff6ff;color:#2563eb;"><i class="bi bi-list-check"></i></div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem;">Tổng tiền đã thu</span>
                <h3 id="sumPaidAmount" class="fw-bold mb-0 mt-1 text-success">-- đ</h3>
                <small id="sumPaidCount" class="text-muted">-- GD thành công</small>
            </div>
            <div class="stat-icon" style="background:#ecfdf5;color:#059669;"><i class="bi bi-cash-coin"></i></div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem;">Đã đồng bộ đơn</span>
                <h3 id="sumSynced" class="fw-bold mb-0 mt-1 text-primary">--</h3>
                <small id="sumPendingCount" class="text-muted">Chờ TT: --</small>
            </div>
            <div class="stat-icon" style="background:#eef2ff;color:#4f46e5;"><i class="bi bi-cloud-check"></i></div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem;">Chưa đồng bộ / Lỗi</span>
                <h3 id="sumSyncIssue" class="fw-bold mb-0 mt-1 text-danger">--</h3>
                <small id="sumFailedCount" class="text-muted">GD lỗi: --</small>
            </div>
            <div class="stat-icon" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-exclamation-triangle"></i></div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white py-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Tìm mã GD / Mã đơn</label>
                <input type="text" id="filterSearch" class="form-control form-control-sm" placeholder="VD: ref-..., vnp_..., order_id">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Trạng thái TT</label>
                <select id="filterStatus" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    <option value="paid">Đã thanh toán</option>
                    <option value="pending">Đang chờ</option>
                    <option value="failed">Thất bại</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Đồng bộ Order</label>
                <select id="filterSync" class="form-select form-select-sm">
                    <option value="">Tất cả</option>
                    <option value="synced">Đã đồng bộ</option>
                    <option value="pending_sync">Chờ đồng bộ</option>
                    <option value="failed_sync">Lỗi đồng bộ</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Từ ngày</label>
                <input type="date" id="filterFrom" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Đến ngày</label>
                <input type="date" id="filterTo" class="form-control form-control-sm">
            </div>
            <div class="col-12 col-md-1 d-grid">
                <button onclick="fetchPayments()" class="btn btn-sm btn-success">Lọc</button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4">ID / Mã tham chiếu</th>
                        <th>Đơn hàng</th>
                        <th>Cổng / Mã GD</th>
                        <th class="text-end">Số tiền</th>
                        <th>Trạng thái TT</th>
                        <th>Đồng bộ OrderService</th>
                        <th>Thời gian TT</th>
                        <th class="text-end pe-4">Hành động</th>
                    </tr>
                </thead>
                <tbody id="paymentsTableBody">
                    <tr><td colspan="8" class="text-center py-5 text-muted"><div class="spinner-border text-success spinner-border-sm mb-2"></div><div>Đang tải dữ liệu...</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="toast-container-custom">
    <div id="payToast" class="toast align-items-center text-white border-0" role="alert">
        <div class="d-flex">
            <div class="toast-body" id="payToastMessage"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const PAYMENT_API_BASE = (window.API_CONFIG && window.API_CONFIG.PAYMENT_URL) ? window.API_CONFIG.PAYMENT_URL : '/api';

    function formatVnd(n) {
        return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(Number(n || 0));
    }

    function escapeHtml(v) {
        return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function showPayToast(msg, ok = true) {
        const el = document.getElementById('payToast');
        el.className = `toast align-items-center text-white border-0 ${ok ? 'bg-success' : 'bg-danger'}`;
        document.getElementById('payToastMessage').textContent = msg;
        new bootstrap.Toast(el, { delay: 4000 }).show();
    }

    async function payFetch(path, options = {}) {
        const url = `${PAYMENT_API_BASE}${path}`;
        if (window.Auth && typeof window.Auth.apiFetch === 'function') {
            return window.Auth.apiFetch(url, options);
        }
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');
        const token = localStorage.getItem('auth_token');
        if (token) headers.set('Authorization', `Bearer ${token}`);
        const res = await fetch(url, { ...options, headers });
        const payload = await res.json();
        if (!res.ok) throw new Error(payload.message || 'Lỗi kết nối.');
        return payload;
    }

    async function fetchPayments() {
        const tbody = document.getElementById('paymentsTableBody');
        const errAlert = document.getElementById('paymentsErrorAlert');
        errAlert.classList.add('d-none');
        errAlert.classList.remove('d-flex');

        const params = new URLSearchParams();
        const search = document.getElementById('filterSearch').value.trim();
        const status = document.getElementById('filterStatus').value;
        const sync = document.getElementById('filterSync').value;
        const from = document.getElementById('filterFrom').value;
        const to = document.getElementById('filterTo').value;
        if (search) params.set('search', search);
        if (status) params.set('status', status);
        if (sync) params.set('sync_status', sync);
        if (from) params.set('from', from);
        if (to) params.set('to', to);

        tbody.innerHTML = '<tr><td colspan="8" class="text-center py-5 text-muted"><div class="spinner-border text-success spinner-border-sm mb-2"></div><div>Đang tải dữ liệu đối soát...</div></td></tr>';

        try {
            const res = await payFetch(`/payments/reconciliation${params.toString() ? `?${params}` : ''}`);
            const rows = res.data || [];
            const s = res.summary || {};

            document.getElementById('sumTotal').textContent = s.total_count ?? 0;
            document.getElementById('sumPaidAmount').textContent = s.formatted_total_paid_amount ?? '0 đ';
            document.getElementById('sumPaidCount').textContent = `${s.paid_count ?? 0} GD thành công`;
            document.getElementById('sumSynced').textContent = s.synced_count ?? 0;
            document.getElementById('sumPendingCount').textContent = `Chờ TT: ${s.pending_count ?? 0}`;
            document.getElementById('sumSyncIssue').textContent = (s.unsynced_paid_count ?? 0) + (s.sync_error_count ?? 0);
            document.getElementById('sumFailedCount').textContent = `GD lỗi: ${s.failed_count ?? 0}`;

            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="text-center py-5 text-muted"><i class="bi bi-inbox fs-2 d-block mb-2"></i>Không có giao dịch thanh toán nào phù hợp.</td></tr>';
                return;
            }

            tbody.innerHTML = rows.map((p) => {
                const statusBadge = {
                    paid: '<span class="badge-status-paid">Đã thanh toán</span>',
                    pending: '<span class="badge-status-pending">Đang chờ</span>',
                    failed: '<span class="badge-status-failed">Thất bại</span>',
                }[p.status] || `<span class="badge bg-secondary">${escapeHtml(p.status)}</span>`;

                const syncBadge = {
                    synced: `<span class="badge-sync-synced"><i class="bi bi-check2-all me-1"></i>Đã đồng bộ</span>`,
                    pending_sync: `<span class="badge-sync-pending_sync"><i class="bi bi-hourglass-split me-1"></i>Chờ đồng bộ</span>`,
                    failed_sync: `<span class="badge-sync-failed_sync"><i class="bi bi-x-circle me-1"></i>Lỗi đồng bộ</span>`,
                    not_applicable: `<span class="text-muted small">—</span>`,
                }[p.sync_status] || '<span class="text-muted small">—</span>';

                const resyncBtn = p.status === 'paid' && p.sync_status !== 'synced'
                    ? `<button onclick="resyncPayment(${p.id})" class="btn btn-sm btn-warning"><i class="bi bi-arrow-clockwise me-1"></i>Đồng bộ lại</button>`
                    : '<span class="text-muted small">—</span>';

                return `
                    <tr>
                        <td class="ps-4">
                            <div class="fw-bold">#PAY-${p.id}</div>
                            <small class="text-muted font-monospace">${escapeHtml(p.transaction_ref)}</small>
                        </td>
                        <td><a href="/admin/orders" class="fw-semibold text-success text-decoration-none">#ORD-${String(p.order_id).padStart(4, '0')}</a></td>
                        <td>
                            <span class="badge bg-light text-dark border text-uppercase">${escapeHtml(p.provider)}</span>
                            <small class="d-block text-muted">${escapeHtml(p.provider_transaction_id || 'Chưa có mã GD')}</small>
                            ${p.provider_response_code ? `<small class="text-muted">Code: ${escapeHtml(p.provider_response_code)}</small>` : ''}
                        </td>
                        <td class="text-end fw-bold text-success">${formatVnd(p.amount)}</td>
                        <td>${statusBadge}</td>
                        <td>
                            ${syncBadge}
                            ${p.order_synced_at ? `<small class="d-block text-muted mt-1">${new Date(p.order_synced_at).toLocaleString('vi-VN')}</small>` : ''}
                            ${p.order_sync_error ? `<small class="d-block text-danger mt-1">${escapeHtml(p.order_sync_error)}</small>` : ''}
                        </td>
                        <td class="small text-muted">${p.paid_at ? new Date(p.paid_at).toLocaleString('vi-VN') : '—'}</td>
                        <td class="text-end pe-4">${resyncBtn}</td>
                    </tr>`;
            }).join('');
        } catch (err) {
            document.getElementById('paymentsErrorText').textContent = err.message || 'Lỗi tải dữ liệu đối soát thanh toán.';
            errAlert.classList.remove('d-none');
            errAlert.classList.add('d-flex');
            tbody.innerHTML = '<tr><td colspan="8" class="text-center py-5 text-danger">Lỗi tải dữ liệu.</td></tr>';
        }
    }

    async function resyncPayment(paymentId) {
        try {
            await payFetch(`/payments/${paymentId}/resync`, { method: 'POST' });
            showPayToast(`Đồng bộ lại giao dịch #PAY-${paymentId} thành công!`, true);
            fetchPayments();
        } catch (err) {
            showPayToast(err.message || 'Đồng bộ lại thất bại.', false);
        }
    }

    document.addEventListener('DOMContentLoaded', fetchPayments);
</script>
@endsection
