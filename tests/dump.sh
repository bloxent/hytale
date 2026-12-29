#!/usr/bin/env bash
# tests/dump.sh: what the panel really answers becomes tests/page.json.
cd "$(dirname "$0")/.." || exit 2
here=$(cygpath -m "$PWD" 2>/dev/null || pwd)
out=$(MSYS_NO_PATHCONV=1 docker run --rm --tmpfs /tmp --memory 1200m --cpus 1 --network none --entrypoint sh -v "$here:/app/extensions/hytale:ro" ghcr.io/pterodactyl/panel:v2.0.0 -c 'cd /app/extensions/hytale/tests; php base.php >/dev/null 2>&1; php dump.php 2>&1' | tail -1)
case $out in '{"here"'*) printf '%s\n' "$out" > tests/page.json; echo "written";; *) printf '%s\n' "$out" | head -c 2000; exit 1;; esac
