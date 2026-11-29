# Decisions

Decisions taken while building, with the reason, and the ones left for you. Change any of them: tell the agent which one.

## Taken (change if you disagree)

| # | Decision | Why |
| --- | --- | --- |
| 1 | Brand "Taalim", domain `taalim.innoblast.net` (placeholders) | You asked for placeholders. Both live in `.env` / settings |
| 2 | PHP 8.4 (not 8.3) | VPS hosting, no shared-host limit; latest packages (activity log 5) need it |
| 3 | Student/teacher area is a React SPA under `/app` calling only `/api/v1`; public pages server-rendered; admin in Filament | Capacitor packages the web app itself, so the app must be self-contained (no server-driven pages). Server-rendered public pages keep SEO and Facebook/WhatsApp previews |
| 4 | Not using the Laravel React (Inertia) starter kit | Inertia is server-driven and doesn't fit a Capacitor bundle. Its accessible UI components (Radix-based) are reused |
| 5 | React Router + TanStack Query | Widely used, simple, works the same in a browser and a web view |
| 6 | Sanctum cookies for the web app, bearer tokens for mobile; Fortify for auth flows | One auth system for both, standard in Laravel |
| 7 | SeaweedFS for local S3 storage | MinIO stopped publishing free Docker images in 2025. Production uses any S3 provider |
| 8 | Manual on-site payments only; a `PaymentGateway` interface with `ManualGateway` | Your instruction. Edahabia/CIB can be added later as a second gateway |
| 9 | Access lasts until the end of the last paid period, also after cancelling | Same as the spec; also what Coursera/Udemy-style subscriptions do |
| 10 | A fourth role, **office staff** (`staff`): support inbox, payments, enrollments, groups; no users/settings | Schools have a front office that takes cash and answers parents. Moodle and most LMSs have a similar "manager" role. Admins can edit its permissions |
| 11 | Back office (`/admin`) is for admins and staff only; teachers work in the app | Teachers need the same screens on phone and web, which the app gives; Filament stays an office tool |
| 12 | The app signs in through `/api/v1/auth/*` (Fortify's own routes are off; its actions and 2FA logic are reused) | One flow for cookies (web) and tokens (mobile). The two-factor step uses a short encrypted challenge, so it needs no server session |
| 13 | Admin two-factor uses the same authenticator secret as the app | A user sets it up once |
| 14 | Passkeys off in v1 | Support inside mobile web views is uneven; can be added later |
| 15 | Arabic screens use Western digits (0–9) | Usual in Algeria (prices, phone numbers, schedules) |
| 16 | Self-registration creates students only, password minimum 8 characters | Coursera/Udemy pattern; staff accounts are created by an admin (`php artisan taalim:create-admin` for the first one) |
| 17 | Course title, summary, description and outcomes are translatable; modules and lessons are written in the course's own language | Udemy and Coursera courses have one teaching language; only the catalog card needs translating |
| 18 | First publication goes through review (draft → review → published); after that, teacher edits go live immediately | Udemy reviews a course once before publishing. Re-reviewing every typo fix slows teachers down. Admins can archive at any time |
| 19 | Files upload straight from the browser/app to S3 with a signed URL, then the app confirms | Videos up to 2 GB never pass through PHP; works the same inside Capacitor |
| 20 | Lesson text uses a rich-text editor (TipTap) whose HTML is cleaned again on the server | Teachers expect bold, lists, headings and links (as in Udemy/Moodle); cleaning on the server keeps scripts out |
| 22 | Students join a course themselves when their plan covers it; staff can also enroll them (from a group) with "granted by the school" access that needs no subscription | Coursera Plus pattern for self-service; schools also give free places (scholarships, staff children) |
| 23 | A payment covers whole plan periods starting the day after the current paid date (or today after a lapse); several periods can be paid at once | Paying early never loses days; families often pay a term at once |
| 24 | Students request a plan in the app; the request appears in Admin → Subscription requests with a counter, and recording the payment closes it | No online payment in v1, but the office sees who wants to pay |
| 25 | Reminders by email and in-app 7 days and 1 day before the end (editable in Settings) | Common practice for subscriptions (Udemy/Coursera send similar reminders) |
| 26 | Money shown as "2 500 DA" / "2 500 د.ج" with a space between thousands; dates with month names | Usual in Algeria; avoids 2.500 vs 2,500 confusion |
| 27 | Live classes belong to a group; one hosting account hosts one class at a time (overlaps refused) | Zoom licence rule; avoids two teachers sharing one Zoom user at the same hour |
| 28 | Join button opens 15 minutes before the start (setting) and closes 15 minutes after the end; links open outside the app | Same as Zoom/Classroom habits; Capacitor web views can't host Zoom/Meet |
| 29 | Google Meet through a Workspace service account with domain-wide delegation, acting as one organiser | Server-side, no per-teacher Google sign-in. Needs a Google Workspace (decision E) |
| 30 | A "Test" meeting account type creates pretend links | Lets the school try the whole flow (and the demo) before connecting Zoom or Google |
| 31 | Attendance = join clicks in the app + the provider's participant report 20 minutes after the end, matched by email then name | Zoom reports need a Pro plan; Meet reports need Workspace. Join clicks work everywhere |
| 32 | Class chats are per group (students + teachers); support is one thread per student, answered by staff in the app's Messages screen | Like Google Classroom streams and a helpdesk inbox; staff already have accounts, no extra tool |
| 33 | Messages can be edited for 15 minutes; authors, teachers of the group and staff can delete | WhatsApp/Slack-like editing window; moderation for class chats |
| 34 | Push notifications go through a `PushSender` interface that only logs in v1 | No mobile app yet; an FCM sender plugs in later without touching notifications |
| 35 | Production: one VPS with Docker (FrankenPHP with automatic HTTPS, Reverb on its own `ws.` subdomain), files on S3 + CDN | Simple to run for one school; Reverb's `/app/{key}` path would clash with the student app on the main domain |
| 36 | Reports in the back office (payments by method and plan, course engagement, live attendance) with CSV exports (UTF-8 with BOM for Excel) | What the office asks for at the end of a month; Excel opens Arabic correctly with the BOM |
| 37 | Production runs Laravel in FrankenPHP worker mode (Octane): the app boots once per worker | The first 1,000-user load test without it reached p95 690 ms; worker mode removes the per-request boot. Settings are reloaded per request |
| 38 | API rate limits per account for signed-in users (240/min) and per IP for anonymous requests (1,200/min) | Algerian mobile carriers share IPs between many users (CGNAT); a low per-IP limit would block whole neighbourhoods |
| 21 | Lessons move between modules with a "Move to" menu; drag and drop reorders within a list | Works with touch, mouse and keyboard; cross-list dragging is fiddly on phones |
| 39 | "Continue" opens the lesson the student was on, or the next one not completed once that lesson is done (`resume_lesson` in the API) | Same as Udemy and Coursera; before, finishing a lesson and leaving sent the student back to the finished lesson |
| 40 | The app retries a request that failed for a passing reason (no network, 408, 429, 5xx) up to three times; if the sign-in check still fails, it shows "No connection" with a retry button instead of the sign-in page | On a weak mobile connection the app used to look signed out and ask for the password again |
| 41 | User-written text (titles, messages, descriptions) is shown with its own direction (`dir="auto"`, `<bdi>`, Unicode isolates) | French course text inside the Arabic interface (and the reverse) had its punctuation on the wrong side |
| 42 | The "Test" meeting account links to a `/demo-meeting/{id}` page on the site that says it is a demo | Its old links pointed to a made-up domain and opened a browser error |
| 43 | Dark theme everywhere (app, public site, back office, error pages). Choice of Auto / Light / Dark, Auto by default, saved on the device (same storage key as Filament, so one choice covers the whole site) | Like YouTube, Duolingo and Udemy's apps. Following the phone by default needs no setting; per device because people often want dark on the phone and light on a shared computer. Emails stay light, as most mail apps adapt them |
| 44 | Joining a live class needs the same entitlement as the course's lessons (current paid subscription covering the course, or an office enrollment), checked on the class page and again when the link is handed out. The schedule stays visible, with "Renew your subscription to join" | Coursera and Udemy keep locked content visible with a way to unlock it; before, a group member with no paid time still received the meeting link |
| 45 | Refunding a payment moves back only the periods stacked right after it (paid in advance); a period bought after a lapse keeps its dates | Before, refunding an old payment moved a later, separately bought period back in time and cut the student's access |
| 46 | Each change to a live class (reschedule, cancel) bumps a revision; the meeting sync saves its result only if the class is unchanged, deletes a meeting created for a class cancelled meanwhile, and syncs again after a change. Retry is refused for cancelled or ended classes | A class cancelled while Zoom/Google was creating its meeting came back as scheduled |
| 47 | A Zoom or Google meeting is never created twice for one class: Google events get a fixed id per class (a lost answer comes back as "already exists" and the event is reused); after a failed attempt, Zoom is searched for the host's meeting with the same topic and start time first. A Meet link still missing after 6 tries ends as "failed" with a reason and a retry button | Timeouts happen on mobile and provider networks; duplicates confuse students and block the host licence |
| 48 | Attendance from the provider report: email match first; without an email, a name match only when one student in the group has that name; everyone else is listed for the teacher to match. Meet time present is the sum of each person's sessions. Rosters show "attended" (provider report) apart from "clicked join" | Two students with the same name were merged, and Meet counted time between reconnects |
| 49 | Uploads land in the private bucket; on completion the server checks size and real file type (first bytes). Images are decoded, limited to 40 megapixels, scaled to 2,560 px and re-encoded (no EXIF/GPS) before going public. 20 unfinished uploads per person; abandoned ones are deleted after a day | A file's declared type and size came from the browser, and images were public before any check |
| 50 | Two health checks: `/health` (database, Redis, cache) decides rollouts and is probed on a private port inside the container; `/health/full` adds queue workers and delay, scheduler heartbeat, storage and WebSockets for an uptime monitor | The old probe went through port 80 and accepted Caddy's HTTPS redirect as healthy |
| 51 | The production image is built from an allowlist (`.dockerignore`), and `deploy/check-image.sh` (run by deploy and CI) fails if it contains env files, tokens, tests or reports | Local load-test tokens and a 185 MB binary were being copied into the image |
| 52 | An archived course stays open to the students enrolled in it and to its teachers; drafts can be previewed "as a student" by their teachers and reviewers. Neither appears in the catalog | Matches the archive promise ("enrolled students keep access") and gives teachers the learner view before review, as Udemy and Teachable do |
| 53 | Back-office users (admin, office staff) must set up two-step verification before using `/admin` in production (`REQUIRE_BACK_OFFICE_2FA`, off locally for the demo accounts) | They can record payments and change access; Google Workspace and most school systems enforce it for administrators |
| 54 | Saving a lesson position is one upsert plus a light enrollment update; the course percentage is recounted only when a lesson becomes completed | Position saves arrive every few seconds per student; recounting the course on each one took 2.5 s at p95 under a 1,000-student burst |
| 55 | When a class opens to join, the student's home starts with a "Your class opens now" panel and a Join button; after joining, a plain link is shown in case the browser blocked the new tab | A student arriving just before class enters in one tap; Safari blocks tabs opened after a network wait |
| 56 | The teacher's class page shows seats needed (students + host) against the meeting account, the time zone, provider sync state, Edit, and a "Copy student link" (the app's own class address, access-checked) | Fewer late classes and fewer questions to the office; the provider's raw link is never shared |
| 57 | The back-office dashboard starts with "Needs attention": payment requests, courses to review, classes without a link and unanswered support, each opening its filtered list; only the tiles a person can act on | Office staff finish the day's work without going through menus |
| 58 | A public `/plans` page lists active plans in DZD (with the monthly price for longer plans), the courses each includes, "How to pay" written by the school in Settings, and what happens after paying; the app's Subscription screen shows the same instructions | Students knew the price only after signing up, and the office answered the same payment questions again and again |
| 59 | One sign-in at a time for students: a new sign-in ends the old one (newest wins), and at most 2 new devices per 30 days before the office resets the limit. Teachers, office staff and admins have no limit (security plan S1) | Your choice (K). Account sharing and resale is the most common fraud on paid course platforms; newest wins so a student with a lost phone is never locked out |
| 60 | Teachers see students' full name (and avatar) only; email and phone are hidden from them | Your choice (M). Makes it harder to move students to private lessons off the platform |
| 61 | Cloudflare in front of the site: proxy with flood protection, and Turnstile as the bot check on sign-up and forgotten password | Your choice (O, P) |
| 62 | How one sign-in works: every website session and app token is a "sign-in" kept for a year (`sign_ins`, which replaced `devices`). A device is a random id the app keeps (`X-Device-Id`), nothing read from the phone; no id counts as a new device. The 2 devices include the first one, so a new student can use a phone and a computer in the first month. A sign-in from a new device sends an email with "This wasn't me" (signs out everywhere and sends a password reset). The office sees sign-ins on the user page and can sign out or reset the device limit. On in production (`ENFORCE_ONE_SIGN_IN`), off locally for the demo accounts | Netflix-style "newest wins" plus the per-month device cap that Egyptian and Indian course apps use; a random id avoids fingerprinting (law 18-07) |

## Left for you (defaults used meanwhile)

| # | Question | Default used |
| --- | --- | --- |
| A | Real brand name, logo, colours | Placeholder name, neutral teal palette |
| B | Plans and prices (DZD) | Seed: Monthly 2,500 DA, Quarterly 6,500 DA, Yearly 22,000 DA, all courses |
| C | Can students self-register, or only staff create accounts? | Self-registration on, email verification on |
| D | Zoom: organisation account only, or also teachers' own accounts? | Organisation account (no Zoom Marketplace review needed) |
| E | Google: which Workspace account organises Meet classes? | Configured in admin; tests use fakes |
| F | Video hosting: plain MP4 or HLS transcoding? | MP4 with range requests in v1 |
| G | Privacy policy and terms: wording reviewed by a lawyer, school name, address and contact | Draft pages `/privacy` and `/terms` in ar/fr/en, based on Algerian law 18-07; contacts come from Settings |
| H | Error tracking service (Sentry, Bugsnag, or none)? | None: errors go to the daily log files and the Horizon failed-jobs list |
| I | Real server size and provider | Load test passed on a 16-core machine (see `docs/LOADTEST.md`); `DEPLOY.md` suggests 4 vCPU / 8 GB to start |
| J | Refund policy: partial refunds, and whether a refunded period that was partly used should shorten later periods from today or from its start | Whole-payment refunds only; stacked periods move back to the refunded period's start (decision 45) |
| L | Video protection (security plan S2-B, answers F): a DRM video service (Bunny Stream or VdoCipher, monthly cost, stops download tools) or our own encrypted HLS (no fee, weaker, heavy on the VPS)? | Not built yet. Proposed: DRM service |
| N | Check new passwords against public leak lists (Have I Been Pwned: only the first 5 characters of a password hash are sent, never the password or email) | Not on. Recommended: on, for new and changed passwords only (security plan S4) |
