#!/usr/bin/env bash
# Fails if a release image contains files that must stay out of it: environment files, load-test
# tokens, test reports, screenshots, tests. Usage: deploy/check-image.sh taalim:<version>
set -euo pipefail
IMAGE="${1:?usage: deploy/check-image.sh <image>}"

found="$(docker run --rm --entrypoint sh "$IMAGE" -c '
  find /app -path /app/vendor -prune -o \( \
    -name ".env" -o -name ".env.*" -o -name "tokens.json" -o -name "*.key" \
    -o -path "/app/tests" -o -path "/app/loadtest" -o -path "/app/storage/ui-audit" \
    -o -path "/app/storage/review" -o -path "/app/storage/explore" -o -path "/app/storage/app/private/*" \
    -o -name "*.png" -path "/app/storage/*" -o -path "/app/frankenphp" \
  \) -print
')"

if [ -n "$found" ]; then
  echo "✗ The image contains files that must not ship:" >&2
  echo "$found" >&2
  exit 1
fi
echo "✓ No local secrets or test files in $IMAGE"
