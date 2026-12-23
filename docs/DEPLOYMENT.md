# Deployment, Backup, and Release Runbook

## 1. Environment Configuration
Ensure all required production variables are set before booting:
- `APP_ENV=production`, `APP_DEBUG=false`, `DEMO_MODE=false`, `APP_KEY` (32-byte base64), `APP_URL` (HTTPS origin)
- `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT=5432`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (PostgreSQL 17 with `pgvector` extension enabled)
- `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis`, `REDIS_HOST`, `REDIS_PASSWORD`
- `MAIL_MAILER=smtp` (or SES/Postmark/Resend in production)
- Optional runtime secrets (also manageable via encrypted runtime settings): `GEMINI_API_KEY`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, OAuth client IDs/secrets.
- `MALWARE_SCAN_DRIVER=clamav`, `CLAMAV_HOST`, `CLAMAV_PORT` (set by `compose.prod.yaml`). Uploads stay inaccessible while the scanner is down. With `none`, uploads get integrity and type checks but no malware scan.
- `TRUSTED_PROXIES` for the TLS proxy. The production image serves HTTP on port 8000 with FrankenPHP.

## 2. One-Time Setup
On the server, install Docker with the Compose plugin, create the deploy directory (default `/opt/vibekit`) and put the production `.env` in it with `DB_HOST=db` and `REDIS_HOST=redis`. If the GHCR package is private, run `docker login ghcr.io` there with a read-only token.

In GitHub, create the `staging` and `production` environments, add required reviewers to `production`, and set these secrets on each:

| Secret | Value |
|---|---|
| `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY` | SSH target and private key |
| `DEPLOY_KNOWN_HOSTS` | Output of `ssh-keyscan <host>`, after checking the fingerprint against the server's console |
| `DEPLOY_PATH` | Optional deploy directory |

## 3. Deploy
Run the **Deploy** workflow with `action=deploy`. Production is only accepted from `main`. The workflow runs the full CI suite, builds an image tagged with the commit SHA, copies `compose.prod.yaml` and `bin/remote-deploy` to the server, and then:

1. Backs up PostgreSQL to `backups/` (the last 10 are kept). Copy these off the server as well.
2. Runs migrations.
3. Replaces the web, worker and scheduler containers, waits until they are healthy and runs `./bin/release-smoke`.
4. If that fails, restores the previous image and fails the workflow. Migrations are not reverted, so keep them backward compatible.

## 4. Rollback & Restore
Run the **Deploy** workflow with `action=rollback` and `image_tag` set to an earlier commit SHA. The running image is recorded in `.deployed-image` on the server.

To also restore the database, which discards everything written since the backup:
```bash
export VIBEKIT_IMAGE="$(cat .deployed-image)"
docker compose -f compose.prod.yaml stop web worker scheduler
docker compose -f compose.prod.yaml exec -T db sh -c 'pg_restore --clean --if-exists --no-owner -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < backups/<file>.dump
docker compose -f compose.prod.yaml up -d --wait web worker scheduler
```

## 5. Security Support
- Report vulnerabilities privately as described in [SECURITY.md](../SECURITY.md).
- Rotate `APP_KEY`, OAuth secrets, and webhook signing secrets immediately if exposure is suspected.
