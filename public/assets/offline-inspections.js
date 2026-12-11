/* LINIS offline pickup logging (NFR-01 / TC-09).
 *
 * - The "Record pickup inspection" form gets a client-generated UUID per entry.
 * - Offline (or when the request cannot reach the server) the entry is queued in
 *   localStorage, per signed-in user, and a "Saved offline, will sync" message
 *   and pending count are shown.
 * - When the connection returns (online event, page load, every 30 s while
 *   entries are pending, or "Sync now") queued entries are POSTed one by one.
 *   An entry is removed from the queue only after the server confirms it
 *   ("created" or "duplicate"). The server keeps client_uuid unique, so retries,
 *   double reconnects or two open tabs can never create a second record.
 *
 * LIMITATION: photos are not stored offline (text fields only). Add the photo
 * later by editing the synced inspection.
 */
(function () {
  'use strict';
  var meta = function (name) { var m = document.querySelector('meta[name="' + name + '"]'); return m ? m.content : ''; };
  var userId = meta('linis-user');
  var storeUrl = meta('linis-inspection-store');
  var tokenUrl = meta('linis-sync-token');
  if (!userId || !storeUrl || !window.localStorage) return;

  var KEY = 'linis.offlineInspections.v1:' + userId;
  var syncing = false;
  var lastProblem = '';

  function uuid() {
    if (window.crypto && crypto.randomUUID) {
      try { return crypto.randomUUID(); } catch (e) { /* insecure context: fall through */ }
    }
    var b = new Uint8Array(16);
    crypto.getRandomValues(b);
    b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
    var h = Array.prototype.map.call(b, function (x) { return (x + 0x100).toString(16).slice(1); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }
  function localNow() {
    var d = new Date(), p = function (n) { return String(n).padStart(2, '0'); };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
  }
  function load() { try { return JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { return []; } }
  function save(list) { localStorage.setItem(KEY, JSON.stringify(list)); render(); }
  function pending() { return load().filter(function (e) { return !e.error; }); }

  /* ---------- pending-count banner (every page) ---------- */
  function banner() {
    var el = document.getElementById('linis-offline-status');
    if (!el) {
      el = document.createElement('div');
      el.id = 'linis-offline-status';
      el.className = 'offline-status';
      el.setAttribute('role', 'status');
      el.setAttribute('aria-live', 'polite');
      var page = document.querySelector('.page') || document.body;
      page.insertBefore(el, page.firstChild);
    }
    return el;
  }
  function render() {
    var all = load(), waiting = all.filter(function (e) { return !e.error; }), failed = all.filter(function (e) { return e.error; });
    var el = banner();
    if (!all.length) { el.hidden = true; el.innerHTML = ''; return; }
    el.hidden = false;
    var html = '<strong>' + waiting.length + ' pickup inspection' + (waiting.length === 1 ? '' : 's') + ' saved offline</strong> · ' +
      (navigator.onLine ? (syncing ? 'syncing…' : 'will sync automatically') : 'will sync when you are back online') +
      (lastProblem ? ' <span class="offline-problem">' + escapeHtml(lastProblem) + '</span>' : '') +
      ' <button type="button" class="btn small outline" data-linis-sync>Sync now</button>';
    if (failed.length) {
      html += '<div class="offline-failed"><strong>' + failed.length + ' entr' + (failed.length === 1 ? 'y' : 'ies') + ' could not be accepted:</strong><ul>' +
        failed.map(function (e) {
          return '<li>' + escapeHtml(e.label || e.fields.inspected_at) + ' — ' + escapeHtml(e.error) +
            ' <button type="button" class="btn small outline" data-linis-discard="' + e.client_uuid + '">Discard</button></li>';
        }).join('') + '</ul></div>';
    }
    el.innerHTML = html;
  }
  function escapeHtml(s) { return String(s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-linis-sync]')) { lastProblem = ''; sync(); }
    var d = e.target.closest('[data-linis-discard]');
    if (d && confirm('Discard this offline entry? It was not saved on the server.')) {
      var id = d.getAttribute('data-linis-discard');
      save(load().filter(function (x) { return x.client_uuid !== id; }));
    }
  });

  /* ---------- sync ---------- */
  async function freshToken() {
    var r = await fetch(tokenUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
    if (r.status === 401 || r.status === 403) throw { auth: true };
    if (!r.ok) throw new Error('token ' + r.status);
    return (await r.json()).token;
  }
  function body(entry, token) {
    var fd = new FormData();
    fd.append('_token', token);
    Object.keys(entry.fields).forEach(function (k) { if (entry.fields[k] !== null && entry.fields[k] !== undefined) fd.append(k, entry.fields[k]); });
    fd.append('client_uuid', entry.client_uuid);
    return fd;
  }
  function settle(id, error) {
    var list = load();
    if (error) list.forEach(function (x) { if (x.client_uuid === id) x.error = error; });
    else list = list.filter(function (x) { return x.client_uuid !== id; });
    save(list);
  }
  async function runSync() {
    if (syncing || !navigator.onLine || !pending().length) { render(); return; }
    syncing = true; render();
    try {
      var token = await freshToken();
      var queue = pending();
      for (var i = 0; i < queue.length; i++) {
        var entry = queue[i];
        var res = await fetch(storeUrl, {
          method: 'POST', body: body(entry, token), credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (res.status === 200 || res.status === 201) { settle(entry.client_uuid, null); continue; }
        if (res.status === 419 && !entry.retriedToken) { entry.retriedToken = true; token = await freshToken(); i--; continue; }
        if (res.status === 419) throw { auth: true };
        if (res.status === 401) throw { auth: true };
        if (res.status === 422 || res.status === 403) {
          var j = {}; try { j = await res.json(); } catch (e) { /* ignore */ }
          var msg = j.errors ? Object.values(j.errors).flat().join(' ') : (j.message || 'Rejected by the server.');
          settle(entry.client_uuid, msg);
          continue;
        }
        throw new Error('Server responded ' + res.status); // keep queued, retry later
      }
      lastProblem = '';
    } catch (err) {
      lastProblem = err && err.auth ? 'Sign in again to finish syncing.' : (navigator.onLine ? 'Server not reachable; retrying.' : '');
    } finally {
      syncing = false; render();
    }
  }
  function sync() {
    // One sync at a time across tabs when supported; the server is idempotent regardless.
    if (navigator.locks && navigator.locks.request) return navigator.locks.request('linis-offline-sync', runSync);
    return runSync();
  }

  window.addEventListener('online', function () { lastProblem = ''; sync(); });
  window.addEventListener('offline', render);
  setInterval(function () { if (pending().length) sync(); }, 30000);

  /* ---------- the pickup inspection form ---------- */
  function setupForm(form) {
    var uuidInput = form.querySelector('input[name="client_uuid"]');
    var at = form.querySelector('[name="inspected_at"]');
    var msg = form.querySelector('[data-offline-message]');
    var fresh = function () { uuidInput.value = uuid(); };
    fresh();
    // The page may come from the offline cache: stamp the current time, not the cached one.
    if (at && at.hasAttribute('data-default-now')) at.value = localNow();

    function show(text, kind) {
      if (!msg) return;
      msg.hidden = false; msg.className = 'alert ' + (kind || 'good'); msg.innerHTML = text;
    }
    function fields(submitter) {
      var out = {};
      new FormData(form).forEach(function (v, k) {
        if (k === '_token' || k === 'client_uuid' || k === 'photo' || k === '_method') return;
        if (typeof v === 'string') out[k] = v;
      });
      if (submitter && submitter.name) out[submitter.name] = submitter.value;
      return out;
    }
    function resetForNext(quick) {
      var note = form.querySelector('[name="note"]'); if (note) note.value = '';
      var photo = form.querySelector('[name="photo"]'); if (photo) photo.value = '';
      if (at) at.value = localNow();
      fresh();
    }
    function queue(submitter) {
      var f = fields(submitter);
      var photo = form.querySelector('[name="photo"]');
      var hadPhoto = photo && photo.files && photo.files.length;
      var seg = f.quick_segregated !== undefined ? f.quick_segregated : f.segregated;
      var list = load();
      list.push({ client_uuid: uuidInput.value, fields: f, queued_at: new Date().toISOString(),
        label: (f.inspected_at || '').replace('T', ' ') + ' · ' + (seg === '1' ? 'Segregated' : 'Not segregated') });
      save(list);
      show('<strong>Saved offline, will sync.</strong> ' + pending().length + ' pending on this device.' +
        (hadPhoto ? ' The photo was not saved offline; add it later by editing the synced record.' : ''), 'good');
      resetForNext();
    }

    form.addEventListener('submit', async function (e) {
      var submitter = e.submitter || null;
      if (submitter && submitter.name === 'quick_segregated' && at) at.value = localNow();
      var photo = form.querySelector('[name="photo"]');
      var hasPhoto = photo && photo.files && photo.files.length;
      // Online with a photo: normal upload (the UUID still makes a double submit harmless).
      if (navigator.onLine && hasPhoto) return;
      e.preventDefault();
      if (!navigator.onLine) { queue(submitter); return; }
      var quick = submitter && submitter.name === 'quick_segregated';
      var fd = new FormData(form);
      if (submitter && submitter.name) fd.append(submitter.name, submitter.value);
      form.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
      try {
        var res = await fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-LINIS-Flash': quick ? '0' : '1' } });
        if (res.status === 200 || res.status === 201) {
          var j = await res.json();
          if (quick) { show('<strong>✓ ' + escapeHtml(j.message) + '</strong> Ready for the next pickup.', 'good'); resetForNext(true); }
          else window.location.href = j.redirect;
          return;
        }
        if (res.status === 422) {
          var v = await res.json();
          var errs = v.errors ? Object.values(v.errors).flat() : [v.message];
          show('<strong>Please correct the following:</strong><ul>' + errs.map(function (x) { return '<li>' + escapeHtml(x) + '</li>'; }).join('') + '</ul>', 'bad');
          return;
        }
        if (res.status === 419 || res.status === 401) { queue(submitter); sync(); return; }
        throw new Error('Server responded ' + res.status);
      } catch (err) {
        // The request never reached the server (or it failed): keep it safely on the device.
        queue(submitter);
      } finally {
        form.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('form[data-offline-inspection]');
    if (form) setupForm(form);
    render();
    if (navigator.onLine && pending().length) sync();
  });

  // Exposed for automated tests (TC-09).
  window.LINISOffline = { queue: load, sync: sync, key: KEY };
}());
