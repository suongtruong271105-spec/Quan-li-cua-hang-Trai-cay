@extends('layouts.admin')

@section('title', 'Quản lý Chi phí | FruitStoreAdmin')

@section('styles')
<style>
    .stat-card { background: #fff; border-radius: 14px; padding: 1.2rem 1.4rem; box-shadow: 0 4px 15px rgba(0,0,0,0.04); border: 1px solid #edf2f0; display: flex; align-items: center; justify-content: space-between; }
    .stat-icon { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
    .toast-container-custom { position: fixed; bottom: 24px; right: 24px; z-index: 1080; }
</style>
@endsection

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold text-success mb-1"><i class="bi bi-wallet2 me-2"></i>Quản lý Chi phí Vận hành</h4>
        <small class="text-muted">Ghi nhận chi phí để đối chiếu lợi nhuận ròng trên Dashboard thống kê.</small>
    </div>
    <div class="d-flex gap-2">
        <button onclick="fetchExpenses()" class="btn btn-sm btn-outline-secondary bg-white shadow-sm"><i class="bi bi-arrow-repeat me-1"></i>Làm mới</button>
        <button onclick="openExpenseModal()" class="btn btn-sm btn-success shadow-sm"><i class="bi bi-plus-circle me-1"></i>Thêm khoản chi</button>
    </div>
</div>

<div id="expenseErrorAlert" class="alert alert-danger d-none align-items-center justify-content-between mb-4">
    <span id="expenseErrorText">Lỗi tải dữ liệu chi phí.</span>
    <button class="btn btn-sm btn-outline-danger" onclick="fetchExpenses()">Thử lại</button>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem;">Tổng chi phí</span>
                <h3 id="expTotalAmount" class="fw-bold mb-0 mt-1 text-danger">-- đ</h3>
            </div>
            <div class="stat-icon" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-cash-stack"></i></div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem;">Số khoản chi</span>
                <h3 id="expTotalCount" class="fw-bold mb-0 mt-1">--</h3>
            </div>
            <div class="stat-icon" style="background:#eff6ff;color:#2563eb;"><i class="bi bi-receipt"></i></div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="stat-card">
            <div>
                <span class="text-uppercase text-muted fw-semibold small" style="font-size: 0.72rem;">Nhóm chi lớn nhất</span>
                <h5 id="expTopCategory" class="fw-bold mb-0 mt-1 text-dark">—</h5>
            </div>
            <div class="stat-icon" style="background:#fffbeb;color:#d97706;"><i class="bi bi-pie-chart"></i></div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white py-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Tìm kiếm</label>
                <input type="text" id="expSearch" class="form-control form-control-sm" placeholder="Tiêu đề, ghi chú...">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted mb-1">Danh mục chi</label>
                <select id="expCategoryFilter" class="form-select form-select-sm">
                    <option value="">Tất cả danh mục</option>
                    <option value="procurement">Nhập hàng</option>
                    <option value="shipping">Vận chuyển</option>
                    <option value="marketing">Marketing / Khuyến mãi</option>
                    <option value="packaging">Đóng gói</option>
                    <option value="operating">Vận hành cửa hàng</option>
                    <option value="other">Khác</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Từ ngày</label>
                <input type="date" id="expFrom" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Đến ngày</label>
                <input type="date" id="expTo" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2 d-grid">
                <button onclick="fetchExpenses()" class="btn btn-sm btn-success">Lọc</button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4">ID</th>
                        <th>Khoản chi</th>
                        <th>Danh mục</th>
                        <th class="text-end">Số tiền</th>
                        <th>Ngày chi</th>
                        <th>Ghi chú</th>
                        <th class="text-end pe-4">Hành động</th>
                    </tr>
                </thead>
                <tbody id="expensesTableBody">
                    <tr><td colspan="7" class="text-center py-5 text-muted"><div class="spinner-border text-success spinner-border-sm mb-2"></div><div>Đang tải danh sách chi phí...</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Thêm / Sửa Chi Phí -->
<div class="modal fade" id="expenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold" id="expenseModalTitle">Thêm khoản chi phí</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form onsubmit="saveExpense(event)">
                <div class="modal-body p-4">
                    <input type="hidden" id="expenseId">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Tiêu đề khoản chi *</label>
                        <input type="text" id="expenseTitle" required maxlength="255" class="form-control form-control-sm" placeholder="VD: Chi phí vận chuyển tháng 12">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Danh mục *</label>
                            <select id="expenseCategory" required class="form-select form-select-sm">
                                <option value="procurement">Nhập hàng</option>
                                <option value="shipping">Vận chuyển</option>
                                <option value="marketing">Marketing / Khuyến mãi</option>
                                <option value="packaging">Đóng gói</option>
                                <option value="operating" selected>Vận hành cửa hàng</option>
                                <option value="other">Khác</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Ngày chi *</label>
                            <input type="date" id="expenseDate" required class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Số tiền (VNĐ) *</label>
                        <input type="number" id="expenseAmount" required min="1" step="1000" class="form-control form-control-sm" placeholder="VD: 500000">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-bold">Ghi chú</label>
                        <textarea id="expenseNote" rows="2" class="form-control form-control-sm" placeholder="Thông tin bổ sung (không bắt buộc)"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" id="btnSaveExpense" class="btn btn-success btn-sm">Lưu chi phí</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="toast-container-custom">
    <div id="expToast" class="toast align-items-center text-white border-0" role="alert">
        <div class="d-flex">
            <div class="toast-body" id="expToastMessage"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const EXPENSE_API_BASE = (window.API_CONFIG && window.API_CONFIG.ORDER_URL) ? window.API_CONFIG.ORDER_URL : '/api';
    const CATEGORY_LABELS = {
        procurement: 'Nhập hàng',
        shipping: 'Vận chuyển',
        marketing: 'Marketing / KM',
        packaging: 'Đóng gói',
        operating: 'Vận hành',
        other: 'Khác',
    };
    let expenseCache = [];

    function formatVnd(n) {
        return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(Number(n || 0));
    }

    function escapeHtml(v) {
        return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function showExpToast(msg, ok = true) {
        const el = document.getElementById('expToast');
        el.className = `toast align-items-center text-white border-0 ${ok ? 'bg-success' : 'bg-danger'}`;
        document.getElementById('expToastMessage').textContent = msg;
        new bootstrap.Toast(el, { delay: 3500 }).show();
    }

    async function expFetch(path, options = {}) {
        const url = `${EXPENSE_API_BASE}${path}`;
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
        if (!res.ok) throw new Error(payload.message || 'Yêu cầu thất bại.');
        return payload;
    }

    async function fetchExpenses() {
        const tbody = document.getElementById('expensesTableBody');
        const errAlert = document.getElementById('expenseErrorAlert');
        errAlert.classList.add('d-none');
        errAlert.classList.remove('d-flex');

        const params = new URLSearchParams();
        const search = document.getElementById('expSearch').value.trim();
        const cat = document.getElementById('expCategoryFilter').value;
        const from = document.getElementById('expFrom').value;
        const to = document.getElementById('expTo').value;
        if (search) params.set('search', search);
        if (cat) params.set('category', cat);
        if (from) params.set('from', from);
        if (to) params.set('to', to);

        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-5 text-muted"><div class="spinner-border text-success spinner-border-sm mb-2"></div><div>Đang tải...</div></td></tr>';

        try {
            const res = await expFetch(`/expenses${params.toString() ? `?${params}` : ''}`);
            expenseCache = res.data || [];
            const s = res.summary || {};

            document.getElementById('expTotalAmount').textContent = s.formatted_total_amount ?? '0 đ';
            document.getElementById('expTotalCount').textContent = s.total_count ?? 0;

            const topCat = (s.by_category || []).slice().sort((a, b) => b.total_amount - a.total_amount)[0];
            document.getElementById('expTopCategory').textContent = topCat
                ? `${CATEGORY_LABELS[topCat.category] || topCat.category} (${formatVnd(topCat.total_amount)})`
                : 'Chưa có dữ liệu';

            if (expenseCache.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-5 text-muted"><i class="bi bi-wallet2 fs-2 d-block mb-2"></i>Chưa có khoản chi phí nào.</td></tr>';
                return;
            }

            tbody.innerHTML = expenseCache.map((ex) => `
                <tr>
                    <td class="ps-4 text-muted">#${ex.id}</td>
                    <td class="fw-semibold text-dark">${escapeHtml(ex.title)}</td>
                    <td><span class="badge bg-light text-dark border">${CATEGORY_LABELS[ex.category] || escapeHtml(ex.category)}</span></td>
                    <td class="text-end fw-bold text-danger">${formatVnd(ex.amount)}</td>
                    <td class="text-muted small">${escapeHtml(ex.expense_date)}</td>
                    <td class="text-muted small">${escapeHtml(ex.note || '—')}</td>
                    <td class="text-end pe-4 text-nowrap">
                        <button onclick="openExpenseModal(${ex.id})" class="btn btn-sm btn-outline-warning me-1">Sửa</button>
                        <button onclick="deleteExpense(${ex.id})" class="btn btn-sm btn-outline-danger">Xóa</button>
                    </td>
                </tr>`).join('');
        } catch (err) {
            document.getElementById('expenseErrorText').textContent = err.message || 'Lỗi tải dữ liệu chi phí.';
            errAlert.classList.remove('d-none');
            errAlert.classList.add('d-flex');
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-5 text-danger">Lỗi tải dữ liệu.</td></tr>';
        }
    }

    function openExpenseModal(id = null) {
        const modalEl = document.getElementById('expenseModal');
        const ex = id ? expenseCache.find((item) => item.id === id) : null;
        document.getElementById('expenseModalTitle').textContent = ex ? `Cập nhật chi phí #${ex.id}` : 'Thêm khoản chi phí';
        document.getElementById('expenseId').value = ex ? ex.id : '';
        document.getElementById('expenseTitle').value = ex ? ex.title : '';
        document.getElementById('expenseCategory').value = ex ? ex.category : 'operating';
        document.getElementById('expenseAmount').value = ex ? ex.amount : '';
        document.getElementById('expenseDate').value = ex ? ex.expense_date : new Date().toISOString().slice(0, 10);
        document.getElementById('expenseNote').value = ex ? (ex.note || '') : '';
        new bootstrap.Modal(modalEl).show();
    }

    async function saveExpense(event) {
        event.preventDefault();
        const id = document.getElementById('expenseId').value;
        const payload = {
            title: document.getElementById('expenseTitle').value.trim(),
            category: document.getElementById('expenseCategory').value,
            amount: Number(document.getElementById('expenseAmount').value),
            expense_date: document.getElementById('expenseDate').value,
            note: document.getElementById('expenseNote').value.trim() || null,
        };

        try {
            if (id) {
                await expFetch(`/expenses/${id}`, { method: 'PUT', body: payload });
                showExpToast('Cập nhật chi phí thành công!', true);
            } else {
                await expFetch('/expenses', { method: 'POST', body: payload });
                showExpToast('Thêm khoản chi phí thành công!', true);
            }
            bootstrap.Modal.getInstance(document.getElementById('expenseModal'))?.hide();
            fetchExpenses();
        } catch (err) {
            showExpToast(err.message || 'Không thể lưu khoản chi phí.', false);
        }
    }

    async function deleteExpense(id) {
        if (!confirm(`Bạn có chắc muốn xóa khoản chi #${id}?`)) return;
        try {
            await expFetch(`/expenses/${id}`, { method: 'DELETE' });
            showExpToast('Đã xóa khoản chi phí.', true);
            fetchExpenses();
        } catch (err) {
            showExpToast(err.message || 'Xóa chi phí thất bại.', false);
        }
    }

    document.addEventListener('DOMContentLoaded', fetchExpenses);
</script>
@endsection
