# Regression test prompt: Taalim

You are testing **Taalim**, an e-learning platform for Algeria, before launch. Your job is to **find bugs**, not to confirm that the happy path works. Go through every user journey below, then try to break it: wrong order, double clicks, two tabs, two staff members at once, expired links, month ends, time zones, other people's ids, disabled accounts, slow networks.

Read first: `CLAUDE.md` (how to run things, gotchas), `docs/CHECKLIST.md` (what exists), `docs/DECISIONS.md` (intended behaviour: when the code disagrees with a decision, that is a finding), `docs/REVIEW-RESPONSE.md` (what earlier reviews already fixed: re-test those fixes, they are regression targets), `docs/SECURITY-PLAN.md`.

## Ground rules

- PHP runs in Docker only (`docker compose -f docker-compose.dev.yml ...`). Node through nvm on the host. Don't install PHP on the host.
- Start with a baseline: `php artisan test`, `npm run typecheck`, `npm run check:i18n`, `npm run build`, `npm run test:e2e`. Record anything already failing before you add tests.
- Test at the right layer:
  - **Pest feature tests** (`tests/Feature/Regression/…`) for rules, money, dates, permissions and concurrency. Use `$this->travelTo()` for dates, fakes for mail, notifications, queues and meeting providers.
  - **Playwright** (`tests/e2e/regression/…`) for full journeys through the real UI, with emails read from Mailpit (see `tests/e2e/journey.spec.ts` for the helper). Run in Arabic and French, at 360 px and desktop.
  - **Real HTTP against the dev stack** (curl or a small Node script) for races: fire the same request 5–20 times in parallel (`xargs -P`, `Promise.all`) and check the database afterwards.
- Every journey runs **twice**: website (cookie, `POST /api/v1/auth/login`) and mobile app (bearer token, `POST /api/v1/auth/token` with `X-Device-Id`). They share rules but not code paths.
- Some protections are off locally for the demo accounts: `ENFORCE_ONE_SIGN_IN` and `REQUIRE_BACK_OFFICE_2FA`. Test with each **on and off**.
- Use fresh accounts you create in the test, not only the demo ones; demo data hides bugs.
- **Don't fix the code in this pass.** When a test exposes a bug, keep the test, put it in the Pest group `regression-found` (or `test.fail()` in Playwright with a comment) so the suite stays green, and write it up. Tests that pass stay in the normal suite.
- Commit the new tests and the report at the end in one commit. Never push.

## What to report

Write `storage/regression/REPORT.md`:

1. **Findings**, most serious first. Each: title, P0 / P1 / P2, steps to reproduce (exact requests or clicks), what happened, what should happen (cite the decision number when there is one), file and line where it goes wrong, the test that shows it.
   - P0: money wrong, access given or kept without paying, data from another user exposed, account takeover, data loss.
   - P1: wrong behaviour a student, teacher or office member will hit; a crash; a stuck state with no way out.
   - P2: wrong message, missing translation, layout break, confusing state.
2. **Coverage matrix**: one row per case below, with layer (Pest / E2E / HTTP / manual), result (pass / fail / not testable here and why), and the test name.
3. **Not covered**, and what would be needed (real Zoom or Google accounts, production server, real phones).

No style opinions. A finding needs a scenario that a real person can hit.

---

## 1. Registration and email confirmation

Happy path: register → confirmation email in Mailpit → open link → confirmed → can request a plan and join a course.

Break it:
- Registration closed in Admin → Settings (`registration.open` off): the API refuses, the app hides or explains, the public pages don't link to a dead form.
- Duplicate email, including different case (`Ali@Example.test` vs `ali@example.test`) and surrounding spaces. Sign in with the other case afterwards.
- Names: Arabic, French accents, mixed scripts, emoji, 255 and 256 characters, only spaces, zero-width characters, HTML (`<img src=x onerror=alert(1)>`), and a name starting with `=`, `+`, `-` or `@` (later exported to CSV: formula injection).
- Weak password, password with spaces or Arabic letters, confirmation mismatch, 1000-character password.
- Submit the form twice quickly: one account, one email.
- Confirmation link: open it twice; open it signed in as another user; open it signed out; tamper the hash or id; let it expire; resend it (throttle) and use the old link after the new one.
- Unconfirmed account: which routes still work (`verified.api` middleware covers learning, messages, live, uploads) and which must refuse. Check the app shows the reason, not a blank screen.
- Bot check on sign-up (decision 61) if it is wired in: missing or invalid token.
- Rate limits: many registrations from one IP; the error comes in the user's language.

## 2. Sign-in, sign-out and devices

- Wrong password, unknown email (same message and timing: no account enumeration), disabled account, unconfirmed account.
- Throttle on login, then the lock clearing.
- Sign out on the website: the cookie is dead; the back button does not show private data from cache.
- Token sign-in: token works, revoked token refused, token of a disabled user refused on the next request.
- **One sign-in at a time for students** (decision 59, 62) with `ENFORCE_ONE_SIGN_IN=true`:
  - Sign in on device A, then device B: A is signed out on its next request with `signed_in_elsewhere`, and the open tab is told through the broadcast.
  - A "remember me" browser cannot sign itself back in after being replaced.
  - Device limit: 2 devices first used in 30 days, the first one counts. Third device refused with a clear message; after the office's "Reset device limit" it works. Day 29 vs day 31 (time travel).
  - No `X-Device-Id` counts as a new device every time: check a student can't lock themselves out by clearing storage, and can't bypass the limit by sending a new random id each time (that is by design; note whether the cap still holds).
  - Teachers, staff and admins are not limited.
  - New-device email with "This wasn't me": the signed link signs out everywhere and sends a reset. Replay it, tamper it, use it after the password changed, use it for another user's sign-in id.
- Account → Security: list of sign-ins, "sign out others", sign out one device; the current one stays.
- Office: user page → sign-ins → sign out, sign out everywhere.
- Disable a user in the back office while they are mid-lesson and mid-chat: next API call and the WebSocket both stop.

## 3. Forgotten password and password change

- Forgot password for: existing account, unknown email (same answer), disabled account, unconfirmed account, upper-case email.
- Reset link: use it twice; use an old link after requesting a new one; expired link; tampered token; token for user A with user B's email.
- After a reset: old password refused; other sign-ins and tokens ended (check what the code does and whether it matches the password-change behaviour); two-step verification still required after reset.
- Throttle on forgot/reset; the email arrives in the user's language.
- Change password in the app: wrong current password; same as old; current device stays signed in, other devices are signed out (website and tokens).
- Bot check on forgotten password (decision 61) if wired in.

## 4. Two-step verification

- Enable → QR → confirm with a wrong code → confirm with a right code → recovery codes shown once.
- Sign in: challenge, wrong code throttled, same TOTP code reused within its window (replay), code from the previous/next window, challenge left open too long.
- Recovery code works once; regenerating codes kills the old ones.
- Disable requires a fresh password confirmation; the token flow and the cookie flow both enforce the challenge.
- Back office with `REQUIRE_BACK_OFFICE_2FA=true`: staff without 2FA can't reach `/admin` pages or perform actions, also by posting directly to Livewire endpoints.
- Privileged API sessions without 2FA (open item in `docs/REVIEW-RESPONSE.md`): check and report the current state.

## 5. Profile and name changes

- Change name, phone, language, time zone in the app. Arabic ↔ French ↔ English: layout direction, dates and numbers, emails afterwards in the new language.
- **Name change everywhere**: after a rename, check the chat (old and new messages), group rosters, the teacher's "My groups", support inbox, payment list, receipts, CSV exports, activity log, notification text already sent. Decide which should show the new name and which keep history; report inconsistencies.
- Change email: new address must be confirmed again (`MeController::update`). Check: access while unconfirmed; the old confirmation link can't confirm the new address; change to an email already used by someone else (also with different case); change back to the original; password reset sent to the old address after the change.
- Teachers must not see students' email or phone (decision 60): check every teacher API response and the WebSocket payloads, not only the screens.
- Invalid time zone, unknown locale, empty name, 30+ character phone.

## 6. Plans and subscription requests

- Public `/plans`, app Subscription page and Admin → Plans agree on prices in DZD, plan length, included courses and the "How to pay" text. Inactive plans don't appear.
- Student requests a plan → request appears in Admin → Subscription requests. Request again (one open request), switch to another plan, cancel the request, request after cancelling.
- Cancel a request the office already handled: refused, stays handled.
- Request as unconfirmed, as disabled, as teacher, as staff.
- Throttle on requests (`throttle:10,1`).
- An admin deactivates or changes the price of a plan while a request for it is open: what does the office form show, what gets recorded?

## 7. Payments (office)

Happy path: staff opens the request → records cash payment with receipt photo → student gets access, notification and email.

Break it:
- **Stale form** (decision 63): staff opens the form for Monthly, student switches to Yearly, staff confirms → refused. Same with two staff members on the same request.
- **Double submit**: double click, browser retry, two tabs, 10 parallel requests with the same idempotency key → exactly one payment, one period, one email.
- Two different staff recording payments for the same student at the same time (different keys): what happens to the periods? Both through the request inbox and through the subscription page (lock order).
- Several periods in one payment; amount that doesn't match plan price × periods; zero, negative, decimal, huge amounts; method other.
- Period arithmetic in `Africa/Algiers`: payment on Jan 31, Mar 31, Aug 31; Feb 28 and Feb 29 in a leap year (2028); payment recorded at 23:30 and 00:30 Algiers time (UTC is one hour behind); paying in advance while active (stacks after `paid_until`); paying after a lapse (starts today, not after the old end).
- Receipt upload: wrong type renamed to `.jpg`, oversized, EXIF stripped, another user's upload id, an upload that was never completed.
- Staff vs admin permissions on payments, refunds and plans; a teacher posting to the back-office endpoints.
- Daily total and filters on the payments list match the database; CSV export totals match; CSV formula injection through names or references.
- Dashboard numbers (this month vs last, active subscriptions, ending this week) after each step.

## 8. Refunds

- Refund the only payment: access ends today, status right, student told.
- Refund the middle of a stacked chain (Jan, Feb, Mar paid in advance, refund Feb): later periods move back, lengths kept (decision 45).
- Refund an old payment after a lapse and a new purchase: the new period keeps its dates.
- Refund across month ends and leap years.
- Double refund: twice in a row, and 10 in parallel → one refund, `already_refunded` for the rest.
- Refund on a cancelled subscription; refund then pay again; refund the payment that reactivated an expired subscription.
- After a refund: lessons, downloads, live-class joins and the home card all reflect the new `paid_until`, including on a token that is already open in the app (no stale cache).
- Refund reason required, recorded in the activity log with who did it.
- Partial refunds are not supported (decision J): the UI must not suggest they are.

## 9. Cancel ("stop renewing"), expiry and reminders

- Office cancels an active subscription: access continues until `paid_until`, status cancelled; the student sees the end date.
- Cancel a pending or already-expired subscription → expired, not cancelled.
- Cancel then pay again: does the subscription become active again or is a new one needed? Check both paths give access.
- Daily command `taalim:subscriptions-daily`:
  - Expires lapsed subscriptions the day after `paid_until`, not on the day itself (run at 00:05 and 23:55 Algiers time).
  - Reminders 7 days and 1 day before the end, once each: run the command twice the same day, and on consecutive days.
  - Student whose subscription was renewed after the 7-day reminder: no 1-day reminder.
  - Cancelled subscriptions: are reminders still sent? Check against the intended behaviour.
- Student whose access lapses mid-lesson and mid-video: the next progress save, download and join are refused gracefully.

## 10. Courses and learning access

- Access rule (`CourseAccess::canSee`, decisions 44, 52, 66) for: never paid, pending, active, cancelled-but-paid, expired, refunded, office enrollment without subscription, plan that covers only some courses, removed from the group, disabled teacher, archived course (enrolled vs not), draft (teacher, co-teacher, reviewer, student).
- For each: catalog, `/courses/{slug}` public page, outline, lesson, free preview lesson, resource download link, progress save.
- **IDOR sweep**: for every route with an id (`lessons/{lesson}`, `resources/{resource}/download`, `conversations/{conversation}`, `messages/{message}`, `live-classes/{liveClass}`, every `teacher/...` route, `uploads/{uuid}/complete`, `auth/devices/{device}`, `subscription-requests/{id}`, `notifications/{id}/read`), call it with another user's id. Expect 403/404, never data.
- Download links: short-lived; reuse after expiry; share with a signed-out browser.
- Progress: complete every lesson → 100 % and completed; then the teacher adds a lesson (what happens to "completed"?), deletes a lesson, moves a lesson to another module. Parallel completion saves. Video resume position after reload and on another device.
- Teacher builder: reorder by drag, move between modules, autosave while offline then back online, two teachers editing the same course, delete a module that has student progress, submit for review, staff send back with a note, publish, archive.
- HTML in lesson text: scripts, event handlers, `javascript:` links, iframes, styles: all cleaned (`HtmlCleaner`).

## 11. Live classes

- Entitlement (decision 44): join allowed and refused for the same list of states as lessons, both in the class data and when the link is handed out.
- Join window: 16 min before (refused), 15 min before (allowed), during, after the end. Student time zone Europe/Paris across a DST change vs teacher in Algiers.
- Teacher schedules, reschedules, cancels: students notified once each; a cancelled class never comes back (decision 46, 65); overlapping classes refused; capacity warning.
- Meeting sync with the Fake provider: failure, retry, reschedule during a sync, cancel during a sync.
- Attendance after class; manual match kept across imports.

## 12. Messaging and notifications

- Group chat: member, ex-member, teacher of another group, staff. Support thread: only the student and the office.
- Send the same `client_uuid` 10 times in parallel → one message.
- Edit at 14:59 and 15:01 minutes; delete by author, by group teacher, by staff, by another student (refused).
- WebSocket: disabled user, unconfirmed user, removed from group while connected (known gap in `docs/REVIEW-RESPONSE.md`: confirm and describe the exposure), reconnect and catch-up with no duplicates.
- Unread counts and the bell after read-all, after a message is deleted, across two devices.
- Notification links open the right screen in the app; notifications in the user's language.

## 13. Back office

- Each role (admin, staff, teacher, student) on every `/admin` page and action, by URL and by posting Livewire actions directly. Staff must not reach Users, Roles, Settings.
- Change a role's permissions, then check the effect without signing out.
- Activity log has an entry for every money and access action (payment, refund, cancel, enrollment, role change, user disable) with the right person.
- Reports and CSV exports for empty ranges, a single day, across years; large exports don't time out.

## 14. Cross-cutting

- Languages: every error message and email in ar, fr and en (`Accept-Language` on the API, user locale for emails and notifications). Arabic layouts right-to-left; numbers and DZD amounts formatted.
- **Request state leaking under Octane**: build and run the production image locally (`docker-compose.prod.yml`) and alternate requests from an Arabic user and a French user, a student and an admin, as fast as possible. Check locale, signed-in user, time zone and settings never leak between requests (`config/octane.php` flush list).
- Error format is the same on every failure (validation, 401, 403, 404, 409, 419, 429, 500). The app shows each one sensibly, including `signed_in_elsewhere` and "please update" (minimum app version in `/api/v1/app-config`).
- CORS: Capacitor origins allowed, others refused; CSRF required on cookie requests.
- Slow and flaky network (Playwright throttling, offline then online): no double payments, no lost progress, no duplicate messages, no infinite spinners.
- 320 px, 360 px and desktop for each screen touched by the journeys above, in both themes.

## 15. Full journeys to automate end to end

Write these as Playwright tests, each with a fresh student, in French and in Arabic:

1. Register → confirm → request Monthly → office records cash payment → join a course → finish a lesson → write to support → office answers.
2. Request Yearly → switch to Quarterly → office pays two periods in advance → refund the first → check dates and access.
3. Pay → office cancels ("stop renewing") → access continues → time passes (Pest time travel, or set dates in the database) → expires → renew → access back.
4. Forgot password → reset → old sessions on a second browser are signed out → sign in with the new password → 2FA challenge if enabled.
5. Rename and change email → confirm the new email → check the name in chat, roster, payments and the CSV export.
6. Student signs in on a phone (token) and a laptop (cookie) with one-sign-in on → the older one is told it was signed out → third device refused → office resets the limit.
7. Teacher builds a course → sends for review → staff sends it back → teacher fixes → staff publishes → paid student joins; unpaid student sees "see the plans".
8. Teacher schedules a live class → student with an active plan joins at the window → office refunds → the same student can no longer join.
