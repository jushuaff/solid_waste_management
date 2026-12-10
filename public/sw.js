/* LINIS service worker (NFR-02 / TC-10).
 * - Pre-caches the static app shell (CSS, JS, icons, offline page).
 * - Pages: network-first. Only the dashboard and the pickup-inspection form are
 *   kept for offline use, and that copy is cleared whenever the login page is
 *   shown (sign-out / expired session), so another user never sees it.
 * - Never intercepts POST/PUT/DELETE: offline pickups are queued by
 *   /assets/offline-inspections.js and sent with a client UUID instead.
 */
const VERSION = 'v4';
const STATIC_CACHE = 'linis-static-' + VERSION;
const PAGE_CACHE = 'linis-pages-' + VERSION;
const OFFLINE_URL = '/offline.html';
const APP_SHELL = [
  OFFLINE_URL,
  '/manifest.json',
  '/assets/app.css',
  '/assets/pwa.js',
  '/assets/offline-inspections.js',
  '/assets/password-toggle.js',
  '/assets/incident-evidence.js',
  '/fonts/instrument-sans-normal-latin.woff2',
  '/fonts/instrument-sans-normal-latin-ext.woff2',
  '/icons/logo.svg',
  '/icons/icon-192.png',
  '/icons/icon-512.png',
];
const OFFLINE_PAGES = ['/dashboard', '/linis/inspections/create'];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(APP_SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('linis-') && ![STATIC_CACHE, PAGE_CACHE].includes(k)).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('message', (event) => {
  if (event.data === 'linis:clear-pages') event.waitUntil(caches.delete(PAGE_CACHE));
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (request.mode === 'navigate') {
    event.respondWith(networkFirstPage(request, url));
    return;
  }
  if (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/icons/') || url.pathname.startsWith('/fonts/') || url.pathname === '/manifest.json') {
    event.respondWith(staleWhileRevalidate(request));
  }
});

async function networkFirstPage(request, url) {
  const keep = OFFLINE_PAGES.includes(url.pathname) && url.search === '';
  try {
    const response = await fetch(request);
    // A redirect (e.g. to /login) means the page was not served for a signed-in user: do not keep it.
    if (keep && response.ok && !response.redirected) {
      const cache = await caches.open(PAGE_CACHE);
      await cache.put(url.pathname, response.clone());
    }
    return response;
  } catch (error) {
    if (keep) {
      const cached = await caches.match(url.pathname, { cacheName: PAGE_CACHE });
      if (cached) return cached;
    }
    return (await caches.match(OFFLINE_URL)) || Response.error();
  }
}

async function staleWhileRevalidate(request) {
  const cache = await caches.open(STATIC_CACHE);
  const cached = await cache.match(request, { ignoreSearch: true });
  const network = fetch(request).then((response) => {
    if (response.ok) cache.put(request, response.clone());
    return response;
  }).catch(() => cached);
  return cached || network;
}
