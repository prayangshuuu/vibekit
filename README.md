<p align="center">
  <a href="https://github.com/prayangshuuu/vibekit">
    <img src="public/logo.svg" alt="vibekit" width="168">
  </a>
</p>

<h3 align="center">vibekit</h3>

<p align="center">
  Production-ready Laravel boilerplate built for fast vibecoding.
  <br>
  <a href="docs/PRD.md">Documentation</a>
  ·
  <a href="docs/DEPLOYMENT.md">Deployment</a>
  ·
  <a href="docs/API_SPEC.md">API specification</a>
  ·
  <a href="docs/SCHEMA_SPEC.md">Schema</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.4-343434?style=flat-square&logo=php&logoColor=white" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Laravel-12-343434?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/React-19-343434?style=flat-square&logo=react&logoColor=white" alt="React 19">
  <img src="https://img.shields.io/badge/PostgreSQL-17%20%2B%20pgvector-343434?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL 17 + pgvector">
  <img src="https://img.shields.io/badge/Docker-ready-343434?style=flat-square&logo=docker&logoColor=white" alt="Docker ready">
  <img src="https://img.shields.io/badge/tests-PHPUnit%20%2B%20Vitest%20%2B%20Playwright-FF7F50?style=flat-square" alt="PHPUnit, Vitest, and Playwright">
  <img src="https://img.shields.io/badge/PHPStan-level%208-FF7F50?style=flat-square" alt="PHPStan level 8">
  <img src="https://img.shields.io/badge/license-MIT-343434?style=flat-square" alt="MIT license">
</p>

---

## Contents

- [Overview](#overview)
- [Screenshots](#screenshots)
- [Built for vibecoding](#built-for-vibecoding)
- [Core capabilities](#core-capabilities)
- [How it works](#how-it-works)
- [Tech stack](#tech-stack)
- [Quick start](#quick-start)
- [Deployment](#deployment)
- [Documentation](#documentation)
- [Quality gates](#quality-gates)
- [Contributing](#contributing)
- [Author](#author)
- [License](#license)

## Overview

**vibekit** gives you the boring, critical parts of a modern SaaS—account security, administration, a versioned REST API, webhooks, background workers, and optional AI workflows—already wired together and verified by CI.

You clone it, boot the stack with one command, and start shipping product features right away without sacrificing static analysis, test coverage, or production readiness.

| | |
|---|---|
| **Who it's for** | Solo builders, startups, and teams shipping Laravel + React products fast |
| **What it does** | Auth & MFA → Filament admin → Versioned API & webhooks → Optional Gemini AI & support modules |
| **How it's built** | Laravel 12 · Inertia.js v3 + React 19 (strict TypeScript) · PostgreSQL 17 (`pgvector`) · Redis |
| **How it ships** | Docker Compose stack (`web`, `worker`, `scheduler`, `db`, `redis`, `mailpit`) + production compose & release scripts |

## Screenshots

| Dashboard | Admin panel |
|---|---|
| ![User dashboard](docs/images/dashboard.png) | ![Admin panel](docs/images/admin.png) |

## Built for vibecoding

Coding agents work best when a project tells them its rules and checks their work. vibekit does both:

- **Agent instructions:** [AGENTS.md](AGENTS.md) lists the commands, structure and rules. [CLAUDE.md](CLAUDE.md) points Claude Code to the same file.
- **Working features in one command:** `php artisan make:module Project` creates the migration, model, policy, service, API, page and tests.
- **Fast feedback:** `./bin/check` checks only what changed and `./bin/ci` checks everything, so an agent can find and fix its own mistakes.
- **Live project knowledge:** [Laravel Boost](https://github.com/laravel/boost) gives agents your routes, database schema, logs and version-matched docs over MCP.
- **Typed from API to UI:** the frontend's API types are generated from the OpenAPI spec, so a mismatch fails the type check.
- **Written-down decisions:** the [product requirements](docs/PRD.md), [schema](docs/SCHEMA_SPEC.md) and [ADRs](docs/ADR/README.md) give an agent the context behind the code.

Run `./bin/setup`, open the project in your coding agent and describe the feature you want. [Build your first feature](docs/FIRST_FEATURE.md) has a full example and prompts to copy.

## Core capabilities

| Module | What it does |
|---|---|
| **Authentication & MFA** | Email/password, OTP login, OAuth (Socialite), Passkeys (WebAuthn), TOTP 2FA with recovery codes, and Turnstile bot protection |
| **Sudo & Privacy** | In-place sudo re-authentication modal (retains unsaved form state), active session management, GDPR data exports, and account deletion |
| **Admin panel** | Filament 5 (`/admin`) with mandatory TOTP enrollment, user impersonation, runtime module switches, branding controls, and audit trails |
| **Versioned REST API** | `/api/v1` endpoints, scoped Sanctum tokens, HMAC-signed webhook endpoints with delivery logs & retries, and auto-generated OpenAPI 3.1 docs (`/docs/api`) |
| **AI workspace** | Optional Gemini integration with published prompts, idempotency keys (`Idempotency-Key`), daily token budgets, and cached run tracking |
| **Support & Knowledge** | Support ticket threads with replies/closing, FAQ & knowledge base, and announcement banners |
| **Referrals** | Referral links and reward tracking behind a runtime module toggle |
| **Frontend shell** | shadcn/ui (Radix UI) + Tailwind CSS v4, dark/light/system theme persistence, `⌘K` / `Ctrl+K` command palette, notification bell, and error boundaries |

## How it works

### Runtime

```mermaid
flowchart LR
    U[Browser · API client] -->|HTTP / HTTPS| W[Laravel web app<br/>Inertia.js + React 19]
    W --> DB[(PostgreSQL 17<br/>+ pgvector)]
    W --> R[(Redis<br/>cache · queues · locks)]
    Q[Queue workers] --> DB & R
    S[Scheduler] --> DB
    W & Q -->|SMTP| M[Mailpit / Mailer]
    Q -->|HTTPS · HMAC| X[Webhooks · Gemini · OAuth]
```

## Tech stack

| Layer | Technology |
|---|---|
| **Backend** | PHP 8.4, Laravel 12, Fortify, Sanctum, Socialite, Filament 5, Dedoc Scramble (OpenAPI 3.1), Sentry |
| **Frontend** | Inertia.js v3, React 19, TypeScript (strict), Tailwind CSS v4, Radix UI / shadcn/ui, Lucide Icons, Vite 6 |
| **Data & Infra** | PostgreSQL 17 (`pgvector`), Redis, Mailpit, Docker & Docker Compose |
| **Quality & Testing** | PHPUnit, Larastan (PHPStan level 8), Laravel Pint, Vitest, Testing Library, Playwright, ESLint, Prettier |

## Quick start

**With Docker** (recommended):

```bash
git clone https://github.com/prayangshuuu/vibekit.git
cd vibekit
./bin/setup
```

`./bin/setup` creates `.env` (with a generated `APP_KEY`), boots `db`, `redis`, `mailpit`, `web`, `worker`, and `scheduler`, installs Composer and NPM dependencies, builds assets, runs migrations and idempotent seeders, and verifies `pgvector` and Redis.

**Without Docker** (PHP 8.4, Composer, Node >= 22, PostgreSQL 17, Redis):

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
composer run dev       # app server, queue listener, pail logs, and Vite
```

### Local URLs

| Service | URL | Notes |
|---|---|---|
| **App** | `http://127.0.0.1:8000` | Main Inertia + React application |
| **Admin panel** | `http://127.0.0.1:8000/admin` | Provision via `docker compose exec web php artisan vibekit:provision-admin` (locks until TOTP is enrolled) |
| **API docs** | `http://127.0.0.1:8000/docs/api` | OpenAPI 3.1 UI (spec JSON at `/docs/api/v1.json`) |
| **Mail inbox** | `http://127.0.0.1:8025` | Mailpit local email capture |

## Deployment

Production orchestration uses [compose.prod.yaml](compose.prod.yaml), [bin/remote-deploy](bin/remote-deploy), [bin/backup](bin/backup), and [bin/release-smoke](bin/release-smoke), with CI/CD workflows in [.github/workflows](.github/workflows).

Full production runbook: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Documentation

| Area | Documents |
|---|---|
| **Getting started** | [Build your first feature](docs/FIRST_FEATURE.md) |
| **Product** | [Product requirements (PRD)](docs/PRD.md) |
| **API & Data** | [REST API specification](docs/API_SPEC.md) · [Database schema](docs/SCHEMA_SPEC.md) |
| **Architecture** | [Architecture decision records (ADRs)](docs/ADR/README.md) |
| **Operations** | [Deployment & release runbook](docs/DEPLOYMENT.md) |

## Quality gates

Run the full local CI pipeline (Composer validation, Pint, PHPStan level 8, ESLint, Prettier, TypeScript, Vitest coverage, Vite build, OpenAPI validation, and PHPUnit):

```bash
./bin/ci
```

While you work, `./bin/check` checks only the files you changed. Or run individual checks:

```bash
./vendor/bin/pint --test                         # PHP code style
./vendor/bin/phpstan analyse --memory-limit=1G   # PHPStan level 8
./vendor/bin/phpunit                             # PHPUnit suite (coverage enforced in CI with PCOV)
npm run types                                    # TypeScript (tsc --noEmit)
npm run api:types                                # Regenerate the frontend's API types after changing the v1 API
npm run lint:check                               # ESLint
npm run format:check                             # Prettier
npm test                                         # Vitest unit/component tests
npm run build && npm run test:e2e                # Playwright E2E suite (requires Chrome; uses throwaway SQLite)
```

## Contributing

1. Branch from `main`: `feature/<name>`, `fix/<name>`, or `docs/<name>`.
2. Keep `./bin/ci` green and add tests for new behaviour.
3. Open a pull request with a clear summary and screenshots for UI changes.

Security issues: see [SECURITY.md](SECURITY.md) for responsible disclosure.

## Author

<table>
  <tr>
    <td align="center" width="140">
      <a href="https://github.com/prayangshuuu">
        <img src="https://github.com/prayangshuuu.png?size=200" width="96" alt="Prayangshu Biswas Hritwick"><br>
        <strong>Prayangshu Biswas Hritwick</strong>
      </a>
      <br>
      <sub>Creator and lead engineer</sub>
    </td>
    <td>
      Designed and built vibekit: architecture, backend, frontend, and infrastructure.
      <br><br>
      <a href="https://github.com/prayangshuuu"><img src="https://img.shields.io/badge/GitHub-@prayangshuuu-343434?style=flat-square&logo=github&logoColor=white" alt="GitHub @prayangshuuu"></a>
      <a href="https://www.facebook.com/prayangshuuu"><img src="https://img.shields.io/badge/Facebook-@prayangshuuu-343434?style=flat-square&logo=facebook&logoColor=white" alt="Facebook @prayangshuuu"></a>
      <a href="https://www.instagram.com/prayangshuuu"><img src="https://img.shields.io/badge/Instagram-@prayangshuuu-343434?style=flat-square&logo=instagram&logoColor=white" alt="Instagram @prayangshuuu"></a>
      <a href="https://www.youtube.com/@prayangshuuu"><img src="https://img.shields.io/badge/YouTube-@prayangshuuu-343434?style=flat-square&logo=youtube&logoColor=white" alt="YouTube @prayangshuuu"></a>
    </td>
  </tr>
</table>

## License

Open-sourced under the [MIT license](LICENSE).

---

<p align="center">
  <strong>vibekit</strong>: production-ready Laravel boilerplate built for fast vibecoding.
  <br>
  <a href="https://vibekit.prayangshu.com">Website</a>
  ·
  <a href="https://github.com/prayangshuuu/vibekit/issues">Issues</a>
  ·
  <a href="SECURITY.md">Security</a>
  ·
  <a href="LICENSE">MIT license</a>
  <br>
  <sub>Built by <a href="https://github.com/prayangshuuu">Prayangshu Biswas Hritwick</a></sub>
</p>
