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
- [How to vibecode your idea](#how-to-vibecode-your-idea)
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

To add a single feature to vibekit, see [Build your first feature](docs/FIRST_FEATURE.md).

## How to vibecode your idea

If you can describe an idea in one sentence, you can make an app. You do not need to know how to code. It is made for hackathons, beginners and curious kids: you bring the idea, and your coding agent plans, builds and checks the app.

> [!NOTE]
> **Under 18?** Do this together with a parent or another adult. Coding agents have a minimum age and can cost money, so the account should be theirs. Leave out the flags in step 1 that skip permission prompts on a family computer, and never put your real address, school or passwords in your app.

### Before you start

Install these once, from top to bottom:

1. [Docker Desktop](https://www.docker.com/products/docker-desktop/). Open it and leave it open.
2. [Git](https://git-scm.com).
3. One coding agent: [Claude Code](https://claude.com/claude-code), [Codex](https://developers.openai.com/codex) or [Antigravity](https://antigravity.google).
4. Optional: the [GitHub CLI](https://cli.github.com). Sign in once with `gh auth login`, and your app is saved in a private GitHub repository automatically.

You type the commands below into a **terminal**, a window for text commands. On a Mac, press `⌘ Space`, type `Terminal` and press Enter. On Windows, first [install WSL](https://learn.microsoft.com/windows/wsl/install), then open `Ubuntu` from the Start menu and install Git and the agent in there.

### 1. Clone vibekit and open your agent in it

Copy this into the terminal and press Enter:

```bash
git clone https://github.com/prayangshuuu/vibekit.git
cd vibekit
```

**This folder becomes your app and your new repository.** You do not have to rename anything: your agent does it first. The vibekit skill is already in it, so there is nothing else to install.

Then start the agent. These commands let it work without asking for permission at every step:

| Agent | Command |
|---|---|
| Claude Code | `claude --dangerously-skip-permissions` |
| Codex | `codex --yolo` |
| Antigravity | `agy --dangerously-skip-permissions` |

> [!WARNING]
> In this mode the agent runs any command without asking, with access to your files and accounts. Use a virtual machine, or a computer without important data. Without the flag everything below still works, but you have to approve each step.

### 2. Tell it your idea

Copy this and fill it in:

```text
/vibekit
My idea is: an app where neighbours lend each other tools
App name: ToolShare
Repo name: toolshare
Time: 24 hours
```

In Codex, write `$vibekit` instead of `/vibekit`. Use any language, and any idea: small, silly or huge. If you leave out the app name, repo name or time, it asks for them once. It decides everything else itself and writes it down in `docs/PLAN.md`, where you can change it. For a hackathon, also paste the theme and the judging criteria.

You can also paste the address of an empty GitHub repository instead of a repo name.

The time decides how much gets built:

| Time | What you get |
|---|---|
| Up to 3 hours | An MVP: one user journey that works from start to end and looks finished |
| Less than 8 hours | An MVP with one feature people remember |
| 8 hours to 3 days | The main journey, the memorable feature and the most useful extras |
| Up to 2 weeks | All must-have features |
| Longer | A complete first version, ready for real users |

Even a one-hour build is split into small prompts, so there is always something working to show.

### 3. Let it work

You don't have to do anything else. In the same folder and without more questions, your agent:

1. renames the folder from `vibekit` to your repo name, and then the whole project to your app,
2. replaces the vibekit remote with your own private GitHub repository, if you are signed in,
3. makes a plan and permanently deletes every part of vibekit that your app does not need, from the code, the database, the documents and the Git history,
4. writes the documents and many small build prompts,
5. executes all prompts, one after the other, and looks at each part working,
6. runs all tests and quality checks before it delivers.

It watches the clock and cuts the least important features first if time runs short. Keep the computer on and Docker Desktop open. If it is ever interrupted, open your app's folder, start your agent and type one line, with the number of prompts it told you:

```text
Execute prompt 1 - 20
```

It skips what is done.

A link called `vibekit` stays next to your app's folder, because your agent was started there. When your agent is closed, you can delete the link with `rm vibekit`. You need to do that before you clone vibekit again in the same place.

### 4. Show it and change it

At the end you have an app with demo data, a three-minute demo script in `docs/DEMO.md`, and a list of what is still open, such as API keys that only you can add.

To change something, open your agent in the same folder and say it in your own words:

| You say | What happens |
|---|---|
| Start my app | It starts the app and shows you the address |
| Make the buttons green | It changes them and tells you where to look |
| Add a page where my friends can leave comments | It builds and tests the page |
| It is broken | It finds the problem and fixes it |
| Undo that | It brings back the version from before |

> [!TIP]
> Many hackathons have rules about templates and AI tools. Read them before you start, and name vibekit and your agent in your submission if they ask for it.

Good to know: building an app uses a lot of your agent's quota. Your app gets its own Git history with you as the only author, the template's history is saved in a file next to your folder, and nothing is ever pushed to vibekit.

<details>
<summary><strong>Use the skill in every folder</strong> (optional)</summary>

With [Node.js](https://nodejs.org), you can install the skill once and use it without cloning first. In an empty folder, it downloads vibekit itself.

```bash
npx skills add prayangshuuu/vibekit -g
```

An installed skill is used instead of the one in your clone, so keep it up to date with `npx skills update vibekit -g`.

</details>

### Step by step, without the skill

Do the same yourself if you want to decide after each step. Clone the repo, open your agent in it, then send these messages in order.

```bash
git clone https://github.com/prayangshuuu/vibekit.git my-app && cd my-app
```

<details>
<summary><strong>1. Run the project</strong></summary>

```text
Read AGENTS.md. Run this project, fix all configuration problems and tell me how to open it.
```

</details>

<details>
<summary><strong>2. Plan your app</strong></summary>

```text
Help me plan an app: {your idea}
My app name: {your app name}
Time until it must be ready: {for example 24 hours}

I will use this Laravel + PostgreSQL boilerplate. It has full auth (email, OTP, 2FA, passkeys, OAuth), profile management (data export, account deletion, sessions, API tokens, HMAC webhooks), user and admin roles with dashboards and impersonation, support tickets, FAQ, notifications, referrals, encrypted runtime settings, branding, feature flags, audit logs, a REST API with OpenAPI, and Gemini AI with pgvector RAG and guardrails.

List all features my app requires and which existing ones are not necessary. Choose only what can be finished in that time. Make the other decisions yourself and list them in the plan.

Write the plan to docs/PLAN.md. Do not change any code yet.
```

</details>

<details>
<summary><strong>3. Look for missing features</strong> (in a new session)</summary>

```text
You are a senior software engineer. Check docs/PLAN.md. Are we missing any must-have features? Is anything unnecessary? Update the plan.
```

</details>

<details>
<summary><strong>4. Make it yours</strong></summary>

```text
For the app in docs/PLAN.md, follow step 3 of phase 2 and then phase 4 in .agents/skills/vibekit/SKILL.md, then "The first prompts" in .agents/skills/vibekit/references/prompts.md:

- Rename the whole project, including package names, so that vibekit does not show anywhere.
- Make me the only author. Configure Claude and Codex to never add an agent as co-author.
- Delete the previous commits and commit everything again under my name with the current time.
- Permanently delete the features that the plan does not need, before the previous commits are deleted. Follow .agents/skills/vibekit/references/removing.md. No traces may be left.
```

</details>

<details>
<summary><strong>5. Write the build prompts</strong></summary>

```text
Write perfect prompts for a coding agent to build the app in docs/PLAN.md. Follow .agents/skills/vibekit/references/prompts.md. The first prompts described there are already done, so leave them out. Build nothing yet, only write complete, production-ready documents:

1. The PRD, architecture decision records, API spec and schema spec in docs/.
2. docs/prompts/MASTER_PROMPT.md, docs/prompts/PROGRESS.md and the work in chunks: docs/prompts/prompt_1.md, prompt_2.md and so on. After each one, a summary goes into docs/prompt_reports/prompt_report_1.md and so on. Git must ignore both folders and every other file that belongs to coding agents.
3. A short README with a summary and instructions that links to the larger documents.

Rules for the prompts:
- Commit after each finished task, even a small one, in Conventional Commits style (feat: ..., fix: ...). I am the only author. Never add yourself as co-author.
- Split the work into many small prompts, even if there is only one hour.
- With less than 8 hours, build an MVP and run ./bin/ci, the browser tests and GitHub Actions in the last prompt. With more time, also run ./bin/ci before every push.
- Update the documentation after each prompt.
- Never start prompt 2 before prompt 1 is finished.
```

</details>

<details>
<summary><strong>6. Build it</strong></summary>

```text
Execute prompt 1 - 20
```

Use the number of your last prompt. If it is interrupted, send the same line again.

</details>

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

`./bin/setup` creates `.env` (with a generated `APP_KEY`), picks free ports if the usual ones are taken, boots `db`, `redis`, `mailpit`, `web`, `worker`, and `scheduler`, installs Composer and NPM dependencies, builds assets, runs migrations and idempotent seeders, and verifies `pgvector` and Redis.

**Without Docker** (PHP 8.4, Composer, Node >= 22, PostgreSQL 17, Redis):

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
composer run dev       # app server, queue listener, pail logs, and Vite
```

### Local URLs

`./bin/setup` prints the addresses. These are the usual ones:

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
