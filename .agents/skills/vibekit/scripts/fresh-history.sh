#!/usr/bin/env bash
# Replaces the template's history with new commits by you, dated now. It never pushes, and saves the old history first.
# Usage: fresh-history.sh --yes
set -euo pipefail

[ "${1:-}" = --yes ] || { echo "This deletes all previous commits, branches and tags of this clone. Usage: fresh-history.sh --yes" >&2; exit 2; }
cd "$(git rev-parse --show-toplevel)"

fail() { echo "Error: $*" >&2; exit 1; }

[ ! -f config/vibekit.php ] || fail "Run rename.sh first."
[ -d .git ] || fail "Run this in the main clone, not in a worktree or submodule."
[ "$(git worktree list | wc -l)" -eq 1 ] || fail "Remove the other worktrees first."
[ -n "$(git config user.name)" ] && [ -n "$(git config user.email)" ] || fail "Set git user.name and user.email first."
[ -z "$(git diff --name-only --diff-filter=U)" ] || fail "Finish the merge first."

BACKUP="$(cd .. && pwd)/$(basename "$PWD")-before-$(date +%Y%m%d-%H%M%S).bundle"
git add -A
git diff --cached --quiet || git commit -q -m "chore: save work before the history reset"
git bundle create -q "$BACKUP" --all HEAD
git bundle verify -q "$BACKUP" >/dev/null 2>&1 || fail "The backup could not be verified. Nothing was changed."
echo "Old history saved to $BACKUP"

# Never leave a way to push to the template by accident.
for remote in $(git remote); do
    if git remote get-url --all "$remote" | grep -qiE '[/:]prayangshuuu/vibekit(\.git)?/?$'; then
        git remote remove "$remote"
        echo "Removed the remote \"$remote\", because it points to vibekit."
    fi
done

# Agent files stay on your computer and out of the repository.
perl -ni -e 'print unless m{^!?\.(claude|agents)/}' .gitignore
cat >>.gitignore <<'IGNORE'

# Local tooling
.claude/
.agents/
AGENTS.md
CLAUDE.md
.mcp.json
/docs/PLAN.md
/docs/FIRST_FEATURE.md
IGNORE

git checkout -q --orphan fresh-history
git read-tree --empty

commit() {
    local message="$1"
    shift
    local path paths=()
    for path in "$@"; do [ ! -e "$path" ] || paths+=("$path"); done
    [ ${#paths[@]} -eq 0 ] || git add -- "${paths[@]}" 2>/dev/null || true
    git diff --cached --quiet || git commit -q -m "$message"
}
commit "chore: set up the project" .gitignore .gitattributes .editorconfig .nvmrc .prettierrc .prettierignore .env.example LICENSE \
    composer.json composer.lock package.json package-lock.json artisan bootstrap/app.php bootstrap/providers.php config public storage
commit "feat: add the database schema" database
commit "feat: add the backend" app routes bootstrap stubs
commit "feat: add the user interface" resources components.json tsconfig.json vite.config.js
commit "test: add the test suite" tests e2e phpunit.xml phpstan.neon phpstan.tests.neon vitest.config.ts playwright.config.ts eslint.config.js
commit "ci: add containers, scripts and workflows" .github bin docker compose.yaml compose.prod.yaml .dockerignore
git add -A
git diff --cached --quiet || git commit -q -m "docs: add the documentation"

git branch -M fresh-history main
git for-each-ref --format='%(refname)' | grep -vx refs/heads/main | while IFS= read -r ref; do git update-ref -d "$ref"; done
git reflog expire --expire=now --all
git gc -q --prune=now

echo "New history: $(git rev-list --count HEAD) commits by $(git log -1 --format='%an <%ae>')."
if [ -n "$(git remote)" ]; then
    echo "The remote \"$(git remote | head -1)\" still has the old history. Replacing it needs a force push, so ask the owner first."
fi
