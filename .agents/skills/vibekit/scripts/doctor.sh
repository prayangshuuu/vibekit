#!/usr/bin/env bash
# Checks whether this computer is ready to build an app, and says how to fix what is not. It changes nothing.
# Exits with 1 only if planning cannot start. Docker is needed later, for the build.
set -uo pipefail

READY=0
ok() { echo "ok       $1"; }
fix() { printf 'MISSING  %s\n         Fix: %s\n' "$1" "$2"; }

case "$(uname -s)" in
    Darwin) SYSTEM=mac ;;
    Linux) if grep -qi microsoft /proc/version 2>/dev/null; then SYSTEM=wsl; else SYSTEM=linux; fi ;;
    *) SYSTEM=windows ;;
esac
echo "Computer: $SYSTEM"

if git --version >/dev/null 2>&1; then
    ok "Git"
else
    READY=1
    case "$SYSTEM" in
        mac) fix "Git" "run: xcode-select --install" ;;
        linux | wsl) fix "Git" "run: sudo apt-get install -y git (or use your system's package manager)" ;;
        *) fix "Git" "install it from https://git-scm.com" ;;
    esac
fi

if gh auth status >/dev/null 2>&1; then GITHUB=true; else GITHUB=false; fi
if [ -n "$(git config --global user.name 2>/dev/null)" ] && [ -n "$(git config --global user.email 2>/dev/null)" ]; then
    ok "Name for commits"
elif $GITHUB; then
    ok "Name for commits (taken from GitHub)"
else
    fix "Name for commits" "ask the user for a name and an email. A nickname is fine."
fi
if $GITHUB; then ok "GitHub"; else echo "optional GitHub is not connected. The app is then only saved on this computer."; fi

if ! command -v docker >/dev/null 2>&1; then
    fix "Docker" "install Docker Desktop from https://www.docker.com/products/docker-desktop/ and open it once"
elif ! docker compose version >/dev/null 2>&1; then
    fix "Docker Compose" "install Docker Desktop, which includes it"
elif docker info >/dev/null 2>&1; then
    ok "Docker"
else
    case "$SYSTEM" in
        mac) fix "Docker is not running" "run: open -a Docker" ;;
        linux) fix "Docker is not running" "run: sudo systemctl start docker" ;;
        *) fix "Docker is not running" "open Docker Desktop and wait until it says that it is running" ;;
    esac
fi

FREE="$(df -Pk . 2>/dev/null | awk 'NR == 2 { print int($4 / 1048576) }')"
if [ "${FREE:-0}" -ge 10 ]; then ok "Disk space (${FREE} GB free)"; else fix "Disk space (${FREE:-?} GB free)" "free up at least 10 GB"; fi

[ "$SYSTEM" != windows ] || echo "note     On Windows this works best inside WSL. In PowerShell as administrator: wsl --install"
exit "$READY"
