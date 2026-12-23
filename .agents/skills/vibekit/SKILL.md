---
name: vibekit
description: Turns a fresh vibekit clone into the user's own app, from idea to finished code. Plans the app, renames the project, resets its history, removes unneeded features, writes the build prompts and runs them one by one. Use only when the user explicitly invokes vibekit with an app idea, or asks it to continue. Never use it for ordinary work on the code.
---

# vibekit: from idea to app

Input: the user's idea, or `continue`.

The user may not be a programmer. Use plain language, make technical decisions yourself, and say what you did after each phase in two or three sentences. Work through all phases without asking for permission to go on, except where a step below says to stop.

`SKILL` below is the folder of this file. Read `AGENTS.md` for the project's commands and rules.

## Resume

If `docs/prompts/PROGRESS.md` exists, go to phase 7 and continue with the first prompt that is not `done`. If only `docs/PLAN.md` exists, find the first unfinished phase from the state of the repository. Never repeat phase 4 on a project that was already renamed.

## 1. Check and ask

1. Look at `git status`, `git remote -v`, `git log -5`, `git config user.name` and `git config user.email`.
2. **Stop and ask** if there are uncommitted changes, commits that are not in the template, or no Git name and email. Phase 4 deletes history, and this may not be a fresh clone.
3. Ask everything you need in one message, at most 6 questions, each with a suggested answer:
   - The app's name.
   - What is unclear about the idea: who uses it, the one thing it must do well, whether it earns money.
   - Whether a mobile app (such as Flutter) will use the API.
   - Whether to create a **private** GitHub repository, and under which account.

   Say in the same message that vibekit's commit history in this folder will be replaced, that a backup is saved next to the folder, and that nothing on vibekit's own GitHub repository changes. Wait for the answers. They are the go-ahead for the remaining phases.

## 2. Plan

Write `docs/PLAN.md`:

- The idea in three sentences, the users and the main user journey.
- Must-have features for the first version, each with a reason, and a separate list for later.
- A table of every feature vibekit already has, marked **keep**, **change** or **remove**, with the reason. They are: email, OTP, 2FA, passkey and OAuth sign-in; profile, data export, account deletion, sessions; API tokens; HMAC webhooks; user and admin roles, impersonation; support tickets; FAQ; legal documents; notifications; referrals; runtime settings, branding, feature switches; audit log; REST API with OpenAPI; Gemini AI with pgvector search and guardrails; uploads with malware scanning.
- Data model, main API endpoints and pages.
- Risks, costs and outside services, with what each needs from the user.

Keep sign-in, roles, audit log, account deletion and the REST API unless the idea clearly makes them pointless. If there is a mobile app, everything it needs must be available in `/api/v1`, including signing in with a token: vibekit has no endpoint for that, so plan one.

## 3. Review the plan with fresh eyes

Give `docs/PLAN.md` and the idea to a new agent, without your own reasoning. If you cannot start one, reread both from the beginning in that role:

> You are a senior software engineer reviewing this plan before anything is built. Which must-have features are missing for real users to succeed with this app? Check first use, empty and error states, permissions, abuse, payments, notifications, privacy and law, support, operations and what the mobile app needs. Which planned features are unnecessary? List only what matters, most important first.

Add what is right and record what you rejected and why. Then show the user the final feature list.

## 4. Make it theirs

In this order:

1. `docker compose down` (without `-v`), because the containers are about to be renamed.
2. `bash SKILL/scripts/only-me.sh`
3. `bash SKILL/scripts/rename.sh "App Name"`
4. Start the app with `./bin/setup`, fix what does not start, and run `composer update --lock` (inside the `web` container if Composer is not installed).
5. Write a new, short `README.md` for the app. Update the tagline in the branding config, the package description in `composer.json`, `SECURITY.md`, `docs/PRD.md` and `public/logo.svg` with a simple mark for the app.
6. `git grep -i vibekit` may only find this skill and `.gitignore`. Leave the original copyright line in `LICENSE`: the MIT license requires it.
7. Commit.

## 5. Remove what the plan does not need

Remove one feature at a time: routes, controllers, services, models, jobs, pages, navigation, admin screens, settings, tests and documentation. Because the app has no users yet, also remove its migrations instead of adding new ones that drop tables. Search for leftovers after each one, run `./bin/check` and commit. When all are gone, run `npm run api:types` and `./bin/ci`.

Then reset the history:

```bash
bash SKILL/scripts/fresh-history.sh --yes
```

If the user wanted a GitHub repository, create it with `gh repo create <name> --private --source . --push` and wait until GitHub Actions passes. Never push to vibekit's repository, and never force push without asking.

## 6. Write the build prompts

Follow [references/prompts.md](references/prompts.md). Review the set once: is every must-have feature of the plan covered by exactly one prompt, and can each prompt be checked?

## 7. Build

For each prompt in order:

1. Mark it `doing` in `PROGRESS.md`.
2. Carry it out. Use a new agent for each prompt if you can, so that the context stays small, and check its result yourself.
3. Run `./bin/ci`, push, and wait for GitHub Actions if there is a repository.
4. Write the report, mark the prompt `done`, and tell the user in one or two sentences what they can now try.

Continue with the next prompt without asking. **Stop and ask** only if you need something only the user has, such as a payment account, if a decision would cost money or publish something, or if the same check still fails after three different fixes.

## 8. Finish

Run `./bin/ci` and the browser tests, and use the app as a new user would. Then tell the user how to start it, how to become admin, which keys they still have to add, how to deploy it (`docs/DEPLOYMENT.md`), and honestly what is unfinished or untested.
