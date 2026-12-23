#!/usr/bin/env bash
# Adds the remote of the user and uploads the app: a new private repository on GitHub, or the empty one they name.
# It never pushes to vibekit or over existing work, and never force pushes. Without a sign-in it does nothing.
# Usage: publish.sh repo-name   or   publish.sh https://github.com/you/your-empty-repo.git
set -euo pipefail

WANTED="${1:?Usage: publish.sh repo-name-or-address}"
cd "$(git rev-parse --show-toplevel)"
# Never wait for a password.
export GIT_TERMINAL_PROMPT=0 GIT_SSH_COMMAND="${GIT_SSH_COMMAND:-ssh -o BatchMode=yes}"

fail() { echo "Error: $*" >&2; exit 1; }
is_template() { grep -qiE '[/:]prayangshuuu/vibekit(\.git)?/?$'; }
signed_in() { command -v gh >/dev/null && gh auth status >/dev/null 2>&1; }

[ ! -f config/vibekit.php ] || fail "Run rename.sh and fresh-history.sh first."

# Pushing over HTTPS uses the GitHub sign-in, for this folder only.
use_github_login() {
    ! signed_in || case "$(git remote get-url origin)" in
        https://github.com/*)
            git config --local --replace-all credential.https://github.com.helper ''
            git config --local --add credential.https://github.com.helper '!gh auth git-credential'
            ;;
    esac
}

create() {
    gh repo create "$1" --private >/dev/null || fail "GitHub did not create $1."
    echo "Created the private repository $1"
}

if git remote get-url origin >/dev/null 2>&1; then
    ! git remote get-url --all origin | is_template || fail "origin is vibekit. Run fresh-history.sh first."
elif [[ "$WANTED" == *://* || "$WANTED" == git@* || "$WANTED" == /* ]]; then
    ! is_template <<<"$WANTED" || fail "That is the address of vibekit. Use your own repository."
    # A repository on GitHub that does not exist yet is created.
    if signed_in && [[ "$WANTED" =~ github\.com[/:]([^/]+/[^/]+)$ ]]; then
        NAME="${BASH_REMATCH[1]%.git}"
        gh repo view "$NAME" >/dev/null 2>&1 || create "$NAME"
    fi
    git remote add origin "$WANTED"
else
    REPO="$(printf '%s' "$WANTED" | LC_ALL=C tr -cs 'A-Za-z0-9._-' '-' | sed 's/^[-.]*//; s/[-.]*$//')"
    [ -n "$REPO" ] || fail "\"$WANTED\" cannot be used as a repo name."
    if ! signed_in; then
        echo "GitHub is not connected, so the app is only saved on this computer. To connect it: gh auth login"
        exit 0
    fi
    OWNER="$(gh api user --jq .login)"
    FOUND=''
    for name in "$REPO" "$REPO-app" "$REPO-2" "$REPO-3"; do
        if ! EMPTY="$(gh repo view "$OWNER/$name" --json isEmpty --jq .isEmpty 2>/dev/null)"; then
            create "$OWNER/$name"
        elif [ "$EMPTY" != true ]; then
            echo "$OWNER/$name already has files in it and is left alone."
            continue
        fi
        FOUND="$OWNER/$name"
        break
    done
    [ -n "$FOUND" ] || fail "Choose another repo name."
    if [ "$(gh config get git_protocol 2>/dev/null)" = ssh ]; then
        git remote add origin "git@github.com:$FOUND.git"
    else
        git remote add origin "https://github.com/$FOUND.git"
    fi
fi

use_github_login
git push -q -u origin main || fail "The app could not be uploaded to $(git remote get-url origin). It has to exist, be empty and belong to you. If GitHub mentions the \"workflow\" scope, run: gh auth refresh -h github.com -s workflow. Never force push."
echo "Saved to $(git remote get-url origin)"
