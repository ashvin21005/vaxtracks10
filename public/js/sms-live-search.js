(function () {
    // Live search for the SMS Monitoring reminder queue. Results are fetched in the background and only
    // the summary cards, tab links and results table are swapped, so the search box keeps focus and the
    // text being typed. Typing waits 750ms after the last keystroke; Enter and the Search button search
    // at once; the dropdowns search as soon as they change.
    const form = document.querySelector('form[data-live-search]');
    const input = form?.querySelector('[data-live-search-input]');
    const spinner = form?.querySelector('[data-live-search-spinner]');
    if (!form || !input || !window.fetch || !window.DOMParser) return;

    const DEBOUNCE_MS = 750;
    let debounceTimer = null;
    let controller = null;
    let lastUrl = currentUrl();

    function currentUrl() {
        const params = new URLSearchParams();
        new FormData(form).forEach((value, key) => {
            if (String(value).trim() !== '') params.set(key, String(value).trim());
        });
        const query = params.toString();
        return form.action.split('?')[0] + (query ? `?${query}` : '');
    }

    function setBusy(busy) {
        if (spinner) spinner.hidden = !busy;
        form.toggleAttribute('aria-busy', busy);
    }

    async function search() {
        window.clearTimeout(debounceTimer);
        const url = currentUrl();
        if (url === lastUrl) {
            setBusy(false);
            return;
        }

        controller?.abort();
        controller = new AbortController();
        setBusy(true);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');

            document.querySelectorAll('[data-live-region]').forEach((region) => {
                const fresh = page.querySelector(`[data-live-region="${region.dataset.liveRegion}"]`);
                if (fresh) region.innerHTML = fresh.innerHTML;
            });
            lastUrl = url;
            window.history.replaceState(null, '', url);
            window.lucide?.createIcons?.();
            document.dispatchEvent(new CustomEvent('sms:results-updated'));
            setBusy(false);
        } catch (error) {
            if (error.name === 'AbortError') return;
            // Network or server problem: fall back to a normal page load so the search still happens.
            setBusy(false);
            window.location.assign(url);
        }
    }

    input.addEventListener('input', () => {
        window.clearTimeout(debounceTimer);
        setBusy(true);
        debounceTimer = window.setTimeout(search, DEBOUNCE_MS);
    });

    form.querySelectorAll('select').forEach((select) => select.addEventListener('change', search));

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        search();
        input.focus({ preventScroll: true });
    });
})();
