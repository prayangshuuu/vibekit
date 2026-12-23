#!/usr/bin/env bash
# Turns the folder you are in into the new app. The last line of the output is the folder to work in.
# A fresh clone of vibekit is used as it is, and a folder called "vibekit" gets the name of the repo first.
# In an empty folder or an empty Git repository it downloads vibekit.
# Any other folder holds somebody's files, so there the app gets a folder of its own.
# Usage: get-vibekit.sh "My App" [repo name or address]
set -euo pipefail

NAME="${1:?Usage: get-vibekit.sh \"My App\" [repo-name]}"
REPO="${2:-$NAME}"
REPO="$(basename "${REPO%/}" .git)"
URL="${VIBEKIT_URL:-https://github.com/prayangshuuu/vibekit.git}"
export GIT_TERMINAL_PROMPT=0

fail() { echo "Error: $*" >&2; exit 1; }
no_template() { fail "vibekit could not be downloaded. Check your internet connection. Without the template this skill cannot work."; }

command -v git >/dev/null || fail "Git is not installed. Get it from https://git-scm.com."

is_vibekit_url() { grep -qiE '[/:]prayangshuuu/vibekit(\.git)?/?$' <<<"$1" || [ "$1" = "$URL" ]; }

untouched_clone() {
    [ -f config/vibekit.php ] && [ -d .git ] || return 1
    local remote
    for remote in template origin; do
        if is_vibekit_url "$(git remote get-url "$remote" 2>/dev/null)" &&
            [ -z "$(git status --porcelain)" ] &&
            [ -z "$(git stash list)" ] &&
            [ "$(git for-each-ref --format='%(refname)' refs/heads)" = refs/heads/main ] &&
            [ "$(git rev-parse HEAD)" = "$(git rev-parse -q --verify "refs/remotes/$remote/main")" ]; then
            return 0
        fi
    done
    return 1
}

# Nothing in it except files of the system and of coding agents, and no commits.
empty_folder() {
    case "$PWD" in
        / | "$HOME" | "$HOME/Desktop" | "$HOME/Documents" | "$HOME/Downloads") return 1 ;;
    esac
    [ -z "$(find . -mindepth 1 -maxdepth 1 ! -name .git ! -name .DS_Store ! -name .localized ! -name .claude ! -name .agents \
        ! -name .codex ! -name .cursor ! -name .gemini ! -name skills-lock.json -print | head -1)" ] || return 1
    if [ -e .git ]; then
        [ -d .git ] && [ -z "$(git for-each-ref | head -1)" ] && ! git rev-parse -q --verify HEAD >/dev/null
    fi
}

FOLDER="$(printf '%s' "$REPO" | LC_ALL=C tr '[:upper:]' '[:lower:]' | LC_ALL=C tr -cs 'a-z0-9' '-' | sed 's/^-*//; s/-*$//')"

# The agent that runs this was started in the old folder and stops working without it, so a link stays behind.
rename_folder() {
    local old new name
    old="$(pwd -P)"
    [[ "$(basename "$old")" == vibekit* ]] && [ -n "$FOLDER" ] || return 0
    case "$(uname -s)" in MINGW* | MSYS* | CYGWIN*) return 0 ;; esac # Windows has no reliable links.
    for name in "$FOLDER" "$FOLDER-app" "$FOLDER-2" "$FOLDER-3"; do
        new="$(dirname "$old")/$name"
        [ "$new" != "$old" ] || return 0
        [ -e "$new" ] || [ -L "$new" ] || break
        new=''
    done
    [ -n "$new" ] || fail "Folders called $FOLDER already exist. Choose another repo name."
    mv "$old" "$new"
    ln -s "$name" "$old" || { mv "$new" "$old"; fail "The folder could not be renamed."; }
    cd "$new"
    echo "Renamed the folder to $name. \"$(basename "$old")\" is now only a link to it."
}

ROOT="$(git rev-parse --show-toplevel 2>/dev/null || true)"
if [ -n "$ROOT" ] && (cd "$ROOT" && untouched_clone); then
    cd "$ROOT"
    rename_folder
    echo "Using this copy of vibekit."
    pwd -P
    exit 0
fi

if empty_folder && { [ -z "$ROOT" ] || [ "$ROOT" = "$(pwd -P)" ]; }; then
    echo "Downloading vibekit into this folder"
    git ls-remote --exit-code "$URL" refs/heads/main >/dev/null 2>&1 || no_template
    [ -d .git ] || git init -q
    # An "origin" is the user's own empty repository, so it stays.
    REMOTE=origin
    ! git remote get-url origin >/dev/null 2>&1 || REMOTE=template
    git remote get-url "$REMOTE" >/dev/null 2>&1 || git remote add "$REMOTE" "$URL"
    git fetch -q --no-tags "$REMOTE" "+refs/heads/main:refs/remotes/$REMOTE/main" || no_template
    git symbolic-ref HEAD refs/heads/main
    git reset -q --hard "refs/remotes/$REMOTE/main"
else
    [ -z "$ROOT" ] || cd "$ROOT/.." # Never put the new app inside another repository.
    [ -n "$FOLDER" ] || fail "\"$REPO\" cannot be used as a repo name. Use English letters and digits."
    [ ! -e "$FOLDER" ] || fail "$PWD/$FOLDER already exists. Choose another repo name."
    echo "This folder already has other files in it, so the app gets its own folder"
    git clone -q --single-branch --branch main "$URL" "$FOLDER" || no_template
    cd "$FOLDER"
fi
[ -f config/vibekit.php ] && [ -f .agents/skills/vibekit/SKILL.md ] || fail "$URL does not contain vibekit."
pwd
