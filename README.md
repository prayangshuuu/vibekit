# vibekit

Production-ready Laravel 12 boilerplate with account security, administration, a versioned API, and optional Gemini integration.

**Stack** · PHP 8.4, Laravel 12, PostgreSQL 17 (pgvector), Redis, Inertia.js, React 19, TypeScript, Tailwind CSS, shadcn/ui, Filament, Sanctum, and OpenAPI.

**Quick start** · With Docker Compose installed, run `./bin/setup` from the repository root. It boots the `web`, `worker`, `scheduler`, `db` (`pgvector/pgvector:pg17`), `redis`, and loopback `mailpit` services, installs dependencies, runs migrations and idempotent seeders, and prints the local URLs:

- App: `http://127.0.0.1:8000`
- Admin panel: `http://127.0.0.1:8000/admin` (bootstrap initial admin via `php artisan vibekit:provision-admin`; panel access locks until TOTP enrollment)
- Mail inbox (Mailpit): `http://127.0.0.1:8025`
- API docs (OpenAPI 3.1): `http://127.0.0.1:8000/docs/api` (`v1.json` at `/docs/api/v1.json`)
- Local CI suite: `./bin/ci` (includes `php artisan openapi:validate`)
- Coverage: `./bin/ci` checks it when the PCOV extension is installed, as it is on GitHub
- Browser tests: `npm run build && npm run test:e2e` (needs Google Chrome; uses its own throwaway SQLite database)

## Documentation

- [Product requirements](docs/PRD.md)
- [REST API specification](docs/API_SPEC.md)
- [Database schema](docs/SCHEMA_SPEC.md)
- [Architecture decisions](docs/ADR/README.md)
- [Deployment & release runbook](docs/DEPLOYMENT.md), including backups and monitoring (`./bin/release-smoke`)
