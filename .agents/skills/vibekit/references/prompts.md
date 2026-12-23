# Writing the build prompts

Write everything below for the approved `docs/PLAN.md`. Write documents only, no application code yet.

## Documents to commit

| File | Contents |
|---|---|
| `docs/PRD.md` | Users, problems, features with acceptance criteria, what is out of scope |
| `docs/ADR/` | One decision per file: context, decision, alternatives, consequences. Keep those that still apply and supersede the rest |
| `docs/API_SPEC.md` | Every endpoint: access, request, response, errors, pagination, limits |
| `docs/SCHEMA_SPEC.md` | Every table: columns, keys, indexes, what happens on account deletion |
| `README.md` | A short summary and setup instructions, with links to the documents above |

## Prompts to keep local

`docs/prompts/` and `docs/prompt_reports/` are ignored by Git.

- `docs/prompts/MASTER_PROMPT.md`: the app in one page, the rules below, and the ordered list of prompts with one line each.
- `docs/prompts/prompt_1.md` to `prompt_N.md`: use as many as the app needs. Small apps need about 6, large ones about 24.
- `docs/prompts/PROGRESS.md`: one line per prompt with `todo`, `doing` or `done` and the last commit.

Each prompt must work for an agent that starts with an empty context:

1. **Goal:** what a user can do afterwards.
2. **Read first:** the exact documents and files.
3. **Tasks:** small enough that each one is a commit.
4. **Rules that matter here:** authorization, validation, limits, failure cases.
5. **Tests:** the behaviour to cover, including access by the wrong user.
6. **Done when:** checks that can be run, never "works well".

Order them so that the app runs after every prompt: data and services, then the API, then pages, then admin, then integrations. The last prompt is a release review of security, performance, accessibility, backups and deployment.

## Rules for every prompt

Copy these into `MASTER_PROMPT.md`:

1. Finish prompt N, including its report, before starting N+1.
2. Commit after each task, even a small one, in Conventional Commits style (`feat: ...`, `fix: ...`). The owner is the only author: never add a co-author or a "Generated with" line.
3. Run `./bin/check` before each commit and `./bin/ci` before each push. After pushing, wait for GitHub Actions. If it fails, fixing it comes before anything else.
4. Never make a check pass by deleting, skipping or weakening it.
5. Update the documents in the same commit as the behaviour they describe.
6. Write `docs/prompt_reports/prompt_report_N.md`: what was built, decisions, test results, and anything left open. Report failures and skipped steps as they are.
7. Never commit secrets. List values that only the owner can provide, such as API keys, in the report, and build so that the app runs without them.
