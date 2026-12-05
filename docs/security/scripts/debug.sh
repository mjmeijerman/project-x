#!/usr/bin/env bash
# APP_DEBUG, measured: the same image, the same failing request, twice.
#
#   debug.sh
#
# The first pass could not answer this because it found no request that returned 500.
# This one makes the failure instead of hunting for it: the image is started with its
# database unreachable (`compose.pentest-debug.yml`, WAIT_FOR_SERVICES=false), so the
# request fails for real, and the only thing that differs between the two runs is
# APP_DEBUG. What leaks with it on - stack trace, environment values, SQL, file paths -
# is what a customer's visitor would see on a bad day.
#
# It also prints the flag the production image ships with, from the image itself.
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
compose="$here/compose.pentest-debug.yml"
out=${OUT:-/tmp/pentest-debug}
mkdir -p "$out"

if [ -f "$here/.stack.env" ]; then
    # shellcheck disable=SC1090
    . "$here/.stack.env"
fi
export APP_KEY=${APP_KEY:?run stack.sh up first, it writes .stack.env}
export PENTEST_IMAGE=${PENTEST_IMAGE:-vakproef/app:prod}
export DEBUG_PORT=${DEBUG_PORT:-3427}

dc() { docker compose -p vakproef-pentest-debug -f "$compose" "$@"; }

echo "== what the image ships"
docker image inspect "$PENTEST_IMAGE" --format '{{range .Config.Env}}{{println .}}{{end}}' | grep -E '^APP_(DEBUG|ENV)=' 

for mode in false true; do
    export APP_DEBUG=$mode
    dc up -d --wait --wait-timeout 120 >/dev/null 2>&1 || true
    # Two failing requests: one DB read, one write, because a 500 is produced in both.
    curl -sS -o "$out/body-$mode.html" -D "$out/headers-$mode.txt" \
        "http://127.0.0.1:${DEBUG_PORT:-3427}/certificates/CERT-2026-PW99-BCD2" || true
    curl -sS -o "$out/write-$mode.html" -D "$out/write-headers-$mode.txt" \
        -d "email=anna@example.com" "http://127.0.0.1:${DEBUG_PORT:-3427}/wachtwoord-vergeten" || true
    dc down -v --remove-orphans >/dev/null 2>&1 || true
done

echo "== status codes"
head -1 "$out/headers-false.txt"; head -1 "$out/headers-true.txt"

echo "== what the two bodies say about the application"
for mode in false true; do
    printf '%-6s bytes=%s  ' "$mode" "$(wc -c < "$out/body-$mode.html")"
    grep -qEi 'SQLSTATE|/var/www|<script|Exception|stack' "$out/body-$mode.html" && echo "leaks internals" || echo "generic page"
done

echo "== the markers, listed"
for marker in SQLSTATE "/var/www/html" "vendor/laravel" "DB_PASSWORD" "APP_KEY" "mysql" "Stack trace"; do
    printf '%-16s off=%s on=%s\n' "$marker" \
        "$(grep -cF "$marker" "$out/body-false.html" || true)" \
        "$(grep -cF "$marker" "$out/body-true.html" || true)"
done

echo "== the write path, same comparison"
for mode in false true; do
    printf '%-6s bytes=%s\n' "$mode" "$(wc -c < "$out/write-$mode.html")"
done
grep -oE 'SQLSTATE\[[^]]*\]|Stack trace:|vendor/laravel[^ ]*' "$out/write-true.html" | sort -u | head -10 || true

echo "bodies: $out/body-{false,true}.html"
