#!/usr/bin/env bash
# Finds or clones the vibekit template for a new app. The last line of the output is the folder to work in.
# An untouched clone is used as it is. Anything else, such as a clone with your own work, is left alone.
# Usage: get-vibekit.sh "My App" [repo-name]   The folder gets the repo name, or the app name without one.
set -euo pipefail

NAME="${1:?Usage: get-vibekit.sh \"My App\" [repo-name]}"
REPO="${2:-$NAME}"
URL="${VIBEKIT_URL:-https://github.com/prayangshuuu/vibekit.git}"

fail() { echo "Error: $*" >&2; exit 1; }

command -v git >/dev/null || fail "Git is not installed. Get it from https://git-scm.com."
FOLDER="$(printf '%s' "$REPO" | tr '[:upper:]' '[:lower:]' | tr -cs 'a-z0-9' '-' | sed 's/^-*//; s/-*$//')"
[ -n "$FOLDER" ] || fail "\"$REPO\" cannot be used as a folder name."

untouched_clone() {
    [ -f config/vibekit.php ] && [ -d .git ] &&
        git remote get-url origin 2>/dev/null | grep -qiE '[/:]prayangshuuu/vibekit(\.git)?/?$' &&
        [ -z "$(git status --porcelain)" ] &&
        [ -z "$(git stash list)" ] &&
        [ "$(git for-each-ref --format='%(refname)' refs/heads)" = refs/heads/main ] &&
        [ "$(git rev-parse HEAD)" = "$(git rev-parse -q --verify refs/remotes/origin/main)" ]
}

if ROOT="$(git rev-parse --show-toplevel 2>/dev/null)"; then
    cd "$ROOT"
    if untouched_clone; then
        echo "Using this untouched clone of vibekit."
        pwd
        exit 0
    fi
    cd .. # Never put the new app inside another repository.
fi

[ ! -e "$FOLDER" ] || fail "$PWD/$FOLDER already exists. Choose another name or remove it yourself."
echo "Cloning $URL"
GIT_TERMINAL_PROMPT=0 git clone -q --single-branch --branch main "$URL" "$FOLDER" ||
    fail "vibekit could not be cloned. Check your internet connection. Without the template this skill cannot work."
cd "$FOLDER"
[ -f config/vibekit.php ] && [ -f .agents/skills/vibekit/SKILL.md ] || fail "$URL does not contain vibekit."
pwd
