# Writing the build prompts

Write everything below for `docs/PLAN.md`. Write documents only, no application code yet. Do not ask the user anything.

Match the length to the time available. With up to 3 days, keep each document short and describe only what is new or changed. With more time, make them complete.

## Documents to commit

| File | Contents |
|---|---|
| `docs/PRD.md` | Users, problems, features with acceptance criteria, what is out of scope |
| `docs/ADR/` | One decision per file: context, decision, alternatives, consequences. Keep those that still apply and supersede the rest |
| `docs/API_SPEC.md` | Every endpoint: access, request, response, errors, pagination, limits |
| `docs/SCHEMA_SPEC.md` | Every table: columns, keys, indexes, what happens on account deletion |
| `docs/DEMO.md` | A three-minute demo: the problem in two sentences, the steps to click with the demo account, the moment to remember, and answers to the five questions a judge or customer will most likely ask |
| `README.md` | A short summary and setup instructions, with links to the documents above |

## Prompts to keep local

`docs/prompts/` and `docs/prompt_reports/` are ignored by Git.

- `docs/prompts/MASTER_PROMPT.md`: the app in one page, the *Auto mode* section and the rules below, and the ordered list of prompts with one line each.
- `docs/prompts/prompt_1.md` to `prompt_N.md`: many small ones, even for one hour. The table in phase 3 of `SKILL.md` gives the number for the time available. If a prompt needs the word "and" to describe its goal, split it.
- `docs/prompts/PROGRESS.md`: the start time and deadline with time zone, then one line per prompt with `todo`, `doing` or `done`, the time by which it should be finished, and the last commit. Write it last.

Each prompt must work for an agent that starts with an empty context:

1. **Goal:** what a user can do afterwards.
2. **Read first:** the exact documents and files.
3. **Tasks:** small enough that each one is a commit.
4. **Rules that matter here:** authorization, validation, limits, failure cases.
5. **Tests:** the behaviour to cover, including access by the wrong user.
6. **Cut first:** what to leave out if time runs short.
7. **Done when:** checks that can be run, never "works well".

### Order

The app must run after every prompt, and the main user journey must work from start to end as early as possible. Everything after that makes it better, so there is something to show whenever time runs out.

**The first prompts** make the project run and look like the user's. Split these steps over 2 or 3 prompts:

1. Start the app with `./bin/setup` and fix what does not start. If a port is taken, set a free one in `.env` (`COMPOSE_APP_PORT`, `COMPOSE_DB_PORT`, `COMPOSE_REDIS_PORT`, `COMPOSE_MAILPIT_SMTP_PORT`, `COMPOSE_MAILPIT_UI_PORT`). Never stop the user's other apps for it.
2. Run `composer update --lock`, because the package name changed.
3. Give the app its own look: colors, tagline in the branding config, landing page, and `public/logo.svg` with a simple mark. Update the package description in `composer.json` and `SECURITY.md`.
4. `git grep -i vibekit` must find nothing except in `.gitignore`. Leave the original copyright line in `LICENSE`: the MIT license requires it.
5. Hide or remove the features that the plan does not need. To **hide** one, switch it off by default and take it out of the navigation. To **remove** one, delete its routes, controllers, services, models, jobs, pages, navigation, admin screens, settings, tests and documentation. While the app has no users, also delete its migrations instead of adding new ones that drop tables. Take one feature at a time, search for leftovers and commit. Run `npm run api:types` at the end. Hiding is one prompt. Removing is one prompt for every few features.
6. Create the GitHub repository unless the plan says not to: `gh repo create <repo-name> --private --source . --push`. If the name is taken, use a similar one, and never push to a repository that already existed. If `gh` is missing or not signed in, go on without it and give the user the commands at the end.

**The prompts in between** each deliver one feature that a user can try, from the database to the page. Start with the main journey. Admin screens and integrations come later.

**The last prompts** prepare the demo and check everything. Demo data and polish come first, and the final gates are always the last prompt:

1. Realistic demo data and a demo account in a seeder that can run again and never runs in production. No empty pages, no placeholder text.
2. The whole journey tested in the browser, on a phone-sized screen too, with empty, loading and error states.
3. `docs/DEMO.md` checked step by step against the running app.
4. A review of security, permissions, performance and accessibility. With more than 3 days, also of backups and deployment.
5. The final gates: `./bin/ci`, `npm run build && npm run test:e2e`, then push and wait until GitHub Actions is green, if there is a repository. Fix every failure and run them again.

## Auto mode

Copy this section into `MASTER_PROMPT.md` and fill in which kind of build it is:

> The owner writes `Execute prompt 1 - N` once and comes back to a finished app.
>
> - Carry out every prompt in the range, in order. Do not end your turn between prompts and never ask a question. If your tools allow it, use a new agent for each prompt to keep the context small, and check its result yourself.
> - Before each prompt, mark it `doing` in `PROGRESS.md` and compare `date` with the deadline there. If the work is behind, move *should* features to *later*, least important first. Never cut the main journey, permission checks, the demo or the final gates. If the deadline has passed, go straight to the last prompts.
> - After each prompt, see it work: open the page or call the endpoint, and try it as the wrong user if it touches private data. Then write the report and mark it `done`. Say in one sentence what is ready.
> - **Short build (less than 8 hours):** between prompts, only run the tests of what you just built. `./bin/ci`, the browser tests and GitHub Actions run in the last prompt.
> - **Long build (8 hours or more):** also run `./bin/check` before each commit and `./bin/ci` before each push, and fix GitHub Actions when it fails. All gates run again in the last prompt.
> - A key or account is missing: build it so that the app runs without it, with sample data that is clearly marked as such, and list the key for the owner.
> - A choice is open: take the simplest option that fits the plan and note it in `docs/PLAN.md`.
> - Something still fails after three different fixes: note it in the report, go on with other work, and come back before the final gates. Never hide it.
> - A step would spend money, deploy, publish something or delete the owner's data: leave it out and list it at the end.
> - Deliver only what you checked. At the end, say how to start the app, how to sign in, how to give the demo, and what is unfinished or failing.

## Rules for every prompt

Copy these into `MASTER_PROMPT.md` too:

1. Finish prompt N, including its report, before starting N+1.
2. Commit after each task, even a small one, in Conventional Commits style (`feat: ...`, `fix: ...`). The owner is the only author: never add a co-author or a "Generated with" line.
3. Run the checks that *Auto mode* names for this kind of build. If PHP is not installed on the computer, run them in the container: `docker compose exec web ./bin/check`.
4. Never make a check pass by deleting, skipping or weakening it.
5. Update the documents in the same commit as the behaviour they describe.
6. Write `docs/prompt_reports/prompt_report_N.md`: what was built, decisions, test results, and anything left open. Report failures and skipped steps as they are.
7. Keep to the time in `PROGRESS.md`. If a task takes much longer than planned, use the simpler version from *Cut first*.
8. Never commit secrets. List values that only the owner can provide, such as API keys, in the report, and build so that the app runs without them.
