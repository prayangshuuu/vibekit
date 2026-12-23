# Guide for coding agents

vibekit is a Laravel 12 + Inertia 3 + React 19 SaaS boilerplate with a Filament 5 admin panel at `/admin` and a versioned JSON API at `/api/v1`. Read this before changing code.

## Commands

| Task | Command |
|---|---|
| Set up and start everything (Docker) | `./bin/setup` |
| Start without Docker | `composer run dev` |
| Every check CI runs, except E2E | `./bin/ci` |
| One PHP test | `./vendor/bin/phpunit --filter SupportTicketsTest` |
| Frontend tests | `npm test` |
| Browser tests | `npm run build && npm run test:e2e` |
| Fix formatting | `./vendor/bin/pint && npm run format` |
| Static analysis | `./vendor/bin/phpstan analyse --memory-limit=1G && npm run types` |

PHPUnit uses in-memory SQLite and the E2E suite a throwaway SQLite file, so neither touches development data.

## Where things go

| Path | Contents |
|---|---|
| `app/Services` | Business logic: writes, transactions, audit events, notifications |
| `app/Http/Controllers/Api/V1` | Thin JSON controllers; validation is in `app/Http/Requests` |
| `app/Filament` | Admin panel pages, resources and widgets |
| `app/Policies` | Authorization |
| `app/Jobs` | Queued work |
| `app/Enums/Module.php` | Features that admins can switch off at runtime |
| `resources/js/pages` | Inertia pages, in lowercase folders |
| `resources/js/components` | Shared React components; `ui/` holds shadcn/ui |
| `resources/js/hooks`, `resources/js/lib` | Hooks, API client, formatting, routes |
| `tests/Feature`, `resources/js/__tests__`, `e2e` | PHPUnit, Vitest and Playwright tests |

## Rules

- Put writes in a service, so that web, API and admin share the same authorization, audit and transaction behaviour.
- Throw `App\Support\Api\ApiException` for expected API failures. Keep the error format described in `docs/API_SPEC.md`.
- After changing the v1 API, run `npm run api:types`. Never edit `resources/js/types/api.d.ts` by hand.
- Reuse the existing components, such as `form-field`, `submit-button` and `confirm-dialog`, before adding new ones.
- Keep TypeScript strict and PHPStan at level 8. Do not silence errors to make a check pass.
- Add a new migration instead of editing an existing one, and keep it backward compatible: a rollback does not revert migrations.
- Add tests for new behaviour.
- Never commit secrets. Add new environment variables to `.env.example` without real values.
- Never run `migrate:fresh`, `db:wipe` or another destructive command on a database that is not disposable.

## Branches

- `main` targets PostgreSQL 17 with pgvector.
- `mysql` is the MariaDB variant for shared hosting. Merge `main` into `mysql`, never the other way round.

## More

[Product](docs/PRD.md) · [API](docs/API_SPEC.md) · [Schema](docs/SCHEMA_SPEC.md) · [Decisions](docs/ADR/README.md) · [Deployment](docs/DEPLOYMENT.md)
