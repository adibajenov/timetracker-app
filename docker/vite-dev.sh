#!/bin/sh
# Starts the Vite dev server inside the dev container.
set -eu

cd /var/www/html

if [ ! -x node_modules/.bin/vp ]; then
    echo "[vite] node_modules is missing, running npm ci"
    npm ci
fi

rm -f public/hot public/fonts-manifest.dev.json

# Listen on all interfaces so the published port is reachable from the host.
npm run dev -- --host 0.0.0.0 --port 5173 --strictPort &
VITE_PID=$!
trap 'kill "$VITE_PID" 2>/dev/null || true' INT TERM

# laravel-vite-plugin writes the bind address (0.0.0.0) into public/hot and
# public/fonts-manifest.dev.json, and browsers cannot load assets from 0.0.0.0.
# Point both at 127.0.0.1 instead (not "localhost": on some Windows/WSL setups
# browsers resolve localhost to ::1 first and get "connection refused").
i=0
while { [ ! -f public/hot ] || [ ! -f public/fonts-manifest.dev.json ]; } && [ "$i" -lt 120 ]; do
    sleep 1
    i=$((i + 1))
done
for f in public/hot public/fonts-manifest.dev.json; do
    [ -f "$f" ] && sed -i 's#//0\.0\.0\.0#//127.0.0.1#g' "$f"
done

wait "$VITE_PID"
