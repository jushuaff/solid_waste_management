# LINIS Vercel unstyled login / missing CSS

## Symptom

The LINIS login HTML renders against its inline green background, but text, inputs, buttons, cards and typography appear like unstyled HTML.

The stylesheet exists in the source at `public/assets/app.css` and the login view requests it using `asset('assets/app.css')`. FrankenPHP's `php_server` serves assets from `/app/public`. The most likely deployment-specific failure is an **HTTP asset URL emitted inside an HTTPS page**, because Laravel did not know TLS was terminated by Vercel.

## Source fix

- `bootstrap/app.php`: when Vercel sets `VERCEL=1`, trust only the proxy's forwarded protocol header, **not** forwarded Host values.
- `AppServiceProvider`: when running production and `APP_URL` starts with `https://`, generate HTTPS URLs even if the proxy omits its protocol header.
- No CSS rules or HTML theme were modified.
- Local HTTP development is unaffected when `APP_ENV=local`.

## Check the deployment

1. Set `APP_URL=https://linis-ecru.vercel.app`, `APP_ENV=production`, and `APP_DEBUG=false` as separate **Production** variables in Vercel; remove accidental backslashes/Markdown escaping.
2. Deploy the newest merged main commit; if Vercel offers "Redeploy without build cache", use it.
3. Hard-refresh the login page (Ctrl+Shift+R), or test in an incognito window with service workers disabled.
4. Directly open: https://linis-ecru.vercel.app/assets/app.css . It should display text beginning with `/* Instrument Sans` and return HTTP 200 with Content-Type `text/css`.
5. In browser DevTools (F12), go to **Network**, enable "Disable cache", filter "CSS", reload, and inspect the `app.css` request URL, status and response MIME.
6. If you see `http://linis-ecru.vercel.app/assets/app.css` or a "Mixed Content" warning in Console, ensure the HTTPS code fix is deployed and the Production `APP_URL` is correct.
7. If the asset is **404**, inspect the Caddy static root `/app/public` in the built image and the Vercel routing preset. If **500**, inspect Vercel runtime logs for that exact URL. If **200** but `text/html`, requests are being rewritten through Laravel rather than served as CSS.

**Important:** A successful request for `/login` confirms the PHP app responds. It does **not** confirm CSS and JS static assets are served. This source fix has not yet been verified against a live container.
