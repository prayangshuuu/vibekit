# Deleting what the app does not need

Deleted means gone: files, routes, menu items, settings, tables, tests, documentation and Git history. Never hide a module, switch it off or comment it out instead, however short the time is. A module stays only if a feature in `docs/PLAN.md` uses it. "Could be useful later" is no reason, and neither is a test that fails without it: change or delete that test.

## Steps

Do this before the history reset, so that the user's repository never contains the deleted code.

1. If `./bin/setup` still runs in the background, wait until it is finished. Commit everything.
2. Delete the files, all modules in one go:

   ```bash
   bash SKILL/scripts/remove-module.sh tickets referrals ai
   ```

   It knows `tickets`, `referrals`, `ai` (with the knowledge base), `faq`, `webhooks`, `tokens`, `legal`, `impersonation`, `passkeys` and `oauth`. It keeps a table that another module still needs. Then it lists every line elsewhere that mentions them. Do anything else by hand in the same way: files first, then every mention.
3. Work through that list file by file: `app`, `routes`, `config`, `resources`, `.env.example`, `composer.json`, Docker and `bin` files, then `tests`, `e2e` and `docs`. Delete a test that is only about the module. In a test about something else, take the module out or use another example. Delete whole rows and sections from the documents, not only the word.
4. Search again until nothing is left:

   ```bash
   bash SKILL/scripts/remove-module.sh --check tickets referrals ai
   ```

   It must end with "no traces" for each module. Only a word with another meaning may stay, such as "contact support".
5. Look for leftovers that do not carry the name: unused imports, icons, components, translations, permissions, packages and environment variables.
6. Rebuild the development database: `docker compose exec web php artisan migrate:fresh --seed`. This is allowed only here, because the app is new and its database holds nothing of the user.
7. Run `npm run api:types`, `./vendor/bin/pint`, PHPStan, `npm run types`, `npm run lint:check`, `npm test` and PHPUnit, in the `web` container if PHP is not installed. This is needed in short builds too, because everything else is built on it. Open the dashboard and the admin panel. Then commit.

## Things that break easily

- **webhooks** only send events of tickets and referrals. If both are deleted, delete webhooks too, or give them events of the new app.
- **tickets, referrals, ai** are cases of `App\Enums\Module`, with switches in `AppSettings`, flags in `RuntimeSettingsService` and `Module` in `resources/js/types/index.ts`. `registrations` stays. `ModuleSwitchTest` tests all of them together.
- **referrals** listen to `Registered` and `Verified` in `AppServiceProvider`.
- **ai** also has limits in `config`, checks in `OperationsMonitor` and `DiagnosticsService`, the pgvector check in `bin/setup`, a test in `BaselineTest`, and a fake server in `e2e`. Without it, `compose.yaml`, `compose.prod.yaml` and the GitHub workflow can use the plain `postgres:17` image.
- **tickets** and **ai** use uploads, and **PrivacyService** exports and deletes the data of every module. Uploads stay as long as profile pictures or branding use them.
- **tokens** only covers the page and the endpoints. The table `personal_access_tokens` stays, because Sanctum and mobile sign-in use it.
- **legal** has the middleware `EnsureLegalAccepted` around most routes. Remove the middleware and keep the routes inside it.
- **passkeys** and **oauth** are also ways to confirm sudo and to sign in without a password. Check the sign-in page, the sudo dialog and the security page afterwards.

## In an app that already exists

If the user asks for this later, follow the same steps, with two differences. If the app is online or its database holds data, do not delete its migrations and do not run `migrate:fresh`: add a migration that drops the tables, and say first which data is lost. Deleted code stays in the Git history, because removing it from there needs a force push. Do that only if the user asks for it.
