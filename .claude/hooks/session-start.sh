#!/bin/bash
# Installs PHP 8.4 and the project's dependencies in Claude Code cloud sessions.
# The container ships PHP 8.3 and blocks the PHP download sites and the Ondrej PPA,
# so PHP 8.4 is taken from the official Docker image through the Google registry mirror.
set -euo pipefail

if [ "${CLAUDE_CODE_REMOTE:-}" != "true" ]; then
  exit 0
fi

cd "${CLAUDE_PROJECT_DIR:-$(pwd)}"

PHP_IMAGE="library/php"
PHP_TAG="8.4-cli-bookworm"
REGISTRY="https://mirror.gcr.io/v2/${PHP_IMAGE}"

php_is_84() {
  /usr/local/bin/php -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' 2>/dev/null
}

install_php_84() {
  if php_is_84; then
    return
  fi

  apt-get install -y -qq --no-install-recommends \
    ca-certificates libargon2-1 libcurl4t64 libonig5 libreadline8t64 \
    libsodium23 libsqlite3-0 libssl3t64 libxml2 zlib1g >/dev/null

  local work
  work="$(mktemp -d)"
  local accept="application/vnd.oci.image.index.v1+json, application/vnd.docker.distribution.manifest.list.v2+json, application/vnd.oci.image.manifest.v1+json, application/vnd.docker.distribution.manifest.v2+json"

  curl -fsSL -H "Accept: ${accept}" "${REGISTRY}/manifests/${PHP_TAG}" -o "${work}/index.json"
  local manifest_digest
  manifest_digest="$(python3 -c '
import json, sys
index = json.load(open(sys.argv[1]))
for m in index["manifests"]:
    p = m.get("platform", {})
    if p.get("os") == "linux" and p.get("architecture") == "amd64":
        print(m["digest"])
        break
' "${work}/index.json")"

  curl -fsSL -H "Accept: ${accept}" "${REGISTRY}/manifests/${manifest_digest}" -o "${work}/manifest.json"

  mkdir -p "${work}/root"
  python3 -c '
import json, sys
for layer in json.load(open(sys.argv[1]))["layers"]:
    print(layer["digest"])
' "${work}/manifest.json" | while read -r digest; do
    curl -fsSL "${REGISTRY}/blobs/${digest}" \
      | tar -xz -C "${work}/root" --wildcards 'usr/local/*' 2>/dev/null || true
  done

  cp -a "${work}/root/usr/local/." /usr/local/
  rm -rf "${work}"

  php_is_84 || { echo "PHP 8.4 install failed" >&2; exit 1; }
}

install_php_84
hash -r

echo "PHP: $(php -r 'echo PHP_VERSION;')"

if [ ! -f .env ]; then
  cp .env.example .env
fi

export COMPOSER_ALLOW_SUPERUSER=1
# Packages are cloned from GitHub (dist downloads from api.github.com are blocked in cloud sessions).
if ! composer install --no-interaction --prefer-source; then
  echo "composer install failed; vendor/ is incomplete (see .claude/hooks/session-start.sh)" >&2
fi

if ! grep -qE '^APP_KEY=.+' .env; then
  php artisan key:generate --no-interaction || true
fi
