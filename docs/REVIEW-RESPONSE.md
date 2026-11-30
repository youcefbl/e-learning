# Response to the launch-readiness review

What was done about each finding in [the review](../storage/review/REVIEW.md) (29 November 2026). Decisions are numbered as in [DECISIONS.md](DECISIONS.md).

## Launch blockers: fixed

| Finding | Fix | Commit |
| --- | --- | --- |
| Live classes ignored the paid entitlement | Joining uses the same rule as lessons (paid subscription covering the course, or an office enrollment), in the class data and again when the link is handed out. The schedule stays visible with "Renew your subscription to join". Tests: current, never paid, expired, refunded, cancelled but paid, office-granted, wrong group, teacher. (44) | `43c24d1` |
| Refunding an old payment erased a later paid period | Only periods stacked right after the refunded one move back; a period bought after a lapse keeps its dates. Subscription locked before the refund; double refunds refused. Tests: stacks, lapse, leap-year month ends, double refund. (45) | `43c24d1` |
| A cancelled class could become scheduled again | Classes carry a revision; the sync saves its result under a row lock only if nothing changed, deletes a meeting created for a class cancelled meanwhile, and re-syncs after a reschedule. Errors and retries never revive a cancelled class. Tests pause the provider call mid-flight. (46) | `43c24d1` |

Each launch-blocker test was run against the old code first and failed there.

## High priority

| Finding | Status |
| --- | --- |
| Duplicate meetings / class stuck pending | Fixed: fixed Google event id per class, Zoom looks for the earlier meeting before creating again, missing Meet link ends as failed with a reason, bookings on one account serialised. (47) `9bc43cf` |
| No reschedule in the browser; empty date crashed the form | Fixed: Edit on the class page, dates checked before conversion, slot and time zone shown, provider sync state shown; a failed Zoom host link is an explicit error instead of the student link. `9bc43cf` |
| Meet attendance incomplete / wrong person | Fixed: all pages and sessions read, email match then unambiguous name only, teacher matches the rest, provider-confirmed attendance counted apart from join clicks, import replaced in one transaction, report retried later. (48) `9bc43cf` |
| Provider setup needs real-account checks | **Open.** v1 uses school-managed accounts (decisions 29, D, E). Needs a run with the school's Zoom and Google accounts: host identity, student admission, forwarded links, attendance import. |
| Payment and chat retries under concurrency | Fixed: idempotency key checked inside the transaction and tied to its subscription, duplicate insert returns the saved payment; request inbox creates the subscription only with the payment, under a lock; chat duplicate sends return the stored message, pointers only move forward. `43c24d1`, `9bc43cf`. Since then: receipts with a check page (security work, `5b282ff`) and a business payment date with a period preview in the form (decision 81). |
| Health check accepted a redirect | Fixed: `/health` on a private port must return 200; `/health/full` checks queues, scheduler, storage and WebSockets for monitors. (50) `9bc43cf`. A rollback and restore drill is still to do on the real server. |
| Image could include local credentials | Fixed: allowlist build context, `deploy/check-image.sh` in deploy and CI; staging load-test instructions corrected. (51) `9bc43cf` |
| Uploads validated by the browser only | Fixed: private staging, size-bound signed URL, real type checked from the file's bytes, images re-encoded without EXIF before going public, limits and daily cleanup. (49) `9bc43cf`. Check that the production storage provider refuses a file of the wrong size (see DEPLOY.md §3). |

## Quality and usability

| Finding | Status |
| --- | --- |
| Real-time authorization parity | Fixed for disabled accounts and unconfirmed emails (`9762dd0`). Messages now go to each member's own channel, chosen at send time, so a student who leaves a group or is disabled stops receiving at once, even on an open connection; checked live with Reverb. (80) |
| 320 px overflow | Fixed (catalog, homes, messages), teacher bottom bar label shortened; the audit now covers 320 px and measures the layout viewport. `9762dd0` |
| Contrast in both themes | Fixed in `4904db0` (the review predates it). |
| Publishing, archive and teacher workflows | Archived courses stay open to enrolled students; teachers preview drafts as students. (52) `9762dd0`. Not done: group announcements with their own notification. |
| Performance on phones and large rosters | Progress saves made cheap (54); roster paginated in SQL. Not done: bundle size work and measurements on throttled Android phones. `9762dd0` |
| CI | Pint fixed; image check and end-to-end jobs added (not yet run on GitHub: there is no remote). i18next upgraded for the npm advisory. `9762dd0` |
| Privileged accounts without 2FA | Required for back-office users in production. (53) `9762dd0` |

## Product and UI changes marked "before launch"

All four are done (55–58, `0a8ba5e`): the "Your class opens now" panel, the teacher class screen, the back-office "Needs attention" view, and the public plans page with payment instructions.

## Still to do before a public launch

1. Real-account runs on Zoom and Google Meet (provider checklist above).
2. The 30-minute mixed load test (HTTP, WebSockets, joins) from another machine against the intended server, then tune the worker count.
3. On the real server: backups with a restore drill, CDN, email, and a deliberately unhealthy rollout to see the health check stop it.
4. A small paid pilot with test payments first.

## Follow-up review of the fixes

What was done about [the follow-up review](../storage/review/REVIEW-FIXES.md).

| Finding | Status |
| --- | --- |
| P0 · A stale payment form could activate the wrong plan | Fixed: the form is tied to the plan it was opened for and refused if the student switched; the payment service checks the same; one lock order (open requests, then subscription) for every payment path; students change or cancel only an open request. `ab699b3` |
| P1 · A validated private upload stayed writable | Fixed: browsers write only `incoming/` keys; completion copies to the final key under a row lock and checks that copy. Checked against the local S3 store: a second PUT with the same signed URL leaves the published file unchanged. Lifecycle rule for `incoming/` in DEPLOY.md. `ab699b3` |
| P1 · Live sync could confirm an old schedule or fail a newer edit | Fixed: results, errors and attempt counts apply only to the revision the call used; a recovered Google event is updated first; one job per class at a time, changes during a run queue another, live-tick re-queues lost syncs; Zoom keeps its "create attempted" mark across manual retries and reads every page. `79b2c90` |
| P1 · Privileged API sessions without 2FA | Fixed: with the rule on (production), admin and staff without two-step verification reach only sign-in, their account and 2FA setup, by cookie or token (earlier sessions included) and on channel auth; the app sends them to Account → Security. `f9478a8` |
| P1 · Archived-course access opened drafts | Fixed: one rule (`CourseAccess::canSee`) for catalog, outline and lessons; drafts only for active teachers and reviewers. `79b2c90` |
| P1 · Completion could commit without the course percentage | Fixed: they commit together. `79b2c90` |
| P2 · Large Meet reports vs the worker timeout | Improved: sessions fetched 25 at a time, imports on a "long" queue with a 15-minute timeout, manual matches kept across imports. A checkpointed import is not done; a realistic large report is part of the provider acceptance run. `79b2c90` |
| P2 · Class screen showing success and failure together | Fixed. `79b2c90` |
