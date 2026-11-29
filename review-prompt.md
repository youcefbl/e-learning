# Review prompt: Taalim

You are reviewing **Taalim**, an e-learning platform for Algeria (Laravel 13 / PHP 8.4, PostgreSQL, Redis, Reverb, Horizon, Filament 5 back office, React 19 SPA under `/app` that will also be packaged with Capacitor). Specification: `../innoblast/elearning-build-prompt.md`. Decisions: `docs/DECISIONS.md`. What was built: `docs/CHECKLIST.md`.

Read the code; run things when it helps (`docker compose -f docker-compose.dev.yml up -d`, `php artisan test`, `npm run typecheck`, `npm run audit:ui`, `npm run test:e2e`). Write findings to `storage/review/REVIEW.md`, most serious first, each with: file and line, what goes wrong (a concrete scenario), and a suggested fix. Mark each P0 (data loss, security, money, access), P1 (wrong behaviour users will hit), P2 (quality, maintainability). Don't list style preferences.

Check in particular:

1. **Access control.** Can a student open a lesson, download a file, join a live class, read a chat or a support thread they shouldn't? Check every `/api/v1` route against `CourseAccess`, `Messaging::canAccess`, `LiveClasses::canAttend` and the policies. Try teachers on other teachers' courses and groups, staff on admin-only screens, disabled accounts, unverified emails.
2. **Money.** `Subscriptions::recordPayment` and `refund`: period arithmetic (month ends, leap years, Africa/Algiers vs UTC dates), double submits, concurrent payments for the same subscription, refunds in the middle of stacked periods, cancelled subscriptions.
3. **Auth.** Cookie vs token flows (`LoginFlow`), the two-factor challenge (replay, expiry, brute force), password reset, email verification links, device revocation, CSRF on cookie requests, CORS origins.
4. **Live classes.** Zoom and Google calls (`app/Services/Live/Providers`): request bodies against the current provider docs, token caching, retries and failure states in `SyncMeeting`, overlap checks, time zones, the join window, attendance matching.
5. **Real-time and messaging.** Channel authorisation, idempotent sends (`client_uuid`), unread counts, edits/deletes, what the app does when the WebSocket drops.
6. **Uploads and files.** Signed upload/download URLs, size and type checks, files owned by someone else, HTML cleaning of lesson text (XSS), receipt uploads.
7. **Performance.** N+1 queries in list endpoints and Filament tables, missing indexes for the queries used, payloads on phone connections. The target is 1,000 concurrent users, p95 < 500 ms (`loadtest/student-journey.js`).
8. **Mobile readiness.** Anything in `resources/app` that assumes a browser, a cookie or the `/app` path and would break inside Capacitor (`docs/MOBILE.md`).
9. **UI and accessibility.** RTL issues, untranslated text, missing states (loading, empty, error), 44 px targets, focus handling in dialogs and the chat, screen reader labels.
10. **Deployment.** `docker/prod`, `docker-compose.prod.yml`, `deploy/deploy.sh`, `DEPLOY.md`: would a first install on a fresh VPS work as written? Secrets, backups, migrations while serving traffic.
