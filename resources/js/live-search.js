// Keep the search form mounted: only the table and pagination are replaced.
export function setupLiveSearch(form) {
    const results = document.getElementById(form.dataset.liveSearch);
    const search = form.querySelector('[name="search"]');
    const status = form.querySelector('[data-search-status]');
    if (!results || !search || !status) return;

    let timer;
    let controller;
    let version = 0;
    let composing = false;

    function syncChoices() {
        form.querySelectorAll('[data-live-choice]').forEach((button) => {
            const field = form.querySelector(`input[name="${button.dataset.liveChoice}"]`);
            const active = field?.value === button.value;
            const activeClasses = button.dataset.liveActiveClass.split(' ');
            const inactiveClasses = button.dataset.liveInactiveClass.split(' ');
            button.classList.remove(...activeClasses, ...inactiveClasses);
            button.classList.add(...(active ? activeClasses : inactiveClasses));
            button.setAttribute('aria-pressed', String(active));
        });
    }

    function invalidate() {
        clearTimeout(timer);
        controller?.abort();
        return ++version;
    }

    function urlFor(page = null) {
        const url = new URL(form.action, window.location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        if (page) url.searchParams.set('page', page);
        return url;
    }

    async function load(url, requestVersion) {
        const request = new AbortController();
        controller = request;
        results.setAttribute('aria-busy', 'true');
        status.textContent = 'Mencari...';
        try {
            const response = await fetch(url, {
                signal: request.signal,
                headers: { Accept: 'text/html', 'X-Live-Search': '1' },
            });
            if (requestVersion !== version) return;
            if (response.redirected) {
                window.location.assign(response.url);
                return;
            }
            if (!response.ok || response.headers.get('X-Live-Search') !== '1') {
                throw new Error('Search request failed');
            }
            const html = await response.text();
            if (requestVersion !== version) return;
            results.innerHTML = html;
            results.querySelectorAll('[data-live-meta]').forEach((source) => {
                document.querySelectorAll('[data-live-display]').forEach((target) => {
                    if (target.dataset.liveDisplay === source.dataset.liveMeta) target.textContent = source.textContent;
                });
            });
            window.history.replaceState(window.history.state, '', url);
            status.textContent = 'Hasil diperbarui.';
        } catch (error) {
            if (requestVersion !== version || error.name === 'AbortError') return;
            status.textContent = 'Pencarian gagal. Hasil sebelumnya tetap ditampilkan. Tekan Enter atau klik Cari untuk mencoba lagi.';
        } finally {
            if (requestVersion === version) results.setAttribute('aria-busy', 'false');
        }
    }

    function schedule(immediate = false, page = null) {
        const requestVersion = invalidate();
        results.setAttribute('aria-busy', 'true');
        status.textContent = 'Mencari...';
        if (composing) return;
        const url = urlFor(page);
        if (immediate) load(url, requestVersion);
        else timer = setTimeout(() => load(url, requestVersion), 500);
    }

    search.addEventListener('compositionstart', () => {
        composing = true;
        invalidate();
    });
    search.addEventListener('compositionend', () => {
        composing = false;
        schedule();
    });
    search.addEventListener('input', () => schedule());
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        schedule(true);
    });
    form.addEventListener('change', (event) => {
        if (event.target.tagName === 'SELECT' || ['date', 'month', 'hidden'].includes(event.target.type)) schedule(true);
    });
    form.addEventListener('click', (event) => {
        const button = event.target.closest('[data-live-choice]');
        if (!button) return;
        const field = form.querySelector(`input[name="${button.dataset.liveChoice}"]`);
        if (!field) return;
        event.preventDefault();
        field.value = button.value;
        syncChoices();
        schedule(true);
    });
    results.addEventListener('click', (event) => {
        const link = event.target.closest('[data-live-pagination] a[href]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href);
        if (url.origin !== window.location.origin || url.pathname !== new URL(form.action).pathname) return;
        event.preventDefault();
        schedule(true, url.searchParams.get('page'));
    });
    window.addEventListener('popstate', () => {
        const url = new URL(window.location.href);
        if (url.pathname !== new URL(form.action).pathname) return;
        for (const control of form.elements) {
            if (control.name && control.tagName !== 'BUTTON') control.value = url.searchParams.get(control.name) ?? (control.name === 'per_page' ? '10' : control.defaultValue ?? '');
        }
        syncChoices();
        load(url, invalidate());
    });
}

export function initLiveSearch() {
    document.querySelectorAll('form[data-live-search]').forEach(setupLiveSearch);
}
