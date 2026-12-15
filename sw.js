const SHELL_CACHE = 'doto-shell-v5';
const PAGES_CACHE = 'doto-pages-v5';
const ASSETS_CACHE = 'doto-assets-v5';
let lastPrewarmAt = 0;

const CORE_SHELL_URLS = [
    './manifest.webmanifest',
    './offline.html',
    './assets/icon.svg',
    './assets/icon-192.png',
    './assets/icon-512.png',
    './assets/pwa-offline.js',
];

const PREWARM_ROUTES = [
    './index.php',
    './todos.php',
    './habits.php',
    './plan-tomorrow.php',
    './projects.php',
    './goals.php',
    './ideas.php',
    './readings.php',
    './learning.php',
    './analytics.php',
    './contacts.php',
    './ledger.php',
    './finance.php',
    './vault.php',
    './journal.php',
    './academics.php',
    './maintenance.php',
    './profile.php',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(SHELL_CACHE).then((cache) => {
            return Promise.allSettled(
                CORE_SHELL_URLS.map((url) => cache.add(url).catch(() => null))
            );
        }).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    const keep = new Set([SHELL_CACHE, PAGES_CACHE, ASSETS_CACHE]);
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(keys.filter((k) => !keep.has(k)).map((k) => caches.delete(k)))
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('message', (event) => {
    if (!event.data) return;
    if (event.data.type === 'PREWARM_PAGES') {
        event.waitUntil(prewarmPages());
    }
});

async function prewarmPages() {
    const now = Date.now();
    if (now - lastPrewarmAt < 60000) {
        return;
    }
    lastPrewarmAt = now;

    const cache = await caches.open(PAGES_CACHE);
    for (const url of PREWARM_ROUTES) {
        try {
            const res = await fetch(url, { credentials: 'same-origin' });
            if (res.ok && !res.redirected && !res.url.includes('login.php')) {
                await cache.put(url, res.clone());
            } else if (res.redirected || res.url.includes('login.php')) {
                break;
            }
        } catch (e) {
            // Ignore offline errors during prewarm
        }
        await new Promise((r) => setTimeout(r, 150));
    }
}

async function fetchWithTimeout(request, timeoutMs = 4000) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    try {
        return await fetch(request, { signal: controller.signal });
    } finally {
        clearTimeout(timer);
    }
}

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);

    // Never cache action endpoints, APK downloads, OAuth/backup routes, MCP API, push cron, logout, or install
    if (
        url.origin === self.location.origin &&
        (url.pathname.endsWith('/actions.php') ||
         url.pathname.endsWith('/backups.php') ||
         url.pathname.endsWith('/mcp.php') ||
         url.pathname.endsWith('/notify-cron.php') ||
         url.pathname.endsWith('/oauth.php') ||
         url.pathname.includes('/oauth/') ||
         url.pathname.includes('/.well-known/') ||
         url.pathname.endsWith('/logout.php') ||
         url.pathname.endsWith('/install.php') ||
         url.pathname.endsWith('/download-apk') ||
         url.pathname.endsWith('/doto.apk') ||
         url.pathname.endsWith('.apk') ||
         url.pathname.includes('/assets/downloads/'))
    ) {
        return;
    }

    // External static assets (Tailwind CDN, Lucide, Google Fonts) + local assets/uploads: Stale-While-Revalidate
    const isStaticAsset =
        url.pathname.includes('/assets/') ||
        url.pathname.includes('/uploads/') ||
        url.pathname.endsWith('.webmanifest') ||
        url.hostname.includes('cdn.tailwindcss.com') ||
        url.hostname.includes('unpkg.com') ||
        url.hostname.includes('fonts.googleapis.com') ||
        url.hostname.includes('fonts.gstatic.com');

    if (isStaticAsset) {
        event.respondWith(
            caches.open(ASSETS_CACHE).then(async (cache) => {
                const cached = await cache.match(req);
                const networkPromise = fetch(req)
                    .then((res) => {
                        if (res && (res.ok || res.type === 'opaque')) {
                            cache.put(req, res.clone()).catch(() => {});
                        }
                        return res;
                    })
                    .catch(() => null);

                return cached || (await networkPromise) || Response.error();
            })
        );
        return;
    }

    // Same-origin PHP pages & navigations: Network-First with fast timeout + Cache Fallback
    if (url.origin === self.location.origin) {
        event.respondWith(
            (async () => {
                const cache = await caches.open(PAGES_CACHE);
                try {
                    const networkRes = await fetchWithTimeout(req, 4500);
                    if (
                        networkRes &&
                        networkRes.ok &&
                        !networkRes.redirected &&
                        !networkRes.url.includes('login.php')
                    ) {
                        cache.put(req, networkRes.clone()).catch(() => {});
                    }
                    return networkRes;
                } catch (err) {
                    const exactMatch = await cache.match(req);
                    if (exactMatch) return exactMatch;

                    const pathOnlyMatch = await cache.match(url.pathname);
                    if (pathOnlyMatch) return pathOnlyMatch;

                    if (url.pathname === '/' || url.pathname.endsWith('/')) {
                        const indexMatch = await cache.match('./index.php');
                        if (indexMatch) return indexMatch;
                    }

                    const offlineFallback = await caches.match('./offline.html');
                    return offlineFallback || new Response('Offline', { status: 503 });
                }
            })()
        );
    }
});

// Background Web Push delivery for Mobile & Laptop (works even when app tabs are closed)
self.addEventListener('push', (event) => {
    let data = { title: 'DOTO Reminder', body: 'You have pending focus items.', url: './index.php', tag: 'doto-reminder' };
    if (event.data) {
        try {
            const parsed = event.data.json();
            if (parsed && typeof parsed === 'object') {
                data = { ...data, ...parsed };
            }
        } catch (e) {
            const text = event.data.text();
            if (text) data.body = text;
        }
    }

    const title = data.title || 'DOTO Reminder';
    const options = {
        body: data.body || '',
        icon: './assets/icon-192.png',
        badge: './assets/icon-192.png',
        tag: data.tag || 'doto-reminder',
        renotify: true,
        data: {
            url: data.url || './index.php',
            notif_id: data.notif_id || null,
            todo_id: data.todo_id || null,
        },
        actions: [
            { action: 'open', title: 'Open DOTO' },
        ],
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetRel = (event.notification.data && event.notification.data.url) ? event.notification.data.url : './index.php';
    const targetUrl = new URL(targetRel, self.registration.scope).href;

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
            for (const client of windowClients) {
                if (client.url.startsWith(self.registration.scope) && 'focus' in client) {
                    return client.focus().then((focused) => {
                        if (focused && 'navigate' in focused) {
                            return focused.navigate(targetUrl).catch(() => focused);
                        }
                        return focused;
                    });
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        })
    );
});
