
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const featuredList = document.getElementById('featuredProductList');
    const filteredSection = document.getElementById('filteredProductsSection');
    const filteredList = document.getElementById('filteredProductList');
    const filteredHeading = document.getElementById('filteredHeading');
    const filteredSubheading = document.getElementById('filteredSubheading');
    const filteredCount = document.getElementById('filteredCount');
    const categoryButtons = document.querySelectorAll('[data-category]');
    const searchInput = document.getElementById('productSearchInput');
    const clearSearch = document.getElementById('clearProductSearch');

    if (!featuredList || !filteredList) return;

    const CART_KEY = 'fruitstore_cart';

    const PRODUCT_URL =
        (window.API_CONFIG?.PRODUCT_URL ||
            'http://127.0.0.1:8002/api').replace(/\/+$/, '') +
        '/products';

    const DEFAULT_IMAGE =
        'https://images.unsplash.com/photo-1610832958506-aa56368176cf?auto=format&fit=crop&w=500&q=85';

    let allProducts = [];
    let currentCategory = null;
    let currentSearch = '';
    let isLoaded = false;

    const categoryNames = {
        all: 'Tất cả trái cây',
        tao: 'Táo',
        cam: 'Cam',
        nho: 'Nho',
        dau: 'Dâu tây',
        xoai: 'Xoài'
    };

    const categoryKeywords = {
        tao: ['tao', 'apple'],
        cam: ['cam', 'orange'],
        nho: ['nho', 'grape'],
        dau: ['dau', 'strawberry'],
        xoai: ['xoai', 'mango']
    };

    const featuredConfig = [
        { category: 'tao', preferredNames: ['tao fuji'] },
        { category: 'cam', preferredNames: ['cam tuoi'] },
        { category: 'nho', preferredNames: ['nho tuoi'] },
        { category: 'dau', preferredNames: ['dau tay'] }
    ];

    function normalize(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/g, 'd')
            .replace(/Đ/g, 'D')
            .toLowerCase()
            .trim();
    }

    function formatMoney(value) {
        const amount = Number(value);

        if (!Number.isFinite(amount)) return '0 đ';

        return new Intl.NumberFormat('vi-VN', {
            maximumFractionDigits: 0
        }).format(Math.round(amount)) + ' đ';
    }

    function formatPrice(value) {
        const price = Number(value);

        if (!Number.isFinite(price) || price <= 0) {
            return 'Chưa cập nhật giá';
        }

        return formatMoney(price) + '/kg';
    }

    function getImageUrl(url) {
        if (!url) return DEFAULT_IMAGE;

        try {
            const image = new URL(String(url).trim(), window.location.origin);

            if (image.protocol === 'https:' || image.protocol === 'http:') {
                return image.href;
            }
        } catch (error) {
            console.warn('Ảnh không hợp lệ:', url);
        }

        return DEFAULT_IMAGE;
    }

    function readCart() {
        try {
            const cart = JSON.parse(
                localStorage.getItem(CART_KEY) || '[]'
            );

            return Array.isArray(cart) ? cart : [];
        } catch (error) {
            return [];
        }
    }

    function saveCart(cart) {
        localStorage.setItem(CART_KEY, JSON.stringify(cart));

        updateCartCount();

        window.dispatchEvent(new Event('fruitstore:cart-updated'));
    }

    function updateCartCount() {
        const cart = readCart();

        const count = cart.reduce(function (total, item) {
            return total + 1;
        }, 0);

        const badge = document.getElementById('cartItemCount');

        if (badge) {
            badge.textContent = count;
            badge.hidden = count === 0;
        }
    }

    function ensureCartLink() {
        if (document.getElementById('fruitCartLink')) return;

        const link = document.createElement('a');

        link.href = '/customer/cart';
        link.id = 'fruitCartLink';
        link.className = 'floating-cart-link';
        link.innerHTML = `
            <i class="bi bi-basket2"></i>
            <span>Giỏ hàng</span>
            <b id="cartItemCount">0</b>
        `;

        document.body.appendChild(link);

        updateCartCount();
    }


function addToCart(product) {
    if (
        product.id === null ||
        product.id === undefined ||
        !Number.isFinite(Number(product.id))
    ) {
        alert('Sản phẩm chưa có mã hợp lệ.');
        return;
    }

    const price = Number(product.price_per_kg);

    if (!Number.isFinite(price) || price <= 0) {
        alert('Sản phẩm chưa được cập nhật giá.');
        return;
    }

    const cart = readCart();
    const productId = String(product.id);

    const existing = cart.find(function (item) {
        return String(item.fruit_id) === productId;
    });

    if (existing) {
        existing.quantity_kg =
            Math.round((Number(existing.quantity_kg) + 1) * 10) / 10;
    } else {
        cart.push({
            fruit_id: Number(product.id),
            name: product.name || 'Trái cây',
            price_per_kg: price,
            image_url: product.image_url || '',
            origin: product.origin || '',
            quantity_kg: 1
        });
    }

    // Lưu giỏ hàng
    saveCart(cart);

}


    function matchesCategory(product, category) {
        if (!category || category === 'all') return true;

        const name = normalize(product.name);
        const productCategory = normalize(product.category || '');
        const keywords = categoryKeywords[category] || [];

        return keywords.some(function (keyword) {
            return name.includes(keyword) ||
                productCategory.includes(keyword);
        });
    }

    function getFeaturedProducts() {
        const result = [];
        const usedIds = new Set();

        featuredConfig.forEach(function (config) {
            const candidates = allProducts.filter(function (product) {
                return matchesCategory(product, config.category);
            });

            let selected = candidates.find(function (product) {
                return config.preferredNames.includes(
                    normalize(product.name)
                );
            });

            if (!selected) selected = candidates[0];

            if (!selected) return;

            const id = String(selected.id);

            if (usedIds.has(id)) return;

            usedIds.add(id);
            result.push(selected);
        });

        return result;
    }

    function showMessage(container, message, type = 'empty', retry = false) {
        container.replaceChildren();

        const box = document.createElement('div');
        box.className = `product-state product-state--${type}`;

        if (type === 'loading') {
            const spinner = document.createElement('span');
            spinner.className = 'product-state__spinner';
            box.appendChild(spinner);
        }

        const text = document.createElement('p');
        text.className = 'product-state__text';
        text.textContent = message;
        box.appendChild(text);

        if (retry) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'product-state__retry';
            button.textContent = 'Thử tải lại';
            button.addEventListener('click', loadProducts);
            box.appendChild(button);
        }

        container.appendChild(box);
    }

    function createProductCard(product) {
        const card = document.createElement('article');
        card.className = 'product-card';

        const imageWrapper = document.createElement('div');
        imageWrapper.className = 'product-image';

        const name = String(product.name || 'Sản phẩm');
        const normalizedName = normalize(name);

        if (normalizedName.includes('tao')) {
            imageWrapper.classList.add('apple-bg');
        } else if (normalizedName.includes('cam')) {
            imageWrapper.classList.add('orange-bg');
        } else if (normalizedName.includes('nho')) {
            imageWrapper.classList.add('grape-bg');
        } else if (normalizedName.includes('dau')) {
            imageWrapper.classList.add('strawberry-bg');
        }

        const image = document.createElement('img');
        image.src = getImageUrl(product.image_url);
        image.alt = name;
        image.loading = 'lazy';

        image.addEventListener('error', function () {
            this.src = DEFAULT_IMAGE;
        }, { once: true });

        const badge = document.createElement('span');
        badge.className = 'product-badge';
        badge.textContent = 'Fresh';

        imageWrapper.append(image, badge);

        const info = document.createElement('div');
        info.className = 'product-info';

        const origin = document.createElement('span');
        origin.className = 'product-category';
        origin.textContent = product.origin
            ? 'XUẤT XỨ: ' + product.origin
            : 'TRÁI CÂY TƯƠI';

        const title = document.createElement('h3');
        title.textContent = name;

        info.append(origin, title);

        if (product.description) {
            const description = document.createElement('p');
            description.className = 'product-description';
            description.textContent = product.description;
            info.appendChild(description);
        }

        const bottom = document.createElement('div');
        bottom.className = 'product-bottom';

        const price = document.createElement('strong');
        price.textContent = formatPrice(product.price_per_kg);

        bottom.appendChild(price);

        const addButton = document.createElement('button');
        addButton.type = 'button';
        addButton.className = 'btn-add-cart';
        addButton.innerHTML = `
            <i class="bi bi-plus-lg"></i>
            <span>Thêm vào giỏ</span>
        `;

        addButton.addEventListener('click', function () {
            addToCart(product);
        });

        info.append(bottom, addButton);
        card.append(imageWrapper, info);

        return card;
    }

    function renderFeatured() {
        featuredList.replaceChildren();

        const products = getFeaturedProducts();

        if (products.length === 0) {
            showMessage(
                featuredList,
                'Chưa có đủ sản phẩm nổi bật trong cửa hàng.'
            );
            return;
        }

        products.slice(0, 4).forEach(function (product) {
            featuredList.appendChild(createProductCard(product));
        });
    }

    function renderFilteredProducts(products) {
        filteredList.replaceChildren();

        if (filteredCount) {
            filteredCount.textContent = `${products.length} sản phẩm`;
        }

        if (products.length === 0) {
            const message = currentSearch
                ? `Không tìm thấy sản phẩm "${currentSearch}".`
                : 'Hiện chưa có sản phẩm thuộc danh mục này.';

            showMessage(filteredList, message);
            return;
        }

        products.forEach(function (product) {
            filteredList.appendChild(createProductCard(product));
        });
    }

    function updateCategoryButtons(category) {
        categoryButtons.forEach(function (button) {
            const active = button.dataset.category === category;

            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', String(active));
        });
    }

    function renderCurrentProducts(shouldScroll = false) {
        filteredSection.hidden = false;

        const keyword = normalize(currentSearch);

        const products = allProducts.filter(function (product) {
            const categoryMatches =
                !currentCategory ||
                currentCategory === 'all' ||
                matchesCategory(product, currentCategory);

            const searchMatches =
                !keyword || normalize(product.name).includes(keyword);

            return categoryMatches && searchMatches;
        });

        if (currentSearch) {
            filteredHeading.textContent = 'Kết quả tìm kiếm';
            filteredSubheading.textContent =
                `Sản phẩm phù hợp với từ khóa "${currentSearch}"`;
        } else {
            const category = currentCategory || 'all';

            filteredHeading.textContent =
                categoryNames[category] || 'Tất cả trái cây';

            filteredSubheading.textContent =
                category === 'all'
                    ? 'Tất cả sản phẩm hiện có trong cửa hàng'
                    : `Các sản phẩm thuộc danh mục ${categoryNames[category]}`;
        }

        renderFilteredProducts(products);

        if (shouldScroll && window.innerWidth <= 767) {
            filteredSection.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    }

    function filterProducts(category) {
        currentCategory = category;
        updateCategoryButtons(category);

        if (!isLoaded) {
            filteredSection.hidden = false;
            showMessage(filteredList, 'Đang tải sản phẩm...', 'loading');
            return;
        }

        renderCurrentProducts(true);
    }

    async function loadProducts() {
        isLoaded = false;

        showMessage(
            featuredList,
            'Đang tải sản phẩm nổi bật...',
            'loading'
        );

        try {
            const response = await fetch(PRODUCT_URL, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            });

            const result = await response.json();

            if (!response.ok) {
                throw new Error(
                    result.message || `Lỗi HTTP ${response.status}`
                );
            }

            const products = Array.isArray(result.data)
                ? result.data
                : Array.isArray(result.data?.data)
                    ? result.data.data
                    : null;

            if (!products) {
                throw new Error('Dữ liệu sản phẩm không đúng định dạng.');
            }

            allProducts = products;
            isLoaded = true;

            renderFeatured();

            if (currentCategory !== null || currentSearch) {
                renderCurrentProducts(false);
            }

        } catch (error) {
            console.error('Lỗi tải sản phẩm:', error);

            showMessage(
                featuredList,
                'Không thể tải sản phẩm. Kiểm tra ProductService.',
                'error',
                true
            );
        }
    }

    categoryButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const category = this.dataset.category;

            if (category) filterProducts(category);
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            currentSearch = this.value.trim();

            if (clearSearch) {
                clearSearch.hidden = !currentSearch;
            }

            if (currentCategory === null) {
                currentCategory = 'all';
            }

            updateCategoryButtons(currentCategory);

            if (!isLoaded) {
                filteredSection.hidden = false;
                showMessage(filteredList, 'Đang tải sản phẩm...', 'loading');
                return;
            }

            renderCurrentProducts(false);
        });
    }

    if (clearSearch) {
        clearSearch.addEventListener('click', function () {
            if (!searchInput) return;

            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
            searchInput.focus();
        });
    }

    ensureCartLink();
    loadProducts();
});
