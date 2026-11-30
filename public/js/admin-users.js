(function () {
    const API_BASE = '/api/admin/users';
    const ROLES = [
        { value: 'customer', label: 'Khách hàng' },
        { value: 'inventory_manager', label: 'Quản lý kho' },
        { value: 'admin', label: 'Quản trị viên' },
    ];
    const ROLE_LABELS = Object.fromEntries(ROLES.map((r) => [r.value, r.label]));

    const tableBody = document.getElementById('user-table-body');
    const alertBox = document.getElementById('alert-box');
    const btnReload = document.getElementById('btn-reload');
    const searchForm = document.getElementById('search-form');
    const searchInput = document.getElementById('search-input');
    const roleFilter = document.getElementById('role-filter');
    const btnReset = document.getElementById('btn-reset');

    let allUsers = [];
    let currentUserId = null;

    function showAlert(message, type = 'success') {
        alertBox.textContent = message;
        alertBox.className = `alert ${type}`;
    }

    function hideAlert() {
        alertBox.className = 'alert';
        alertBox.textContent = '';
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatDate(dateString) {
        if (!dateString) return '-';
        const date = new Date(dateString);
        return Number.isNaN(date.getTime()) ? dateString : date.toLocaleString('vi-VN');
    }

    function buildRoleOptions(currentRole) {
        return ROLES.map((role) => `
            <option value="${role.value}" ${role.value === currentRole ? 'selected' : ''}>
                ${role.label}
            </option>
        `).join('');
    }

    function renderMessageRow(message) {
        tableBody.innerHTML = `
            <tr>
                <td colspan="6" class="empty-cell">${escapeHtml(message)}</td>
            </tr>
        `;
    }

    function renderUsers(users) {
        if (!Array.isArray(users) || users.length === 0) {
            renderMessageRow('Không có người dùng nào.');
            return;
        }

        tableBody.innerHTML = users.map((user) => {
            const isSelf = currentUserId !== null && Number(user.id) === Number(currentUserId);
            const roleLabel = ROLE_LABELS[user.role] || user.role;

            return `
                <tr data-user-id="${user.id}">
                    <td>${user.id}</td>
                    <td>${escapeHtml(user.name)}</td>
                    <td>${escapeHtml(user.email)}</td>
                    <td>
                        <span class="badge badge-${escapeHtml(user.role)}" data-role-badge>
                            ${escapeHtml(roleLabel)}
                        </span>
                    </td>
                    <td>${escapeHtml(formatDate(user.created_at))}</td>
                    <td>
                        <div class="actions">
                            <select class="role-select" data-role-select aria-label="Chọn vai trò">
                                ${buildRoleOptions(user.role)}
                            </select>
                            <button type="button" class="btn btn-primary btn-sm" data-action="update-role">
                                Lưu
                            </button>
                            <button
                                type="button"
                                class="btn btn-danger btn-sm"
                                data-action="delete-user"
                                ${isSelf ? 'disabled title="Không thể tự xóa tài khoản đang đăng nhập"' : ''}
                            >
                                Xóa
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function applyFilter() {
        const keyword = searchInput.value.trim().toLowerCase();
        const selectedRole = roleFilter.value;

        const filtered = allUsers.filter((user) => {
            const matchesKeyword = !keyword
                || String(user.name || '').toLowerCase().includes(keyword)
                || String(user.email || '').toLowerCase().includes(keyword);
            const matchesRole = !selectedRole || user.role === selectedRole;

            return matchesKeyword && matchesRole;
        });

        renderUsers(filtered);
    }

    // 1. GET /api/admin/users
    async function loadUsers() {
        hideAlert();

        if (!window.Auth) {
            showAlert('Chưa nạp được auth.js. Hãy kiểm tra lại thứ tự thẻ script.', 'error');
            return;
        }

        if (!window.Auth.getToken()) {
            showAlert('Bạn chưa đăng nhập. Vui lòng đăng nhập bằng tài khoản quản trị viên.', 'error');
            renderMessageRow('Không tìm thấy token xác thực.');
            return;
        }

        renderMessageRow('Đang tải dữ liệu...');

        try {
            const currentUser = await window.Auth.syncUser();
            if (!currentUser) {
                showAlert('Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.', 'error');
                renderMessageRow('Vui lòng đăng nhập lại.');
                return;
            }

            currentUserId = currentUser.id;
            const result = await window.Auth.apiFetch(API_BASE, { method: 'GET' });
            allUsers = Array.isArray(result.data) ? result.data : [];
            applyFilter();
        } catch (error) {
            if (error.status === 401) {
                window.Auth.clearAuth();
                showAlert('Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.', 'error');
            } else {
                showAlert(error.message || 'Không thể tải danh sách người dùng.', 'error');
            }

            renderMessageRow('Không có quyền hoặc lỗi tải dữ liệu.');
        }
    }

    // 2. PATCH /api/admin/users/{id}/role
    async function updateUserRole(row, button) {
        const userId = Number(row.dataset.userId);
        const select = row.querySelector('[data-role-select]');
        const newRole = select.value;

        button.disabled = true;
        button.textContent = 'Đang lưu...';

        try {
            const result = await window.Auth.apiFetch(`${API_BASE}/${userId}/role`, {
                method: 'PATCH',
                body: { role: newRole },
            });

            const updatedRole = result.user?.role || newRole;
            const targetUser = allUsers.find((u) => Number(u.id) === userId);
            if (targetUser) {
                targetUser.role = updatedRole;
            }

            const badge = row.querySelector('[data-role-badge]');
            badge.textContent = ROLE_LABELS[updatedRole] || updatedRole;
            badge.className = `badge badge-${updatedRole}`;

            if (currentUserId !== null && Number(currentUserId) === userId) {
                await window.Auth.syncUser().catch(() => {});
            }

            showAlert(result.message || 'Cập nhật quyền thành công.', 'success');
            if (roleFilter.value) {
                applyFilter();
            }
        } catch (error) {
            showAlert(error.message || 'Cập nhật vai trò thất bại.', 'error');
        } finally {
            button.disabled = false;
            button.textContent = 'Lưu';
        }
    }

    // 3. DELETE /api/admin/users/{id}
    async function deleteUser(row, button) {
        const userId = Number(row.dataset.userId);
        const userName = row.children[1].textContent.trim();

        if (!confirm(`Bạn có chắc muốn xóa người dùng "${userName}" (ID: ${userId})?`)) {
            return;
        }

        button.disabled = true;
        button.textContent = 'Đang xóa...';

        try {
            const result = await window.Auth.apiFetch(`${API_BASE}/${userId}`, {
                method: 'DELETE',
            });

            allUsers = allUsers.filter((u) => Number(u.id) !== userId);
            applyFilter();
            showAlert(result.message || 'Xóa người dùng thành công.', 'success');
        } catch (error) {
            showAlert(error.message || 'Xóa người dùng thất bại.', 'error');
            button.disabled = false;
            button.textContent = 'Xóa';
        }
    }

    tableBody.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) return;

        const row = button.closest('tr[data-user-id]');
        if (!row) return;

        if (button.dataset.action === 'update-role') {
            updateUserRole(row, button);
        } else if (button.dataset.action === 'delete-user') {
            deleteUser(row, button);
        }
    });

    searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        applyFilter();
    });

    roleFilter.addEventListener('change', applyFilter);

    btnReset.addEventListener('click', () => {
        searchInput.value = '';
        roleFilter.value = '';
        applyFilter();
    });

    btnReload.addEventListener('click', loadUsers);
    document.addEventListener('DOMContentLoaded', loadUsers);
})();