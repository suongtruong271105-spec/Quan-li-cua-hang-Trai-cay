<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý người dùng - FruitStoreAdmin</title>
    <link rel="stylesheet" href="{{ asset('css/admin-users.css') }}">
</head>
<body>
    <header class="navbar">
        <div class="navbar-inner">
            <a href="{{ route('customer.store') }}" class="brand">
                <div class="brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 11h14l-1.5 8h-11z"></path>
                        <path d="M9 11l3-6 3 6"></path>
                        <path d="M10 14v2"></path>
                        <path d="M14 14v2"></path>
                    </svg>
                    <span class="brand-dot"></span>
                </div>
                <div class="brand-text">
                    <div class="brand-title">FruitStore<span>Admin</span></div>
                    <div class="brand-subtitle">FRESH FROM NATURE</div>
                </div>
            </a>

            <nav class="nav-menu">
                 <a class="nav-link {{ request()->is('admin/products*') ? 'active' : '' }}" href="/admin/products">Sản phẩm</a>

                <a class="nav-link {{ request()->routeIs('manager.inventory') ? 'active' : '' }}" href="{{ route('manager.inventory') }}" data-auth-roles="inventory_manager admin">Kho hàng</a>
                
                <a class="nav-link {{ request()->is('admin/orders*') ? 'active' : '' }}" href="/admin/orders">Đơn hàng</a>
                
                <a href="/admin/users" class="nav-link active" data-auth-roles="admin">Người dùng</a>

                <span class="nav-identity" data-auth-identity></span>
                <button type="button" 
                class="nav-logout" 
                data-auth-roles="customer inventory_manager admin" 
                data-auth-logout>
                Đăng xuất
                </button>
                <!-- <a href="/login" class="nav-link" data-auth-guest>Đăng nhập</a> -->
            </nav>
        </div>
    </header>

    <main class="main-content">
        <div class="card">
            <div class="card-header">
                <h1 class="card-title">Danh sách Người dùng</h1>
                <button id="btn-reload" class="btn btn-primary" type="button">
                    &#8635; Tải lại
                </button>
            </div>

            <div class="card-body">
                <div id="alert-box" class="alert" role="alert"></div>

                <form id="search-form" class="search-bar">
                    <input
                        type="text"
                        id="search-input"
                        class="search-input"
                        placeholder="Nhập tên hoặc email cần tìm..."
                        autocomplete="off"
                    >
                    <select id="role-filter" class="filter-select" aria-label="Lọc theo vai trò">
                        <option value="">Tất cả vai trò</option>
                        <option value="admin">Quản trị viên</option>
                        <option value="inventory_manager">Quản lý kho</option>
                        <option value="customer">Khách hàng</option>
                    </select>
                    <button type="submit" id="btn-search" class="btn btn-outline-primary">Tìm</button>
                    <button type="button" id="btn-reset" class="btn btn-outline-secondary">Tất cả</button>
                </form>

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="col-id">ID</th>
                                <th>Tên người dùng</th>
                                <th>Email</th>
                                <th>Vai trò</th>
                                <th>Ngày tạo</th>
                                <th class="col-actions">Hành động</th>
                            </tr>
                        </thead>
                        <tbody id="user-table-body">
                            <tr>
                                <td colspan="6" class="empty-cell">Đang tải dữ liệu...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <footer class="footer">
        <div class="footer-top">
            <div class="footer-brand">
                <svg class="footer-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 11h14l-1.5 8h-11z"></path>
                    <path d="M9 11l3-6 3 6"></path>
                    <path d="M10 14v2"></path>
                    <path d="M14 14v2"></path>
                </svg>
                <span>FruitStore</span>
            </div>
            <p class="footer-tagline">Trái cây tươi ngon – Lựa chọn xanh cho sức khỏe mỗi ngày.</p>
        </div>
        <div class="footer-bottom">
            <span>&copy; 2026 FruitStore. All rights reserved.</span>
            <span>Made with &#128155; for healthy living</span>
        </div>
    </footer>

    <script src="{{ asset('js/auth.js') }}" defer></script>
    <script src="{{ asset('js/admin-users.js') }}" defer></script>
</body>
</html>