# Taalim regression pass

You are the coding agent running a regression pass on Taalim, an e-learning platform for Algeria. Reproduce user-visible failures, add regression tests, and document what happened. Do not change application code, production settings, product decisions, or existing test assertions during this pass.

Read [AGENTS.md](AGENTS.md) and [CLAUDE.md](CLAUDE.md) for setup, [the checklist](docs/CHECKLIST.md) for shipped features, [decisions](docs/DECISIONS.md) for expected behavior, and [the review response](docs/REVIEW-RESPONSE.md) and [follow-up review](storage/review/REVIEW-FIXES.md) for previous regressions. Use [the security plan](docs/SECURITY-PLAN.md) to identify coverage, then check the tested revision for what shipped. Prefer an explicit decision or documented contract when determining the expected result. Where behavior is unspecified, record what happens and the decision that is needed.

## Isolate the run and record the baseline

1. Record the exact commit, working-tree state, and tool versions. Start from the named revision or current committed HEAD in a separate checkout if the working tree is dirty. Keep other sessions' files and services intact. If asked to test a working-tree change, identify it explicitly in the report.
2. Start an isolated Docker Compose project with fresh PostgreSQL, Redis, object storage, Reverb, Horizon, scheduler, and Mailpit. Use a separate Compose project name, an environment made from `.env.example`, generated test secrets and unused loopback ports. Check the database target before running migrations or seeders, including the separate Pest database defined in `phpunit.xml`. Keep `APP_URL`, Sanctum stateful origins, WebSocket and storage URLs, Playwright `E2E_URL` and `MAILPIT_URL` consistent with those ports. Wait for dependencies, migrate and seed the isolated database, then run `php artisan taalim:storage-setup` and `php artisan filament:assets` in the app container. Use the Fake meeting provider and synthetic accounts, payments, messages and files. Keep reset, seeding, fault injection and parallel requests on this stack.
3. Run the existing suites before adding tests. In Docker, run `php artisan test` and `vendor/bin/pint --test`. On the host, use the Node version in `.nvmrc`, then run `npm run typecheck`, `npm run check:i18n`, `npm run build`, and `npm run test:e2e` with the isolated stack and Mailpit. Follow [CI setup](.github/workflows/ci.yml) for dependency installation. Record commands, counts and existing failures. Retry setup failures after verifying dependencies. Keep environment failures separate from product defects.
4. Run the money, access, sign-in, and live-sync cases first. Then complete the eight browser journeys and remaining cases. Store local logs and sanitized evidence under `storage/regression/`. Stop only the Compose projects started for this run.

## Choose the test layer and matrix

| Layer | What it proves |
| --- | --- |
| Pest feature and service tests | Business rules, permission boundaries, frozen dates, status and database effects. Use `$this->travelTo()` for clock boundaries and fake external providers, mail or queues where their delivery is outside the assertion. Keep a real-queue check for workflows that depend on after-commit behavior or job retries. |
| Playwright and Mailpit | Browser journeys through the public site, student and teacher app, and Filament. Select by accessible roles and labels. Use unique recipients to find Mailpit messages, then assert the user-visible result and relevant persisted state. |
| Real HTTP on the isolated stack | Concurrency across independent clients and database connections. Exercise the real application entry point. Confirm requests overlap, use independent fixture sessions where needed, and assert status, row counts, periods and side effects after workers drain. If the dev server serializes requests, rerun against the local production image or another supported multi-worker setup. Do not claim race coverage from sequential requests. |

- **Languages.** Run each of the eight browser journeys in Arabic (`ar`), French (`fr`), and English (`en`). Use fresh role accounts and isolated browser contexts for each language. Align the saved account locale, browser locale and `Accept-Language` where applicable. Assert the actual locale and document direction before checking copy. Check Arabic RTL, French and English LTR, mixed Arabic/Latin names and titles, DZD and date formatting, fallback or raw translation keys, and email language. Capture language-specific failures even when the underlying action succeeds.
- **Viewports and themes.** Use a 360 px student or teacher viewport and desktop for Filament in the main journeys. Cover 320 px, 360 px and desktop in light and dark for the screens those journeys touch. Reuse `npm run audit:ui` where it covers the matrix and add focused Playwright checks for English or other missed combinations. Check overflow against the layout viewport, keyboard focus, and localized validation and error messages.
- **Authentication.** Run shared API assertions with both Sanctum cookie sessions and bearer tokens. For cookies, use the real login and CSRF flow. For tokens, use `POST /api/v1/auth/token` with the required device fields and a stable synthetic `X-Device-Id`. Use distinct device IDs for distinct devices, including browser contexts where needed. Keep public pages and Filament actions in their browser flows. A bearer API check covers the app's protocol. Record native iOS and Android checks separately when those environments exist.
- **Feature flags.** Test `ENFORCE_ONE_SIGN_IN` and `REQUIRE_BACK_OFFICE_2FA` independently on and off, plus a representative production-like check with both enabled. For one sign-in, also check the administrator's `security.one_sign_in` setting and the configured device cap. Set Laravel config explicitly in Pest and verify the effective setting in the running processes for browser checks. Include sessions issued before a flag was enabled and use separate fixtures so revocation cases do not break unrelated flows.
- **Controls.** For each denial, use synthetic actors and records and pair it with an authorized request that succeeds. Check that a denied action has no protected response data, writes or notifications. For workflows under load or retry, distinguish business rejections from throttling, unavailable services and harness errors.

## Keep the regression tests and evidence

- Add backend tests under `tests/Feature/Regression/` and browser tests under `tests/e2e/regression/`, reusing repository fixtures or helpers where suitable. Promote an HTTP race harness to a test artifact only when it is repeatable and needs no credentials or services beyond the isolated setup.
- Keep tests that pass enabled in the normal suite. Preserve a test that reproducibly exposes a product defect with its intended assertion, the report finding ID and a reason. Give it the Pest group `regression-found` or the Playwright tag `@regression-found` and make it skip by default unless `RUN_KNOWN_REGRESSIONS=1`. Grouping alone does not skip a Pest test. Run the opt-in checks separately and verify each fails at the intended assertion. Treat an unexpected pass as a result to investigate. Do not use quarantine for a flaky test or missing dependency.
- Re-run the existing and new default suites at the end. Compare them with the baseline. For the opt-in runs, pass `RUN_KNOWN_REGRESSIONS=1` into the app container and select Pest's `--group=regression-found`. Set the same variable on the host and use `npm run test:e2e -- --grep @regression-found` for Playwright. Report that an expected defect can make this separate command exit nonzero.
- If you tested in a separate checkout, bring back only the new regression files and report, preserving any edits in the destination. Commit the new tests, reproducible fixtures or harness, and final report in one local commit using explicit paths. Never push. Keep raw browser traces, session tokens, signed URLs, credentials and personal data out of the commit.

## Report

Write `storage/regression/REPORT.md` with the tested revision, environment, flags, locales, and a command and result summary for the baseline and final runs. Include these sections.

1. **Findings**, most serious first. Include a stable finding ID, affected case IDs, role, locale, auth mode and flags, reproducible local steps, expected and observed outcomes, file and line, and the test or sanitized evidence. Use **P0** for money, access, unauthorized disclosure, account takeover or data loss, **P1** for a material workflow failure, and **P2** for usability, localization or presentation defects.
2. **Coverage matrix** with one row per case, separate rows for meaningful variants with different results, and a row for every browser journey and locale pair (24 rows). Use suffixes such as `REG-02.05a` when individual subcases have different outcomes. Include case ID, layer, auth mode, locale, relevant flags, result and evidence. Use `PASS`, `FAIL`, `BLOCKED`, or `NOT RUN`. A failure remains a failure even when its test is skipped in the default suite.
3. **Release evidence still needed** with the specific dependency for each blocked item. Distinguish fake provider tests, real account checks, native device tests and the sustained 1,000-user test on the intended server. Do not infer one result from another.

## 1. Registration and email confirmation

Register → receive the confirmation email in Mailpit → open the link → request a plan → record a test payment → join an included course.

- **REG-01.01** Switch off registration in Admin → Settings (`registration.open`). The API rejects new accounts, and the browser explains that registration is closed.
- **REG-01.02** Duplicate email, including different case (`Ali@Example.test` vs `ali@example.test`) and surrounding spaces. Sign in with the other case afterwards.
- **REG-01.03** Names in Arabic, French with accents, English, mixed scripts and emoji. Check 255 and 256 characters, whitespace, zero-width characters, inert markup and names starting with `=`, `+`, `-` or `@`. Verify literal rendering and safe CSV cell encoding with a parser.
- **REG-01.04** Weak password, password with spaces or Arabic letters, confirmation mismatch, 1000-character password.
- **REG-01.05** Submit the form twice quickly. Verify one account and one confirmation email.
- **REG-01.06** Confirmation link: open it twice; open it signed in as another user; open it signed out; tamper the hash or id; let it expire; resend it (throttle) and use the old link after the new one.
- **REG-01.07** Verify the permitted setup actions for an unconfirmed account and denial on routes behind `verified.api`. Confirm the browser explains the reason.
- **REG-01.08** Turnstile on registration (decisions 61 and 72). With both test keys configured, fake verification for valid, missing, invalid, already used and wrong-action tokens, and a provider outage. Check the documented outage behavior and confirm email verification still applies. With keys absent, the normal local flow remains usable.
- **REG-01.09** Rate limits: many registrations from one IP; the error comes in the user's language.

## 2. Sign-in, sign-out and devices

- **REG-02.01** Wrong password, unknown email, disabled account, unconfirmed account. For unknown email and wrong password, compare the status and localized response. Report a timing difference only if it is repeatable across controlled samples.
- **REG-02.02** Throttle on login, then the lock clearing.
- **REG-02.03** Sign out on the website: the cookie is dead; the back button does not show private data from cache.
- **REG-02.04** Token sign-in: token works, revoked token refused, token of a disabled user refused on the next request.
- **REG-02.05** **One sign-in at a time for students.** Enable `ENFORCE_ONE_SIGN_IN` and the school setting for decisions 59 and 62.
  - Sign in on device A, then device B. A is signed out on its next request with `signed_in_elsewhere`, and its open browser tab receives the broadcast. Cover cookie to cookie, bearer to bearer and both mixed orders.
  - A "remember me" browser cannot sign itself back in after being replaced.
  - Device limit: 2 devices first used in 30 days, the first one counts. Third device refused with a clear message; after the office's "Reset device limit" it works. Day 29 vs day 31 (time travel).
  - A missing or malformed `X-Device-Id` is a new device by design. Check that the same valid ID is recognized, clearing browser storage uses a new slot, and continued fresh IDs still hit the cap. Confirm a refused sign-in leaves the current sign-in active. Exercise simultaneous new-device sign-ins near the cap.
  - Teachers, staff and admins are not limited.
  - New-device email with "This wasn't me": the signed link signs out everywhere and sends a reset. Replay it, tamper it, use it after the password changed, use it for another user's sign-in id.
- **REG-02.06** Account → Security: list of sign-ins, "sign out others", sign out one device; the current one stays.
- **REG-02.07** Office: user page → sign-ins → sign out, sign out everywhere.
- **REG-02.08** Disable a user during a lesson and a chat. Check that the next protected API call and new channel authorization fail and that the already-open connection stops receiving new protected messages. Verify delivery behavior independently of any tab redirect.

## 3. Forgotten password and password change

- **REG-03.01** Forgot password for: existing account, unknown email (same answer), disabled account, unconfirmed account, upper-case email.
- **REG-03.02** Reset link: use it twice; use an old link after requesting a new one; expired link; tampered token; token for user A with user B's email.
- **REG-03.03** After a reset: old password refused; other sign-ins and tokens ended (check what the code does and whether it matches the password-change behaviour); two-step verification still required after reset.
- **REG-03.04** Throttle on forgot/reset; the email arrives in the user's language.
- **REG-03.05** Change password in the app: wrong current password; same as old; current device stays signed in, other devices are signed out (website and tokens).
- **REG-03.06** Turnstile on forgotten password (decisions 61 and 72). Cover the same configured and unconfigured states as registration, with the forgotten-password action. Check that account enumeration remains unavailable.

## 4. Two-step verification

- **REG-04.01** Enable → QR → confirm with a wrong code → confirm with a valid code. Verify recovery-code visibility, the protected reveal or regeneration flow, and single-use behavior.
- **REG-04.02** Sign in: challenge, wrong code throttled, same TOTP code reused within its window (replay), code from the previous/next window, challenge left open too long.
- **REG-04.03** Recovery code works once; regenerating codes kills the old ones.
- **REG-04.04** Disable requires a fresh password confirmation; the token flow and the cookie flow both enforce the challenge.
- **REG-04.05** Back office with `REQUIRE_BACK_OFFICE_2FA=true`. Staff and admins without confirmed 2FA can complete account and enrollment steps, but privileged pages and actions, corresponding cookie and token API calls, and channel authorization must deny access. Cover sessions issued before activation and the permitted flow once enrollment is confirmed. With the flag off, verify the intended local access while enrolled accounts still receive a sign-in challenge.

## 5. Profile and name changes

- **REG-05.01** Change name, phone, language, time zone in the app. Arabic ↔ French ↔ English: layout direction, dates and numbers, emails afterwards in the new language.
- **REG-05.02** **Name change everywhere**: after a rename, check the chat (old and new messages), group rosters, the teacher's "My groups", support inbox, payment list, receipts, CSV exports, activity log, notification text already sent. Distinguish current-name views from intentionally historical snapshots. Report inconsistent behavior or gaps in the contract.
- **REG-05.03** Change email: new address must be confirmed again (`MeController::update`). Check: access while unconfirmed; the old confirmation link can't confirm the new address; change to an email already used by someone else (also with different case); change back to the original; password reset sent to the old address after the change.
- **REG-05.04** Teachers must not see students' email or phone (decision 60): check every teacher API response and the WebSocket payloads, not only the screens.
- **REG-05.05** Invalid time zone, unknown locale, empty name, 30+ character phone.

## 6. Plans and subscription requests

- **REG-06.01** Public `/plans`, app Subscription page and Admin → Plans agree on prices in DZD, plan length, included courses and the "How to pay" text. Inactive plans don't appear.
- **REG-06.02** Student requests a plan → request appears in Admin → Subscription requests. Request again (one open request), switch to another plan, cancel the request, request after cancelling.
- **REG-06.03** Cancel a request the office already handled: refused, stays handled.
- **REG-06.04** Request as unconfirmed, as disabled, as teacher, as staff.
- **REG-06.05** Throttle on requests (`throttle:10,1`).
- **REG-06.06** An admin deactivates or changes the price of a plan while a request for it is open: what does the office form show, what gets recorded?

## 7. Payments (office)

Staff opens the request → records cash with a receipt photo → student gets access, a notification and an email. Check the stored payment, period, actor and receipt.

- **REG-07.01** **Stale form** (decision 63). Staff opens the form for Monthly, the student switches to Yearly, and staff tries to confirm. The action is refused without a payment or access change. Also check two staff members handling the same request, with only one confirmation taking effect.
- **REG-07.02** **Double submit**: double click, browser retry, two tabs, 10 concurrent submissions of the same confirmation with one idempotency key → exactly one payment, one period, one notification and one email. Assert the duplicate response contract for the actual entry point.
- **REG-07.03** Two staff members submit with different keys from the request inbox and the subscription page. Verify serialized period changes, request handling and absence of deadlocks. Repeat with a concurrent refund and cancellation where applicable.
- **REG-07.04** Several periods in one payment; amount that doesn't match plan price × periods; zero, negative, decimal, huge amounts; method other.
- **REG-07.05** Period arithmetic in `Africa/Algiers`: payment on Jan 31, Mar 31, Aug 31; Feb 28 and Feb 29 in a leap year (2028); payment recorded at 23:30 and 00:30 Algiers time (UTC is one hour behind); paying in advance while active (stacks after `paid_until`); paying after a lapse (starts today, not after the old end).
- **REG-07.06** Private receipt upload. Check a mismatched type and extension, oversize, incomplete upload, and access from another account. Verify EXIF removal separately for the public-image pipeline in REG-15.01.
- **REG-07.07** Staff vs admin permissions on payments, refunds and plans; a teacher posting to the back-office endpoints.
- **REG-07.08** Daily total and filters on the payments list match the database; CSV export totals match; CSV formula injection through names or references.
- **REG-07.09** Dashboard numbers (this month vs last, active subscriptions, ending this week) after each step.

## 8. Refunds

- **REG-08.01** Refund the only payment. Verify the refund record and notification, and that access ends as soon as there is no remaining paid coverage.
- **REG-08.02** Refund the middle of a stacked chain (Jan, Feb, Mar paid in advance, refund Feb): later periods move back, lengths kept (decision 45).
- **REG-08.03** Refund an old payment after a lapse and a new purchase: the new period keeps its dates.
- **REG-08.04** Refund across month ends and leap years.
- **REG-08.05** Repeat a refund sequentially and 10 times in parallel. Exactly one refund is recorded. Check the documented already-refunded response, audit entry, notification and net cash total.
- **REG-08.06** Refund on a cancelled subscription; refund then pay again; refund the payment that reactivated an expired subscription.
- **REG-08.07** After a refund: lessons, downloads, live-class joins and the home card all reflect the new `paid_until`, including on a token that is already open in the app (no stale cache).
- **REG-08.08** Refund reason required, recorded in the activity log with who did it.
- **REG-08.09** Partial refunds are not supported (decision J): the UI must not suggest they are.

## 9. Cancel ("stop renewing"), expiry and reminders

- **REG-09.01** Office cancels an active subscription: access continues until `paid_until`, status cancelled; the student sees the end date.
- **REG-09.02** Cancel a pending or already-expired subscription → expired, not cancelled.
- **REG-09.03** Cancel then pay again: does the subscription become active again or is a new one needed? Check both paths give access.
- **REG-09.04** Daily command `taalim:subscriptions-daily`:
  - Expires lapsed subscriptions the day after `paid_until`, not on the day itself (run at 00:05 and 23:55 Algiers time).
  - Reminders 7 days and 1 day before the end, once each: run the command twice the same day, and on consecutive days.
  - Renew after the seven-day reminder. The old paid-until date produces no one-day reminder. Check that reminders can still fire for the new expiry date.
  - Cancelled subscriptions: are reminders still sent? Check against the intended behaviour.
- **REG-09.05** Student whose access lapses mid-lesson and mid-video: the next progress save, download and join are refused gracefully.

## 10. Courses and learning access

- **REG-10.01** Access rule (`CourseAccess::canSee`, decisions 44, 52, 66) for: never paid, pending, active, cancelled-but-paid, expired, refunded, office enrollment without subscription, plan that covers only some courses, removed from the group, disabled teacher, archived course (enrolled vs not), draft (teacher, co-teacher, reviewer, student).
- **REG-10.02** For each: catalog, `/courses/{slug}` public page, outline, lesson, free preview lesson, resource download link, progress save.
- **REG-10.03** **Object-level permissions.** Inventory ID-bearing routes from the local route list, API schema and channel definitions. Check reads and writes for lessons, downloads, classes, teacher content and rosters, chat and messages, upload finalization, device management, subscription requests and notifications using only the test fixtures. Compare allowed, unrelated and wrong-parent cases as applicable. Assert the route-specific denial, no protected fields and no side effects.
- **REG-10.04** Download links expire according to their actual TTL. Check fresh link issuance after access ends and verify how an already-issued link behaves in a signed-out context before and after expiry. Distinguish a signed bearer URL from the permission check that issues it.
- **REG-10.05** Progress: complete every lesson → 100 % and completed; then the teacher adds a lesson (what happens to "completed"?), deletes a lesson, moves a lesson to another module. Parallel completion saves. Video resume position after reload and on another device.
- **REG-10.06** Teacher builder: reorder by drag, move between modules, autosave while offline then back online, two teachers editing the same course, delete a module that has student progress, submit for review, staff send back with a note, publish, archive.
- **REG-10.07** Lesson HTML sanitization. Use inert fixtures for forbidden tags, attributes and URL schemes, and verify that allowed formatting survives. Inspect sanitized output and rendered markup.

## 11. Live classes

- **REG-11.01** Entitlement (decision 44): join allowed and refused for the same list of states as lessons, both in the class data and when the link is handed out.
- **REG-11.02** Join window. Freeze the clock immediately before, at and after the configured opening and closing boundaries, including any grace period after the class. Verify local display for a student in Europe/Paris across a DST change and a teacher in Africa/Algiers.
- **REG-11.03** Teacher schedules, reschedules, cancels: students notified once each; a cancelled class never comes back (decision 46, 65); overlapping classes refused; capacity warning.
- **REG-11.04** Meeting sync with the Fake provider and mocked Zoom/Meet responses. Cover a late success and late failure from a stale revision, reschedule and cancel during sync, recovery after an ambiguous create, pending links, manual retry, and one provider meeting for the current revision.
- **REG-11.05** Attendance after class; manual match kept across imports.

## 12. Messaging and notifications

- **REG-12.01** Group chat: member, ex-member, teacher of another group, staff. Support thread: only the student and the office.
- **REG-12.02** Send the same `client_uuid` 10 times in parallel → one message.
- **REG-12.03** Edit at 14:59 and 15:01 minutes; delete by author, by group teacher, by staff, by another student (refused).
- **REG-12.04** WebSocket: disabled user, unconfirmed user, membership revoked while connected (decision 80), reconnect and catch-up with no duplicates. Assert which sockets actually receive new messages for students, teachers and moderators. A rejected HTTP request alone does not establish socket revocation.
- **REG-12.05** Unread counts and the bell after read-all, after a message is deleted, across two devices.
- **REG-12.06** Notification links open the right screen in the app; notifications in the user's language.

## 13. Back office

- **REG-13.01** Exercise admin, office staff, teacher and student on the Filament resources and their actions. Check direct navigation and server-side Livewire action authorization against the permissions assigned to each fixture. Confirm default staff access excludes Users, Roles and Settings.
- **REG-13.02** Change a role's permissions, then check the effect without signing out.
- **REG-13.03** Activity log has an entry for every money and access action (payment, refund, cancel, enrollment, role change, user disable) with the right person.
- **REG-13.04** Reports and CSV exports for empty ranges, a single day, across years; large exports don't time out.

## 14. Cross-cutting

- **REG-14.01** For the paths exercised, assert localized validation, errors, notifications and emails in ar, fr and en. Verify API `Accept-Language` and persisted locale separately, then check RTL and LTR layout, numbers, dates and DZD formatting.
- **REG-14.02** **Octane request isolation.** Build the production image locally and boot it with a separate test database and hostname. Use a single web worker for the targeted case so consecutive requests reuse a worker. Alternate Arabic, French and English, guest and signed-in roles, cookie and bearer sessions, and differing settings or access outcomes. Verify identity, locale, time zone and settings per response. Check the private readiness listener and confirm it reports a deliberate local dependency failure.
- **REG-14.03** Check expected status and stable error fields for validation, 401, 403, 404, 409, 419, 429 and a safely simulated 500. The app shows each one sensibly, including `signed_in_elsewhere` and "please update" (minimum app version in `/api/v1/app-config`).
- **REG-14.04** CORS and CSRF. Check the browser-facing CORS headers for configured Capacitor origins and their absence for unrelated origins. Verify that cookie writes require CSRF and that the supported bearer flow works independently.
- **REG-14.05** Slow and flaky network (Playwright throttling, offline then online): no double payments, no lost progress, no duplicate messages, no infinite spinners.
- **REG-14.06** 320 px, 360 px and desktop for each screen touched by the journeys above, in both themes.

## 15. Recently shipped security and content

- **REG-15.01** Upload finalization (decisions 49 and 64). Verify signed uploads only affect the staged object, an accepted final object stays unchanged if staging is retried, invalid content stays private, and abandoned uploads are pruned. Cover concurrent finalization and pre-existing media references with small synthetic files.
- **REG-15.02** Video access (decision 67). Verify signed-link expiry, renewal after playback interruption, resume, and watermark behavior in the supported browser player. Check the documented platform limits separately. Report DRM as pending when the tested revision does not implement it.
- **REG-15.03** Content limits and moderation (decisions 68–70). Reopening the same item does not consume another distinct-item slot. Approaching and reaching the cap produces the expected result and localized feedback. A paused student loses lesson access while payments and support still work. Check role exemptions, access logs and per-student stamped PDFs using synthetic documents.
- **REG-15.04** Edge settings (decisions 71–73). Check the configured trusted-proxy behavior, throwaway email policy, and report/enforce CSP modes in the isolated stack. Keep local verification and deployed Cloudflare validation separate.
- **REG-15.05** Cash controls and receipts (decisions 74–75). Verify refund-specific permissions, reasons and audit records, daily net cash totals by staff member, the reason for free access, and receipt state after refund. If the revision has a separate business payment date, test its treatment in the period preview, recording, receipts and reports independently of the creation timestamp. Public receipt verification exposes only the intended redacted fields.
- **REG-15.06** Live provider contracts (decision 76). Use mocked provider responses to check Zoom registration, individual link reuse for the same attendee, and compatibility with older shared-link meetings. Where real school test accounts are unavailable, mark external admission and forwarding checks as blocked. Use the Fake provider for routine browser journeys.
- **REG-15.07** Security events and evidence exports (decisions 77–78). Verify who can view or export synthetic events, the audit trail of exports, and CSV encoding. Keep evidence generated during this regression pass inside the local workspace.
- **REG-15.08** View-only PDFs and open connections (decisions 79–80, when present in the revision). Check document access, the viewer's controls, stamping and ordinary downloads as separate behaviors. Cross-reference the chat revocation case to verify real delivery rather than relying on client disconnects.

## 16. Full browser journeys

Automate these eight Playwright journeys with fresh fixtures in **Arabic, French and English**. Use Mailpit whenever the journey sends email. Run companion cookie and bearer API cases for shared rules that need both auth paths. A phone-token participant may use a Playwright request context without turning the browser journey into an API-only test.

1. **E2E-01 · Registration and support.** Register → confirm → request Monthly → office records cash → enroll → finish a lesson → open a support thread → office replies → student sees the reply.
2. **E2E-02 · Plan change and refund.** Request Yearly → switch to Quarterly → verify a stale Yearly confirmation is refused → record two separate payments → refund the first → check dates, net cash and access.
3. **E2E-03 · Cancellation, expiry and renewal.** Pay → office stops renewal → paid access continues → use a fixture near the paid-until boundary → expire → renew → access returns. Use Pest time travel for exact boundary arithmetic. A browser clock change does not change server time.
4. **E2E-04 · Password reset.** Open a second session with one-sign-in disabled so both start active → reset from Mailpit → old sessions are revoked → log in with the new password → complete the 2FA challenge where enabled.
5. **E2E-05 · Profile and email.** Rename and change email → confirm the new email → check chat, roster, payments and CSV representations → verify the prior confirmation cannot confirm the new address.
6. **E2E-06 · Student sign-in replacement.** With one-sign-in on, sign in by cookie and then by bearer token on another device → observe revocation in the older browser → third device is refused → office resets the limit → third device can sign in.
7. **E2E-07 · Course review.** Teacher builds a course → sends for review → authorized reviewer returns it with a note → teacher edits → reviewer publishes → paid student joins → unpaid student sees the plans action.
8. **E2E-08 · Live entitlement.** Teacher schedules a Fake class → eligible student joins in the configured window → office refunds the student's sole qualifying payment → the same student session requests another link and is refused → refresh the class screen to check that it explains the lost access.
