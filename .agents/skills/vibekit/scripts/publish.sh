#!/usr/bin/env bash
# Saves the app in a new private repository of the GitHub account that is signed in with the GitHub CLI.
# It never pushes to vibekit or over existing work, and never force pushes. Without a sign-in it does nothing.
# Usage: publish.sh repo-name
set -euo pipefail

WANTED="${1:?Usage: publish.sh repo-name}"
cd "$(git rev-parse --show-toplevel)"

fail() { echo "Error: $*" >&2; exit 1; }

[ ! -f config/vibekit.php ] || fail "Run rename.sh and fresh-history.sh first."
REPO="$(printf '%s' "$WANTED" | LC_ALL=C tr -cs 'A-Za-z0-9._-' '-' | sed 's/^[-.]*//; s/[-.]*$//')"
[ -n "$REPO" ] || fail "\"$WANTED\" cannot be used as a repo name."

# Pushing over HTTPS uses the GitHub sign-in, for this folder only.
use_github_login() {
    ! command -v gh >/dev/null || case "$(git remote get-url origin)" in
        https://github.com/*)
            git config --local --replace-all credential.https://github.com.helper ''
            git config --local --add credential.https://github.com.helper '!gh auth git-credential'
            ;;
    esac
}

if git remote get-url origin >/dev/null 2>&1; then
    ! git remote get-url --all origin | grep -qiE '[/:]prayangshuuu/vibekit(\.git)?/?$' || fail "origin is vibekit. Run fresh-history.sh first."
else
    if ! command -v gh >/dev/null || ! gh auth status >/dev/null 2>&1; then
        echo "GitHub is not connected, so the app is only saved on this computer. To connect it: gh auth login"
        exit 0
    fi
    OWNER="$(gh api user --jq .login)"
    CREATED=''
    for name in "$REPO" "$REPO-app" "$REPO-2" "$REPO-3"; do
        if gh repo view "$OWNER/$name" >/dev/null 2>&1; then
            echo "$OWNER/$name already exists and is left alone."
            continue
        fi
        gh repo create "$OWNER/$name" --private --source . --remote origin >/dev/null || fail "GitHub did not create $OWNER/$name."
        CREATED="$OWNER/$name"
        break
    done
    [ -n "$CREATED" ] || fail "Choose another repo name."
    echo "Created the private repository https://github.com/$CREATED"
fi

use_github_login
git push -q -u origin main || fail "The app could not be uploaded. If GitHub mentions the \"workflow\" scope, run: gh auth refresh -h github.com -s workflow. Never force push."
echo "Saved to $(git remote get-url origin)"
