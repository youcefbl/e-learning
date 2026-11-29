# Taalim implementation and launch-readiness review

**29 November 2026 · Review of `b7d6757` plus the working-tree theme and audit changes**

**Verdict**

The core platform is suitable for a controlled demo. Fix the paid live-access, refund and cancellation defects before recording real payments or opening live classes to paying students. Verify both live providers with school accounts and complete a production-like capacity run before a public launch.

I treated [the Algeria-specific build prompt](../../../innoblast/elearning-build-prompt.md) as the acceptance baseline. It specifies manual payments in DZD for v1, Arabic RTL with French and English, a browser-first launch, Zoom and Meet, and 1,000 simultaneous website users. I used a snapshot with isolated PostgreSQL, Redis, object storage, email and demo data. I reviewed the working tree as well as the committed implementation and exercised the application in Chrome. Real provider credentials, production infrastructure and native devices were outside the available test environment.

## Launch-blocking findings

### P0 · Live classes ignore the paid entitlement

**Reproduced.** A student with an active, subscription-funded group enrollment and no current payment failed the course entitlement check. During the join window the live endpoint returned HTTP 200 and released a meeting link. The same rule applies after an otherwise valid subscription expires because the membership survives expiry. The page’s `can_join` state is also based on class timing alone. A staff-granted enrollment is a deliberate exception and should continue to work. [Group authorization](../../app/Services/Live/LiveClasses.php#L122) · [Join endpoint](../../app/Http/Controllers/Api/V1/LiveClassController.php#L56) · [Lesson entitlement](../../app/Services/Learning/CourseAccess.php#L91) · [Live response](../../app/Http/Resources/V1/LiveClassResource.php#L25)

**Fix and acceptance.** Use a single student entitlement rule for lesson and class access, with an additional group-membership check for live classes. Apply it when deriving the join CTA and again at link issue time. Test current, expired, refunded, cancelled-but-still-paid, staff-granted, and wrong-group access. Keep the schedule visible with a renewal instruction where school policy allows it.

### P0 · Refunding an old payment can erase a later paid period

**Reproduced.** A January payment covered 10 January–9 February. After a lapse, an independent payment on 10 April covered 10 April–9 May. Refunding January moved the April payment to 10 January–9 February and marked the subscription expired. The refund code moves every later payment to the refund date, including payments purchased after gaps. [Refund computation](../../app/Services/Subscriptions/Subscriptions.php#L88)

**Fix and acceptance.** Store immutable posting dates, durations and financial transaction history. Recompute entitlement under a subscription lock and preserve periods following a lapse. Clarify whether genuinely stacked future periods move forward after a refund, and how partial refunds and corrections affect access. Add tests for independent renewals, contiguous stacks, 28–31 day month ends, leap years, the school’s midnight boundary and concurrent record/refund operations.

### P0 · A cancelled class can become scheduled again

**Reproduced with a delayed provider response.** I cancelled a class after the sync job started creating its provider meeting and before the response returned. Cancellation found no remote ID yet. The job then saved its old snapshot and changed the class back to `scheduled`. The error path and the retry endpoint also need terminal-state checks. [Provider synchronization](../../app/Jobs/SyncMeeting.php#L36) · [Cancellation](../../app/Services/Live/LiveClasses.php#L101) · [Teacher retry](../../app/Http/Controllers/Api/V1/Teacher/LiveClassController.php#L81)

**Fix and acceptance.** Store a desired state and a schedule revision. Recheck both on provider response before committing the resulting link. Delete a meeting created after cancellation and prevent retries from reviving a cancelled session. If the teacher updates a session while a sync is already in progress, reconcile the latest revision once that work finishes. Add deterministic cancellation and reschedule tests that pause the provider call mid-flight.

## High-priority findings

### P1 · Provider retries can create duplicate meetings or leave a class pending indefinitely

A timed-out provider call can succeed remotely while the local class still has no meeting ID. Both adapters then create a new meeting. Google uses a new conference request ID each time and omits a stable Calendar event ID. A successful Calendar response with no conference link can exhaust the retry loop while the class stays `pending_link` with `sync_state=synced`, leaving the teacher without a recovery button. The host availability check also runs before the write transaction, so concurrent scheduling on the same account can pass both checks. [Job](../../app/Jobs/SyncMeeting.php#L44) · [Google create](../../app/Services/Live/Providers/GoogleMeetProvider.php#L41) · [Zoom create](../../app/Services/Live/Providers/ZoomProvider.php#L37) · [Availability and write](../../app/Services/Live/LiveClasses.php#L44) · [Google Calendar event IDs](https://developers.google.com/workspace/calendar/api/guides/create-events)

Use a deterministic Google event ID and reconcile ambiguous responses before creating again. Define how to identify and recover the corresponding Zoom meeting, or make ambiguous Zoom creation an explicit operator recovery state. Mark missing links failed after the retry budget, with a concise reason for teachers. Serialize overlapping bookings per hosting account or enforce them in the database. Test lost responses, missing links, simultaneous booking and cancellation followed by retry.

### P1 · Teachers can schedule and cancel, but the browser has no reschedule action

The backend PATCH endpoint exists and its provider-mocked test passes. The live detail page exposes cancellation and retry only. Clearing the date on the scheduling form and submitting raises the JavaScript error `Invalid time value` with no field-level feedback. The form opts out of browser validation and converts input to ISO before validating it. [Live detail](../../resources/app/pages/live/LiveDetail.tsx#L121) · [Scheduling form](../../resources/app/pages/live/ScheduleLive.tsx#L27) · [Update endpoint](../../app/Http/Controllers/Api/V1/Teacher/LiveClassController.php#L59)

Reuse the scheduler in an edit flow with date, time, duration and time zone shown before confirmation. Validate missing fields before conversion, show a localized error, and focus the first invalid field. Show whether calendar changes have reached the provider. Use an actionable host error when refreshing a Zoom start link fails. The current join endpoint falls back to the student link, even while the button still says “Start the class.” [Host-link fallback](../../app/Http/Controllers/Api/V1/LiveClassController.php#L71)

### P1 · Meet attendance is incomplete for large classes and can be assigned to the wrong person

The Google adapter requests up to 250 participants and discards `nextPageToken` for both participant and conference records. The attendance job indexes a roster by display name, so two students with the same name resolve to one record. It can also fall back to a matching name after a known email fails to match. The Google adapter measures earliest arrival to latest exit, which includes gaps between reconnects. Teacher roster totals count a join-button click and provider-confirmed attendance alike. [Google attendance](../../app/Services/Live/Providers/GoogleMeetProvider.php#L80) · [Matching and import](../../app/Jobs/SyncAttendance.php#L29) · [Teacher roster](../../app/Http/Controllers/Api/V1/Teacher/GroupController.php#L48) · [Google participants API](https://developers.google.com/workspace/meet/api/reference/rest/v2/conferenceRecords.participants/list) · [Google participant sessions](https://developers.google.com/workspace/meet/api/guides/participants)

Paginate results, use provider session intervals for duration, prefer verified identities, leave ambiguous names unassigned and provide a review action. Store provider-confirmed attendance separately from the join attempt in teacher reports. Import a multi-page fixture with duplicate names and repeated joins. Replace an attendance import atomically, and retry a report whose data is still being prepared.

### P1 · Provider setup and admission need real-account verification

The Zoom adapter uses organization-managed Server-to-Server OAuth and a waiting room. Assigning an account to a teacher does not implement self-service OAuth for that teacher’s own Zoom account. Google uses a Workspace organizer with domain-wide delegation, which is a valid organization-managed approach. The Calendar payload has no attendee list or explicit Meet access policy. Its guest configuration alone does not verify the spec’s admission requirement for forwarded links. The connection checks cover user lookup or Calendar read, leaving scheduling, starting, external/student admission, delete and attendance scopes unverified. [Zoom settings](../../app/Services/Live/Providers/ZoomProvider.php#L88) · [Google event payload](../../app/Services/Live/Providers/GoogleMeetProvider.php#L110) · [Host account setup](../../app/Filament/Resources/HostingAccounts/HostingAccountResource.php#L73) · [Zoom authentication](https://developers.zoom.us/docs/api/authentication/) · [Google delegated authorization](https://developers.google.com/workspace/meet/api/guides/authenticate-authorize) · [Meet admission controls](https://developers.google.com/workspace/meet/api/guides/meeting-spaces-configuration)

Start with school-managed accounts and document that v1 product decision explicitly. Verify that the assigned teacher can host under their own provider identity, the expected students can enter, a forwarded link follows school policy, and provider attendance imports correctly. Run this checklist on Zoom and Meet individually. Show the effective host capacity beside the group size, including the host seat. Large-room entitlements and website throughput have separate acceptance tests. [Zoom capacity](https://support.zoom.com/hc/en/article?id=zm_kb&sysparm_article=KB0068002) · [Google Meet capacity](https://support.google.com/meet/answer/7317473?hl=en-EN)

### P1 · Payment and chat retries are safe sequentially, with gaps under concurrency

Both services look up the idempotency key before entering a transaction, then insert. A simultaneous duplicate can miss the lookup in both requests and reach a unique-constraint error. For payments, the lookup is also global and can return an existing payment before verifying that it belongs to the subscription being acted on. The payment form can create a pending subscription while opening the modal, before staff confirm a transaction. Chat writes can race on the latest-message pointer and read marker, and their broadcasts are dispatched after persistence without an atomic delivery record. [Payment service](../../app/Services/Subscriptions/Subscriptions.php#L43) · [Payment form](../../app/Filament/Resources/Subscriptions/PaymentForm.php#L23) · [Subscription request action](../../app/Filament/Resources/SubscriptionRequests/SubscriptionRequestResource.php#L75) · [Message persistence](../../app/Services/Messaging/Messaging.php#L103)

Bind each key to the relevant actor and record, resolve duplicate inserts inside the transaction, and return the committed result safely. Tie the request, subscription and payment to one transaction after staff confirm. Update message pointers monotonically and record delivery work in a retryable way. Test two concurrent submissions with the same key and two cashiers handling the same request. Add a business payment date and access-period preview if late-recorded cash or transfer payments are expected. Provide an authorized receipt-view or download action and make corrections auditable.

### P1 · Production health checks accept an HTTPS redirect

**Reproduced on a clean production-image boot.** Caddy returned 308 for the exact HTTP health route. The HTTPS request returned the Laravel health JSON and HTTP 200. The Compose and deploy checks both use `curl -fsS` on HTTP, which exits successfully for a redirect. The health endpoint itself checks the database, Redis and cache. The queue, scheduler, Reverb and object storage have no corresponding check there. [Compose healthcheck](../../docker-compose.prod.yml#L23) · [Deploy healthcheck](../../deploy/deploy.sh#L25) · [Health controller](../../app/Http/Controllers/HealthController.php#L13) · [Caddy automatic HTTPS](https://caddyserver.com/docs/automatic-https)

Require HTTP 200 from a real app request, through TLS or an explicit private readiness listener. Fail the rollout when Laravel or a hard dependency is unhealthy, and monitor queue delay, scheduler heartbeat, WebSocket auth and object-store access independently. Add a rollback and restore drill. Verify a deliberately unhealthy fixture in staging before relying on the check.

### P1 · Production Docker context can pick up local test credentials

`COPY . .` includes everything permitted by `.dockerignore`. That file excludes root environment files but leaves nested `loadtest/.env.local`, generated `loadtest/tokens.json` and some review artifacts in scope. The original checkout already has a local load-test environment file ignored by Git. Docker’s build context uses its own ignore file. I did not use that file for the isolated image build. [Docker image copy](../../docker/prod/Dockerfile#L30) · [Docker excludes](../../.dockerignore#L1) · [Git excludes](../../.gitignore#L31)

Prefer copying only runtime files into the production image. Exclude all generated tokens, local environment files, traces, screenshots and reports in CI, and assert that a release image contains no such files. Use an out-of-tree fixture or volume for load-test tokens. The staging command in deployment docs also needs a writable output location and an explicit staging seeding mode, because the seeder refuses `APP_ENV=production`. [Staging load instructions](../../DEPLOY.md#L70) · [Seeder](../../app/Console/Commands/LoadtestSeed.php#L17)

### P1 · Uploads need server-side validation before files go public

The signed PUT is issued against a browser-declared MIME type and size. Completion compares the object size only. An image goes to public storage on the first PUT, before validation. The implementation also lacks a visible cleanup path for abandoned uploads. This affects even ordinary verified student accounts, which can upload images. [Upload issuer and finalizer](../../app/Services/Media/Uploads.php#L21) · [Upload permissions](../../app/Http/Controllers/Api/V1/UploadController.php#L22)

Stage objects privately. Validate actual file types and image dimensions, re-encode public images, require bounded upload sizes and expire abandoned objects. Set separate roles and quotas for avatars and course media where appropriate. Add tests for misleading file metadata and validate public-bucket CORS as well as private-media CORS before deploying. Records already uploaded should continue to resolve during migration.

## Quality and usability findings

### P2 · Tighten real-time authorization and prove session revocation in CI

A password reset through Mailpit returned HTTP 200 and the original Chrome session then received HTTP 401. An ordinary disabled-account broadcast auth attempt received HTTP 403. Keep both negative cases. The broadcasting route declares `auth:sanctum` without the active and email-verified middleware from the chat routes. Add explicit parity for those states and verify removal from an already-open private conversation with a known-good connection. Use the same access decisions for reads, sends and WebSocket subscriptions. Require 2FA enrollment for privileged roles before granting production access. [Broadcast middleware](../../bootstrap/app.php#L21) · [Private channels](../../routes/channels.php#L7) · [Admin 2FA](../../app/Providers/Filament/AdminPanelProvider.php#L39)

### P2 · The 320 px catalog and student dashboard overflow

Chrome touch emulation with a 320 CSS px viewport produced a 376 px document for the Arabic public catalog and a 354–359 px document for the English student home. Catalog search fields visibly extend beyond the filter card. On student home, the first grid column and its course cards expand beyond the viewport. The same 320 px check showed no document overflow on the teacher scheduler or student thread. The audited script starts at 360 px and compares against `window.innerWidth`, which expanded in both failing cases. [Catalog form](../../resources/views/public/courses/index.blade.php#L7) · [Student dashboard](../../resources/app/pages/Home.tsx) · [Audit viewport logic](../../scripts/ui-audit.mjs#L27) · [Audit overflow check](../../scripts/ui-audit.mjs#L69)

Use shrinkable grid tracks and items and give native form inputs room to shrink with `min-width: 0` and an explicit available width. Compare document width with the CSS layout viewport and fail on clipping or horizontal scrolling. Test long Arabic and French labels, long lesson names, browser zoom and keyboard focus. At 320 px the teacher scheduler’s bottom navigation truncates “My courses.” Use shorter localized navigation labels and keep accessible names descriptive.

### P2 · Contrast misses the accessibility target in both themes

The light audit repeatedly measured small “Active” and “Open to join” text at **4.46:1**. The dark audit measured white text on Filament’s teal Create and Save buttons at **3.36:1** and some form placeholders at **3.29:1**. These are below the 4.5:1 threshold for normal text. Update the shared semantic tokens and the Filament-specific primary/placeholder styles, then retest focus, hover, badges and form states in both themes. Keep fixture language stable during the audit and report blocked navigations or throttle responses separately from visual measurements. [Theme tokens](../../resources/app/styles/tokens.css) · [Filament theme](../../resources/css/filament/admin/theme.css) · [WCAG text contrast](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html)

### P2 · Complete the publishing, archive and teacher workflows

The browser proved that a teacher can submit a course and an administrator can publish it into the public catalog. The builder has a free-preview checkbox. A complete student-view preview for unpublished work still needs a dedicated workflow. The archive action says enrolled students keep access, while the app’s course page first fetches the published-only catalog endpoint, which returns 404 for an archived course. A saved direct lesson link may behave differently from the student’s course link. A dedicated teacher announcement has no route or UI, and the chat UI offers text composition. [Builder](../../resources/app/pages/teacher/LessonEditor.tsx#L89) · [Archive promise](../../app/Filament/Resources/Courses/CourseResource.php#L151) · [Catalog detail query](../../app/Http/Controllers/Api/V1/CatalogController.php#L74) · [Student course](../../resources/app/pages/catalog/CourseView.tsx) · [API routes](../../routes/api.php)

Add a permission-checked preview for the teacher and reviewer. Keep the authenticated course route usable for enrolled students after archive, and test the public-visibility and enrolled-access policies independently. Add group announcements with a distinct notification and a pinned entry. They can share chat storage if the notification and moderation rules remain explicit.

### P2 · Improve performance on real phones and with larger rosters

Route-level splitting and direct-to-storage transfers are worth keeping. The built mobile entry is about **735 kB minified / 233 kB gzip**, and the separate lesson editor is about **413 kB minified / 132 kB gzip**. The admin theme CSS is about **713 kB minified / 73 kB gzip**. The roster loads and sorts all students in memory, and the progress service counts completion against the course curriculum on every position save. The normal small-data tests provide limited information about those costs. [Vite config](../../vite.config.ts#L25) · [Teacher roster](../../app/Http/Controllers/Api/V1/Teacher/GroupController.php#L41) · [Progress writes](../../app/Services/Learning/Progress.php#L19)

Measure cold login, lesson opening and group chat on throttled Android hardware. Review initial JavaScript and CSS with a bundle report, paginate the roster in SQL, and measure query counts with production-like datasets. Separate inexpensive video-position writes from progress calculation when completion state changes, with safe handling of simultaneous first saves and out-of-order updates.

### P2 · CI currently has a formatting failure and lacks browser release gates

Pint failed on import ordering in `LearningDemoSeeder.php`. Since Pint runs before Pest in CI, that check would stop the backend job. The workflow runs type checks, translation-key checks and a build, but no Playwright role journey or responsive audit. The existing French Playwright journey ends when the new support ticket appears in the staff inbox. It omits teacher scheduling, live start/join, cross-browser group chat, the staff reply and the administrator’s publishing workflow. [CI](../../.github/workflows/ci.yml) · [Existing Playwright journey](../../tests/e2e/journey.spec.ts#L34) · [Seeder import block](../../database/seeders/LearningDemoSeeder.php)

Keep the end-to-end tests deterministic with fresh fixtures and documented asset publishing. Split them into subscription and learning, publishing, live and chat, and access-denial checks. Run the deterministic browser checks in CI and the larger responsive matrix as a separate job. Dependency audit returned zero Composer advisories and one moderate npm runtime advisory for the installed i18next version. There was no app-specific reproduction. Upgrade to a fixed compatible release and verify Arabic plurals, RTL and language persistence. [i18next advisory](https://github.com/advisories/GHSA-6jcc-5g8w-32mx)

## Plan and phase-by-phase assessment

The build plan captured the stack, data model, API boundaries and order of work. The public Blade site, Filament office interface and React student/teacher app are sensible divisions. PostgreSQL constraints, Redis-backed queues and direct object storage are appropriate foundations. The phase checklist and decision log make the work easy to follow. Git history contains grouped phase commits for 1–5 and 6–8, a phase 9 commit and a browser-fix commit. The plan called for an approval before implementation and a test and UI audit at each phase. Approval and phase-by-phase audit results are not independently verifiable from the available artifacts. [Plan](../../docs/PLAN.md) · [Decisions](../../docs/DECISIONS.md) · [Build checklist](../../docs/CHECKLIST.md)

| Phase | What works | What still needs acceptance |
| --- | --- | --- |
| 1. Foundation | Fresh schema and demo seeding, signed email verification, account recovery, multiple roles, cookie and token flows, localized UI and admin separation | Add privileged 2FA enforcement and outcome-based session, role and private-channel tests. Publish Filament assets in reproducible browser setup. |
| 2. Course authoring and catalog | Teacher creates and submits a draft with content and files. Admin publishes it. The public catalog lists it. | Student-view preview for unpublished content, archived course navigation, safe uploads, and publishing workflow tests. Public pricing currently lives in the authenticated app rather than a dedicated public plans page. |
| 3. Student learning | Enrollment, lesson player, progress and resume. Browser exercised a course and completed a lesson. | Small-screen overflow, long or interrupted video playback, native captions, PDF/downloads across browsers and many-course workloads. The current lesson player offers a transcript with no video caption track. |
| 4. Manual subscription | New student requests a plan from the app. Office staff record a payment through Filament. Student access opens. Manual payment is the v1 scope. | Fix refund and concurrent-payment behavior. Show the covered dates, verification status and a useful receipt in the office flow. |
| 5. Live classes | Test account schedules a fake class. Browser opened distinct host and student URLs. Pest covers both provider request shapes through mocked calls. | Entitlement, cancellation, retries, rescheduling UI, attendance quality, and first-hand verified Zoom and Google account runs. |
| 6. Messaging | Teacher-to-student class chat arrived without reload. Admin-to-student reply arrived in a private thread. Another student received 404. Staff could resolve support. | Reconnect and concurrent send cases, revocation during active socket sessions, dedicated announcements and queue-pressure checks. |
| 7. API and mobile foundation | Versioned API and generated OpenAPI, Web build and Capacitor-oriented bundle, bearer authentication and adapter seams | Check version gates, secure storage and links from bundled origins on actual devices. Device platforms and push delivery are future work. |
| 8. Office and teacher reporting | French reports page, payment lists, office queues and teacher roster rendered. Staff received HTTP 403 on admin-only settings. | Paginate big rosters, label attendance sources, and verify realistic CSV data and refund totals. Link the office support inbox directly from the back office. |
| 9. Production and verification | Built the current production image, booted clean PostgreSQL/Redis, ran migrations and production role seed, checked actual HTTPS health and Horizon | Fix readiness probes and image exclusions. Add browser release gates and complete the 30-minute mixed workload on target hardware. Validate production CDN, email, backups and restore before public traffic. |

## Test evidence

| Check | Result and coverage |
| --- | --- |
| Fresh isolated dev setup | Migration, demo seed and SeaweedFS bucket setup passed. Filament assets were published before the accepted browser rerun. |
| Backend suite | **129 tests passed, 529 assertions.** This includes course permissions, learning, auth, 2FA, payment, live provider mocks, messaging and OpenAPI coverage. |
| Independent backend checks | **Three reproduced defects** involving a live-link entitlement, a refund spanning a lapse, and cancellation during provider creation. One focused negative broadcast-auth check returned 403 as expected. |
| Static quality | TypeScript passed. Translation check found **355 used keys and zero key problems**. Web and mobile builds passed with a large-chunk warning in the mobile build. Composer manifest validation passed. Pint reported one issue in 260 files. |
| Project Playwright test | **1 passed** on rerun in Chrome. Registration, email confirmation, plan request, staff payment, course enrollment, lesson progression and support-ticket visibility. Initial run timed out at the admin sign-in before generating Filament assets in the isolated copy. |
| Guest | Arabic public catalog, course detail, invalid login feedback, forgot-password initiation and protected deep-link redirect exercised. |
| Teacher | Draft, module, lesson text autosave, MP4, PDF and resource uploads, reload persistence, submission, class scheduling, host join, roster and class message send exercised. |
| Student | Catalog, enrollment, progress, test meeting, messages, notifications, account and initiation of 2FA exercised. Chrome password reset via Mailpit invalidated the original browser session. An independent peer received HTTP 404 for someone else’s support thread. |
| Office staff | Actual payment in Filament, support reply and resolve, and HTTP 403 on administrative settings. Admin exploration rendered resource lists and edit screens. Most exploratory warnings were locator timeouts for filter popover or column actions, so those warnings need targeted assertions before classification as product defects. |
| Administrator | Published a teacher’s submitted course, verified it appeared in the public catalog, opened reports and delivered a reply to a student’s private support thread. |
| Reverb | Two browsers received a class message without reload. The short k6 check below opened 1,000 private chat subscriptions and delivered one fan-out message to all of them. |
| Responsive audits | **768 renders per theme.** Light flagged 153 issues on 130 renders, including 137 contrast instances, 14 throttle errors and two navigation timeouts. Dark flagged 157 on 119 renders, including 136 contrast instances, 20 throttle errors and one timeout. These counts include repetitions across sizes. The separate 320 px checks confirmed two overflows. |
| Impeccable | The standard light run captured ten advisory typography findings and zero non-advisory findings on signed-out pages. The detector exited 1 at all three widths, so its structured findings are stronger evidence than a pass/fail label. The dark pass omitted Impeccable. |
| Production boot | Current image built successfully. The fresh stack ran migrations and production seeding. Laravel returned HTTP 200 over HTTPS and Horizon reported running. The HTTP rollout probe accepted a redirect as described above. |

The responsive runs used the project’s public and role routes in eight groups. The role exploration also changed some demo-account locales to English, so the 768-render counts are not proof that every signed-in route completed in both Arabic and French.

The English exploratory script recorded **30 clean results out of 32 steps**. The other two steps logged an aborted browser request during a page transition or chat initialization. A separate support/authorization pass and real-time smoke passed. Some exploratory steps check only rendering or conditionally take an action, so those counts are evidence of breadth and must be read alongside the named assertions.

## Performance and the 1,000-user requirement

The project’s reference report and retained terminal log show **1,000 virtual students for 30 minutes, 609,843 HTTP requests, 14.2 ms p95, and 0.00% HTTP errors** on a 16-core machine with 32 Octane workers and the generator on the same host. The k6 file exercises catalog, lesson progress, chat reads and sends, and the live list. It never opens a private WebSocket and never requests a meeting join link. Its JSON summary write failed due to output permissions, while terminal results were preserved. Treat this as useful HTTP throughput evidence. [Historical results](../../docs/LOADTEST.md) · [Original k6 script](../../loadtest/student-journey.js#L1)

I built and ran the current production image locally using **four Octane workers**, Caddy HTTPS, Postgres, Redis, Horizon and Reverb, with the generator on the same machine. The independent run used **1,000 distinct accounts**, staggered their connection attempts over roughly 34 seconds, kept the private sockets open for the test, issued a same-second join burst, and sent a message to the entire group. Catalog and progress requests ran before joining and again in a later burst. It lasted about **114 seconds**. Meeting URLs came from the fake provider.

| Metric | Measured result |
| --- | --- |
| Authenticated private chat subscriptions | **1,000 of 1,000** |
| Unique students receiving a fake-provider join link | **1,000 of 1,000** |
| Class message fan-out | **1,000 of 1,000** |
| HTTP request errors | **0 of 7,001** |
| Overall HTTP p95 | **2.31 s** |
| Catalog p95 | **1.80 s** |
| Join p95 | **921 ms** |
| Progress-write p95 | **2.52 s** |

**Capacity decision.** The application handled connectivity and delivery in the short burst, while three core routes exceeded the **500 ms p95** target. The tests use different traffic and worker configurations, so their results can coexist. Neither run establishes the full 30-minute mixed workload on the intended VPS. Before launch, model and record peak joins over several arrival windows, replay steady background browsing and writes, sustain actual WebSockets for 30 minutes, and run from a separate machine against the intended hosting configuration. Obtain per-route timings, queue delay, reconnect rate, database lock waits and resource usage. Keep real Zoom/Meet host verification separate. Compare worker counts using identical traffic and tune with evidence from those runs.

## Product and UI/UX improvements

| Priority | Change | User benefit |
| --- | --- | --- |
| Before launch | Add a “Join next class” panel above the course list when joining opens. Show start time, provider, access state and a fallback link if the browser blocks the popup. | A student arriving just before class can enter in one action and understand an expired subscription or delayed link. |
| Before launch | Give teachers one class screen with **Edit**, provider readiness, capacity, automatic reminders, a visible time zone and a copyable student invitation through an access-checked platform URL. | Fewer late classes and less back-and-forth with office staff. Use one configured time-zone source across scheduling and display. |
| Before launch | Add a back-office “Needs attention” view for pending payments, courses in review, failed live sync and unanswered support. Link each card straight to its filtered worklist. | Office staff can complete the day’s work without traversing menus. |
| Before launch | Connect the catalog, plan comparison and payment instructions. Show the courses in a plan, DZD price, where to pay, and what happens after payment. Give support an obvious place to answer recurring questions. | Reduces uncertainty during manual payment and the cost of supporting it. |
| Pilot improvement | Show a teacher publishing checklist for missing title/description, first lesson, upload readiness and transcript. Make the learner preview easy to open. Keep keyboard move-up/down affordances alongside drag-and-drop. | Teachers publish complete courses and can manage the curriculum on phones and with keyboards. |
| Pilot improvement | Add date presets and plain labels to reports. Distinguish **Clicked join**, **Provider confirmed** and **Needs review**, and retain filter scope on CSV exports. | Administrators and teachers work from comparable numbers. |
| Pilot improvement | Add a low-bandwidth mode with selectable video quality when HLS is ready, a readable transcript, accessible caption tracks, and dependable resume after interruption. | Students with slower connections can keep learning. |
| After the first cohort | Add lightweight quizzes and feedback, calendar exports, and searchable pinned announcements. Evaluate downloadable/offline lessons later, once device-level access expiry and storage policies are defined. | Improves learning feedback and reduces missed sessions without blocking the initial launch. |

## Recommended order of work

1. **Protect payments and access.** Fix the three reproduced defects. Write regression tests that fail on the current implementation. Confirm the school’s refund and enrollment policies with the owner.
2. **Make live classes recoverable.** Add race-safe provider sync, rescheduling in the UI, trustworthy attendance import and a provider test runbook. Verify both providers with school accounts before relying on them.
3. **Make role journeys repeatable.** Fix the narrow layouts and Pint. Add independent browser checks for the teacher, administrator, staff and student outcomes, including failure states and permissions.
4. **Verify operations and capacity.** Harden image and health checks. Verify backups with a restore, then run the sustained browser/API and WebSocket workload on target hosting.
5. **Run a controlled school pilot.** Use test payments and a small cohort first. Collect evidence about time-to-join, pending payments and support requests before opening wider access.

## Evidence saved locally

- [Light UI audit](../app/private/taalim-review-2026-11-29/ui-light.md) and [dark UI audit](../app/private/taalim-review-2026-11-29/ui-dark.md)
- [Focused backend outcomes](../app/private/taalim-review-2026-11-29/focused-review.log), [browser role checks](../app/private/taalim-review-2026-11-29/browser-focused.log), and [publishing and host join](../app/private/taalim-review-2026-11-29/browser-publish.log)
- [Short mixed-load result](../app/private/taalim-review-2026-11-29/k6-mixed.log) and [workload used](../app/private/taalim-review-2026-11-29/mixed-review.js)
- [Arabic public catalog at 320 px](../app/private/taalim-review-2026-11-29/screens/guest-catalog-320-dark.png), [student home at 320 px](../app/private/taalim-review-2026-11-29/screens/student-home-320-dark.png) and [teacher scheduler at 320 px](../app/private/taalim-review-2026-11-29/screens/teacher-schedule-320-dark.png)
