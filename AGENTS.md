# Guide for coding agents

vibekit is a Laravel 12 + Inertia 3 + React 19 SaaS boilerplate with a Filament 5 admin panel at `/admin` and a versioned JSON API at `/api/v1`. Read this before changing code.

## Commands

| Task | Command |
|---|---|
| Set up and start everything (Docker) | `./bin/setup` |
| Start without Docker | `composer run dev` |
| Create a new feature | `php artisan make:module Project` |
| Check only what you changed | `./bin/check` (`--fix` also formats) |
| Every check CI runs, except E2E | `./bin/ci` |
| One PHP test | `./vendor/bin/phpunit --filter SupportTicketsTest` |
| Frontend tests | `npm test` |
| Browser tests | `npm run build && npm run test:e2e` |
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

## Adding a feature

Start with `php artisan make:module Project`. It creates a working, tested feature that belongs to a user: migration, model, factory, policy, service, requests, v1 API, page and navigation item. Then change the example fields to what you need. [docs/FIRST_FEATURE.md](docs/FIRST_FEATURE.md) shows a full example.

Leave the `// make:module` comments in place: they mark where the command adds code. Modules it creates are always on. To let admins switch one off, follow how `App\Enums\Module` is used for tickets.

After each change run `./bin/check`, and run `./bin/ci` before opening a pull request.

## If the user is not a programmer

They may be a child or have never coded. Answer in their language, in short sentences without technical words, and do the technical work yourself.

- **"Start my app":** run `./bin/setup`, then open the address it prints.
- **"It is broken":** read the logs, reproduce the problem, fix it and check it in the browser. Do not ask for error messages that you can find yourself.
- **"Change ...":** make the change, look at the result and say where to see it. Commit it, so that it can be undone.
- **"Undo that":** use `git revert`, which keeps the history. Never delete data without saying so first.

## Building from prompts

When the user writes `Execute prompt 1 - 20`, read `docs/prompts/MASTER_PROMPT.md` and carry out `docs/prompts/prompt_1.md` to `prompt_20.md` in order, following its *Auto mode* section, which also decides when to run which checks. Skip those that `docs/prompts/PROGRESS.md` marks as `done`. Do not stop or ask between prompts. These files exist only in apps that were planned with the skill below.

## Starting a new app

The `vibekit` skill in `.agents/skills/vibekit` turns this template into the user's own app. It renames everything and deletes the Git history, so use it only when the user asks for it by name.

## Laravel Boost

`.mcp.json` connects agents to [Laravel Boost](https://github.com/laravel/boost), which can read the routes, database schema, logs and documentation for the installed versions. It only runs locally. Use it to look things up instead of guessing.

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
