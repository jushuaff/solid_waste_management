# Production acceptance checklist

**For Vercel / MongoDB Atlas:** Follow [the dedicated setup and outstanding blockers](VERCEL_ATLAS_SETUP.md). This checklist still applies.

- [ ] Use MongoDB Atlas with a dedicated, least-privilege database user and a restricted network access list.
- [ ] Generate and commit composer.lock; build and smoke-test Dockerfile.vercel.
- [ ] Set SESSION_DRIVER=mongodb and CACHE_STORE=mongodb; verify sessions and distributed locks.
- [ ] Set PRIVATE_STORAGE_DRIVER=s3 with a private bucket; migrate old local evidence and verify access-controlled streaming.
- [ ] Test Vercel function request/response payload limits and implement direct browser-to-private-bucket uploads for large media.
- [ ] Configure a secret-protected minute-capable scheduler (or external persistent scheduler).
- [ ] Ensure APP_DEBUG=false, APP_KEY stable, HTTPS secure sessions, mail provider and stderr logs.

- [ ] Clone to a non-production environment and run `composer install` (record lockfile).
- [ ] Confirm PHP 8.3+, MongoDB extension, driver and Laravel package versions.
- [ ] Back up any existing `solid_waste_management.users` data before migration.
- [ ] Inspect legacy user documents, roles, password hashes, and duplicate emails.
- [ ] Run `php artisan migrate`, `php artisan db:seed`, `php artisan route:list`.
- [ ] Verify account registration, login throttling, logout/session rotation, inactive-account denial.
- [ ] Test reset token expiry, one-time use, mail delivery and anti-enumeration responses.
- [ ] Verify each CRUD form and forbidden cross-role operations.
- [ ] Test publication of two or more schedules in one zone with different times/categories.
- [ ] Test designated point / meet-the-truck / curbside, and one-date schedule exceptions.
- [ ] Verify report ownership and crew assignment protections with two test users.
- [ ] Verify each report transition and history record, including rejected and closed cases.
- [ ] Print schedule, case details and filtered aggregate summary.
- [ ] Test private evidence access: non-owner must not be able to download.
- [ ] Migrate MongoDB to a replica set/Atlas; enable transaction mode.
- [ ] Conduct permission, CSRF, upload and IDOR review; run accessibility tests.
- [ ] Configure HTTPS, verified SMTP, PHP-FPM permissions, backup, and monitoring.
- [ ] Review collection policy and Data Privacy Act compliance with the adopting barangay.
- [ ] Run performance/load tests, recovery drill, and obtain signoff before actual resident data.
