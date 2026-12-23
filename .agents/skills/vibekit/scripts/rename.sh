#!/usr/bin/env bash
# Turns a fresh vibekit clone into another app: package, config, database, Docker, cache and email names.
# Usage: rename.sh "My App"
set -euo pipefail

NAME="${1:?Usage: rename.sh \"My App\"}"
cd "$(git rev-parse --show-toplevel)"

fail() { echo "Error: $*" >&2; exit 1; }

[[ "$NAME" =~ ^[A-Za-z][A-Za-z0-9\ .-]{0,49}$ ]] || fail "Start the name with a letter and use only letters, digits, spaces, dots and hyphens."
SLUG="$(printf '%s' "$NAME" | tr '[:upper:]' '[:lower:]' | tr -cd 'a-z0-9')"
case "$SLUG" in
    *vibekit*) fail "Choose a name other than vibekit." ;;
    # Names the project already uses, and names that make the tests treat your database as disposable.
    test | testing | app | auth | cache | database | filesystems | inertia | logging | mail | queue | sanctum | scramble | sentry | services | session)
        fail "\"$NAME\" clashes with a name the project already uses." ;;
esac
[ -f config/vibekit.php ] || fail "config/vibekit.php is missing, so this project was already renamed."
[ ! -e "config/$SLUG.php" ] || fail "config/$SLUG.php already exists."
[ -z "$(git status --porcelain)" ] || fail "Commit or stash your changes first."

# Only for developing vibekit itself.
git rm -q --ignore-unmatch .github/workflows/starter.yml bin/check-app-starter
# The template's own README, with its author and screenshots, is not about the new app.
git rm -rq --ignore-unmatch docs/images
git mv config/vibekit.php "config/$SLUG.php"

# The new app is not a template anymore.
perl -0pi -e 's/^## Starting a new app\n.*?(?=^## )//ms; s/ These files exist only in apps that were planned with the skill below\.//' AGENTS.md

export NAME SLUG
FILES=()
while IFS= read -r file; do FILES+=("$file"); done < <(git grep -Iil vibekit -- ':!LICENSE' ':!.agents' ':!.claude' ':!.gitignore')
[ ! -f .env ] || FILES+=(.env)
perl -pi -e '
    s/^APP_NAME=.*/APP_NAME="$ENV{NAME}"/ if $ARGV =~ m{(^|/)\.env(\.example)?$};
    s/VIBEKIT/uc $ENV{SLUG}/ge;
    s/vibekit/$ENV{SLUG}/gi;
' "${FILES[@]}"

# The original notice has to stay under the MIT license.
OWNER="$(git config user.name || true)"
if [ -n "$OWNER" ] && ! grep -qF "$OWNER" LICENSE; then
    LINE="Copyright (c) $(date +%Y) $OWNER" perl -pi -e 'if (!$done && /^Copyright/) { print "$ENV{LINE}\n"; $done = 1 }' LICENSE
fi

cat >README.md <<README
# $NAME

## Start

\`\`\`bash
./bin/setup
\`\`\`

It prints the address of the app when it is ready, usually http://127.0.0.1:8000.

## Documentation

- [Product requirements](docs/PRD.md)
- [API](docs/API_SPEC.md)
- [Database schema](docs/SCHEMA_SPEC.md)
- [Architecture decisions](docs/ADR/README.md)
- [Deployment](docs/DEPLOYMENT.md)
README

echo "Renamed to \"$NAME\" ($SLUG)."
echo "Next: run \"composer update --lock\", because the package name is part of the lock file's checksum."
