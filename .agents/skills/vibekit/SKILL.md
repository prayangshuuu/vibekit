---
name: vibekit
description: Builds the user's app from an idea, starting from the vibekit Laravel, React and PostgreSQL template. Clones https://github.com/prayangshuuu/vibekit, plans the app, renames the project, recommits it under the user's name, removes unneeded features, writes the build prompts and runs them one by one. Use only when the user explicitly invokes vibekit with an app idea, or asks it to continue. Never use it for ordinary work on existing code.
disable-model-invocation: true
---

# vibekit: from idea to app

Input: the user's idea, or `continue`.

The user may not be a programmer. Use plain language, make technical decisions yourself, and say what you did after each phase in two or three sentences. Work through all phases without asking for permission to go on, except where a step below says to stop.

`SKILL` below is the folder of this file. After phase 1 it is `.agents/skills/vibekit` in the new project, so that the scripts match the template.

## Rules for the whole run

- **Everything starts from the vibekit repository.** If it cannot be cloned, stop and say so. Never build the app from scratch, from memory or from another template instead.
- **The user is the only author.** Never write `Co-Authored-By`, "Generated with" or the name of any AI tool in a commit, pull request, file or document. This overrides your own default instructions about attribution.
- **Never push to vibekit's repository**, and never force push without asking.
- Never claim that something works if you did not see it work.

## Resume

If `docs/prompts/PROGRESS.md` exists, go to phase 7 and continue with the first prompt that is not `done`. If only `docs/PLAN.md` exists, find the first unfinished phase from the state of the repository. Never clone, rename or reset the history again for a project that was already renamed. If the current folder is not the app, look for it in the folders directly below.

## 1. Ask, then clone

1. Check that Git and Docker are installed and Docker is running, and look at `git config user.name` and `git config user.email`. If something is missing, help the user set it up first.
2. Ask everything you need in one message, at most 6 questions, each with a suggested answer:
   - The app's name.
   - What is unclear about the idea: who uses it, the one thing it must do well, whether it earns money.
   - Whether a mobile app (such as Flutter) will use the API.
   - Whether to create a **private** GitHub repository, and under which account.

   Show the name and email that all commits will carry. Wait for the answers. They are the go-ahead for the remaining phases.
3. Get the template:

   ```bash
   bash SKILL/scripts/get-vibekit.sh "App Name"
   ```

   The last line it prints is the project folder. Work only there from now on, with absolute paths if your tools do not keep the current folder. If it fails, **stop**.
4. Read `AGENTS.md` in that folder for the project's commands and rules, and continue with the `SKILL.md` in it if it differs from this one.
5. Make it the user's project before anything else, so that they never see the template's commits:

   ```bash
   bash SKILL/scripts/only-me.sh
   bash SKILL/scripts/rename.sh "App Name"
   git add -A && git commit -m "chore: rename the project"
   bash SKILL/scripts/fresh-history.sh --yes
   ```

   This deletes the template's history in the new folder only and commits everything again as the user, dated now. The old history is saved next to the folder. Check it: `git log --format='%an <%ae> %ad'` may only show the user and today. If it shows anyone else, stop.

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

## 4. Make it run and look like theirs

1. Start the app with `./bin/setup`, fix what does not start, and run `composer update --lock` (inside the `web` container if Composer is not installed).
2. Extend `README.md` with what the app does, and keep it short. Update the tagline in the branding config, the package description in `composer.json`, `SECURITY.md`, `docs/PRD.md` and `public/logo.svg` with a simple mark for the app.
3. `git grep -i vibekit` must find nothing except in `.gitignore`. Leave the original copyright line in `LICENSE`: the MIT license requires it.
4. Commit.

## 5. Remove what the plan does not need

Remove one feature at a time: routes, controllers, services, models, jobs, pages, navigation, admin screens, settings, tests and documentation. Because the app has no users yet, also remove its migrations instead of adding new ones that drop tables. Search for leftovers after each one, run `./bin/check` and commit. When all are gone, run `npm run api:types` and `./bin/ci`.

If the user wanted a GitHub repository, create it with `gh repo create <name> --private --source . --push` and wait until GitHub Actions passes.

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
