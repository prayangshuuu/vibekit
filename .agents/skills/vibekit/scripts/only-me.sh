#!/usr/bin/env bash
# Keeps coding agents out of the commit history of this clone. Undo it by deleting .git/hooks/commit-msg.
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

# Beginners often have a GitHub login but no Git identity. The noreply address keeps their email private.
if { [ -z "$(git config user.name)" ] || [ -z "$(git config user.email)" ]; } && command -v gh >/dev/null; then
    if GITHUB_USER="$(gh api user --jq '[.id, .login, (.name // .login)] | @tsv' 2>/dev/null)"; then
        IFS=$'\t' read -r ID LOGIN FULL_NAME <<<"$GITHUB_USER"
        [ -n "$(git config user.name)" ] || git config user.name "$FULL_NAME"
        [ -n "$(git config user.email)" ] || git config user.email "$ID+$LOGIN@users.noreply.github.com"
    fi
fi

[ -n "$(git config user.name)" ] && [ -n "$(git config user.email)" ] || {
    echo "Error: set your name and email first: git config --global user.name \"...\" and user.email \"...\"" >&2
    exit 1
}

HOOK="$(git rev-parse --git-path hooks)/commit-msg"
MARK='# vibekit: only-me'
if [ -e "$HOOK" ] && ! grep -qF "$MARK" "$HOOK"; then
    echo "Error: $HOOK already exists. Add the co-author filter to it by hand." >&2
    exit 1
fi
mkdir -p "$(dirname "$HOOK")"
cat >"$HOOK" <<HOOK
#!/bin/sh
$MARK
grep -viE '^[[:space:]]*(co-authored-by:|(🤖 )?generated (with|by) .*(claude|codex|antigravity|gemini|cursor|copilot))' "\$1" >"\$1.clean" || true
cat "\$1.clean" >"\$1"
rm -f "\$1.clean"
HOOK
chmod +x "$HOOK"

if [ ! -e .claude/settings.json ]; then
    mkdir -p .claude
    printf '{\n    "attribution": {\n        "commit": "",\n        "pr": ""\n    }\n}\n' >.claude/settings.json
fi
if [ ! -e .codex/config.toml ]; then
    mkdir -p .codex
    printf 'commit_attribution = ""\n' >.codex/config.toml
fi

echo "Commits in this clone are by $(git config user.name) <$(git config user.email)> only."
