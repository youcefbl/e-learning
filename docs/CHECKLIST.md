# What's built and how to try it

Setup: see [README.md](../README.md). Demo accounts use the password `password`.

| Account | Role | Language |
| --- | --- | --- |
| `admin@demo.test` | Administrator | French |
| `staff@demo.test` | Office staff | Arabic |
| `teacher@demo.test` / `teacher2@demo.test` | Teacher | Arabic / French |
| `student@demo.test` / `etudiant@demo.test` | Student | Arabic / French |

## 1. Foundation

- [x] Docker dev stack: PHP 8.4, PostgreSQL 16, Redis 7, Reverb, Horizon, scheduler, SeaweedFS (S3), Mailpit.
- [x] Roles admin / staff / teacher / student with editable permissions (Admin → Roles).
- [x] Sign-in for the web (cookie) and mobile apps (token, one per device), registration, email confirmation, password reset, two-step verification with an authenticator app and recovery codes, device list with remote sign-out, disabled accounts signed out on their next request, rate limits.
- [x] API `/api/v1` with one error format, language from `Accept-Language`, CORS for the Capacitor origins, `/api/v1/app-config`, `/health`.
- [x] App `/app`: React, Arabic right-to-left + French + English, bottom navigation on phones and side navigation on desktop, sign-in screens, home, account (profile, password, two-step, devices). Native features behind adapters for Capacitor.
- [x] Back office `/admin`: users, roles, settings (school, registration, subscriptions, live classes, test email), activity log, two-step sign-in, language switch.
- [x] Design system in `DESIGN.md` + `design/tokens.json`; self-hosted IBM Plex Sans Arabic / IBM Plex Sans.
- [x] Checks: Pest tests, translation check, `npm run audit:ui` (8 sizes, ar + fr, each role) + Impeccable.

**Try it:**
- Open http://localhost:8100/app and sign in as `student@demo.test`. Switch language with the 文A button; the layout flips.
- Account → Security → turn on two-step verification with any authenticator app, sign out, sign in again.
- Create an account at `/app/register`; the confirmation email is in Mailpit (http://localhost:8026).
- Sign in to `/admin` as `staff@demo.test`: Users, Roles and Settings are hidden.

## 2. Courses

- [x] Courses with title, summary, description and "what you will learn" in Arabic, French and English; level; teaching language; cover image; co-teachers.
- [x] Modules and lessons (text, video, PDF), free preview lessons, downloadable files, transcript field for videos. Course length and lesson count are kept up to date.
- [x] Teacher course builder in the app: drag to reorder modules and lessons, move a lesson to another module, lesson editor with formatting and autosave, uploads with progress bar straight to storage.
- [x] Review: teacher sends a draft for review; staff publish or send it back with a note (Admin → Courses, "To review" tab with a counter).
- [x] Catalog: in the app (`/app/courses`) and as public pages (`/courses`, `/courses/{slug}`) with search, level, language and teacher filters, Open Graph tags and schema.org `Course` data.

**Try it:**
- Sign in to `/app` as `teacher@demo.test` → My courses → New course. Add modules and lessons, drag them around, open a lesson, type text (it saves by itself), upload a cover in Details, then "Send for review".
- Sign in to `/admin` as `admin@demo.test` → Courses → "To review" → Publish (or Send back with a note; the teacher sees the note).
- Open http://localhost:8100/courses as a visitor, filter by level, open a course page.

## 3. Learning

- [x] Students join a course covered by their subscription, or are added by staff to a group (with or without a subscription).
- [x] Course page in the app shows progress, locked and free lessons, and the right button: start, continue, join, or "see the plans".
- [x] Lesson player: text, video (resumes where you stopped), PDF, downloads with short-lived links, transcript; curriculum beside the lesson on desktop and in a bottom sheet on phones; "Complete and continue".
- [x] Progress per lesson and per course; a course is marked completed at 100 %.
- [x] Student home: continue learning with progress bars, subscription card with the paid date, next live class (Phase 5).
- [x] Groups (Admin → Groups): course, teacher, places, students (warning when full).

## 4. Subscriptions (payment at the school office)

- [x] Plans in DZD (Admin → Plans): length in months, all courses or a selection. Demo: Monthly 2 500 DA, Quarterly 6 500 DA, Yearly 22 000 DA.
- [x] Students choose a plan in the app (Subscription page); the request appears in Admin → Subscription requests.
- [x] Staff record payments (cash, transfer, other) with an optional receipt photo, for one or several periods; double clicks record one payment.
- [x] Access until the paid date, also after "stop renewing"; refunds move the paid date back.
- [x] Every morning: lapsed subscriptions expire; reminders 7 days and 1 day before the end (email + in-app).
- [x] Payments list with daily total and filters for the cash check. `PaymentGateway` interface with `ManualGateway`, ready for Edahabia/CIB later.

**Try it:**
- As `etudiant@demo.test`, open Courses → a course → Start/Continue; mark lessons complete and watch the progress bar.
- Sign up a new student, go to Subscription, choose "Trimestriel". As `staff@demo.test` in `/admin` → Subscription requests → Record payment. The student's course page now has "Join this course".
- `docker compose -f docker-compose.dev.yml exec app php artisan taalim:subscriptions-daily` sends reminders (Mailpit) and expires lapsed subscriptions.

## 5. Live classes (Zoom and Google Meet)

- [x] Hosting accounts (Admin → Hosting accounts): Zoom (Server-to-Server OAuth), Google Meet (Workspace service account) or Test; capacity; "Test connection" with the provider's error message; secrets encrypted and never shown again.
- [x] Teachers schedule classes for their groups in the app (`/app/live/new`): times in their own time zone, account choice, capacity warning, overlap check.
- [x] Meetings are created in the background and retried on temporary errors; on failure the teacher gets an email and in-app notice with the reason, and a Retry button.
- [x] Students see their classes with local time, a countdown and the state (preparing link, upcoming, open, live, ended, cancelled). The join button opens 15 minutes before; the teacher's button opens a fresh host link.
- [x] Reschedule and cancel (students are told), reminders 1 day and 1 hour before, attendance after the class.
- [x] Admin → Live classes: overview with failed classes counted in the menu.

**Try it:**
- As `teacher@demo.test` open Live: two demo classes start in a few minutes ("Start the class"). Schedule a new one with the "Compte de test" account.
- As `student@demo.test` (Groupe A) the home screen shows the next class; the join button opens a pretend Meet link.
- With real Zoom credentials: Admin → Hosting accounts → New → Zoom → Test connection.

## 6. Messaging

- [x] A chat per group (students and their teachers), created automatically; a support thread per student answered by the office (Messages → Support inbox).
- [x] Real-time through Reverb (Pusher protocol), with a "reconnecting" banner and catch-up after reconnection; works with the website cookie and the mobile token.
- [x] Messages sent instantly with a "sending / sent / not sent — retry" state; retries never duplicate (`client_uuid`). Older messages load on demand; unread counts and a "new messages" marker.
- [x] Edit for 15 minutes, delete (author, group teachers, staff), resolve/reopen support threads.
- [x] Notifications page and bell with counts (live class reminders and changes, subscription activated/ending).

**Try it:** sign in as `student@demo.test` and `teacher@demo.test` in two browsers, open Messages → "Groupe A — samedi" in both and write. As `staff@demo.test`, open Messages → Support inbox. `node scripts/smoke-realtime.mjs` checks real-time delivery automatically.

## 7. API and mobile readiness

- [x] `docs/openapi.json` generated from the code and tested to cover every `/api/v1` route; browsable at `/docs/api` (admins only in production).
- [x] `GET /api/v1/app-config`: languages, minimum app version, feature flags, real-time settings. Apps below the minimum version see "please update".
- [x] Push notification channel (`toPush()` on reminders and changes) to devices that reported a token; logs only until the apps exist.
- [x] Standalone mobile bundle: `VITE_API_URL=https://… npm run build:mobile` → `dist-mobile/`, plus `capacitor.config.json`. Steps for the apps in `docs/MOBILE.md`.

## 8. Back office and teachers

- [x] Dashboard: payments this month vs last month, active subscriptions and those ending this week, open requests, upcoming classes and link problems, courses to review; payments per month chart.
- [x] Reports: payments by method and plan, course engagement, live class attendance per group, for any dates, each as CSV.
- [x] Exports of payments, subscriptions and group students.
- [x] Teachers: "My groups" on the home screen with each student's progress, last activity and classes attended.

## 9. Hardening and delivery

- [x] Production Docker image (`docker/prod`), `docker-compose.prod.yml`, `deploy/deploy.sh`, `deploy/env.production.example`, `DEPLOY.md` (server, DNS, storage, install, updates, backups, monitoring, load test, security).
- [x] End-to-end test of the main journey: `npm run test:e2e`.
- [x] Load test: `php artisan taalim:loadtest-seed` + `loadtest/student-journey.js` (k6).
- [x] Branded error pages (404, 403, 419, 429, 500, 503), placeholder app icons and web manifest, privacy and terms pages (to review, decision G).
- [x] CI workflow (`.github/workflows/ci.yml`: Pint, Pest on PostgreSQL, TypeScript, translations, build) and Dependabot.
- [x] `review-prompt.md` for an independent review.

## After the phases

- [x] Dark theme on every screen: app, public site, back office, error pages. Auto (follows the device) by default.
- [x] `npm run audit:ui` also checks text contrast (WCAG AA); `AUDIT_THEME=dark npm run audit:ui` runs the same pass in dark.

**Try it:**
- In the app: Account → Appearance → Dark. Open the public site or `/admin`: they follow the same choice.
- Leave it on Auto and switch your phone or computer to dark mode.
- [x] Launch-readiness review fixed (see [REVIEW-RESPONSE.md](REVIEW-RESPONSE.md)): paid access to live classes, refunds, cancelled classes, meeting retries, rescheduling, attendance, uploads, health checks, image contents, 320 px layouts.
- [x] Public plans page `/plans`, "Needs attention" on the back-office dashboard, "Your class opens now" on the student home.

**Try it:**
- As `teacher@demo.test`: open a live class → Change the class; copy the student link.
- As `admin@demo.test`: the dashboard starts with "Needs attention". Settings → Subscriptions → How to pay, then open `/plans`.

## Security and fraud (see [SECURITY-PLAN.md](SECURITY-PLAN.md), decisions 59–79)

- [x] One sign-in at a time for students, 2 new devices per 30 days, new-device email with "This wasn't me", Account → Security lists every sign-in. Teachers and staff are not limited. On in production only (`ENFORCE_ONE_SIGN_IN`).
- [x] Videos: 10-minute links, no download button, moving watermark (name, phone digits, reference code), own fullscreen.
- [x] Limits per account on lessons, videos and files; every open is logged; "Accounts to check" with flags; pause an account's lessons.
- [x] Each student's PDF stamped with their email and reference code; "view only" PDFs read in the app.
- [x] Teachers see students' names only.
- [x] Cloudflare Turnstile (when its keys are set), throwaway emails refused, trusted proxies only, content security policy (report mode first).
- [x] Refunds need their own permission and are shown to the other admins; free access needs a reason; cash by staff member; receipts with a QR check page.
- [x] Zoom: each student's own link, one device at a time.
- [x] Security tab in the activity log, role changes logged, evidence export, terms and privacy text.
- [ ] Decisions left: DRM video service (L), leaked-password check (N). Stamping Word/PowerPoint files needs LibreOffice in the image.

**Try it** (locally the one-sign-in rule is off: add `ENFORCE_ONE_SIGN_IN=true` to `.env` to try it):
- Sign in as `student@demo.test` in two browsers: the first one is signed out with a message. A third new browser is refused; as `admin@demo.test`, Users → the student → Sign-ins → Reset device limit.
- As the student, open a lesson with a video: no download button, the watermark moves across it. Open its PDF: the footer carries the email and reference code.
- As `admin@demo.test`: Settings → Security (limits); People → Accounts to check; Users → search a reference code; Reports → Cash by staff member; Activity log → Security.
- As the student: Subscription → Receipt opens the receipt; open the same link signed out to see the check page.
