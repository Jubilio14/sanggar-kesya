/* Authenticated documents must be checked by the server when revisited. */
(() => {
    // A fresh HTML response is authoritative, even for cross-document Back/Forward.
    // Inertia's initial visit otherwise may prefer the previous entry over new server props.
    if (window.history.state && Object.prototype.hasOwnProperty.call(window.history.state, 'page')) {
        window.history.replaceState(null, '');
    }

    let reloading = false;
    const revalidate = () => {
        if (reloading) return;
        reloading = true;
        document.documentElement.style.visibility = 'hidden';
        window.location.reload();
    };

    // Hide the DOM before the browser freezes it; no stale customer data on restore.
    window.addEventListener('pagehide', () => {
        document.documentElement.style.visibility = 'hidden';
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) revalidate();
    });

    // Inertia can restore data from same-document history without a network request.
    // Intercept those entries even if they predate history encryption.
    window.addEventListener('popstate', (event) => {
        if (event.state && Object.prototype.hasOwnProperty.call(event.state, 'page')) {
            event.stopImmediatePropagation();
            revalidate();
        }
    }, { capture: true });
})();
