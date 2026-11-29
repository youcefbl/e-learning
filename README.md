# Taalim

E-learning platform for Algeria: courses, live classes on Zoom and Google Meet, class chats, and manual (on-site) subscription payments. Arabic (right-to-left), French and English.

- Plan: [docs/PLAN.md](docs/PLAN.md)
- Decisions taken and open questions: [docs/DECISIONS.md](docs/DECISIONS.md)
- What's built and how to try it: [docs/CHECKLIST.md](docs/CHECKLIST.md)
- Design system: [DESIGN.md](DESIGN.md)
- Specification: `../innoblast/elearning-build-prompt.md`

## Parts

| Part | Where | Who |
| --- | --- | --- |
| Public site (home, catalog, course pages) | `/` (Blade, server-rendered for SEO) | Everyone |
| App (React SPA, also the future mobile app) | `/app` → calls `/api/v1` only | Students, teachers |
| Back office (Filament) | `/admin` | Admins, office staff |
| API | `/api/v1` (OpenAPI at `/docs/api`) | App, mobile apps |

## Local setup

Requirements: Docker, Node 22 (`nvm use`).

```bash
cp .env.example .env                       # then fill APP_KEY and REVERB_* (see below)
docker compose -f docker-compose.dev.yml up -d --build
docker compose -f docker-compose.dev.yml exec app composer install
docker compose -f docker-compose.dev.yml exec app php artisan key:generate
docker compose -f docker-compose.dev.yml exec app php artisan migrate:fresh --seed
docker compose -f docker-compose.dev.yml exec app php artisan taalim:storage-setup
npm install && npm run dev                 # or npm run build
```

Generate Reverb keys with `openssl rand -hex 10` (id/key) and `openssl rand -hex 20` (secret).

| Service | Address |
| --- | --- |
| App | http://localhost:8100 (public site), http://localhost:8100/app, http://localhost:8100/admin |
| Mail (Mailpit) | http://localhost:8026 |
| Reverb (WebSockets) | localhost:8180 |
| PostgreSQL | localhost:5436 (taalim / taalim) |
| Redis | localhost:6380 |
| S3 (SeaweedFS) | http://localhost:9010 |

Demo accounts (password `password`): `admin@demo.test`, `staff@demo.test`, `teacher@demo.test` (ar), `teacher2@demo.test` (fr), `student@demo.test` (ar), `etudiant@demo.test` (fr).

## Checks

```bash
docker compose -f docker-compose.dev.yml exec app php artisan test   # Pest (PostgreSQL taalim_test)
npm run typecheck && npm run check:i18n                               # TypeScript, translation keys
npm run audit:ui                                                      # Playwright responsive/a11y audit + Impeccable
```

## Mobile apps (later)

The app under `/app` is built to be packaged with Capacitor:
- it only talks to `/api/v1` (`VITE_API_URL` sets the API origin at build time);
- inside Capacitor it signs in with a bearer token (`/api/v1/auth/token`) instead of the cookie;
- native features sit behind small adapters in `resources/app/native/` (secure storage, external links, downloads, push, app lifecycle) that the mobile build replaces with Capacitor plugins;
- CORS already allows `capacitor://localhost` and `https://localhost` (`APP_ORIGINS`).
