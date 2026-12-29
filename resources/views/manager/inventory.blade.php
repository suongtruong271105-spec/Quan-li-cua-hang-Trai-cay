@extends('layouts.admin')

@section('title', 'Quản Lý Kho & Lô Hàng - FruitStore')

@section('styles')
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Be Vietnam Pro', sans-serif;
            background-color: #F8FAF8;
        }
        .navbar a {
            text-decoration: none;
        }
    </style>
@endsection

@section('content')
    <div class="pb-10 text-slate-800">

        <!-- Hero / Header Banner -->
        <div class="bg-gradient-to-r from-[#EFF6F1] via-[#F4F9F5] to-[#FDF8EC] border border-[#247144]/10 rounded-3xl p-6 sm:p-8 mb-6 shadow-sm">
            <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-6">
                <div>
                    <div class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-[#247144] mb-2">
                        <span>✦</span>
                        <span>WAREHOUSE &amp; QUALITY CONTROL</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight leading-tight">
                        <span class="text-[#247144]">Quản Lý Kho &amp;</span>
                        <span class="text-[#D97757]">Lô Hàng Trái Cây</span>
                    </h1>
                    <p class="text-sm text-slate-600 mt-1.5 max-w-xl">
                        Vận hành kho theo chuẩn <strong>FEFO</strong> (hết hạn trước – xuất trước), theo dõi giá nhập theo lô, tách biệt tồn khả dụng và kiểm soát hao hụt.
                    </p>
                </div>

                <!-- Nút hành động chính + 4 Thẻ thống kê nhanh -->
                <div class="flex flex-col items-stretch xl:items-end gap-3 shrink-0">
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div class="bg-white/95 backdrop-blur px-4 py-3.5 rounded-2xl border border-emerald-900/10 shadow-sm">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Tồn thực tế</span>
                            <span id="stat-total-kg" class="text-lg font-extrabold text-[#247144]">0 kg</span>
                            <span id="stat-reserved-kg" class="text-[11px] text-amber-600 font-medium block mt-0.5">Đang giữ: 0 kg</span>
                        </div>

                        <div class="bg-white/95 backdrop-blur px-4 py-3.5 rounded-2xl border border-emerald-200/80 shadow-sm">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-emerald-600 block">Tồn khả dụng</span>
                            <span id="stat-available-kg" class="text-lg font-extrabold text-emerald-700">0 kg</span>
                            <span id="stat-promo-kg" class="text-[11px] text-slate-500 block mt-0.5">KM riêng: 0 kg</span>
                        </div>

                        <div class="bg-white/95 backdrop-blur px-4 py-3.5 rounded-2xl border border-amber-200/80 shadow-sm">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-amber-600 block">Giá trị tồn kho</span>
                            <span id="stat-inventory-value" class="text-lg font-extrabold text-amber-700">0đ</span>
                            <span class="text-[11px] text-slate-400 block mt-0.5">Theo giá nhập lô</span>
                        </div>

                        <div class="bg-white/95 backdrop-blur px-4 py-3.5 rounded-2xl border border-red-200/80 shadow-sm">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-red-500 block">Cận hạn (&lt; 3d)</span>
                            <span id="stat-warning-count" class="text-lg font-extrabold text-red-600">0 lô</span>
                            <span class="text-[11px] text-red-400 block mt-0.5">Cần xử lý sớm</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Thông báo toàn cục -->
        <div id="global-alert-box" class="hidden mb-4 p-3.5 rounded-xl text-xs font-medium shadow-sm"></div>

        <!-- Khu vực bảng full-width 100% -->
        <section class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-200/80 shadow-sm">
            <!-- Header bảng + nút mở Modal nhập lô -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-5 pb-4 border-b border-slate-100">
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#247144] block">FEFO INVENTORY LIST</span>
                    <h2 id="section-table-title" class="text-lg font-bold text-slate-900 mt-0.5">Danh sách lô hàng tồn kho</h2>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Chuyển chế độ xem: Phẳng / Gom nhóm -->
                    <div id="view-mode-switcher" class="inline-flex bg-slate-100 p-1 rounded-xl border border-slate-200/80">
                        <button type="button" id="btn-view-flat" onclick="setViewMode('flat')"
                                class="px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer bg-white text-[#247144] shadow-sm">
                            Danh sách FEFO
                        </button>
                        <button type="button" id="btn-view-grouped" onclick="setViewMode('grouped')"
                                class="px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer text-slate-600 hover:text-slate-900">
                            Gom theo sản phẩm
                        </button>
                    </div>

                    <button type="button" onclick="openImportModal()"
                            class="px-4 py-2.5 text-xs font-semibold bg-[#247144] hover:bg-[#1B5734] text-white rounded-xl shadow-sm transition flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Nhập lô mới</span>
                    </button>
                </div>
            </div>

            <!-- Thanh tìm kiếm, Tab trạng thái & Công tắc ẩn lô cũ -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-5">
                <!-- Tab trạng thái kèm số đếm -->
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="tab-all" onclick="setStatusTab('all')"
                            class="px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-[#247144] text-white shadow-sm">
                        Tất cả <span id="count-all" class="ml-1 opacity-80">(0)</span>
                    </button>
                    <button type="button" id="tab-normal" onclick="setStatusTab('normal')"
                            class="px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                        Bình thường <span id="count-normal" class="ml-1 opacity-70">(0)</span>
                    </button>
                    <button type="button" id="tab-expiring" onclick="setStatusTab('expiring')"
                            class="px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200">
                        Cận hạn <span id="count-expiring" class="ml-1 opacity-80">(0)</span>
                    </button>
                    <button type="button" id="tab-expired" onclick="setStatusTab('expired')"
                            class="px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-red-50 hover:bg-red-100 text-red-700 border border-red-200">
                        Hết hạn <span id="count-expired" class="ml-1 opacity-80">(0)</span>
                    </button>
                    <button type="button" id="tab-disposals" onclick="setStatusTab('disposals')"
                            class="px-3.5 py-2 text-xs font-semibold rounded-full transition cursor-pointer bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                        Hao hụt
                    </button>
                </div>

                <!-- Ô tìm kiếm + Toggle ẩn lô đã hết -->
                <div class="flex flex-wrap items-center gap-3">
                    <label id="toggle-hide-inactive-wrapper" class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 cursor-pointer select-none">
                        <input type="checkbox" id="toggle-hide-inactive" checked
                               class="w-4 h-4 rounded border-slate-300 text-[#247144] focus:ring-[#247144] cursor-pointer">
                        <span>Ẩn lô đã hết / tiêu hủy</span>
                    </label>

                    <div class="relative w-full sm:w-64">
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 100-15 7.5 7.5 0 000 15z" />
                        </svg>
                        <input type="text" id="search-input" placeholder="Tìm tên trái cây, mã lô..."
                               class="w-full pl-9 pr-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-full focus:bg-white focus:outline-none focus:border-[#247144] focus:ring-2 focus:ring-[#247144]/15">
                    </div>
                </div>
            </div>

            <!-- Khối thống kê hao hụt (chỉ hiện khi xem tab Hao hụt) -->
            <div id="disposal-summary-bar" class="hidden mb-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                    <span class="text-[11px] font-semibold uppercase text-slate-500 block">Tổng khối lượng tiêu hủy</span>
                    <span id="disposal-total-kg" class="text-base font-extrabold text-slate-800">0 kg</span>
                </div>
                <div class="bg-red-50 border border-red-200 rounded-xl p-3.5">
                    <span class="text-[11px] font-semibold uppercase text-red-500 block">Tổng giá trị tổn thất</span>
                    <span id="disposal-total-loss" class="text-base font-extrabold text-red-600">0đ</span>
                </div>
            </div>

            <!-- Bảng danh sách phẳng (FEFO) -->
            <div id="inventory-flat-wrapper" class="overflow-x-auto rounded-xl border border-slate-100">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-[#F3F8F5] border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-[#247144]">
                            <th class="py-3.5 px-4">Sản phẩm &amp; Mã lô</th>
                            <th class="py-3.5 px-4 w-64">Tồn kho (Thực / Giữ / Khả dụng)</th>
                            <th class="py-3.5 px-4">Giá nhập &amp; Trị giá</th>
                            <th class="py-3.5 px-4">Hạn sử dụng</th>
                            <th class="py-3.5 px-4">Tình trạng</th>
                            <th class="py-3.5 px-4 text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody id="inventory-table-body" class="divide-y divide-slate-100 text-sm">
                        <tr>
                            <td colspan="6" class="py-10 text-center text-slate-400 text-xs">Đang tải dữ liệu kho...</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Bảng gom nhóm theo sản phẩm (Accordion) -->
            <div id="inventory-grouped-wrapper" class="hidden space-y-3">
                <div class="py-10 text-center text-slate-400 text-xs">Đang tải dữ liệu kho...</div>
            </div>

            <!-- Bảng lịch sử tiêu hủy -->
            <div id="disposals-table-wrapper" class="hidden overflow-x-auto rounded-xl border border-slate-100">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-600">
                            <th class="py-3.5 px-4">Thời gian</th>
                            <th class="py-3.5 px-4">Lô / Trái cây</th>
                            <th class="py-3.5 px-4">SL hủy</th>
                            <th class="py-3.5 px-4">Giá trị tổn thất</th>
                            <th class="py-3.5 px-4">Lý do &amp; Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody id="disposals-table-body" class="divide-y divide-slate-100 text-sm">
                        <tr>
                            <td colspan="5" class="py-10 text-center text-slate-400 text-xs">Chưa có lịch sử tiêu hủy.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Thanh phân trang -->
            <div id="pagination-bar" class="mt-4 pt-4 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-slate-500">
                <div class="flex items-center gap-3">
                    <span id="pagination-info">Hiển thị 0–0 trong tổng 0 mục</span>
                    <select id="page-size-select"
                            class="px-2.5 py-1 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:border-[#247144]">
                        <option value="10">10 / trang</option>
                        <option value="15">15 / trang</option>
                        <option value="30">30 / trang</option>
                    </select>
                </div>
                <div id="pagination-controls" class="flex items-center gap-1.5"></div>
            </div>

            <!-- Chú thích màu sắc -->
            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400">
                <div class="flex flex-wrap items-center gap-4">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-red-500 inline-block"></span>
                        Đã hết hạn (Khóa bán)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-400 inline-block"></span>
                        Cận hạn (&lt; 3 ngày, đề xuất KM)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#247144] inline-block"></span>
                        Khả dụng bình thường
                    </span>
                </div>
                <span>Thứ tự mặc định: Hết hạn trước – Xuất trước (FEFO)</span>
            </div>
        </section>
    </div>

    <!-- Modal Nhập lô hàng mới -->
    <div id="import-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg p-6 max-h-[92vh] overflow-y-auto">
            <div class="flex items-start justify-between mb-4 pb-3 border-b border-slate-100">
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#247144] block">STOCK INTAKE</span>
                    <h3 class="text-lg font-bold text-slate-900">Nhập lô hàng mới</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Ghi nhận số lượng, giá nhập/kg và hạn sử dụng</p>
                </div>
                <button type="button" onclick="closeImportModal()" class="text-slate-400 hover:text-slate-600 text-2xl leading-none cursor-pointer">&times;</button>
            </div>

            <div id="import-alert-box" class="hidden mb-4 p-3 rounded-xl text-xs font-medium"></div>

            <form id="import-form" class="space-y-4">
                <div class="relative" id="fruit-dropdown-wrapper">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                        Loại trái cây
                    </label>
                    <input type="hidden" id="fruit_id" required>

                    <button type="button" id="fruit-dropdown-btn"
                            class="w-full px-3.5 py-2.5 text-sm bg-slate-50/70 border border-slate-200 rounded-xl flex items-center justify-between text-left hover:bg-white focus:bg-white focus:outline-none focus:border-[#247144] focus:ring-2 focus:ring-[#247144]/15 transition cursor-pointer">
                        <span id="fruit-selected-label" class="text-slate-400 truncate">-- Chọn loại trái cây --</span>
                        <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200" id="fruit-dropdown-arrow" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <div id="fruit-dropdown-menu"
                         class="hidden absolute z-30 mt-1.5 w-full bg-white border border-slate-200/90 rounded-2xl shadow-xl overflow-hidden">
                        <div class="p-2 border-b border-slate-100 bg-slate-50/60">
                            <input type="text" id="fruit-search-input" placeholder="Tìm tên hoặc mã trái cây..."
                                   class="w-full px-3 py-1.5 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:border-[#247144]">
                        </div>
                        <ul id="fruit-dropdown-list" class="max-h-52 overflow-y-auto divide-y divide-slate-50 py-1 text-sm">
                            <li class="px-3.5 py-2.5 text-xs text-slate-400 text-center">Đang tải danh sách...</li>
                        </ul>
                    </div>
                </div>

                <div>
                    <label for="batch_code" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                        Mã lô <span class="font-normal normal-case text-slate-400">(bỏ trống để tự sinh)</span>
                    </label>
                    <input type="text" id="batch_code" maxlength="50" placeholder="VD: LO-DAUTAY-01"
                           class="w-full px-3.5 py-2.5 text-sm bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:border-[#247144] focus:ring-2 focus:ring-[#247144]/15 transition">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="quantity_kg" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                            Khối lượng (kg)
                        </label>
                        <input type="number" id="quantity_kg" step="0.1" min="0.1" required placeholder="VD: 25.5"
                               class="w-full px-3.5 py-2.5 text-sm bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:border-[#247144] focus:ring-2 focus:ring-[#247144]/15 transition">
                    </div>

                    <div>
                        <label for="unit_cost" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                            Giá nhập (đ/kg)
                        </label>
                        <input type="number" id="unit_cost" step="100" min="0" required placeholder="VD: 100000"
                               class="w-full px-3.5 py-2.5 text-sm bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:border-[#247144] focus:ring-2 focus:ring-[#247144]/15 transition">
                    </div>
                </div>

                <div class="bg-[#F3F8F5] border border-[#247144]/15 rounded-xl px-4 py-3 flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-600">Tổng chi phí nhập lô:</span>
                    <span id="preview-total-cost" class="text-sm font-extrabold text-[#247144]">0đ</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="import_date" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                            Ngày nhập kho
                        </label>
                        <input type="date" id="import_date" required
                               class="w-full px-3.5 py-2.5 text-sm bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:border-[#247144] focus:ring-2 focus:ring-[#247144]/15 transition">
                    </div>

                    <div>
                        <label for="expiry_date" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                            Hạn sử dụng
                        </label>
                        <input type="date" id="expiry_date" required
                               class="w-full px-3.5 py-2.5 text-sm bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:border-[#247144] focus:ring-2 focus:ring-[#247144]/15 transition">
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" onclick="closeImportModal()"
                            class="px-4 py-2.5 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition cursor-pointer">
                        Hủy
                    </button>
                    <button type="submit"
                            class="px-5 py-2.5 text-xs font-semibold text-white bg-[#247144] hover:bg-[#1B5734] rounded-xl shadow-sm transition cursor-pointer">
                        Nhập lô vào kho →
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal xác nhận tiêu hủy hàng -->
    <div id="dispose-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md p-6">
            <div class="flex items-start justify-between mb-4">
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-wider text-red-500 block">XÁC NHẬN TIÊU HỦY</span>
                    <h3 class="text-lg font-bold text-slate-900">Ghi nhận hao hụt lô hàng</h3>
                    <p id="dispose-batch-info" class="text-xs text-slate-500 mt-0.5"></p>
                </div>
                <button type="button" onclick="closeDisposeModal()" class="text-slate-400 hover:text-slate-600 text-2xl leading-none cursor-pointer">&times;</button>
            </div>

            <form id="dispose-form" class="space-y-4">
                <input type="hidden" id="dispose-batch-id">
                <input type="hidden" id="dispose-unit-cost" value="0">

                <div>
                    <label for="dispose-quantity" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                        Số lượng tiêu hủy (kg)
                    </label>
                    <input type="number" id="dispose-quantity" step="0.1" min="0.1" required
                           class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:border-red-500">
                </div>

                <div>
                    <label for="dispose-reason" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                        Lý do tiêu hủy
                    </label>
                    <select id="dispose-reason" required
                            class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:border-red-500">
                        <option value="expired">Đã hết hạn sử dụng</option>
                        <option value="damaged">Hư hỏng / không đủ chất lượng</option>
                        <option value="other">Lý do khác</option>
                    </select>
                </div>

                <div>
                    <label for="dispose-note" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                        Ghi chú chi tiết
                    </label>
                    <textarea id="dispose-note" rows="2" placeholder="VD: Quả dập nát do vận chuyển..."
                              class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:border-red-500"></textarea>
                </div>

                <div class="bg-red-50 border border-red-200/80 rounded-xl px-4 py-3 flex items-center justify-between">
                    <span class="text-xs font-semibold text-red-700">Giá trị tổn thất dự kiến:</span>
                    <span id="dispose-preview-loss" class="text-sm font-extrabold text-red-600">0đ</span>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" onclick="closeDisposeModal()"
                            class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition cursor-pointer">
                        Hủy
                    </button>
                    <button type="submit"
                            class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition cursor-pointer">
                        Xác nhận tiêu hủy
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('scripts')
    <script src="{{ asset('js/inventory.js') }}"></script>
@endsection