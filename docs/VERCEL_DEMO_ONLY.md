# Vercel demo-only configuration for LINIS

This mode is **for fictional academic demonstrations only**. Do not use real residents, transactions, receipts, identities, or household records. The database still lives in MongoDB Atlas, but **all uploaded media are temporary** and may be lost on restart/redeployment or on another Vercel instance.

## Change the Vercel environment variables

Navigate to the Vercel project's **Settings > Environment Variables**. Add each entry separately, applying it to the actual environment you deploy to (Production if the public `*.vercel.app` domain points to that deployment). To edit, open the existing variable's **... > Edit** menu.

Use:

```dotenv
APP_NAME=LINIS
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR-ACTUAL-PROJECT.vercel.app
APP_KEY=base64:YOUR_REAL_LARAVEL_KEY
DB_CONNECTION=mongodb
MONGODB_URI=mongodb+srv://USER:PERCENT_ENCODED_PASSWORD@CLUSTER.mongodb.net/
MONGODB_DATABASE=solid_waste_management
MONGODB_TRANSACTIONS=true
SESSION_DRIVER=mongodb
SESSION_CONNECTION=mongodb
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SESSION_LIFETIME=120
CACHE_STORE=mongodb
QUEUE_CONNECTION=sync
LOG_CHANNEL=stderr
LOG_LEVEL=warning
VIEW_COMPILED_PATH=/tmp/linis-views
MAIL_MAILER=array
LINIS_DEMO_HOSTING=true
PRIVATE_STORAGE_DRIVER=ephemeral
LINIS_STRICT_SERVERLESS=1
SWM_DEMO_SEED=false
```

Keep the database and APP_KEY secret in Vercel settings; never commit real values or post screenshots showing them.

You do **not** need AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_BUCKET, AWS_ENDPOINT or SMTP settings in this demo mode.

**Important distinctions:**

- `VIEW_COMPILED_PATH=/tmp/linis-views` is already correct for Vercel. It instructs Laravel to write generated Blade PHP views in writable temporary storage. Keep this value for the Vercel container; it is not a local Windows directory.
- `MAIL_MAILER=array` discards messages rather than sending or logging password-reset links. Password-reset emails cannot be received until SMTP is configured. If you deliberately want local development mail output, `log` is supported, but on a public demo it exposes reset links to anyone who can inspect deployment logs.
- `LINIS_DEMO_HOSTING=true` plus `PRIVATE_STORAGE_DRIVER=ephemeral` is an explicit opt-in to temporary storage under `/tmp/linis-demo-private`. Files can disappear and must never be treated as persistent proof of payment or incident evidence.
- `SWM_DEMO_SEED=false` remains required for public hosting. The known fictional 17 demo accounts and default passwords must not be enabled publicly. Seed safe roles/reference data and create separate unique-password test users.
- This is a **runtime/storage accommodation**, not a fix for the Docker MongoDB extension build failure. The revised Dockerfile must also build successfully.
- Vercel request-size limits still apply, so keep any manually uploaded fictional files small. Large multi-file reports may fail before Laravel sees the request.

After adding/editing variables **redeploy** the latest main branch. Environment variable edits do not modify earlier deployments. If the build succeeds but the site is unavailable, inspect Vercel Runtime Logs for startup guard messages or an Atlas connection error. If the build itself fails, look for the first compiler error in the Build Logs.

Official Vercel environment settings: https://vercel.com/docs/environment-variables/managing-environment-variables

## Database initialization

The Vercel Docker build does not automatically migrate/seed MongoDB. From your local Laravel project, connect to the **dedicated fictional demo Atlas database** and run:

```powershell
php artisan migrate --force
php artisan db:seed --class=DatabaseSeeder --force
```

Before seeding, set a strong unique `INITIAL_ADMIN_PASSWORD` of 12+ characters and `SWM_DEMO_SEED=false`. Keep these real credentials out of source control. Do not run the feature test suite against this database: the tests drop their dedicated *_testing database.

Rotate any administrator password pasted into a conversation or screenshot. The initial password environment variable only seeds a new account; changing it later does not update an already-created user.
