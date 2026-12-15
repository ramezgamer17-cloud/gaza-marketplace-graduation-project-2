/**
 * محرك الإكمال التلقائي الذكي للبحث في سوق غزة (Live Search Autocomplete)
 */

export function initSearchAutocomplete() {
    const searchBoxes = document.querySelectorAll('.search-box');

    searchBoxes.forEach((box) => {
        const input = box.querySelector('input[type="search"]');
        if (!input) return;

        // حاوية قائمة الاقتراحات العائمة
        const dropdown = document.createElement('div');
        dropdown.className = 'search-suggestions-dropdown hidden';
        box.style.position = 'relative';
        box.appendChild(dropdown);

        let debounceTimer = null;
        let activeIndex = -1;

        function closeDropdown() {
            dropdown.classList.add('hidden');
            dropdown.innerHTML = '';
            activeIndex = -1;
        }

        async function fetchSuggestions(query) {
            if (query.trim().length < 2) {
                closeDropdown();
                return;
            }

            try {
                const res = await fetch(`/api/search/suggestions?q=${encodeURIComponent(query.trim())}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                renderDropdown(data, query.trim());
            } catch (err) {
                console.error(err);
            }
        }

        function renderDropdown(data, query) {
            const hasProducts = data.products && data.products.length > 0;
            const hasStores = data.stores && data.stores.length > 0;
            const hasUsers = data.users && data.users.length > 0;

            if (!hasProducts && !hasStores && !hasUsers) {
                dropdown.innerHTML = `
                    <div class="p-4 text-center text-xs text-gray-500">
                        لا توجد نتائج سريعة لـ "<b>${escapeHtml(query)}</b>"
                    </div>
                `;
                dropdown.classList.remove('hidden');
                return;
            }

            let html = '';

            if (hasProducts) {
                html += `<div class="suggestion-group-title">المنتجات</div>`;
                data.products.forEach((p) => {
                    html += `
                        <a href="${p.url}" class="suggestion-item product-item">
                            <span class="suggestion-thumb">
                                ${p.thumbnail ? `<img src="${p.thumbnail}" alt="${escapeHtml(p.name)}">` : `<span>${escapeHtml(p.name.charAt(0))}</span>`}
                            </span>
                            <div class="suggestion-info">
                                <span class="suggestion-name">${escapeHtml(p.name)}</span>
                                <span class="suggestion-meta">${escapeHtml(p.store || '')}</span>
                            </div>
                            <span class="suggestion-price">${escapeHtml(p.price)}</span>
                        </a>
                    `;
                });
            }

            if (hasStores) {
                html += `<div class="suggestion-group-title">المتاجر</div>`;
                data.stores.forEach((s) => {
                    html += `
                        <a href="${s.url}" class="suggestion-item store-item">
                            <span class="suggestion-thumb store-thumb">
                                ${s.logo ? `<img src="${s.logo}" alt="${escapeHtml(s.name)}">` : `<span>${escapeHtml(s.name.charAt(0))}</span>`}
                            </span>
                            <div class="suggestion-info">
                                <span class="suggestion-name">${escapeHtml(s.name)}</span>
                                <span class="suggestion-meta">متجر في سوق غزة</span>
                            </div>
                            <span class="suggestion-arrow">←</span>
                        </a>
                    `;
                });
            }

            if (hasUsers) {
                html += `<div class="suggestion-group-title">المستخدمون</div>`;
                data.users.forEach((u) => {
                    html += `
                        <a href="${u.url}" class="suggestion-item store-item">
                            <span class="suggestion-thumb store-thumb">
                                ${u.avatar ? `<img src="${u.avatar}" alt="${escapeHtml(u.name)}">` : `<span>${escapeHtml(u.name.charAt(0))}</span>`}
                            </span>
                            <div class="suggestion-info">
                                <span class="suggestion-name">${escapeHtml(u.name)}</span>
                                <span class="suggestion-meta">ملف مستخدم</span>
                            </div>
                            <span class="suggestion-arrow">←</span>
                        </a>
                    `;
                });
            }

            html += `
                <button type="submit" class="suggestion-footer">
                    <span>عرض كل النتائج لـ "<b>${escapeHtml(query)}</b>"</span>
                    <span>↵</span>
                </button>
            `;

            dropdown.innerHTML = html;
            dropdown.classList.remove('hidden');
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        input.addEventListener('input', (e) => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                fetchSuggestions(e.target.value);
            }, 200);
        });

        input.addEventListener('focus', () => {
            if (input.value.trim().length >= 2) {
                fetchSuggestions(input.value);
            }
        });

        document.addEventListener('click', (e) => {
            if (!box.contains(e.target)) {
                closeDropdown();
            }
        });

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeDropdown();
            }
        });
    });
}
