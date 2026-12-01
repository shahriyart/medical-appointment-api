#!/usr/bin/env bash
set -euo pipefail
ROOT="$(git rev-parse --show-toplevel)"
OUT="$ROOT/release-$(git rev-parse --short HEAD).zip"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

git -C "$ROOT" archive HEAD | tar -x -C "$TMP"
cd "$TMP"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
if [ -f package.json ]; then
  npm ci
  npm run build          # خروجی: public/build
fi
rm -rf node_modules tests .github
zip -qr "$OUT" . -x '.git/*' '.env' '.env.*'
echo "ساخته شد: $OUT"