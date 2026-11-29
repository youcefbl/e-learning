# Load test results

Target from the specification: 1,000 concurrent users for 30 minutes, p95 under 500 ms, under 1 % errors.

## Reference run (29 Nov 2026)

| | |
| --- | --- |
| Setup | Production image (`docker/prod`, FrankenPHP + Octane, 32 workers) with PostgreSQL 16, Redis 7, Reverb, Horizon, via `docker-compose.prod.yml` + `loadtest/compose.local.yml` |
| Machine | 16 cores, 31 GB RAM; k6 ran on the same machine |
| Script | `loadtest/student-journey.js`: open the app, catalog, course outline, lesson, 3–4 progress saves, conversations and messages, 10 % send a message, live classes |
| Load | 1,000 virtual students: 5 min ramp-up, **30 min at 1,000**, 2 min ramp-down |

| Result | Value | Target |
| --- | --- | --- |
| Requests | 609,843 (271/s on average) | |
| p95 response time | **14.2 ms** (p99 16.7 ms, max 182 ms) | < 500 ms ✓ |
| p95 lesson | 11.1 ms | < 500 ms ✓ |
| p95 send message | 14.4 ms | < 500 ms ✓ |
| Errors | **0.00 %** | < 1 % ✓ |
| CPU at full load | web ≈ 1.8 cores, PostgreSQL ≈ 1 core, Horizon/Redis/Reverb < 0.1 | |

## First run, and what changed

The first run (same script) failed: p95 690 ms and 20.75 % errors.
- **Errors:** all on public endpoints (`app-config`, `catalog`), HTTP 429 from the per-IP rate limit, because every virtual user came from one IP. Real users on Algerian mobile networks also share IPs (CGNAT). Rate limits are now per account for signed-in users and 1,200/min per IP for anonymous requests (decision 38).
- **Latency:** Laravel booted on every request. Production now runs in FrankenPHP worker mode with Octane (decision 37).

## Caveats

- k6 and the server shared one machine, and the network was local: real latency adds the trip from Algeria to the server (often 30–80 ms to Europe).
- Video and file bytes come from S3/CDN, not from this server; the test covers the API that signs those links.
- A production VPS will have fewer cores. At the measured usage (~3 cores at 271 requests/s), a 4 vCPU / 8 GB server has headroom for this load; run the same test on the real server before opening to everyone (`DEPLOY.md`, section 8).
