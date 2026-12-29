const now = new Date();
const localToday = new Date(now.getTime() - now.getTimezoneOffset() * 60000)
    .toISOString()
    .split('T')[0];
document.getElementById('import_date').value = localToday;

let allProducts = [];
let allBatches = [];
let allDisposals = [];

const state = {
    statusTab: 'all',        // 'all' | 'normal' | 'expiring' | 'expired' | 'disposals'
    viewMode: 'flat',        // 'flat' | 'grouped'
    search: '',
    hideInactive: true,
    page: 1,
    pageSize: 10,
    expandedGroups: new Set(),
};

const formatCurrency = (amount) => {
    const num = Number(amount || 0);
    return `${Math.round(num).toLocaleString('vi-VN')}đ`;
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    const [year, month, day] = String(dateStr).split('T')[0].split('-');
    return `${day}/${month}/${year}`;
};

const formatDateTime = (dateStr) => {
    if (!dateStr) return '—';
    const d = new Date(dateStr);
    if (Number.isNaN(d.getTime())) return dateStr;
    return d.toLocaleString('vi-VN', {
        hour: '2-digit',
        minute: '2-digit',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
};

const escapeHtml = (str) => String(str ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');

const getProductName = (fruitId) => {
    const product = allProducts.find(p => Number(p.id) === Number(fruitId));
    return product ? product.name : `SP-${fruitId}`;
};

const getBatchStatus = (batch) => {
    const daysLeft = Number(batch.days_remaining ?? 0);
    if (batch.status === 'disposed') return 'disposed';
    if (batch.is_expired || daysLeft < 0) return 'expired';
    if (daysLeft < 3) return 'expiring';
    return 'normal';
};

// ===== THÔNG BÁO =====
function showAlert(message, isError = false, insideImportModal = false) {
    const box = document.getElementById(insideImportModal ? 'import-alert-box' : 'global-alert-box');
    box.textContent = message;
    box.className = `${insideImportModal ? 'mb-4 p-3' : 'mb-4 p-3.5 shadow-sm'} rounded-xl text-xs font-medium ${isError
        ? 'bg-red-50 text-red-700 border border-red-200'
        : 'bg-[#EAF4EE] text-[#247144] border border-[#247144]/20'
        }`;
    box.classList.remove('hidden');
    setTimeout(() => box.classList.add('hidden'), 4500);
}

// ===== MODAL NHẬP LÔ =====
function openImportModal() {
    document.getElementById('import-alert-box').classList.add('hidden');
    document.getElementById('import-modal').classList.remove('hidden');
}

function closeImportModal() {
    document.getElementById('import-modal').classList.add('hidden');
    toggleFruitDropdown(false);
}

function updateImportPreview() {
    const qty = parseFloat(document.getElementById('quantity_kg').value) || 0;
    const cost = parseFloat(document.getElementById('unit_cost').value) || 0;
    document.getElementById('preview-total-cost').textContent = formatCurrency(qty * cost);
}

function updateDisposePreview() {
    const qty = parseFloat(document.getElementById('dispose-quantity').value) || 0;
    const cost = parseFloat(document.getElementById('dispose-unit-cost').value) || 0;
    document.getElementById('dispose-preview-loss').textContent = formatCurrency(qty * cost);
}

// ===== DROPDOWN CHỌN TRÁI CÂY =====
function renderProductOptions(keyword = '') {
    const listEl = document.getElementById('fruit-dropdown-list');
    const kw = keyword.toLowerCase().trim();

    const filtered = allProducts.filter(p =>
        p.name.toLowerCase().includes(kw) || String(p.id) === kw
    );

    if (filtered.length === 0) {
        listEl.innerHTML = `<li class="px-3.5 py-3 text-xs text-slate-400 text-center">Không tìm thấy trái cây phù hợp</li>`;
        return;
    }

    listEl.innerHTML = filtered.map(p => `
        <li data-id="${p.id}" data-name="${escapeHtml(p.name)}"
            class="fruit-option px-3.5 py-2.5 flex items-center justify-between hover:bg-[#EAF4EE] cursor-pointer transition group">
            <span class="font-medium text-slate-700 group-hover:text-[#247144]">${escapeHtml(p.name)}</span>
            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 group-hover:bg-[#247144] group-hover:text-white transition">
                ID: ${p.id}
            </span>
        </li>
    `).join('');

    listEl.querySelectorAll('.fruit-option').forEach(item => {
        item.addEventListener('click', () => {
            const id = item.dataset.id;
            const name = item.dataset.name;
            document.getElementById('fruit_id').value = id;
            const labelEl = document.getElementById('fruit-selected-label');
            labelEl.textContent = `${name} (ID: ${id})`;
            labelEl.className = 'font-semibold text-slate-800 truncate';
            toggleFruitDropdown(false);
        });
    });
}

function toggleFruitDropdown(forceState = null) {
    const menu = document.getElementById('fruit-dropdown-menu');
    const arrow = document.getElementById('fruit-dropdown-arrow');
    const isHidden = menu.classList.contains('hidden');
    const shouldOpen = forceState !== null ? forceState : isHidden;

    if (shouldOpen) {
        menu.classList.remove('hidden');
        arrow.classList.add('rotate-180');
        const searchInput = document.getElementById('fruit-search-input');
        searchInput.value = '';
        renderProductOptions();
        setTimeout(() => searchInput.focus(), 50);
    } else {
        menu.classList.add('hidden');
        arrow.classList.remove('rotate-180');
    }
}

async function loadProductCatalog() {
    const btn = document.getElementById('fruit-dropdown-btn');
    const searchInput = document.getElementById('fruit-search-input');
    const wrapper = document.getElementById('fruit-dropdown-wrapper');

    btn.addEventListener('click', () => toggleFruitDropdown());
    searchInput.addEventListener('input', (e) => renderProductOptions(e.target.value));
    document.addEventListener('click', (e) => {
        if (!wrapper.contains(e.target)) toggleFruitDropdown(false);
    });

    try {
        const res = await fetch(`${window.API_CONFIG.PRODUCT_URL}/products`, {
            headers: { 'Accept': 'application/json' },
        });
        if (!res.ok) throw new Error('API Error');
        const payload = await res.json();
        allProducts = Array.isArray(payload) ? payload : (payload.data || []);
        renderProductOptions();
    } catch (e) {
        document.getElementById('fruit-dropdown-list').innerHTML =
            `<li class="px-3.5 py-2.5 text-xs text-red-500 text-center">Không tải được danh sách sản phẩm</li>`;
    }
}

// ===== CHUYỂN TAB & CHẾ ĐỘ XEM =====
function setStatusTab(tab) {
    state.statusTab = tab;
    state.page = 1;

    const tabStyles = {
        all: {
            active: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-[#247144] text-white shadow-sm',
            idle: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200',
        },
        normal: {
            active: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-emerald-600 text-white shadow-sm',
            idle: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200',
        },
        expiring: {
            active: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-amber-500 text-white shadow-sm',
            idle: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200',
        },
        expired: {
            active: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-red-600 text-white shadow-sm',
            idle: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-red-50 hover:bg-red-100 text-red-700 border border-red-200',
        },
        disposals: {
            active: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-slate-800 text-white shadow-sm',
            idle: 'px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200',
        },
    };

    Object.keys(tabStyles).forEach(key => {
        document.getElementById(`tab-${key}`).className =
            key === tab ? tabStyles[key].active : tabStyles[key].idle;
    });

    const isDisposal = tab === 'disposals';
    document.getElementById('view-mode-switcher').classList.toggle('hidden', isDisposal);
    document.getElementById('toggle-hide-inactive-wrapper').classList.toggle('hidden', isDisposal);
    document.getElementById('disposal-summary-bar').classList.toggle('hidden', !isDisposal);
    document.getElementById('section-table-title').textContent = isDisposal
        ? 'Lịch sử tiêu hủy & hao hụt'
        : 'Danh sách lô hàng tồn kho';

    if (isDisposal) {
        loadDisposals();
    } else {
        renderCurrentView();
    }
}

function setViewMode(mode) {
    state.viewMode = mode;
    state.page = 1;

    const btnFlat = document.getElementById('btn-view-flat');
    const btnGrouped = document.getElementById('btn-view-grouped');

    btnFlat.className = mode === 'flat'
        ? 'px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer bg-white text-[#247144] shadow-sm'
        : 'px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer text-slate-600 hover:text-slate-900';
    btnGrouped.className = mode === 'grouped'
        ? 'px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer bg-white text-[#247144] shadow-sm'
        : 'px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer text-slate-600 hover:text-slate-900';

    renderCurrentView();
}

function toggleGroupExpand(fruitId) {
    const id = Number(fruitId);
    if (state.expandedGroups.has(id)) {
        state.expandedGroups.delete(id);
    } else {
        state.expandedGroups.add(id);
    }
    renderCurrentView();
}

// ===== LỌC & CẬP NHẬT SỐ ĐẾM =====
function updateStatusCounts() {
    const base = state.hideInactive
        ? allBatches.filter(b => b.status !== 'disposed' && Number(b.quantity_kg ?? 0) > 0)
        : allBatches;

    let normal = 0;
    let expiring = 0;
    let expired = 0;

    base.forEach(b => {
        const s = getBatchStatus(b);
        if (s === 'normal') normal++;
        else if (s === 'expiring') expiring++;
        else if (s === 'expired') expired++;
    });

    document.getElementById('count-all').textContent = `(${base.length})`;
    document.getElementById('count-normal').textContent = `(${normal})`;
    document.getElementById('count-expiring').textContent = `(${expiring})`;
    document.getElementById('count-expired').textContent = `(${expired})`;
}

function getFilteredBatches() {
    const kw = state.search.toLowerCase().trim();

    return allBatches.filter(batch => {
        if (state.hideInactive && (batch.status === 'disposed' || Number(batch.quantity_kg ?? 0) <= 0)) {
            return false;
        }

        if (state.statusTab !== 'all' && getBatchStatus(batch) !== state.statusTab) {
            return false;
        }

        if (kw) {
            const name = getProductName(batch.fruit_id).toLowerCase();
            const code = String(batch.batch_code || `#${batch.id}`).toLowerCase();
            const idStr = String(batch.fruit_id);
            if (!name.includes(kw) && !code.includes(kw) && idStr !== kw) {
                return false;
            }
        }

        return true;
    });
}

function buildStatusBadge(batch) {
    const daysLeft = Number(batch.days_remaining ?? 0);
    const status = getBatchStatus(batch);

    if (status === 'disposed') {
        return `<span class="inline-flex items-center px-2.5 py-1 text-[11px] font-semibold rounded-full whitespace-nowrap bg-slate-200 text-slate-600">Đã tiêu hủy</span>`;
    }
    if (status === 'expired') {
        return `<span class="inline-flex items-center px-2.5 py-1 text-[11px] font-semibold rounded-full whitespace-nowrap bg-red-600 text-white">Quá hạn ${Math.abs(daysLeft)}d</span>`;
    }
    if (status === 'expiring') {
        return `<span class="inline-flex items-center px-2.5 py-1 text-[11px] font-semibold rounded-full whitespace-nowrap bg-amber-100 text-amber-800 border border-amber-300">${daysLeft === 0 ? 'Hết hạn hôm nay' : `Cận hạn • ${daysLeft}d`}</span>`;
    }
    return `<span class="inline-flex items-center px-2.5 py-1 text-[11px] font-semibold rounded-full whitespace-nowrap bg-[#EAF4EE] text-[#247144]">Bình thường • ${daysLeft}d</span>`;
}

function buildStockBar(actualKg, reservedKg, availableKg, isExpired) {
    const total = Math.max(actualKg, 0.0001);
    const reservedPct = Math.min(100, Math.round((reservedKg / total) * 100));
    const availPct = isExpired ? 0 : Math.min(100 - reservedPct, Math.round((availableKg / total) * 100));

    return `
        <div class="space-y-1.5">
            <div class="flex items-center justify-between text-xs gap-2">
                <span class="font-bold ${isExpired ? 'text-red-700' : 'text-[#247144]'}">${actualKg} kg thực tế</span>
                <span class="text-[11px] font-semibold text-emerald-700">Khả dụng: ${availableKg} kg</span>
            </div>
            <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden flex">
                ${reservedPct > 0 ? `<div class="bg-amber-400 h-full" style="width:${reservedPct}%"></div>` : ''}
                ${availPct > 0 ? `<div class="bg-[#247144] h-full" style="width:${availPct}%"></div>` : ''}
            </div>
            ${reservedKg > 0 ? `<div class="text-[11px] text-amber-600 font-medium">Đang giữ cho đơn chờ: ${reservedKg} kg</div>` : ''}
        </div>
    `;
}

function buildActionButtons(batch) {
    const status = getBatchStatus(batch);
    const actualKg = Number(batch.quantity_kg ?? 0);
    const batchCode = batch.batch_code || `#${batch.id}`;
    const unitCost = Number(batch.unit_cost ?? 0);
    const rawFruitName = getProductName(batch.fruit_id);

    const btns = [];
    if (status === 'expiring' && !batch.promotion_id) {
        btns.push(`<span class="inline-block text-[10px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-1 rounded-lg whitespace-nowrap">Đề xuất KM</span>`);
    }
    if (actualKg > 0 && status !== 'disposed') {
        btns.push(`
            <button type="button"
                    onclick='openDisposeModal(${JSON.stringify({
            id: batch.id,
            code: batchCode,
            fruitName: rawFruitName,
            qty: actualKg,
            unitCost,
            reason: status === "expired" ? "expired" : "damaged",
        })})'
                    class="px-2.5 py-1 text-[11px] font-semibold text-red-600 bg-red-50 hover:bg-red-100 border border-red-200 rounded-lg transition cursor-pointer whitespace-nowrap">
                Tiêu hủy
            </button>
        `);
    }
    return btns.length ? `<div class="flex flex-wrap items-center justify-end gap-1.5">${btns.join('')}</div>` : '<span class="text-xs text-slate-300">—</span>';
}

// ===== RENDER BẢNG PHẲNG (FEFO) =====
function renderFlatTable(batches) {
    const tbody = document.getElementById('inventory-table-body');
    const total = batches.length;

    if (total === 0) {
        tbody.innerHTML = `<tr><td colspan="6" class="py-12 text-center text-slate-400 text-xs">Không có lô hàng nào phù hợp bộ lọc.</td></tr>`;
        renderPagination(0);
        return;
    }

    const totalPages = Math.max(1, Math.ceil(total / state.pageSize));
    if (state.page > totalPages) state.page = totalPages;

    const start = (state.page - 1) * state.pageSize;
    const pageItems = batches.slice(start, start + state.pageSize);

    tbody.innerHTML = pageItems.map(batch => {
        const status = getBatchStatus(batch);
        const isExpired = status === 'expired';
        const actualKg = Number(batch.quantity_kg ?? 0);
        const reservedKg = Number(batch.reserved_kg ?? 0);
        const availableKg = batch.available_kg !== undefined
            ? Number(batch.available_kg)
            : (isExpired || status === 'disposed' ? 0 : Math.max(0, actualKg - reservedKg));

        const batchCode = batch.batch_code || `#${batch.id}`;
        const unitCost = Number(batch.unit_cost ?? 0);
        const fruitName = getProductName(batch.fruit_id);

        const rowClass = status === 'disposed'
            ? 'text-slate-400 hover:bg-[#F8FAF8]'
            : 'hover:bg-[#F8FAF8]';

        const promoBadge = batch.promotion_id
            ? `<span class="inline-flex items-center px-2 py-0.5 text-[10px] font-bold rounded-full bg-orange-100 text-orange-700 border border-orange-200">KM #${batch.promotion_id}</span>`
            : '';

        return `
            <tr class="${rowClass} transition">
                <td class="py-3.5 px-4">
                    <div class="font-bold text-slate-900 whitespace-nowrap">
                        ${escapeHtml(fruitName)}
                        <span class="text-xs font-normal text-slate-400 ml-1">#${batch.fruit_id}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-600">${escapeHtml(batchCode)}</span>
                        ${promoBadge}
                    </div>
                </td>
                <td class="py-3.5 px-4 min-w-[200px]">
                    ${buildStockBar(actualKg, reservedKg, availableKg, isExpired)}
                </td>
                <td class="py-3.5 px-4 whitespace-nowrap">
                    <div class="text-xs font-bold text-slate-800">${formatCurrency(unitCost)}/kg</div>
                    <div class="text-[11px] text-slate-400">Trị giá: ${formatCurrency(actualKg * unitCost)}</div>
                </td>
                <td class="py-3.5 px-4 whitespace-nowrap text-xs">
                    <div class="font-semibold text-slate-700">${formatDate(batch.expiry_date)}</div>
                    <div class="text-[11px] text-slate-400">Nhập: ${formatDate(batch.import_date)}</div>
                </td>
                <td class="py-3.5 px-4">${buildStatusBadge(batch)}</td>
                <td class="py-3.5 px-4 text-right">${buildActionButtons(batch)}</td>
            </tr>
        `;
    }).join('');

    renderPagination(total);
}

// ===== RENDER GOM NHÓM THEO SẢN PHẨM (ACCORDION) =====
function renderGroupedView(batches) {
    const container = document.getElementById('inventory-grouped-wrapper');
    if (batches.length === 0) {
        container.innerHTML = `<div class="py-12 text-center text-slate-400 text-xs border border-slate-100 rounded-xl">Không có sản phẩm nào phù hợp bộ lọc.</div>`;
        renderPagination(0);
        return;
    }

    const groupMap = new Map();
    batches.forEach(batch => {
        const fid = Number(batch.fruit_id);
        if (!groupMap.has(fid)) {
            groupMap.set(fid, {
                fruitId: fid,
                fruitName: getProductName(fid),
                batches: [],
                actualKg: 0,
                reservedKg: 0,
                availableKg: 0,
                totalValue: 0,
                expiringCount: 0,
                expiredCount: 0,
            });
        }
        const g = groupMap.get(fid);
        const s = getBatchStatus(batch);
        const actual = Number(batch.quantity_kg ?? 0);
        const reserved = Number(batch.reserved_kg ?? 0);
        const available = batch.available_kg !== undefined
            ? Number(batch.available_kg)
            : (s === 'expired' || s === 'disposed' ? 0 : Math.max(0, actual - reserved));

        g.batches.push(batch);
        g.actualKg += actual;
        g.reservedKg += reserved;
        g.availableKg += available;
        g.totalValue += actual * Number(batch.unit_cost ?? 0);
        if (s === 'expiring') g.expiringCount++;
        if (s === 'expired') g.expiredCount++;
    });

    const groups = Array.from(groupMap.values());
    const total = groups.length;
    const totalPages = Math.max(1, Math.ceil(total / state.pageSize));
    if (state.page > totalPages) state.page = totalPages;

    const start = (state.page - 1) * state.pageSize;
    const pageGroups = groups.slice(start, start + state.pageSize);

    container.innerHTML = pageGroups.map(g => {
        const isOpen = state.expandedGroups.has(g.fruitId);
        const warnings = [];
        if (g.expiredCount > 0) warnings.push(`<span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-red-100 text-red-700">${g.expiredCount} quá hạn</span>`);
        if (g.expiringCount > 0) warnings.push(`<span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-100 text-amber-800">${g.expiringCount} cận hạn</span>`);

        const childRows = g.batches.map(b => {
            const status = getBatchStatus(b);
            const isExpired = status === 'expired';
            const actual = Number(b.quantity_kg ?? 0);
            const reserved = Number(b.reserved_kg ?? 0);
            const available = b.available_kg !== undefined
                ? Number(b.available_kg)
                : (isExpired || status === 'disposed' ? 0 : Math.max(0, actual - reserved));
            const batchCode = b.batch_code || `#${b.id}`;
            const unitCost = Number(b.unit_cost ?? 0);

            return `
                <tr class="border-t border-slate-100 hover:bg-slate-50/70">
                    <td class="py-2.5 px-4 text-xs font-semibold text-slate-700 whitespace-nowrap">
                        ${escapeHtml(batchCode)}
                        ${b.promotion_id ? `<span class="ml-1 px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-orange-100 text-orange-700">KM #${b.promotion_id}</span>` : ''}
                    </td>
                    <td class="py-2.5 px-4 text-xs whitespace-nowrap">
                        <span class="font-bold text-[#247144]">${actual} kg</span>
                        <span class="text-slate-400 mx-1">·</span>
                        <span class="text-amber-600">Giữ ${reserved} kg</span>
                        <span class="text-slate-400 mx-1">·</span>
                        <span class="font-semibold text-emerald-700">KD ${available} kg</span>
                    </td>
                    <td class="py-2.5 px-4 text-xs whitespace-nowrap">${formatCurrency(unitCost)}/kg</td>
                    <td class="py-2.5 px-4 text-xs whitespace-nowrap">${formatDate(b.expiry_date)}</td>
                    <td class="py-2.5 px-4">${buildStatusBadge(b)}</td>
                    <td class="py-2.5 px-4 text-right">${buildActionButtons(b)}</td>
                </tr>
            `;
        }).join('');

        return `
            <div class="border border-slate-200/80 rounded-2xl overflow-hidden bg-white">
                <button type="button" onclick="toggleGroupExpand(${g.fruitId})"
                        class="w-full px-4 sm:px-5 py-3.5 flex flex-col md:flex-row md:items-center justify-between gap-3 text-left hover:bg-[#F8FAF8] transition cursor-pointer">
                    <div class="flex items-center gap-3">
                        <svg class="w-4 h-4 text-slate-400 transition-transform ${isOpen ? 'rotate-90 text-[#247144]' : ''}" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-slate-900">${escapeHtml(g.fruitName)}</span>
                                <span class="text-[11px] text-slate-400">#${g.fruitId}</span>
                                <span class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-slate-100 text-slate-600">${g.batches.length} lô</span>
                                ${warnings.join('')}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-4 text-xs pl-7 md:pl-0">
                        <div><span class="text-slate-400">Thực tế:</span> <strong class="text-[#247144]">${g.actualKg.toFixed(1).replace(/\.0$/, '')} kg</strong></div>
                        <div><span class="text-slate-400">Giữ:</span> <strong class="text-amber-600">${g.reservedKg.toFixed(1).replace(/\.0$/, '')} kg</strong></div>
                        <div><span class="text-slate-400">Khả dụng:</span> <strong class="text-emerald-700">${g.availableKg.toFixed(1).replace(/\.0$/, '')} kg</strong></div>
                        <div><span class="text-slate-400">Trị giá:</span> <strong class="text-slate-800">${formatCurrency(g.totalValue)}</strong></div>
                    </div>
                </button>

                ${isOpen ? `
                    <div class="overflow-x-auto border-t border-slate-100 bg-slate-50/40">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    <th class="py-2 px-4">Mã lô</th>
                                    <th class="py-2 px-4">Tồn kho</th>
                                    <th class="py-2 px-4">Giá nhập</th>
                                    <th class="py-2 px-4">HSD</th>
                                    <th class="py-2 px-4">Tình trạng</th>
                                    <th class="py-2 px-4 text-right">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>${childRows}</tbody>
                        </table>
                    </div>
                ` : ''}
            </div>
        `;
    }).join('');

    renderPagination(total, 'sản phẩm');
}

// ===== RENDER BẢNG HAO HỤT =====
function renderDisposalsTable() {
    const tbody = document.getElementById('disposals-table-body');
    const kw = state.search.toLowerCase().trim();

    const filtered = allDisposals.filter(item => {
        if (!kw) return true;
        const name = getProductName(item.fruit_id).toLowerCase();
        const code = String(item.batch?.batch_code || `#${item.inventory_batch_id}`).toLowerCase();
        return name.includes(kw) || code.includes(kw);
    });

    const total = filtered.length;
    if (total === 0) {
        tbody.innerHTML = `<tr><td colspan="5" class="py-12 text-center text-slate-400 text-xs">Chưa có lịch sử tiêu hủy phù hợp.</td></tr>`;
        renderPagination(0);
        return;
    }

    const totalPages = Math.max(1, Math.ceil(total / state.pageSize));
    if (state.page > totalPages) state.page = totalPages;
    const start = (state.page - 1) * state.pageSize;
    const pageItems = filtered.slice(start, start + state.pageSize);

    const reasonMap = {
        expired: '<span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-red-100 text-red-700">Hết hạn</span>',
        damaged: '<span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-amber-100 text-amber-800">Hư hỏng</span>',
        other: '<span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-slate-100 text-slate-700">Khác</span>',
    };

    tbody.innerHTML = pageItems.map(item => {
        const batchCode = item.batch?.batch_code || `#${item.inventory_batch_id}`;
        return `
            <tr class="hover:bg-slate-50 text-slate-700 transition">
                <td class="py-3 px-4 text-xs whitespace-nowrap">${formatDateTime(item.disposed_at)}</td>
                <td class="py-3 px-4 text-xs">
                    <div class="font-bold text-slate-900">${escapeHtml(getProductName(item.fruit_id))} <span class="text-slate-400 font-normal">(#${item.fruit_id})</span></div>
                    <div class="text-[11px] text-slate-500">${escapeHtml(batchCode)}</div>
                </td>
                <td class="py-3 px-4 text-xs font-bold text-slate-900 whitespace-nowrap">${item.quantity_kg} kg</td>
                <td class="py-3 px-4 text-xs font-bold text-red-600 whitespace-nowrap">${formatCurrency(item.loss_value)}</td>
                <td class="py-3 px-4 text-xs">
                    <div>${reasonMap[item.reason] || escapeHtml(item.reason)}</div>
                    ${item.note ? `<div class="text-[11px] text-slate-500 mt-1">${escapeHtml(item.note)}</div>` : ''}
                </td>
            </tr>
        `;
    }).join('');

    renderPagination(total, 'bản ghi');
}

// ===== PHÂN TRANG =====
function renderPagination(totalItems, unitLabel = 'lô') {
    const infoEl = document.getElementById('pagination-info');
    const controlsEl = document.getElementById('pagination-controls');

    if (totalItems === 0) {
        infoEl.textContent = `Hiển thị 0 trong tổng 0 ${unitLabel}`;
        controlsEl.innerHTML = '';
        return;
    }

    const totalPages = Math.max(1, Math.ceil(totalItems / state.pageSize));
    const start = (state.page - 1) * state.pageSize + 1;
    const end = Math.min(totalItems, state.page * state.pageSize);
    infoEl.textContent = `Hiển thị ${start}–${end} trong tổng ${totalItems} ${unitLabel}`;

    const btnBase = 'px-2.5 py-1.5 text-xs font-semibold rounded-lg border transition cursor-pointer';
    const buttons = [];

    buttons.push(`
        <button type="button" ${state.page <= 1 ? 'disabled' : ''} onclick="goToPage(${state.page - 1})"
                class="${btnBase} ${state.page <= 1 ? 'border-slate-100 text-slate-300 cursor-not-allowed' : 'border-slate-200 text-slate-600 hover:bg-slate-50'}">
            ← Trước
        </button>
    `);

    for (let p = 1; p <= totalPages; p++) {
        if (totalPages > 7 && p > 2 && p < totalPages - 1 && Math.abs(p - state.page) > 1) {
            if (p === 3 || p === totalPages - 2) {
                buttons.push(`<span class="px-1 text-slate-400">…</span>`);
            }
            continue;
        }
        buttons.push(`
            <button type="button" onclick="goToPage(${p})"
                    class="${btnBase} ${p === state.page ? 'bg-[#247144] border-[#247144] text-white' : 'border-slate-200 text-slate-600 hover:bg-slate-50'}">
                ${p}
            </button>
        `);
    }

    buttons.push(`
        <button type="button" ${state.page >= totalPages ? 'disabled' : ''} onclick="goToPage(${state.page + 1})"
                class="${btnBase} ${state.page >= totalPages ? 'border-slate-100 text-slate-300 cursor-not-allowed' : 'border-slate-200 text-slate-600 hover:bg-slate-50'}">
            Sau →
        </button>
    `);

    controlsEl.innerHTML = buttons.join('');
}

function goToPage(page) {
    state.page = page;
    renderCurrentView();
}

function renderCurrentView() {
    const flatEl = document.getElementById('inventory-flat-wrapper');
    const groupedEl = document.getElementById('inventory-grouped-wrapper');
    const dispEl = document.getElementById('disposals-table-wrapper');

    if (state.statusTab === 'disposals') {
        flatEl.classList.add('hidden');
        groupedEl.classList.add('hidden');
        dispEl.classList.remove('hidden');
        renderDisposalsTable();
        return;
    }

    dispEl.classList.add('hidden');
    const filtered = getFilteredBatches();

    if (state.viewMode === 'grouped') {
        flatEl.classList.add('hidden');
        groupedEl.classList.remove('hidden');
        renderGroupedView(filtered);
    } else {
        groupedEl.classList.add('hidden');
        flatEl.classList.remove('hidden');
        renderFlatTable(filtered);
    }
}

// ===== GỌI API =====
async function loadAllBatches() {
    const res = await fetch(`${window.API_CONFIG.INVENTORY_URL}/inventory`, {
        headers: { 'Accept': 'application/json' },
    });
    const data = await res.json();

    allBatches = data.batches || [];

    const actual = data.actual_stock_kg ?? data.total_stock_kg ?? 0;
    const reserved = data.reserved_stock_kg ?? 0;
    const available = data.available_stock_kg ?? 0;
    const promoAvail = data.promo_available_kg ?? 0;
    const totalValue = data.total_inventory_value ?? 0;

    document.getElementById('stat-total-kg').textContent = `${actual} kg`;
    document.getElementById('stat-reserved-kg').textContent = `Đang giữ: ${reserved} kg`;
    document.getElementById('stat-available-kg').textContent = `${available} kg`;
    document.getElementById('stat-promo-kg').textContent = `KM riêng: ${promoAvail} kg`;
    document.getElementById('stat-inventory-value').textContent = formatCurrency(totalValue);

    const warningCount = allBatches.filter(b => Number(b.days_remaining) < 3 && b.status !== 'disposed' && Number(b.quantity_kg) > 0).length;
    document.getElementById('stat-warning-count').textContent = `${warningCount} lô`;

    updateStatusCounts();
    renderCurrentView();
}

async function loadDisposals() {
    const res = await fetch(`${window.API_CONFIG.INVENTORY_URL}/inventory/disposals`, {
        headers: { 'Accept': 'application/json' },
    });
    const data = await res.json();

    allDisposals = data.data || [];
    document.getElementById('disposal-total-kg').textContent = `${data.total_disposed_kg ?? 0} kg`;
    document.getElementById('disposal-total-loss').textContent = formatCurrency(data.total_loss_value ?? 0);
    renderCurrentView();
}

// ===== MODAL TIÊU HỦY =====
function syncDisposeQuantityState() {
    const reasonEl = document.getElementById('dispose-reason');
    const qtyInput = document.getElementById('dispose-quantity');

    if (reasonEl.value === 'expired') {
        qtyInput.value = qtyInput.max;
        qtyInput.readOnly = true;
        qtyInput.classList.add('bg-slate-100', 'text-slate-500', 'cursor-not-allowed');
        qtyInput.classList.remove('bg-slate-50');
    } else {
        qtyInput.readOnly = false;
        qtyInput.classList.remove('bg-slate-100', 'text-slate-500', 'cursor-not-allowed');
        qtyInput.classList.add('bg-slate-50');
    }

    updateDisposePreview();
}

function openDisposeModal({ id, code, fruitName, qty, unitCost, reason }) {
    document.getElementById('dispose-batch-id').value = id;
    document.getElementById('dispose-unit-cost').value = unitCost;
    document.getElementById('dispose-batch-info').textContent = `${code} — ${fruitName} (Tồn hiện tại: ${qty} kg)`;

    const qtyInput = document.getElementById('dispose-quantity');
    qtyInput.max = qty;
    qtyInput.value = qty;

    document.getElementById('dispose-reason').value = reason || 'expired';
    document.getElementById('dispose-note').value = '';

    syncDisposeQuantityState();
    document.getElementById('dispose-modal').classList.remove('hidden');
}

function closeDisposeModal() {
    document.getElementById('dispose-modal').classList.add('hidden');
}

// ===== GẮN SỰ KIỆN =====
document.getElementById('quantity_kg').addEventListener('input', updateImportPreview);
document.getElementById('unit_cost').addEventListener('input', updateImportPreview);
document.getElementById('dispose-quantity').addEventListener('input', updateDisposePreview);
document.getElementById('dispose-reason').addEventListener('change', syncDisposeQuantityState);

document.getElementById('search-input').addEventListener('input', (e) => {
    state.search = e.target.value;
    state.page = 1;
    renderCurrentView();
});

document.getElementById('toggle-hide-inactive').addEventListener('change', (e) => {
    state.hideInactive = e.target.checked;
    state.page = 1;
    updateStatusCounts();
    renderCurrentView();
});

document.getElementById('page-size-select').addEventListener('change', (e) => {
    state.pageSize = Number(e.target.value) || 10;
    state.page = 1;
    renderCurrentView();
});

// Submit form nhập lô mới
document.getElementById('import-form').addEventListener('submit', async (e) => {
    e.preventDefault();

    const fruitIdVal = document.getElementById('fruit_id').value;
    if (!fruitIdVal) {
        showAlert('Vui lòng chọn một loại trái cây từ danh sách!', true, true);
        toggleFruitDropdown(true);
        return;
    }

    const payload = {
        fruit_id: fruitIdVal,
        batch_code: document.getElementById('batch_code').value.trim() || null,
        quantity_kg: document.getElementById('quantity_kg').value,
        unit_cost: document.getElementById('unit_cost').value || 0,
        import_date: document.getElementById('import_date').value,
        expiry_date: document.getElementById('expiry_date').value,
    };

    const res = await fetch(`${window.API_CONFIG.INVENTORY_URL}/inventory`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
        },
        body: JSON.stringify(payload),
    });

    const result = await res.json();

    if (res.ok) {
        document.getElementById('fruit_id').value = '';
        const labelEl = document.getElementById('fruit-selected-label');
        labelEl.textContent = '-- Chọn loại trái cây --';
        labelEl.className = 'text-slate-400 truncate';
        document.getElementById('batch_code').value = '';
        document.getElementById('quantity_kg').value = '';
        document.getElementById('unit_cost').value = '';
        updateImportPreview();

        closeImportModal();
        showAlert(result.message || 'Nhập lô hàng thành công!');
        if (state.statusTab === 'disposals') {
            setStatusTab('all');
        }
        await loadAllBatches();
    } else {
        const errorMsg = result.errors
            ? Object.values(result.errors).flat().join(' ')
            : (result.message || 'Có lỗi xảy ra');
        showAlert(errorMsg, true, true);
    }
});

// Submit form tiêu hủy
document.getElementById('dispose-form').addEventListener('submit', async (e) => {
    e.preventDefault();

    const payload = {
        inventory_batch_id: Number(document.getElementById('dispose-batch-id').value),
        quantity_kg: parseFloat(document.getElementById('dispose-quantity').value),
        reason: document.getElementById('dispose-reason').value,
        note: document.getElementById('dispose-note').value.trim() || null,
    };

    const res = await fetch(`${window.API_CONFIG.INVENTORY_URL}/inventory/dispose`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
        },
        body: JSON.stringify(payload),
    });

    const result = await res.json();

    if (res.ok) {
        closeDisposeModal();
        showAlert(result.message || 'Đã ghi nhận tiêu hủy hàng.');
        await loadAllBatches();
    } else {
        const errorMsg = result.errors
            ? Object.values(result.errors).flat().join(' ')
            : (result.message || 'Không thể tiêu hủy lô hàng.');
        showAlert(errorMsg, true);
    }
});

// Khởi chạy
(async () => {
    await loadProductCatalog();
    await loadAllBatches();
})();