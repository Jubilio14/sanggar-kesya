/* Online-first PWA. Never cache authenticated pages, API data, or transactions. */
const CACHE = "kesya-offline-v2";
const FALLBACK = "/offline.html";
self.addEventListener("install", (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(FALLBACK)));
});
self.addEventListener("activate", (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter(
                            (key) =>
                                key.startsWith("kesya-offline-") &&
                                key !== CACHE,
                        )
                        .map((key) => caches.delete(key)),
                ),
            ),
    );
});
self.addEventListener("fetch", (event) => {
    const request = event.request;
    if (
        request.method !== "GET" ||
        request.mode !== "navigate" ||
        new URL(request.url).origin !== self.location.origin
    )
        return;
    event.respondWith(
        fetch(request, { cache: "no-store" }).catch(
            async () =>
                (await caches.match(FALLBACK, { cacheName: CACHE })) ||
                Response.error(),
        ),
    );
});
