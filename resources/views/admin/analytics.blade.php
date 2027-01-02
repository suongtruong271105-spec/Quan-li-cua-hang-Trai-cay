@extends('layouts.admin')

@section('title', 'Dashboard Thống kê Kinh doanh | FruitStoreAdmin')

@section('styles')
<style>
    .kpi-card { background: #fff; border-radius: 14px; padding: 1.15rem 1.35rem; box-shadow: 0 4px 14px rgba(0,0,0,0.04); border: 1px solid #edf2f0; height: 100%; }
    .kpi-label { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.45px; color: #64748b; font-weight: 700; }
    .kpi-value { font-size: 1.5rem; font-weight: 800; margin-top: 4px; }
    .section-title { font-size: 0.95rem; font-weight: 700; color: #146c43; display: flex; align-items: center; gap: 8px; }
    .bar-track { background: #edf2f0; border-radius: 999px; height: 10px; overflow: hidden; }
    .bar-fill { background: linear-gradient(90deg, #198754, #22c55e); height: 100%; border-radius: 999px; transition: width 0.35s ease; }
    .bar-fill-profit { background: linear-gradient(90deg, #0d9488, #2dd4bf); height: 100%; border-radius: 999px; }
</style>
@endsection

@section('content')
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold text-success mb-1"><i class="bi bi-bar-chart-line-fill me-2"></i>Dashboard Thống kê Kinh doanh</h4>
        <small class="text-muted">Đủ 6 nhóm chỉ tiêu: Đơn hàng, Doanh thu, Sản phẩm, Danh mục, Lợi nhuận, Khuyến mãi. Doanh thu chỉ tính đơn đã thanh toán &amp; đang xử lý / hoàn thành.</small>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-sm btn-outline-success bg-white" onclick="applyPreset('today')">Hôm nay</button>
        <button class="btn btn-sm btn-outline-success bg-white" onclick="applyPreset('7d')">7 ngày</button>
        <button class="btn btn-sm btn-outline-success bg-white" onclick="applyPreset('30d')">30 ngày</button>
        <button class="btn btn-sm btn-outline-success bg-white" onclick="applyPreset('year')">Năm nay</button>
        <button class="btn btn-sm btn-outline-secondary bg-white" onclick="applyPreset('all')">Tất cả</button>
    </div>
</div>

<!-- Bộ lọc thời gian -->
<div class="card shadow-sm mb-4">
    <div class="card-body py-3">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted mb-1">Từ ngày</label>
                <input type="date" id="anFrom" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted mb-1">Đến ngày</label>
                <input type="date" id="anTo" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted mb-1">Múi giờ báo cáo</label>
                <select id="anTz" class="form-select form-select-sm">
                    <option value="Asia/Ho_Chi_Minh" selected>Asia/Ho_Chi_Minh (UTC+7)</option>
                    <option value="UTC">UTC</option>
                </select>
            </div>
            <div class="col-6 col-md-3 d-flex gap-2">
                <button onclick="fetchAnalytics()" class="btn btn-sm btn-success flex-grow-1"><i class="bi bi-funnel me-1"></i>Áp dụng</button>
                <button onclick="fetchAnalytics()" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-repeat"></i></button>
            </div>
        </div>
    </div>
</div>

<!-- Loading State -->
<div id="anLoading" class="text-center py-5">
    <div class="spinner-border text-success mb-2" role="status"></div>
    <div class="text-muted">Đang tổng hợp 6 nhóm chỉ tiêu kinh doanh...</div>
</div>

<!-- Error State -->
<div id="anError" class="alert alert-danger d-none align-items-center justify-content-between mb-4">
    <div><i class="bi bi-exclamation-octagon-fill me-2"></i><span id="anErrorText">Không thể tải dữ liệu thống kê.</span></div>
    <button class="btn btn-sm btn-outline-danger" onclick="fetchAnalytics()">Thử lại</button>
</div>

<!-- Empty State -->
<div id="anEmpty" class="card shadow-sm d-none mb-4">
    <div class="card-body text-center py-5 text-muted">
        <i class="bi bi-graph-down fs-1 d-block mb-2 text-secondary"></i>
        <h6 class="fw-bold text-dark">Chưa có đơn hàng trong khoảng thời gian đã chọn</h6>
        <p class="small mb-3">Thử mở rộng bộ lọc ngày hoặc chọn “Tất cả” để xem toàn bộ lịch sử kinh doanh.</p>
        <button class="btn btn-sm btn-success" onclick="applyPreset('all')">Xem tất cả thời gian</button>
    </div>
</div>

<!-- Dashboard Content -->
<div id="anContent" class="d-none">
    <!-- 1. NHÓM ĐƠN HÀNG -->
    <div class="mb-4">
        <div class="section-title mb-2"><i class="bi bi-receipt"></i>1. Chỉ tiêu Đơn hàng</div>
        <div class="row g-3">
            <div class="col-6 col-md-4 col-lg-2"><div class="kpi-card"><div class="kpi-label">Tổng đơn</div><div id="ordTotal" class="kpi-value text-dark">0</div></div></div>
            <div class="col-6 col-md-4 col-lg-2"><div class="kpi-card"><div class="kpi-label">Chờ thanh toán</div><div id="ordPending" class="kpi-value text-warning">0</div></div></div>
            <div class="col-6 col-md-4 col-lg-2"><div class="kpi-card"><div class="kpi-label">Đang xử lý</div><div id="ordProcessing" class="kpi-value text-primary">0</div></div></div>
            <div class="col-6 col-md-4 col-lg-2"><div class="kpi-card"><div class="kpi-label">Hoàn thành</div><div id="ordCompleted" class="kpi-value text-success">0</div></div></div>
            <div class="col-6 col-md-4 col-lg-2"><div class="kpi-card"><div class="kpi-label">Đã hủy</div><div id="ordCancelled" class="kpi-value text-danger">0</div></div></div>
            <div class="col-6 col-md-4 col-lg-2"><div class="kpi-card"><div class="kpi-label">Hết hạn TT</div><div id="ordExpired" class="kpi-value" style="color:#c2410c;">0</div></div></div>
        </div>
    </div>

    <!-- 5. NHÓM LỢI NHUẬN & TỔNG QUAN TÀI CHÍNH -->
    <div class="mb-4">
        <div class="section-title mb-2"><i class="bi bi-cash-stack"></i>5. Lợi nhuận &amp; Hiệu quả tài chính</div>
        <div class="row g-3">
            <div class="col-12 col-sm-6 col-lg-3"><div class="kpi-card"><div class="kpi-label">Doanh thu thuần</div><div id="profNetRev" class="kpi-value text-success">0 đ</div><small class="text-muted">Đơn đã thanh toán hợp lệ</small></div></div>
            <div class="col-12 col-sm-6 col-lg-3"><div class="kpi-card"><div class="kpi-label">Giá vốn hàng bán (COGS)</div><div id="profCogs" class="kpi-value text-secondary">0 đ</div><small id="profMissingCost" class="text-muted">0 dòng thiếu giá vốn</small></div></div>
            <div class="col-12 col-sm-6 col-lg-3"><div class="kpi-card"><div class="kpi-label">Lợi nhuận gộp</div><div id="profGross" class="kpi-value" style="color:#0f766e;">0 đ</div><small id="profGrossMargin" class="text-muted">Biên LN gộp: 0%</small></div></div>
            <div class="col-12 col-sm-6 col-lg-3"><div class="kpi-card"><div class="kpi-label">Lợi nhuận ròng (sau chi phí)</div><div id="profNet" class="kpi-value text-primary">0 đ</div><small id="profExpenseHint" class="text-muted">Chi phí: 0 đ</small></div></div>
        </div>
    </div>

    <!-- 2. NHÓM DOANH THU THEO NGÀY / THÁNG / NĂM -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
            <div class="section-title"><i class="bi bi-calendar3"></i>2. Doanh thu theo thời gian</div>
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn btn-success" id="btnGranDay" onclick="setGranularity('day')">Theo ngày</button>
                <button type="button" class="btn btn-outline-success" id="btnGranMonth" onclick="setGranularity('month')">Theo tháng</button>
                <button type="button" class="btn btn-outline-success" id="btnGranYear" onclick="setGranularity('year')">Theo năm</button>
            </div>
        </div>
        <div class="card-body">
            <div id="revenueSeriesContainer"></div>
        </div>
    </div>

    <!-- 3. NHÓM SẢN PHẨM: BEST SELLER & BÁN CHẬM -->
    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><div class="section-title"><i class="bi bi-trophy-fill text-warning"></i>3A. Sản phẩm Best Seller</div></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead><tr><th class="ps-3">Sản phẩm</th><th class="text-end">SL (Kg)</th><th class="text-end">Doanh thu</th><th class="text-end pe-3">LN gộp</th></tr></thead>
                            <tbody id="bestSellersBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><div class="section-title"><i class="bi bi-hourglass-bottom text-danger"></i>3B. Sản phẩm bán chậm</div></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead><tr><th class="ps-3">Sản phẩm</th><th class="text-end">SL (Kg)</th><th class="text-end">Doanh thu</th><th class="text-end pe-3">LN gộp</th></tr></thead>
                            <tbody id="slowMoversBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. DANH MỤC & 6. KHUYẾN MÃI -->
    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><div class="section-title"><i class="bi bi-tags-fill"></i>4. Doanh thu theo Danh mục</div></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th class="ps-3">Danh mục</th><th class="text-end">SL (Kg)</th><th class="text-end">Doanh thu</th><th class="text-end">LN gộp</th><th class="pe-3" style="width:140px;">Tỷ trọng</th></tr></thead>
                            <tbody id="categoriesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white"><div class="section-title"><i class="bi bi-percent text-warning"></i>6. Hiệu quả Khuyến mãi</div></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6"><div class="p-3 bg-light rounded-3"><small class="text-muted d-block">Đơn có KM</small><strong id="promoOrders" class="fs-5">0</strong></div></div>
                        <div class="col-6"><div class="p-3 bg-light rounded-3"><small class="text-muted d-block">Tỷ lệ giảm TB</small><strong id="promoRate" class="fs-5 text-warning">0%</strong></div></div>
                        <div class="col-12"><div class="p-3 bg-light rounded-3 d-flex justify-content-between"><span class="text-muted">Doanh thu khuyến mãi</span><strong id="promoRev" class="text-success">0 đ</strong></div></div>
                        <div class="col-12"><div class="p-3 bg-light rounded-3 d-flex justify-content-between"><span class="text-muted">Tổng tiền giảm giá</span><strong id="promoDiscount" class="text-danger">0 đ</strong></div></div>
                        <div class="col-12"><div class="p-3 bg-light rounded-3 d-flex justify-content-between"><span class="text-muted">Lợi nhuận gộp KM</span><strong id="promoProfit" class="text-primary">0 đ</strong></div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Chi tiết lợi nhuận theo đơn hàng -->
    <div class="card shadow-sm">
        <div class="card-header bg-white"><div class="section-title"><i class="bi bi-table"></i>Chi tiết Lợi nhuận gộp theo từng đơn hàng hợp lệ (gần nhất)</div></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead><tr><th class="ps-3">Đơn hàng</th><th>Ngày</th><th>Trạng thái</th><th class="text-end">Doanh thu thuần</th><th class="text-end">Giá vốn</th><th class="text-end">LN gộp</th><th class="text-end pe-3">Biên LN</th></tr></thead>
                    <tbody id="orderProfitBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const ANALYTICS_API_BASE = (window.API_CONFIG && window.API_CONFIG.ORDER_URL) ? window.API_CONFIG.ORDER_URL : '/api';
    let lastData = null;
    let currentGranularity = 'day';

    function formatVnd(n) {
        return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(Number(n || 0));
    }

    function escapeHtml(v) {
        return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    async function analyticsFetch(path) {
        const url = `${ANALYTICS_API_BASE}${path}`;
        if (window.Auth && typeof window.Auth.apiFetch === 'function') {
            return window.Auth.apiFetch(url);
        }
        const headers = { Accept: 'application/json' };
        const token = localStorage.getItem('auth_token');
        if (token) headers.Authorization = `Bearer ${token}`;
        const res = await fetch(url, { headers });
        const payload = await res.json();
        if (!res.ok) throw new Error(payload.message || 'Không thể tải dữ liệu thống kê.');
        return payload;
    }

    function setState(state, message = '') {
        document.getElementById('anLoading').classList.toggle('d-none', state !== 'loading');
        document.getElementById('anContent').classList.toggle('d-none', state !== 'ready');
        document.getElementById('anEmpty').classList.toggle('d-none', state !== 'empty');
        const errEl = document.getElementById('anError');
        if (state === 'error') {
            document.getElementById('anErrorText').textContent = message;
            errEl.classList.remove('d-none');
            errEl.classList.add('d-flex');
        } else {
            errEl.classList.add('d-none');
            errEl.classList.remove('d-flex');
        }
    }

    function applyPreset(preset) {
        const now = new Date();
        const fmt = (d) => d.toISOString().slice(0, 10);
        const fromEl = document.getElementById('anFrom');
        const toEl = document.getElementById('anTo');
        if (preset === 'all') {
            fromEl.value = '';
            toEl.value = '';
        } else if (preset === 'today') {
            fromEl.value = fmt(now);
            toEl.value = fmt(now);
        } else if (preset === '7d') {
            const start = new Date(now);
            start.setDate(now.getDate() - 6);
            fromEl.value = fmt(start);
            toEl.value = fmt(now);
        } else if (preset === '30d') {
            const start = new Date(now);
            start.setDate(now.getDate() - 29);
            fromEl.value = fmt(start);
            toEl.value = fmt(now);
        } else if (preset === 'year') {
            fromEl.value = `${now.getFullYear()}-01-01`;
            toEl.value = fmt(now);
        }
        fetchAnalytics();
    }

    function setGranularity(g) {
        currentGranularity = g;
        ['day', 'month', 'year'].forEach((k) => {
            const btn = document.getElementById(`btnGran${k.charAt(0).toUpperCase() + k.slice(1)}`);
            btn.className = k === g ? 'btn btn-success' : 'btn btn-outline-success';
        });
        renderRevenueSeries();
    }

    function renderRevenueSeries() {
        const container = document.getElementById('revenueSeriesContainer');
        if (!lastData) return;
        const map = { day: lastData.revenue.by_day, month: lastData.revenue.by_month, year: lastData.revenue.by_year };
        const rows = map[currentGranularity] || [];
        if (rows.length === 0) {
            container.innerHTML = '<div class="text-center text-muted py-4 small">Không có doanh thu phát sinh trong kỳ này.</div>';
            return;
        }
        const maxRev = Math.max(...rows.map((r) => Number(r.net_revenue || 0)), 1);
        container.innerHTML = rows.map((r) => {
            const revPct = Math.min(100, (Number(r.net_revenue || 0) / maxRev) * 100);
            const profPct = Math.max(0, Math.min(100, (Number(r.gross_profit || 0) / maxRev) * 100));
            return `
                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-bold">${escapeHtml(r.period)} <span class="text-muted fw-normal">(${r.order_count} đơn)</span></span>
                        <span>DT: <strong class="text-success">${formatVnd(r.net_revenue)}</strong> · LN gộp: <strong style="color:#0f766e;">${formatVnd(r.gross_profit)}</strong></span>
                    </div>
                    <div class="bar-track mb-1"><div class="bar-fill" style="width:${revPct}%"></div></div>
                    <div class="bar-track" style="height:6px;"><div class="bar-fill-profit" style="width:${profPct}%"></div></div>
                </div>`;
        }).join('');
    }

    function renderProductRows(tbodyId, rows) {
        const tbody = document.getElementById(tbodyId);
        if (!rows || rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted small">Chưa có dữ liệu sản phẩm.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map((p) => `
            <tr>
                <td class="ps-3">
                    <div class="fw-semibold">${escapeHtml(p.product_name)}</div>
                    <small class="text-muted">${escapeHtml(p.category_name)}</small>
                </td>
                <td class="text-end">${p.quantity_kg} kg</td>
                <td class="text-end text-success fw-semibold">${formatVnd(p.revenue)}</td>
                <td class="text-end pe-3 fw-semibold ${p.gross_profit >= 0 ? 'text-dark' : 'text-danger'}">${formatVnd(p.gross_profit)}</td>
            </tr>`).join('');
    }

    async function fetchAnalytics() {
        setState('loading');
        const params = new URLSearchParams();
        const from = document.getElementById('anFrom').value;
        const to = document.getElementById('anTo').value;
        const tz = document.getElementById('anTz').value;
        if (from) params.set('from', from);
        if (to) params.set('to', to);
        if (tz) params.set('tz', tz);

        try {
            const res = await analyticsFetch(`/orders/statistics${params.toString() ? `?${params}` : ''}`);
            const d = res.data;
            if (!d || (d.orders?.total ?? 0) === 0) {
                setState('empty');
                return;
            }
            lastData = d;

            // 1. Orders
            document.getElementById('ordTotal').textContent = d.orders.total;
            document.getElementById('ordPending').textContent = d.orders.pending_payment;
            document.getElementById('ordProcessing').textContent = d.orders.processing;
            document.getElementById('ordCompleted').textContent = d.orders.completed;
            document.getElementById('ordCancelled').textContent = d.orders.cancelled;
            document.getElementById('ordExpired').textContent = d.orders.expired;

            // 5. Profit
            document.getElementById('profNetRev').textContent = d.revenue.formatted_net_revenue;
            document.getElementById('profCogs').textContent = d.profit.formatted_cost_of_goods_sold;
            document.getElementById('profMissingCost').textContent = `${d.profit.missing_cost_items} dòng thiếu giá vốn`;
            document.getElementById('profGross').textContent = d.profit.formatted_gross_profit;
            document.getElementById('profGrossMargin').textContent = `Biên LN gộp: ${d.profit.gross_margin_percent}%`;
            document.getElementById('profNet').textContent = d.profit.formatted_net_profit;
            document.getElementById('profExpenseHint').textContent = `Chi phí: ${d.profit.formatted_total_expenses} (Biên ròng: ${d.profit.net_margin_percent}%)`;

            // 2. Revenue series
            renderRevenueSeries();

            // 3. Products
            renderProductRows('bestSellersBody', d.products.best_sellers);
            renderProductRows('slowMoversBody', d.products.slow_movers);

            // 4. Categories
            const catBody = document.getElementById('categoriesBody');
            if (!d.categories || d.categories.length === 0) {
                catBody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted small">Chưa có dữ liệu danh mục.</td></tr>';
            } else {
                catBody.innerHTML = d.categories.map((c) => `
                    <tr>
                        <td class="ps-3 fw-semibold">${escapeHtml(c.category_name)}</td>
                        <td class="text-end">${c.quantity_kg} kg</td>
                        <td class="text-end text-success fw-semibold">${formatVnd(c.revenue)}</td>
                        <td class="text-end">${formatVnd(c.gross_profit)}</td>
                        <td class="pe-3">
                            <div class="d-flex align-items-center gap-2">
                                <div class="bar-track flex-grow-1" style="height:8px;"><div class="bar-fill" style="width:${c.revenue_share_percent}%"></div></div>
                                <small class="fw-semibold" style="min-width:40px;">${c.revenue_share_percent}%</small>
                            </div>
                        </td>
                    </tr>`).join('');
            }

            // 6. Promotions
            document.getElementById('promoOrders').textContent = d.promotions.order_count;
            document.getElementById('promoRate').textContent = `${d.promotions.discount_rate_percent}%`;
            document.getElementById('promoRev').textContent = d.promotions.formatted_net_revenue;
            document.getElementById('promoDiscount').textContent = d.promotions.formatted_discount_amount;
            document.getElementById('promoProfit').textContent = d.promotions.formatted_gross_profit;

            // Per-order profit table
            const poBody = document.getElementById('orderProfitBody');
            const perOrders = d.profit.per_order || [];
            if (perOrders.length === 0) {
                poBody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted small">Chưa có đơn hàng nào được ghi nhận doanh thu.</td></tr>';
            } else {
                poBody.innerHTML = perOrders.map((po) => `
                    <tr>
                        <td class="ps-3 fw-bold">#ORD-${String(po.order_id).padStart(4, '0')}</td>
                        <td class="small text-muted">${new Date(po.created_at).toLocaleString('vi-VN')}</td>
                        <td><span class="badge bg-light text-dark border">${escapeHtml(po.status)}</span></td>
                        <td class="text-end text-success fw-semibold">${formatVnd(po.net_revenue)}</td>
                        <td class="text-end text-muted">${formatVnd(po.cost_of_goods_sold)}</td>
                        <td class="text-end fw-semibold ${po.gross_profit >= 0 ? 'text-dark' : 'text-danger'}">${formatVnd(po.gross_profit)}</td>
                        <td class="text-end pe-3">${po.gross_margin_percent}%</td>
                    </tr>`).join('');
            }

            setState('ready');
        } catch (err) {
            setState('error', err.message || 'Lỗi tải dữ liệu thống kê.');
        }
    }

    document.addEventListener('DOMContentLoaded', fetchAnalytics);
</script>
@endsection
