#!/usr/bin/env bash
# Build the image from the current checkout and roll it out on this server.
#   ./deploy/deploy.sh            (run from the project folder on the VPS)
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="$(git rev-parse --short HEAD)"
export TAALIM_VERSION="$VERSION"
COMPOSE="docker compose -f docker-compose.prod.yml"

echo "→ Building taalim:${VERSION}"
docker build -f docker/prod/Dockerfile -t "taalim:${VERSION}" -t taalim:latest .
./deploy/check-image.sh "taalim:${VERSION}"

echo "→ Starting database and Redis"
$COMPOSE up -d pgsql redis

echo "→ Migrating (the site stays up; migrations must be backwards compatible)"
$COMPOSE run --rm web php artisan migrate --force
$COMPOSE run --rm web php artisan db:seed --class=ProductionSeeder --force

echo "→ Restarting services"
$COMPOSE up -d --remove-orphans web reverb horizon scheduler
$COMPOSE exec -T horizon php artisan horizon:terminate || true

echo "→ Health check"
for i in $(seq 1 30); do
  # The private readiness port answers only /health; anything but HTTP 200 (e.g. a redirect) fails.
  code="$($COMPOSE exec -T web curl -s -o /dev/null -w '%{http_code}' --max-time 4 http://localhost:8081/health 2>/dev/null || true)"
  if [ "$code" = "200" ]; then
    echo "✓ taalim:${VERSION} is live"; exit 0
  fi
  sleep 2
done
echo "✗ Health check failed: docker compose -f docker-compose.prod.yml logs web" >&2
exit 1
