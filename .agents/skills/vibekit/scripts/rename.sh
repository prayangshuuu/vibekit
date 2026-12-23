#!/usr/bin/env bash
# Turns a fresh vibekit clone into another app: package, config, database, Docker, cache and email names.
# Usage: rename.sh "My App" [repo-name]   The repo name helps if the app name has no English letters.
set -euo pipefail

INPUT="${1:?Usage: rename.sh \"My App\" [repo-name]}"
cd "$(git rev-parse --show-toplevel)"

fail() { echo "Error: $*" >&2; exit 1; }
slug() { printf '%s' "$1" | LC_ALL=C tr '[:upper:]' '[:lower:]' | LC_ALL=C tr -cd 'a-z0-9' | cut -c1-40; }

# People see the name, in any language. Quotes, backslashes, dollar signs and backticks would break .env.
NAME="$(printf '%s' "$INPUT" | tr '\n\r\t' '   ' | tr -d '"\\$`' | sed 's/^ *//; s/ *$//')"
[ -n "$NAME" ] || fail "\"$INPUT\" cannot be used as a name."

# The code uses a short name with only a-z and 0-9, such as recipebox.
SLUG="$(slug "$NAME")"
[ ${#SLUG} -ge 2 ] || SLUG="$(slug "$(basename "${2:-}" .git)")"
[ -n "$SLUG" ] || SLUG=myapp
[[ "$SLUG" =~ ^[a-z] ]] || SLUG="app$SLUG"
case "$SLUG" in
    *vibekit*) fail "Choose a name other than vibekit." ;;
    # A name that the tests treat as a database they may erase.
    test | testing) SLUG="${SLUG}app" ;;
esac
# Names the project already uses.
[ "$SLUG" != app ] && [ ! -e "config/$SLUG.php" ] || SLUG="${SLUG}app"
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

# Docker would name the containers after the folder, and two folders with the same name would replace each other's.
{ printf 'name: "%s"\n\n' "$SLUG"; cat compose.yaml; } >compose.yaml.new
cat compose.yaml.new >compose.yaml
rm compose.yaml.new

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
# The package name is part of the lock file's checksum.
if command -v composer >/dev/null && composer update --lock --no-install --no-scripts --ignore-platform-reqs --quiet 2>/dev/null; then
    echo "Updated composer.lock."
else
    echo "Next: run \"composer update --lock\" in the web container."
fi
