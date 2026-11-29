# Taalim: build plan

Specification: `../innoblast/elearning-build-prompt.md`. Open decisions: `docs/DECISIONS.md`.

## Stack

| Part | Choice |
| --- | --- |
| Backend | Laravel 13, PHP 8.4 |
| Database | PostgreSQL 16 |
| Cache, sessions, queues | Redis 7; Horizon runs the queues |
| Real-time | Laravel Reverb (Pusher protocol), scaled through Redis |
| Auth | Fortify (headless: login, register, reset, email verification, 2FA) + Sanctum (cookie sessions for the web, bearer tokens for the apps) |
| Student and teacher app | React 19 + TypeScript SPA under `/app` (Vite, Tailwind 4, Radix-based components, React Router, TanStack Query, i18next). Runs in the browser and later inside Capacitor |
| Public site | Server-rendered Blade (catalog, course page, plans, legal) for SEO and link previews |
| Admin | Filament 5 under `/admin` |
| Files | S3-compatible storage (SeaweedFS locally), private by default, signed URLs, CDN in production |
| API docs | OpenAPI generated from the code (Scramble) and checked in tests |
| Tests | Pest (backend), Playwright (end-to-end + UI audit + Impeccable), k6 (load) |

Local development runs in Docker:

| Service | Address |
| --- | --- |
| App | http://localhost:8100 |
| Reverb | :8180 |
| PostgreSQL | :5436 |
| Redis | :6380 |
| S3 | :9010 |
| Mailpit | http://localhost:8026 |

Vite runs on the host with Node 22.

## Main tables

- **People:** `users` (locale, timezone, avatar, is_active), roles and permissions (spatie), `devices` (platform, push token, app version), `personal_access_tokens`.
- **Courses:**
  - `courses`: translatable title/summary/description; level; language; status draft/review/published/archived; cover; teacher owner.
  - `course_teacher` (assigned teachers).
  - `modules`, `lessons`: type text/video/pdf/mixed; content; duration; sort; free preview flag.
  - `lesson_resources`: private files.
  - `media`: object-storage files with type, size and processing status.
- **Groups:** `class_groups` (a cohort of a course), `enrollments` (student × course × optional group, source, status).
- **Progress:** `lesson_progress` (student × lesson: position, completed_at), and computed course progress.
- **Plans and payments:**
  - `plans`: price in DZD, duration in months, all courses or a course list, active flag.
  - `subscriptions`: student, plan, status pending/active/expired/cancelled, `paid_until`.
  - `payments`: subscription, amount, method cash/transfer/other, reference, receipt file, period start/end, recorded_by, refunded_at, gateway `manual` (future gateways reuse this table).
- **Live classes:**
  - `hosting_accounts`: provider zoom/google; owner org or teacher; encrypted credentials; capacity; status connected/error.
  - `live_classes`: course, group, teacher, provider, hosting account, starts_at UTC, duration, status scheduled/pending_link/ready/live/ended/cancelled/failed, provider ids, join URL, sync state, last error.
  - `live_attendance`: user or unmatched name/email, joined_at, left_at, source.
- **Messaging:**
  - `conversations`: type class_group/support; group or student; status open/resolved.
  - `conversation_members`: last_read_message_id, muted.
  - `messages`: client_uuid for idempotent send; body; attachments; edited/deleted.
- **Other:** `announcements`, `notifications` (Laravel), `audit log` (activitylog), `settings`.

## API outline (`/api/v1`, JSON, cursor pagination)

| Area | Endpoints |
| --- | --- |
| Auth | `auth/token`, `auth/logout`, `auth/devices`, `me` |
| Catalog | `catalog/courses`, `catalog/courses/{slug}`, `plans` |
| Learning | `my/courses`, `courses/{id}/outline`, `lessons/{id}`, `lessons/{id}/progress`, `resources/{id}/download` |
| Subscriptions | `my/subscription`, `subscription-requests` |
| Live | `live-classes`, `live-classes/{id}/join`; teacher create/update/cancel/start |
| Messages | `conversations`, `conversations/{id}/messages`, `conversations/{id}/read`, `support/conversations` |
| Teacher | `teacher/courses` (CRUD, modules, lessons, uploads), `teacher/groups/{id}/roster`, `teacher/announcements` |
| Misc | `notifications`, `app-config` |

## Phases

1. **Foundation:** Docker, Laravel + Fortify + Sanctum + roles, the `/app` SPA shell (routing, API client, auth screens, i18n with RTL, design tokens), `DESIGN.md`, Filament admin, audit log, settings, UI audit script.
2. **Courses:** courses, modules, lessons, media uploads to S3, drafts, preview, publishing, public catalog pages.
3. **Learning:** enrollment, lesson player, progress and resume, resources with signed URLs, student home.
4. **Subscriptions (manual):** plans, requests, payment recording, access rules, reminders, `PaymentGateway` interface.
5. **Live classes:** hosting accounts, Zoom + Google Meet behind one interface, jobs, join gate, attendance, capacity flags.
6. **Messaging:** class chats, support inbox, Reverb, unread counts, notifications layer.
7. **API and mobile readiness:** completeness, OpenAPI, devices/push interface, app-config, native adapters, Capacitor origins.
8. **Admin and teacher completion:** reports, exports.
9. **Hardening and delivery:** end-to-end test, load test, Impeccable audit, production Docker setup, deployment guide, review prompt.

Each phase ends with migrations + seeders + tests + UI audit, and one commit.
