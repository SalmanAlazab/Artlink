/**
 * Artlink Progressive Enhancement Script
 * - Automatic image fallback on broken media
 * - Delegated non-blocking contact click tracking via navigator.sendBeacon() to POST /api/v1/contact-clicks
 * - Skeleton Loading + seamless AJAX filtering, search, sorting, and RTL/LTR language switching on gallery page
 */
document.addEventListener('DOMContentLoaded', () => {
    const fallbackSrc = '/assets/images/placeholder-artwork.svg';

    const UI_STRINGS = {
        ar: {
            nav_explore: 'استكشف الأعمال',
            switch_language: 'English',
            hero_badge: 'منصة عرض الأعمال والتواصل المباشر',
            hero_title: 'اكتشف أعمال المصممين وتواصل معهم مباشرة',
            hero_subtitle: 'استعرض أحدث أعمال الهوية البصرية، واجهات المستخدم، والتغليف، وتواصل فوراً مع المصمم عبر واتساب أو البريد الإلكتروني دون وسطاء.',
            search_placeholder: 'ابحث عن عمل أو تخصص...',
            search_button: 'بحث',
            clear_filters: 'عرض الكل',
            all_categories: 'جميع التصنيفات',
            sort_latest: 'الأحدث',
            sort_featured: 'المميزة',
            featured_badge: 'عمل مميز',
            empty_title: 'لا توجد أعمال مطابقة حالياً',
            empty_subtitle: 'جرّب تغيير التصنيف أو كلمة البحث لاستعراض بقية الأعمال.',
            api_error_title: 'تعذّر تحميل الأعمال حالياً',
            api_error_subtitle: 'يبدو أن هناك انقطاعاً مؤقتاً في الاتصال بالخادم. يمكنك إعادة المحاولة الآن.',
            api_rate_limit_subtitle: 'تجاوزت الحد المسموح للبحث مؤقتاً. يرجى الانتظار حتى انتهاء العد التنازلي.',
            network_offline: 'أنت غير متصل بالإنترنت حالياً. سيتم استئناف التحديث فور عودة الاتصال.',
            network_degraded: 'تعذّر الاتصال بخادم Artlink. تحقق من الشبكة ثم أعد المحاولة.',
            retry: 'إعادة المحاولة',
            retryIn: (sec) => `إعادة المحاولة خلال ${sec} ث`,
            prev: 'السابق',
            next: 'التالي',
            results: (shown, total) => `عرض ${shown} من أصل ${total} عمل إبداعي`,
            pageStatus: (p, total) => `صفحة ${p} من ${total}`,
        },
        en: {
            nav_explore: 'Explore Works',
            switch_language: 'العربية',
            hero_badge: 'Curated Creative Showcase & Direct Contact',
            hero_title: 'Discover Designer Portfolios & Connect Directly',
            hero_subtitle: 'Explore curated brand identity, UI/UX, and packaging works — then reach the designer directly via WhatsApp or Email with zero middlemen.',
            search_placeholder: 'Search artworks or keywords...',
            search_button: 'Search',
            clear_filters: 'Show All',
            all_categories: 'All Categories',
            sort_latest: 'Latest',
            sort_featured: 'Featured',
            featured_badge: 'Featured',
            empty_title: 'No matching artworks found',
            empty_subtitle: 'Try switching the category or refining your search query to browse more work.',
            api_error_title: 'Unable to load artworks right now',
            api_error_subtitle: 'A temporary connection issue occurred while reaching Artlink API. Please retry.',
            api_rate_limit_subtitle: 'Too many requests in a short period. Please wait for the cooldown before retrying.',
            network_offline: 'You are currently offline. Filtering and search will resume once connection returns.',
            network_degraded: 'Unable to reach Artlink API. Check your connection and try again.',
            retry: 'Try Again',
            retryIn: (sec) => `Retry in ${sec}s`,
            prev: 'Previous',
            next: 'Next',
            results: (shown, total) => `Showing ${shown} of ${total} artworks`,
            pageStatus: (p, total) => `Page ${p} of ${total}`,
        },
    };

    const escapeHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    // Global image error fallback (handles dynamically rendered cards too)
    document.addEventListener('error', (event) => {
        const img = event.target;
        if (img instanceof HTMLImageElement && img.dataset.fallbackApplied !== '1') {
            img.dataset.fallbackApplied = '1';
            img.src = fallbackSrc;
        }
    }, true);

    // Delegated non-blocking contact click telemetry (WhatsApp / Email)
    document.addEventListener('click', (event) => {
        const anchor = event.target instanceof Element ? event.target.closest('a[data-track-contact="1"]') : null;
        if (!anchor) return;

        const designerId = Number(anchor.dataset.designerId || 0);
        const artworkId = Number(anchor.dataset.artworkId || 0);
        const channelType = anchor.dataset.channelType || '';
        const locale = document.documentElement.lang === 'en' ? 'en' : 'ar';

        if (!designerId || (channelType !== 'whatsapp' && channelType !== 'email')) {
            return;
        }

        const payload = JSON.stringify({
            designer_id: designerId,
            artwork_id: artworkId > 0 ? artworkId : null,
            channel_type: channelType,
            locale,
        });

        if (typeof navigator.sendBeacon === 'function') {
            navigator.sendBeacon('/api/v1/contact-clicks', new Blob([payload], { type: 'application/json' }));
        } else {
            fetch('/api/v1/contact-clicks', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: payload,
                keepalive: true,
            }).catch(() => {});
        }
    });

    // Progressive AJAX Catalog + Skeleton Loading + Seamless RTL/LTR Switch
    const root = document.querySelector('[data-artlink-catalog-root="1"]');
    const feedRegion = document.querySelector('[data-artlink-feed-region="1"]');
    const categoryBar = document.querySelector('[data-artlink-categories="1"]');
    const summaryEl = document.querySelector('[data-artlink-results-summary="1"]');
    const searchForm = document.querySelector('[data-artlink-search-form="1"]');
    const langSwitch = document.querySelector('[data-artlink-lang-switch="1"]');
    const networkBanner = document.querySelector('[data-artlink-network-banner="1"]');

    const setNetworkBanner = (mode) => {
        if (!networkBanner) return;
        const lang = document.documentElement.lang === 'en' ? 'en' : 'ar';
        const dict = UI_STRINGS[lang] || UI_STRINGS.ar;

        if (!mode) {
            networkBanner.hidden = true;
            networkBanner.textContent = '';
            networkBanner.classList.remove('is-error');
            return;
        }

        networkBanner.hidden = false;
        networkBanner.classList.toggle('is-error', mode === 'error');
        networkBanner.textContent = mode === 'offline' ? dict.network_offline : dict.network_degraded;
    };

    window.addEventListener('offline', () => setNetworkBanner('offline'));
    window.addEventListener('online', () => setNetworkBanner(null));
    if (navigator.onLine === false) {
        setNetworkBanner('offline');
    }

    if (!root || !feedRegion || typeof fetch !== 'function') {
        return;
    }

    const state = {
        lang: root.dataset.locale === 'en' ? 'en' : 'ar',
        categoryId: root.dataset.categoryId || '',
        designerId: root.dataset.designerId || '',
        sort: root.dataset.sort === 'featured' ? 'featured' : 'latest',
        q: searchForm ? (searchForm.querySelector('input[name="q"]')?.value || '') : '',
        page: Number(root.dataset.page || 1),
    };

    let activeController = null;
    let retryTimerId = null;
    const prefetchCache = new Map();
    let prefetchObserver = null;

    const canPrefetch = () => {
        if (navigator.onLine === false) return false;
        const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        if (conn) {
            if (conn.saveData === true) return false;
            if (conn.effectiveType === '2g' || conn.effectiveType === 'slow-2g') return false;
        }
        return true;
    };

    const buildCatalogParams = (overridePage = null) => {
        const params = new URLSearchParams();
        params.set('lang', state.lang);
        params.set('sort', state.sort);
        params.set('page', String(overridePage ?? state.page));
        if (state.categoryId) params.set('category_id', state.categoryId);
        if (state.designerId) params.set('designer_id', state.designerId);
        if (state.q) params.set('q', state.q);
        return params;
    };

    const scheduleNextPagePrefetch = (meta) => {
        if (prefetchObserver) {
            prefetchObserver.disconnect();
            prefetchObserver = null;
        }
        if (!canPrefetch() || !meta || !meta.has_next || typeof IntersectionObserver !== 'function') {
            return;
        }

        const nextPage = Number(meta.page || 1) + 1;
        const params = buildCatalogParams(nextPage);
        const url = `/api/v1/artworks?${params.toString()}`;
        if (prefetchCache.has(url)) {
            return;
        }

        const sentinel = feedRegion.querySelector('.pagination-bar') || feedRegion.lastElementChild;
        if (!sentinel) return;

        prefetchObserver = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                prefetchObserver?.disconnect();
                prefetchObserver = null;
                if (!canPrefetch() || prefetchCache.has(url)) return;

                fetch(url, { headers: { Accept: 'application/json' }, priority: 'low' })
                    .then((res) => (res.ok ? res.json() : null))
                    .then((data) => {
                        if (data) {
                            // Cap in-memory prefetch cache to 4 entries
                            if (prefetchCache.size >= 4) {
                                const firstKey = prefetchCache.keys().next().value;
                                prefetchCache.delete(firstKey);
                            }
                            prefetchCache.set(url, data);
                        }
                    })
                    .catch(() => {});
            }
        }, { rootMargin: '250px' });

        prefetchObserver.observe(sentinel);
    };

    const readStateFromUrl = () => {
        const params = new URLSearchParams(window.location.search);
        state.lang = params.get('lang') === 'en' ? 'en' : (params.get('lang') === 'ar' ? 'ar' : state.lang);
        state.categoryId = params.get('category_id') || '';
        state.designerId = params.get('designer_id') || '';
        state.sort = params.get('sort') === 'featured' ? 'featured' : 'latest';
        state.q = (params.get('q') || '').trim();
        state.page = Math.max(1, Number(params.get('page') || 1));

        const input = searchForm?.querySelector('input[name="q"]');
        if (input) input.value = state.q;
    };

    const renderSkeletons = (count = 6) => {
        const cards = Array.from({ length: count }, () => `
            <div class="skeleton-card" aria-hidden="true">
                <div class="skeleton-media"></div>
                <div class="skeleton-body">
                    <div class="skeleton-line is-sm"></div>
                    <div class="skeleton-line is-title"></div>
                    <div class="skeleton-line is-full"></div>
                    <div class="skeleton-line is-btn-row"></div>
                </div>
            </div>
        `).join('');
        feedRegion.innerHTML = `<div class="artwork-grid" aria-busy="true">${cards}</div>`;
    };

    const applyLocaleChrome = (lang) => {
        const dict = UI_STRINGS[lang] || UI_STRINGS.ar;
        const alt = lang === 'ar' ? 'en' : 'ar';

        document.documentElement.lang = lang;
        document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
        document.cookie = `artlink_lang=${lang}; path=/; max-age=15552000; samesite=lax`;

        document.querySelectorAll('[data-i18n-key]').forEach((el) => {
            const key = el.getAttribute('data-i18n-key');
            if (key && typeof dict[key] === 'string') {
                el.textContent = dict[key];
            }
        });

        const searchInput = searchForm?.querySelector('input[name="q"]');
        if (searchInput) {
            searchInput.placeholder = dict.search_placeholder;
            searchInput.setAttribute('aria-label', dict.search_placeholder);
        }

        if (langSwitch) {
            langSwitch.textContent = dict.switch_language;
            langSwitch.dataset.nextLang = alt;
            langSwitch.setAttribute('hreflang', alt);
        }
    };

    const renderCategories = (categories) => {
        if (!categoryBar) return;
        const dict = UI_STRINGS[state.lang] || UI_STRINGS.ar;
        const allActive = state.categoryId === '' ? 'is-active' : '';
        let html = `<a class="category-pill ${allActive}" data-artlink-category="" href="/?lang=${state.lang}">${escapeHtml(dict.all_categories)}</a>`;
        categories.forEach((cat) => {
            const active = String(cat.id) === String(state.categoryId) ? 'is-active' : '';
            html += `<a class="category-pill ${active}" data-artlink-category="${cat.id}" href="/?category_id=${cat.id}&lang=${state.lang}">${escapeHtml(cat.name)}</a>`;
        });
        categoryBar.innerHTML = html;
    };

    const renderArtworks = (payload) => {
        const dict = UI_STRINGS[state.lang] || UI_STRINGS.ar;
        const items = Array.isArray(payload.data) ? payload.data : [];
        const meta = payload.meta || { page: 1, total_items: items.length, total_pages: 1 };

        if (summaryEl) {
            summaryEl.textContent = dict.results(items.length, meta.total_items ?? items.length);
        }

        if (items.length === 0) {
            feedRegion.innerHTML = `
                <div class="empty-state">
                    <h2>${escapeHtml(dict.empty_title)}</h2>
                    <p>${escapeHtml(dict.empty_subtitle)}</p>
                    <a class="btn btn-navy" data-artlink-clear="1" href="/?lang=${state.lang}">${escapeHtml(dict.clear_filters)}</a>
                </div>
            `;
            return;
        }

        const cardsHtml = items.map((art, idx) => {
            const imgPriorityAttrs = idx < 2
                ? 'loading="eager" fetchpriority="high"'
                : 'loading="lazy"';
            const featuredHtml = art.is_featured
                ? `<span class="badge-featured">${escapeHtml(dict.featured_badge)}</span>`
                : '';
            const catHtml = art.category
                ? `<a class="category-tag" data-artlink-category="${art.category.id}" href="/?category_id=${art.category.id}&lang=${state.lang}">${escapeHtml(art.category.name)}</a>`
                : '';
            const summaryHtml = art.summary ? `<p class="artwork-summary">${escapeHtml(art.summary)}</p>` : '';
            const designerHtml = art.designer
                ? `<div class="designer-mini"><a class="designer-mini-link" href="/designers/${escapeHtml(art.designer.slug)}?lang=${state.lang}"><span class="designer-name">${escapeHtml(art.designer.display_name)}</span>${art.designer.is_verified ? '<span class="verified-dot">&#10003;</span>' : ''}</a></div>`
                : '';
            const linksHtml = Array.isArray(art.contact_links) && art.contact_links.length > 0
                ? `<div class="card-contact-actions">${art.contact_links.map((link) => `
                    <a class="btn btn-sm ${link.channel === 'whatsapp' ? 'btn-whatsapp' : 'btn-email'}"
                       href="${escapeHtml(link.url)}"
                       data-track-contact="1"
                       data-designer-id="${art.designer_id}"
                       data-artwork-id="${art.id}"
                       data-channel-type="${escapeHtml(link.channel)}"
                       ${link.external ? 'target="_blank" rel="noopener noreferrer"' : ''}>
                       ${escapeHtml(link.label)}
                    </a>`).join('')}</div>`
                : '';

            const srcsetAttr = art.thumbnail_srcset
                ? `srcset="${escapeHtml(art.thumbnail_srcset)}" sizes="${escapeHtml(art.thumbnail_sizes || '')}"`
                : '';

            return `
                <article class="artwork-card">
                    <a class="artwork-thumb-link" href="/artworks/${escapeHtml(art.slug)}?lang=${state.lang}">
                        <img class="artwork-thumb" src="${escapeHtml(art.thumbnail_image || art.cover_image)}" ${srcsetAttr} alt="${escapeHtml(art.title)}" width="640" height="400" ${imgPriorityAttrs} decoding="async">
                        ${featuredHtml}
                    </a>
                    <div class="artwork-card-body">
                        <div class="artwork-meta-row">
                            ${catHtml}
                            <time class="publish-date">${escapeHtml(String(art.created_at || '').slice(0, 10))}</time>
                        </div>
                        <h2 class="artwork-title"><a href="/artworks/${escapeHtml(art.slug)}?lang=${state.lang}">${escapeHtml(art.title)}</a></h2>
                        ${summaryHtml}
                        ${designerHtml}
                        ${linksHtml}
                    </div>
                </article>
            `;
        }).join('');

        let pagerHtml = '';
        if ((meta.total_pages || 1) > 1) {
            const prevBtn = meta.has_previous
                ? `<a class="btn btn-outline" data-artlink-page="${meta.page - 1}" href="#">${escapeHtml(dict.prev)}</a>`
                : `<span class="btn btn-outline is-disabled" aria-disabled="true">${escapeHtml(dict.prev)}</span>`;
            const nextBtn = meta.has_next
                ? `<a class="btn btn-outline" data-artlink-page="${meta.page + 1}" href="#">${escapeHtml(dict.next)}</a>`
                : `<span class="btn btn-outline is-disabled" aria-disabled="true">${escapeHtml(dict.next)}</span>`;
            pagerHtml = `<nav class="pagination-bar" aria-label="Pagination">${prevBtn}<span class="pagination-info">${escapeHtml(dict.pageStatus(meta.page, meta.total_pages))}</span>${nextBtn}</nav>`;
        }

        feedRegion.innerHTML = `<div class="artwork-grid">${cardsHtml}</div>${pagerHtml}`;
        scheduleNextPagePrefetch(meta);
    };

    const renderApiError = (statusCode = 0, retryAfterSeconds = 0) => {
        const dict = UI_STRINGS[state.lang] || UI_STRINGS.ar;
        const isRateLimited = statusCode === 429;
        const subtitle = isRateLimited ? dict.api_rate_limit_subtitle : dict.api_error_subtitle;
        const cooldown = isRateLimited ? Math.max(2, Math.min(60, retryAfterSeconds || 5)) : 0;

        setNetworkBanner(navigator.onLine === false ? 'offline' : (isRateLimited ? null : 'error'));

        feedRegion.innerHTML = `
            <div class="api-error-state" role="alert">
                <h2>${escapeHtml(dict.api_error_title)}</h2>
                <p>${escapeHtml(subtitle)}</p>
                <div class="error-actions">
                    <button type="button" class="btn btn-coral" data-artlink-retry="1" ${cooldown > 0 ? 'disabled' : ''}>
                        ${escapeHtml(cooldown > 0 ? dict.retryIn(cooldown) : dict.retry)}
                    </button>
                    <a class="btn btn-outline" data-artlink-clear="1" href="/?lang=${state.lang}">${escapeHtml(dict.clear_filters)}</a>
                </div>
            </div>
        `;

        if (retryTimerId) {
            clearInterval(retryTimerId);
            retryTimerId = null;
        }

        if (cooldown > 0) {
            let remaining = cooldown;
            const btn = feedRegion.querySelector('[data-artlink-retry="1"]');
            retryTimerId = window.setInterval(() => {
                remaining -= 1;
                if (!btn) {
                    clearInterval(retryTimerId);
                    retryTimerId = null;
                    return;
                }
                if (remaining <= 0) {
                    clearInterval(retryTimerId);
                    retryTimerId = null;
                    btn.disabled = false;
                    btn.textContent = dict.retry;
                } else {
                    btn.textContent = dict.retryIn(remaining);
                }
            }, 1000);
        }
    };

    const syncUrl = () => {
        const params = new URLSearchParams();
        params.set('lang', state.lang);
        if (state.categoryId) params.set('category_id', state.categoryId);
        if (state.designerId) params.set('designer_id', state.designerId);
        if (state.sort && state.sort !== 'latest') params.set('sort', state.sort);
        if (state.q) params.set('q', state.q);
        if (state.page > 1) params.set('page', String(state.page));
        window.history.pushState({ ...state }, '', '/?' + params.toString());
    };

    const loadCatalog = async ({ refreshCategories = false, pushHistory = true } = {}) => {
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();
        renderSkeletons(6);

        const params = buildCatalogParams();
        const artworksUrl = `/api/v1/artworks?${params.toString()}`;

        // Serve instant prefetched next page when available and categories don't need refresh
        if (!refreshCategories && prefetchCache.has(artworksUrl)) {
            const cachedPayload = prefetchCache.get(artworksUrl);
            prefetchCache.delete(artworksUrl);
            setNetworkBanner(null);
            renderArtworks(cachedPayload);
            if (pushHistory) syncUrl();
            return;
        }

        try {
            const fetchJson = async (url) => {
                const res = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: activeController.signal,
                });
                if (!res.ok) {
                    const err = new Error(`HTTP ${res.status}`);
                    err.status = res.status;
                    err.retryAfter = Number(res.headers.get('Retry-After') || 0);
                    throw err;
                }
                return res.json();
            };

            const tasks = [fetchJson(artworksUrl)];
            if (refreshCategories) {
                prefetchCache.clear();
                tasks.push(fetchJson(`/api/v1/categories?lang=${state.lang}`));
            }

            const [artworksPayload, categoriesPayload] = await Promise.all(tasks);
            setNetworkBanner(null);

            if (refreshCategories && categoriesPayload?.data) {
                renderCategories(categoriesPayload.data);
            }
            renderArtworks(artworksPayload);

            document.querySelectorAll('[data-artlink-sort]').forEach((el) => {
                el.classList.toggle('is-active', el.getAttribute('data-artlink-sort') === state.sort);
            });
            document.querySelectorAll('[data-artlink-category]').forEach((el) => {
                el.classList.toggle('is-active', (el.getAttribute('data-artlink-category') || '') === String(state.categoryId));
            });

            if (pushHistory) {
                syncUrl();
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            renderApiError(err?.status || 0, err?.retryAfter || 0);
        }
    };

    // Preserve search/filter/sort/language across browser Back/Forward navigation
    window.addEventListener('popstate', () => {
        const prevLang = state.lang;
        readStateFromUrl();
        applyLocaleChrome(state.lang);
        loadCatalog({ refreshCategories: prevLang !== state.lang, pushHistory: false });
    });

    // Intercept search submit
    searchForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        state.q = (searchForm.querySelector('input[name="q"]')?.value || '').trim();
        state.page = 1;
        loadCatalog();
    });

    // Intercept category, sort, pagination, and clear-filter clicks
    document.addEventListener('click', (e) => {
        const target = e.target instanceof Element ? e.target : null;
        if (!target) return;

        const catLink = target.closest('[data-artlink-category]');
        if (catLink) {
            e.preventDefault();
            state.categoryId = catLink.getAttribute('data-artlink-category') || '';
            state.page = 1;
            loadCatalog();
            return;
        }

        const sortLink = target.closest('[data-artlink-sort]');
        if (sortLink) {
            e.preventDefault();
            state.sort = sortLink.getAttribute('data-artlink-sort') === 'featured' ? 'featured' : 'latest';
            state.page = 1;
            loadCatalog();
            return;
        }

        const pageLink = target.closest('[data-artlink-page]');
        if (pageLink) {
            e.preventDefault();
            state.page = Math.max(1, Number(pageLink.getAttribute('data-artlink-page') || 1));
            loadCatalog();
            return;
        }

        const clearLink = target.closest('[data-artlink-clear="1"]');
        if (clearLink) {
            e.preventDefault();
            state.categoryId = '';
            state.designerId = '';
            state.q = '';
            state.sort = 'latest';
            state.page = 1;
            const input = searchForm?.querySelector('input[name="q"]');
            if (input) input.value = '';
            loadCatalog();
            return;
        }

        const retryBtn = target.closest('[data-artlink-retry="1"]');
        if (retryBtn) {
            e.preventDefault();
            loadCatalog();
            return;
        }

        const switchEl = target.closest('[data-artlink-lang-switch="1"]');
        if (switchEl) {
            e.preventDefault();
            state.lang = state.lang === 'ar' ? 'en' : 'ar';
            applyLocaleChrome(state.lang);
            loadCatalog({ refreshCategories: true });
        }
    });
});
