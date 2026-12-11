# LINIS — MongoDB Atlas + Vercel Container Deployment (December 2026)

**Status:** Deployment scaffold prepared; PHP container builds and end-to-end tests remain unverified. Do not use real resident or payment records until production acceptance checks pass.

## Included
- Dockerfile.vercel and Caddyfile.vercel: deploy the existing Laravel 13/Blade/PHP 8.4 application with FrankenPHP (official Vercel Container runtime, not the old community PHP runtime).
- MongoDB cache and distributed locks support. For Vercel set SESSION_DRIVER=mongodb and SESSION_CONNECTION=mongodb.
- Optional private S3-compatible object storage for the existing local disk alias by setting PRIVATE_STORAGE_DRIVER=s3.
- Authorized image, QR and receipt responses use filesystem streaming so S3 paths work.
- Secret-protected GET /internal/scheduler endpoint for running Laravel scheduled commands. No cron service is enabled automatically.
- .env.vercel.example lists environment variables with placeholders only.

## Set up the online MongoDB Atlas database
1. Visit https://cloud.mongodb.com, sign in and create a project named LINIS.
2. Select Database / Build a Database. Choose Free (M0) for a fictional development pilot if offered. Choose a nearby region such as Singapore if offered.
3. In Security > Database Access, create a dedicated password database user (example: linis_app). Generate a strong random password. Grant readWrite access to solid_waste_management only, not atlasAdmin.
4. In Security > Network Access, add your current public IP for local development. For production, use a static egress IP and allowlist it. Vercel's ordinary dynamic egress may require 0.0.0.0/0, which is NOT recommended for real resident and financial information. If temporarily used for a fictional pilot, require strong credentials, TLS, minimal database permissions, and monitor access.
5. In the cluster, click Connect > Drivers and select PHP or the driver connection-string option.
6. Copy the entire mongodb+srv URI and replace the placeholder with your URL-encoded database user's password. Special characters like @, #, %, / or ? must be percent-encoded.
7. LINIS expects MONGODB_URI and MONGODB_DATABASE (set solid_waste_management). Do not use DB_URI in place of MONGODB_URI without changing config/database.php.
8. Install Composer dependencies locally and confirm the PHP mongodb extension. Create a local .env with the Atlas URI and a valid APP_KEY, never commit it.
9. Use php artisan migrate --force, then php artisan db:seed --class=DatabaseSeeder --force. Before seeding set INITIAL_ADMIN_EMAIL, INITIAL_ADMIN_PASSWORD (at least 12 unique characters), and SWM_DEMO_SEED=false. DO NOT use DemoDataSeeder online.
10. Verify in Atlas Browse Collections that migrations, users, roles, waste_categories, etc. appear. Test local login using only a dedicated pilot account.
11. Feature tests in this repo DROP the separate *_testing database. Never run them against production data. Create a separate Atlas testing project/database if running tests on Atlas.

Official Atlas setup: https://www.mongodb.com/docs/atlas/tutorial/deploy-free-tier-cluster/
Official connection guide: https://www.mongodb.com/docs/atlas/connect-to-database-deployment/

## Vercel environment settings
In Vercel Project > Settings > Environment Variables use the values from .env.vercel.example. Key values:
- APP_ENV=production, APP_DEBUG=false, APP_URL=https://YOUR-PROJECT.vercel.app, APP_TIMEZONE=Asia/Manila
- APP_KEY: generate once locally with php artisan key:generate --show. Keep it unchanged across deployments.
- DB_CONNECTION=mongodb, MONGODB_URI=your Atlas SRV connection, MONGODB_DATABASE=solid_waste_management, MONGODB_TRANSACTIONS=true (Atlas replica set).
- SESSION_DRIVER=mongodb, SESSION_CONNECTION=mongodb, SESSION_ENCRYPT=true, SESSION_SECURE_COOKIE=true
- CACHE_STORE=mongodb, QUEUE_CONNECTION=sync, LOG_CHANNEL=stderr, VIEW_COMPILED_PATH=/tmp/linis-views.
- PRIVATE_STORAGE_DRIVER=s3, AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION, AWS_BUCKET. For Cloudflare R2 or S3-compatible providers also configure AWS_ENDPOINT; use a private bucket and least-privilege credentials.
- SMTP credentials and verified MAIL_FROM_ADDRESS for password reset.
- CRON_SECRET: random at least 32 characters; never show in URLs or client code.
- SWM_DEMO_SEED=false.

Private incident attachments, inspection photos, payment receipts and bank/e-wallet QR assets must be stored in a **private** object bucket, not ephemeral container storage. The entrypoint refuses Vercel deployment when the remote session/cache/private-storage settings are not configured.

## Deploy LINIS with Vercel Container
1. Install Docker Desktop, Node.js, Composer and the Vercel CLI (npm install -g vercel).
2. Pull the latest GitHub code. The repo currently has no composer.lock: run composer update on your machine, then commit the generated composer.lock to pin dependencies. Verify php -m includes mongodb.
3. Optionally build locally: docker build -f Dockerfile.vercel -t linis-vercel .
4. In https://vercel.com/new import jushuaff/solid_waste_management. Framework Preset: **Container**; root directory: ./.
5. In Project > Settings > Environment Variables set all required secrets and values (separate Atlas databases and private buckets for Preview vs Production).
6. Deploy; browse /up (Laravel health), /login, and a role-authorized dashboard.
7. Check runtime logs for database IP allowlist, invalid credentials, TLS, extension errors, failed file writes, and PHP errors.
8. Test roles: superadmin, admin, coordinator, crew, eco-aide, resident; create/edit records, multiple incident attachments, payment receipts, private downloads, and login persistence after restarts.
9. To update later, push to GitHub and let Vercel redeploy; do not regenerate APP_KEY.

Vercel guide: https://vercel.com/kb/guide/deploy-php-on-vercel-with-docker

## Important request-size limitation — NOT YET FIXED
The LINIS incident form allows 10 photos / 10 MiB combined and 3 videos / 15 MiB combined. Vercel Functions normally have a 4.5 MB request-body limit. Its higher 20 MiB beta explicitly mentions Node.js/Python/Bun and should not be assumed to cover the PHP Container runtime. Even with private S3 storage, uploading *through* PHP still crosses that request limit and may generate an HTTP 413 error.
**Before production**, implement browser-to-private-bucket signed uploads, server-side completion/size/MIME/authorization checks and private streaming or tokenized downloads; or change UI and server limits together. The new S3 disk solves persistence, not function body limits.

Reference: https://vercel.com/docs/functions/limitations

## Scheduler and notifications — requires a plan or external service
The app's Laravel schedule runs alerts hourly and garbage-fee reminders daily.
A secure endpoint GET /internal/scheduler calls php artisan schedule:run only when Authorization: Bearer <CRON_SECRET> is valid. Missing or weak secrets are rejected. For a minute-capable Vercel plan, create a vercel.json with framework=container and one cron entry using path=/internal/scheduler and schedule=* * * * *. Vercel sends CRON_SECRET as a bearer token when configured. Keep APP_TIMEZONE=Asia/Manila.
Vercel Hobby is limited to daily cron executions, so it cannot run the existing hourly job accurately. Use Pro, a separate secure minute scheduler, or a persistent Laravel host. Do not enable a publicly accessible unprotected scheduler.

## Must complete before live/production use
- [ ] Generate and commit composer.lock and confirm Docker build succeeds.
- [ ] Connect Atlas using limited DB user and restricted network access.
- [ ] Run migration and initial safe seeding against the correct database.
- [ ] Verify MongoDB sessions, cache locks, CSRF, email and role permissions.
- [ ] Verify private S3 file upload/preview/download/delete; existing historical files need migration from local storage.
- [ ] Fix uploads larger than Vercel request limit.
- [ ] Configure and test scheduled alerts/reminders.
- [ ] Verify backups/restoration, audit, data retention, PDF outputs and privacy requirements.

**Operational advice:** For an immediate full-feature deployment with 15 MiB video uploads and scheduled PHP commands, a conventional PHP Docker/VPS host with MongoDB Atlas is simpler until signed direct uploads and serverless scheduling are tested. Vercel Container is currently suitable as a carefully controlled staging pilot, not a completed production certification.
