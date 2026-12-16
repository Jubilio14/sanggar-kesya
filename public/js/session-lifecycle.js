/* A context is a random tab comparison marker, never an authentication token. */
(() => {
    const context = document.querySelector('meta[name="kesya-session-context"]')?.content;
    const endpoint = document.querySelector('meta[name="kesya-session-status"]')?.content;
    if (context === undefined || !endpoint) return;

    const key = 'kesya.session-context.v1';
    let reloading = false;
    let pending = false;
    let retryAt = 0;
    const hide = () => { document.documentElement.style.visibility = 'hidden'; };
    const reload = () => {
        if (reloading) return;
        reloading = true;
        hide();
        window.location.reload();
    };

    // Only publish on a fresh server document. Never publish from a restored page.
    try { window.localStorage.setItem(key, context); } catch { /* polling fallback */ }
    window.addEventListener('storage', (event) => {
        if (event.key === key && event.newValue !== context) reload();
    });

    if (!context) return; // guest page has no private DOM to poll
    if (document.visibilityState !== 'visible') hide();

    const verify = async (hideFirst = false) => {
        if (reloading || document.visibilityState !== 'visible') return;
        if (hideFirst) hide();
        if (pending || Date.now() < retryAt) return;
        pending = true;
        try {
            const response = await window.fetch(endpoint, {
                credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Kesya-Session-Context': context },
                signal: AbortSignal.timeout(15000),
            });
            if (response.status === 429) {
                // Keep private DOM hidden, but do not create a reload storm during throttling.
                hide();
                const seconds = Number(response.headers.get('Retry-After')) || 30;
                retryAt = Date.now() + Math.max(1, seconds) * 1000;
                return;
            }
            if (!response.ok || (await response.json()).context !== context) return reload();
            if (!reloading && document.visibilityState === 'visible') document.documentElement.style.visibility = '';
        } catch {
            // Online-first: do not leave sensitive data visible when validation is unavailable.
            reload();
        } finally { pending = false; }
    };
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') void verify(true);
        else hide();
    });
    window.addEventListener('focus', () => { void verify(true); });
    window.setInterval(() => { void verify(); }, 30000);
})();
