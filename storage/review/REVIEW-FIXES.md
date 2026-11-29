# Taalim review of the fix commits

**Reviewed range** `b02e3ba..6b037c0` · **29 November 2026**

The representative regressions from the initial review are covered by passing tests: paid live eligibility, preserving an independently purchased period after a refund, and cancellation during provider creation. The follow-up found a payment form that can extend the wrong plan, plus remaining issues with provider recovery, upload finalization, access control and progress consistency. Resolve those before a paid pilot. [Original review](REVIEW.md) · [Implementation response](../../docs/REVIEW-RESPONSE.md)

## Findings

### P0 · A stale payment form can activate the wrong plan

**Reproduced in Filament.** Staff opened the payment form on a 2,500 DZD monthly request. While the form was open, the student’s request changed to the 22,000 DZD annual plan. Submitting the existing form recorded **2,500 DZD against the annual plan**. The new row lock checks the request’s status. It does not tie the form’s original plan and price to the locked request before applying the payment. Filament resolves the subscription against the current plan and sends the previously initialized amount. [Payment modal initialization and confirmation](../../app/Filament/Resources/Subscriptions/PaymentForm.php#L35) · [Subscription resolution](../../app/Filament/Resources/SubscriptionRequests/SubscriptionRequestResource.php#L75) · [Student plan change](../../app/Http/Controllers/Api/V1/SubscriptionController.php#L69)

Bind payment confirmation to a server-validated request revision or quoted plan snapshot. Reject a stale confirmation and ask staff to reopen it. Preserve deliberate amount overrides under the existing policy. As part of the same fix, give the direct payment and request-inbox paths a consistent lock order. The inbox takes the request lock first, while the payment service takes the subscription lock first and then updates open requests. That inversion can cause a deadlock between the two staff workflows. Add cross-path concurrency coverage and a test for a student cancellation while confirmation is in flight. [Shared payment service](../../app/Services/Subscriptions/Subscriptions.php#L56)

### P1 · A validated private upload remains writable

**Reproduced the storage contract.** A ready PDF still points to the object key that was signed for browser upload. The image path does move to a different public key after re-encoding. For PDFs, videos and other private files, completion changes the database status and leaves the key unchanged. On S3, the presigned PUT remains usable until expiry and can replace an object with the same key. Size and MIME binding cannot establish that the bytes are the same. The test used local storage with a benign fixture and confirmed the upload and delivery keys match. [Presigned PUT](../../app/Services/Media/Uploads.php#L62) · [Private finalization](../../app/Services/Media/Uploads.php#L97) · [S3 presigned URL behavior](https://docs.aws.amazon.com/AmazonS3/latest/userguide/using-presigned-url.html)

Validate and serve the same immutable object version. Stage under a separate key, then finalize at a key with no client write authority or pin a trusted version ID. Ensure the bytes read for validation are the bytes published, even if an upload completes twice. Keep previously finalized media readable during the migration.

### P1 · Live sync can confirm an old schedule or fail a newer edit

**Two reproduced paths.** A Google create request recovered a Calendar event with an older title and date after receiving HTTP 409. Taalim stored the recovered link and marked the class synced without applying the current schedule upstream. In a separate test, the teacher edited a class while a provider request was in flight. A failure for the older revision then marked the edited revision failed. The success path checks revisions, while the error path updates whichever revision currently exists. [Google recovery](../../app/Services/Live/Providers/GoogleMeetProvider.php#L40) · [Sync success and error handling](../../app/Jobs/SyncMeeting.php#L59) · [Calendar duplicate response guidance](https://developers.google.com/workspace/calendar/api/guides/errors)

Reconcile recovered provider meetings against the latest desired revision and mark them synced only after applying it. Scope success, failures and attempt counters to the same revision. Ensure work remains queued if edits exhaust the in-job loop or occur just as a unique job is finishing. For Zoom, keep creation-attempt identity across manual retries. The retry endpoint resets the counter used to decide whether Zoom looks for an existing meeting, and that lookup only checks one page by title and time. [Job loop](../../app/Jobs/SyncMeeting.php#L51) · [Manual retry](../../app/Http/Controllers/Api/V1/Teacher/LiveClassController.php#L82) · [Zoom lookup](../../app/Services/Live/Providers/ZoomProvider.php#L37) · [Zoom pagination](https://developers.zoom.us/docs/api/pagination/)

### P1 · Filament’s 2FA requirement leaves privileged API sessions open

**Reproduced with the privileged 2FA requirement enabled.** An administrator without an enrolled authenticator could obtain an API session and receive HTTP 200 from the private support inbox. The 2FA enrollment requirement is attached to Filament. The API challenges users who already have 2FA configured, while privileged users who have yet to enroll receive a normal session or token. The scope of the fix in the response document is the panel. Access to student messages also needs the control. [Panel setting](../../app/Providers/Filament/AdminPanelProvider.php#L43) · [API login](../../app/Http/Controllers/Api/V1/AuthController.php#L93) · [Support authorization](../../app/Http/Controllers/Api/V1/ConversationController.php#L45)

Enforce privileged 2FA across cookie, bearer and WebSocket entry points. An account that still needs setup should be able to finish enrollment without having access to privileged endpoints. Account for privileged sessions already issued when the setting is enabled.

### P1 · Archived-course access also opens draft metadata

**Two reproduced paths.** An enrolled student could read an unpublished draft’s details. A disabled teacher with authenticated user context could read their own draft through the catalog endpoint. The new condition grants access to any unpublished status when an active enrollment exists, and the endpoint skips the protected-route account checks. The response includes descriptions, outcomes and the syllabus. [Catalog detail authorization](../../app/Http/Controllers/Api/V1/CatalogController.php#L73) · [Response fields](../../app/Http/Resources/V1/CourseDetailResource.php#L17)

Keep published catalog detail public. Gate draft and in-review previews to eligible active teachers and reviewers. Allow the enrollment exception on archived courses only, and make the policy consistent across catalog, outline and lesson routes. Add a test for an enrolled student viewing a draft and for a disabled teacher’s existing session.

### P1 · Lesson completion can commit without updating course progress

**Reproduced with a transient write failure.** Marking the first lesson in a two-lesson course committed the lesson’s completion. The enrollment update then failed. Retrying succeeded, but the course stayed at **0%** instead of **50%** because the retry saw the lesson as already completed and skipped the rollup. The previous implementation wrote those changes in one transaction. [Progress write and rollup](../../app/Services/Learning/Progress.php#L19)

Keep position-only saves cheap. For a completion transition, commit the completion and enrollment rollup together, or persist a durable reconciliation step that a retry can finish. Retain the duplicate first-save protection and test completion retry after a failed rollup.

### P2 · Large Meet reports can exceed the queue worker timeout

The pagination change fetches a separate participant-session list for every participant, serially, inside one job. A 1,000-participant import needs at least 1,000 session-list calls before its first database write, within a 60-second Horizon worker timeout unless the job is moved to a differently configured queue. Monthly live usage may be smaller. A representative large report should be part of real-provider acceptance. [Meet session loop](../../app/Services/Live/Providers/GoogleMeetProvider.php#L95) · [Attendance job](../../app/Jobs/SyncAttendance.php#L25) · [Worker timeout](../../config/horizon.php#L199)

Use bounded, checkpointed attendance imports with a final commit after all pages complete. Also preserve manual roster matches across reimports. The current import deletes all provider rows, including any existing manually assigned records.

### P2 · The class screen can show success and failure together

A class with an existing link keeps its normal schedule state when the provider rejects an update. The class screen shows the failure alert and then also renders the success check because its status label tests for pending and otherwise assumes success. Give pending, synced and failed their own display states. [Failure state persistence](../../app/Jobs/SyncMeeting.php#L184) · [Failure alert and status](../../resources/app/pages/live/LiveDetail.tsx#L138)

## What passed independently

| Area | Result |
| --- | --- |
| Committed PHP suite | **162 tests passed, 699 assertions** on isolated PostgreSQL. Covers the original live access, refund and cancellation cases, plus idempotency, upload checks, provider mocks and admin permissions. |
| Additional regression checks | **Eight unmet assertions** in the six P0/P1 findings above. These ran separately from the committed suite. |
| Static checks | Pint, TypeScript, translation-key validation and the Vite build passed. |
| Student and office browser flow | The committed Chrome journey passed registration, Mailpit verification, the subscription request, staff payment, enrollment, lesson progression and support visibility. |
| Teacher browser flow | An empty date showed an inline validation error and moved focus to the field. The teacher then scheduled and rescheduled a fake class with no JavaScript error. A separate teacher journey passed all 14 steps, including MP4, PDF and resource uploads through the local S3-compatible store. |
| Narrow-screen browser checks | The Arabic public catalog, new plans page, and student dashboard with the live banner each fit a **320 CSS px** Chrome viewport. This was a targeted layout pass. |
| Contrast spot checks | The light student “Open to join” badge measured **5.27:1** and the dark Filament “Create” button measured **5.55:1**. These two previously failing controls cleared 4.5:1. |
| Real-time | A teacher message arrived in an open student group chat without refreshing. |
| Production-image checks | The current Docker image built and passed the repository’s image-content check. The private readiness listener returned **200**, the public HTTP endpoint returned **308**, and actual HTTPS health returned **200**. Stopping PostgreSQL in the isolated production stack made readiness return **503**, and restarting PostgreSQL restored **200**. |

## Remaining release evidence

The response correctly leaves real Zoom and Google Meet accounts, the 30-minute mixed load test on the intended server, and the production restore drill open. The security-plan commits record decisions about student sign-ins, teacher-visible contacts, and Cloudflare. Their implementation belongs to later work. The first security acceptance check should measure how quickly access ends across HTTP, open chat sockets, and already-issued media links after a student session is replaced. [Release checklist](../../docs/REVIEW-RESPONSE.md#L44) · [Security plan](../../docs/SECURITY-PLAN.md)

Run the new focused cases in CI after the fixes, then verify both school-owned provider accounts end to end. Check external admission, cancel during creation, move a class after an ambiguous provider response, and import a realistic roster before relying on these flows in a paid pilot.

## Local evidence

[Focused regression output](../app/private/fix-review.X1emfm/storage/focus.log) · [Browser checks](../app/private/fix-review.X1emfm/storage/browser.log) · [Teacher upload flow](../app/private/fix-review.X1emfm/storage/teacher-uploads.log) · [Contrast samples](../app/private/fix-review.X1emfm/storage/contrast-final.log) · [Readiness test](../app/private/fix-review.X1emfm/storage/readiness.log)
