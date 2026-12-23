# Build your first feature

This adds a "Projects" page where users manage their own projects. It assumes that `./bin/setup` has finished.

With Docker, run the `php` and `npm` commands below inside the web container, for example `docker compose exec web php artisan migrate`.

## 1. Create it

```bash
php artisan make:module Project
php artisan migrate
npm run api:types
```

Open `http://127.0.0.1:8000/projects` as a user (admin accounts use the admin panel instead). You can already create, edit and delete projects. Each user only sees their own.

If the page is missing, start Vite with `npm run dev` or run `npm run build`.

## 2. Make it yours

Every module starts with a `name` and a `description`. Ask your agent for the fields you need:

> Read AGENTS.md. Add a `status` (planned, active or done, default planned) and an optional `due_date` to projects: migration, model, factory, requests, resource, page and tests. Show the status as a badge. Then run `npm run api:types` and `./bin/check`, and fix what fails.

Until the module is merged, you can edit its migration and run `php artisan migrate:rollback --step=1`, then `php artisan migrate`. This deletes the projects you created. Afterwards, always add a new migration.

## 3. Check it

```bash
./bin/check    # what you changed
./bin/ci       # everything, before you open a pull request
```

## Prompts to copy

**Plan first**

> Read AGENTS.md and docs/PRD.md. I want to add [feature]. Do not write code yet. List the files you would change, the open questions and the simplest version worth shipping.

**Add a rule**

> Users on the starter plan may have at most 3 projects. Enforce it in the service using the existing plan entitlements, return a clear API error, show it on the page and add tests.

**Add it to the admin panel**

> Add a read-only Filament resource for projects, following the existing resources in app/Filament. Include search and a filter by owner.

**Fix a bug**

> [What you did, what you expected, what happened.] First write a test that fails because of this bug, then fix the cause and run `./bin/check`.

**Review before merging**

> Review the changes on this branch. Look for missing authorization, missing validation, slow queries and untested behaviour. List problems by severity before changing anything.

## Connect Laravel Boost

`.mcp.json` works as it is in Claude Code when PHP is installed on your computer. For other editors run `php artisan boost:install` and choose only the MCP server, because AGENTS.md already contains the instructions.

If PHP only runs in Docker, change the command in `.mcp.json` to `docker` with the arguments `compose exec -T web php artisan boost:mcp`.

Boost lets an agent query the database in your `.env` and read your logs, so never point your local `.env` at production.
