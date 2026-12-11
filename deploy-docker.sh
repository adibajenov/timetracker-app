#!/usr/bin/env bash
# Docker-based deploy. NOT used by CI: the droplet currently deploys with
# deploy.sh (bare-metal). Use this only on a server that has Docker installed.
#
#   bash deploy-docker.sh ghcr.io/<owner>/<repo>:<tag>
#
# The image must already be built and pushed to a registry. This script only
# syncs compose.prod.yaml, pulls the image, restarts the stack and checks health.
# Migrations run inside the web container on start (RUN_MIGRATIONS=true).
set -euo pipefail

APP_DIR=/var/www/timetracker
BRANCH=demo
HEALTH_URL=https://example.com/up

if [ $# -ne 1 ]; then
  echo "Usage: bash deploy-docker.sh <image-ref>" >&2
  exit 2
fi

IMAGE="$1"
export APP_IMAGE="$IMAGE"

cd "$APP_DIR"
compose=(docker compose -f compose.prod.yaml)

PREV_IMAGE=$(cat .deployed-image 2>/dev/null || echo "none")
echo "→ Previous image: $PREV_IMAGE"

on_failure() {
  echo "Deploy FAILED. Recent web logs:" >&2
  "${compose[@]}" logs --tail 50 web >&2 || true
  if [ "$PREV_IMAGE" != "none" ]; then
    echo "Roll back with: bash deploy-docker.sh $PREV_IMAGE" >&2
  fi
}
trap on_failure ERR

echo "→ Syncing compose files from $BRANCH"
git fetch origin "$BRANCH"
git reset --hard "origin/$BRANCH"

echo "→ Pulling $IMAGE"
"${compose[@]}" pull web

echo "→ Starting containers (waits for health; web runs migrations on start)"
"${compose[@]}" up -d --remove-orphans --wait --wait-timeout 300

echo "→ Health check"
for attempt in 1 2 3 4 5; do
  if curl -fsS --max-time 15 "$HEALTH_URL" > /dev/null; then
    break
  fi
  if [ "$attempt" -eq 5 ]; then
    echo "Health check FAILED after $attempt attempts." >&2
    false
  fi
  sleep 5
done

echo "$IMAGE" > .deployed-image
docker image prune -f > /dev/null

echo "→ Done. Deployed $IMAGE"
