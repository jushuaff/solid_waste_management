/* Registers the LINIS service worker (installable app shell). */
(function () {
  if (!('serviceWorker' in navigator)) return;
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function (error) {
      console.warn('LINIS service worker registration failed', error);
    });
    // On the sign-in pages, drop any signed-in pages kept for offline use.
    if (document.body && document.body.dataset.clearOfflinePages === '1') {
      navigator.serviceWorker.ready.then(function (reg) {
        if (reg.active) reg.active.postMessage('linis:clear-pages');
      });
      if (window.caches) caches.keys().then(function (keys) { keys.filter(function (k) { return k.indexOf('linis-pages-') === 0; }).forEach(function (k) { caches.delete(k); }); });
    }
  });
}());
