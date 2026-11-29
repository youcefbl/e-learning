# Deploying Taalim on a VPS

One server runs everything in Docker: the website and API (FrankenPHP with automatic HTTPS, Laravel kept in memory by Octane workers), WebSockets (Reverb), queues (Horizon), the scheduler, PostgreSQL and Redis. Videos and files go to an S3-compatible bucket behind a CDN.

## 1. Server

- Ubuntu 24.04 LTS, 4 vCPU / 8 GB RAM / 80 GB SSD for up to ~1,000 students online at once (see "Load test" below). Start with 2 vCPU / 4 GB for a pilot.
- A location close to Algeria (for example Paris, Frankfurt or Marseille) keeps latency low.
- Firewall: open 22, 80, 443 (TCP) and 443 (UDP, HTTP/3). Everything else closed.
- Install Docker Engine and the compose plugin (`https://docs.docker.com/engine/install/ubuntu/`), and git.

## 2. DNS

| Record | Points to |
| --- | --- |
| `taalim.innoblast.net` (A) | server IP |
| `ws.taalim.innoblast.net` (A) | server IP (WebSockets) |
| `cdn.taalim.innoblast.net` (CNAME) | your CDN / public bucket |

## 3. Object storage

Create two buckets with any S3-compatible provider (Cloudflare R2, Backblaze B2, Scaleway, OVH, AWS):
- `taalim-private`: **private**. Videos, PDFs, receipts. Served through short-lived signed links.
- `taalim-public`: public read, behind the CDN. Course covers and avatars.

Create an access key limited to these two buckets. Allow CORS on `taalim-private` for `PUT` and `GET` from `https://taalim.innoblast.net`, `capacitor://localhost` and `https://localhost` (uploads go straight from the browser to the bucket).

**Uploads:** browsers write only to `incoming/` keys of the private bucket; the server copies each file to its final key before checking it, so a signed URL can never change a file in use. Add a lifecycle rule on `taalim-private` that deletes objects under `incoming/` after 1 day (leftovers of abandoned or repeated uploads). Signed URLs include the exact size. AWS S3 refuses a file of another size; check that your provider does too (the SeaweedFS used in development accepts it). Either way the server checks the size and the real file type when the upload is confirmed, and deletes a file that doesn't match before it can be used.

## 4. First install

```bash
git clone <repository> /opt/taalim && cd /opt/taalim
cp deploy/env.production.example .env
nano .env                         # fill every value marked CHANGE
docker build -f docker/prod/Dockerfile -t taalim:latest .
docker compose -f docker-compose.prod.yml run --rm web php artisan key:generate --show   # paste into APP_KEY
./deploy/deploy.sh                # builds, migrates, starts, checks /health
docker compose -f docker-compose.prod.yml run --rm web php artisan taalim:create-admin
```

Then sign in at `https://taalim.innoblast.net/admin` and:
1. **Settings:** school name, support email and phone, languages, registration on/off. Send a test email.
2. **Plans:** check the prices (demo prices are not created in production).
3. **Hosting accounts:** add the Zoom and/or Google account and press "Test connection".
4. **Users:** create the office staff and teachers. **Groups:** create the groups.

## 5. Updates

```bash
cd /opt/taalim && git pull && ./deploy/deploy.sh
```
Migrations run while the old version still serves traffic, so they must be backwards compatible (add columns, don't rename in one step). Horizon restarts its workers after the new image starts.

## 6. Backups

- **Database:** daily dump kept 14 days, copied off the server:
  ```bash
  # /etc/cron.d/taalim-backup
  30 2 * * * root cd /opt/taalim && docker compose -f docker-compose.prod.yml exec -T pgsql pg_dump -U taalim -Fc taalim > /var/backups/taalim-$(date +\%F).dump && find /var/backups -name 'taalim-*.dump' -mtime +14 -delete
  ```
  Copy `/var/backups` to another provider (rclone to a second bucket). Test a restore every term: `pg_restore -d taalim_restore file.dump`.
- **Files:** turn on versioning (or replication) on both buckets.
- **.env:** keep a copy in a password manager. Without `APP_KEY`, stored Zoom/Google secrets cannot be decrypted.

## 7. Monitoring

- `https://taalim.innoblast.net/health/full` returns 200 when the database, Redis, queue workers (running, jobs waiting under 5 minutes), scheduler (heartbeat in the last 3 minutes), file storage and WebSocket server all answer; the JSON says which part failed. Point an uptime monitor at it (UptimeRobot, Better Stack).
- `/health` checks only what serving pages needs (database, Redis, cache). Docker and `deploy/deploy.sh` call it on the private port 8081 inside the container and require HTTP 200; a redirect or error stops the rollout.
- Horizon dashboard: `/horizon` (admins only). Failed jobs show here (meeting creation, emails).
- Logs: `docker compose -f docker-compose.prod.yml logs -f web horizon reverb`; Laravel logs in the `storage` volume (`storage/logs`, daily files).

## 8. Load test (before opening to all students)

On a **staging** copy with demo data (never on production data):
```bash
# The seeder refuses APP_ENV=production; tokens go to the writable storage volume, then out of the container.
docker compose -f docker-compose.prod.yml run --rm -e APP_ENV=staging web php artisan taalim:loadtest-seed --users=1000 --output=storage/loadtest-tokens.json
docker compose -f docker-compose.prod.yml run --rm --entrypoint cat web storage/loadtest-tokens.json > loadtest/tokens.json
docker run --rm -i --network host -v "$PWD/loadtest:/scripts" grafana/k6 run -e BASE_URL=https://staging.taalim.innoblast.net /scripts/student-journey.js
```
Pass: p95 under 500 ms and under 1 % errors with 1,000 virtual students for 30 minutes. If p95 is too high, raise `PHP_WORKERS` (about 2 per CPU core) and the server size, then run it again. Results of the reference run: `docs/LOADTEST.md`.

Run the load test from another machine when possible: k6 itself uses CPU, and all 1,000 virtual students then share one IP, so they count against the anonymous per-IP limit on public pages.

## 9. Security checklist

- `APP_DEBUG=false`, `APP_ENV=production` (the entrypoint caches config at start).
- After changing `.env`, restart the containers (`docker compose -f docker-compose.prod.yml up -d --force-recreate web reverb horizon scheduler`): workers keep the old config in memory until restarted.
- Only ports 80/443 open; PostgreSQL and Redis are not published.
- Admin and staff accounts use two-step verification (Profile → Two-step verification).
- Rotate `REVERB_APP_SECRET`, S3 keys and SMTP passwords if a staff member with server access leaves.
- API docs (`/docs/api`) are visible to admins only in production.
