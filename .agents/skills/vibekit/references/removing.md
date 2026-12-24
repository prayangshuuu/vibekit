# Deleting what the app does not need

Deleted means gone: files, routes, menu items, settings, tables, tests and documentation. Never hide a module, switch it off or comment it out instead, however short the time is. A module stays only if a feature of the finished app uses it. "Could be useful later" is no reason, and neither is a test that fails without it: change or delete that test.

Do this in the user's app, when all features are built and before the final gates. Never do it in the vibekit repository itself.

## Steps

1. Read the table in `docs/PLAN.md` again and compare it with the finished app. If a feature did end up using a module, keep that module. Commit everything.
2. Delete the files, all modules in one go:

   ```bash
   bash SKILL/scripts/remove-module.sh tickets referrals ai
   ```

   It knows `tickets`, `referrals`, `ai` (with the knowledge base), `faq`, `webhooks`, `tokens`, `legal`, `impersonation`, `passkeys` and `oauth`. It only deletes files that came from the template, never files that were built for this app, and it keeps a table that is still needed. If it says that a file was changed for this app, look at the change with `git show HEAD:path` and move what the app needs. Then it lists every line elsewhere that mentions them. Do anything else by hand in the same way: files first, then every mention.
3. Work through that list file by file: `app`, `routes`, `config`, `resources`, `.env.example`, `composer.json`, Docker and `bin` files, then `tests`, `e2e` and `docs`. Delete a test that is only about the module. In a test about something else, take the module out or use another example. Delete whole rows and sections from the documents, not only the word.
4. Search again until nothing is left:

   ```bash
   bash SKILL/scripts/remove-module.sh --check tickets referrals ai
   ```

   It must end with "no traces" for each module. Only words that belong to the app itself or have another meaning may stay, such as the tickets of an event app or "contact support". Never delete or rename something of the app to satisfy the search.
5. Look for leftovers that do not carry the name: unused imports, icons, components, translations, permissions, packages and environment variables.
6. Rebuild the development database: `docker compose exec web php artisan migrate:fresh --seed`. This erases the database and fills it with the demo data again. It is allowed only while the app is new, not online, and holds nothing that the user entered. Otherwise see the last section.
7. Run `npm run api:types`, `./vendor/bin/pint`, PHPStan, `npm run types`, `npm run lint:check`, `npm test` and PHPUnit, in the `web` container if PHP is not installed. This is needed in short builds too. Go through the main journey, the dashboard and the admin panel in the browser. Then commit.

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

If the user asks for this in an app that was finished earlier, follow the same steps, with one difference. If the app is online or its database holds data, do not delete its migrations and do not run `migrate:fresh`: add a migration that drops the tables, and say first which data is lost.

Deleted code stays in older versions in the Git history. Removing it there needs a force push, so do that only if the user asks for it.
