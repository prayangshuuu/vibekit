# Deployment, Backup, and Release Runbook

## 1. Environment Configuration
Ensure all required production variables are set before booting:
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` (32-byte base64), `APP_URL` (HTTPS origin)
- `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT=5432`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (PostgreSQL 17 with `pgvector` extension enabled)
- `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis`, `REDIS_HOST`, `REDIS_PASSWORD`
- `MAIL_MAILER=smtp` (or SES/Postmark/Resend in production)
- Optional runtime secrets (also manageable via encrypted runtime settings): `GEMINI_API_KEY`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, OAuth client IDs/secrets.

## 2. Pre-Deploy Backup
Before running migrations on staging or production, capture a logical snapshot:
```bash
pg_dump --format=custom --no-owner --file="backup-$(date -u +%Y%m%dT%H%M%SZ).dump" "$DATABASE_URL"
```

## 3. Deploy Procedure
1. Build and test immutable artifact in CI (`./bin/ci`).
2. Put app into maintenance mode if running breaking schema changes (or use `php artisan down --retry=60`).
3. Run database migrations: `php artisan migrate --force`.
4. Warm framework caches: `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
5. Restart queue workers (`php artisan queue:restart`) and scheduler.
6. Run release smoke: `./bin/release-smoke`.
7. Exit maintenance mode (`php artisan up`).

## 4. Rollback & Restore
1. Re-deploy previous tested container image tag.
2. If schema rollback is required, restore pre-deploy `pg_dump` snapshot:
   ```bash
   pg_restore --clean --if-exists --no-owner --dbname="$DATABASE_URL" backup-<timestamp>.dump
   ```
3. Restart queue workers (`php artisan queue:restart`) and re-run `./bin/release-smoke`.

## 5. Security Support
- Report security vulnerabilities privately to the repository maintainers.
- Rotate `APP_KEY`, OAuth secrets, and webhook signing secrets immediately if exposure is suspected.
