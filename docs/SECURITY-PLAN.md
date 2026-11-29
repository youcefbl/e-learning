# Security and fraud plan

What can go wrong on a paid course platform like Taalim, what the code does today, and the work to close the gaps. Written 2026-11-29. Choices made: decisions 59–62 and 67–70 in [DECISIONS.md](DECISIONS.md). Still open: L (video protection) and N (leaked-password check).

**Progress:** S1 done (one sign-in at a time, device limit, new-device alerts, office screens). S2-A done (10-minute video links, no download button, moving watermark). S3 done except "view only" PDFs and stamping Office files (decisions 67–70). Decision 60 done (teachers see names only). S4 edge done: Turnstile, throwaway emails, trusted proxies (fixes a spoofable IP), Cloudflare setup in DEPLOY.md, content security policy (decisions 71–73). S4 cash done: refund permission, refund notices, reasons for free access, cash report, checkable receipts (decisions 74–75). S4 live classes done: personal Zoom links, Zoom/Meet safety settings in DEPLOY.md (decision 76). Security events tab and role-change log (77). S5 done: find by reference, evidence export, terms and privacy text (78); app notes in MOBILE.md.

## What is realistic

No website can fully stop a determined person from filming the screen or running a screen recorder. Netflix, Udemy and Coursera can't either. The goal is the same as theirs:

1. **Make sharing an account not worth it.** One person signed in at a time, and a limit on how often the account moves to a new device.
2. **Make downloading hard.** No direct link to the video file. Encrypted streaming, with DRM where the budget allows.
3. **Make every leak traceable.** The student's name and phone number move across the video and are printed on every PDF. Every view and download is logged. A leaked copy points back to the account it came from.
4. **Notice bulk copying early.** Limits per account and automatic flags when someone opens content faster than a person can study it.
5. **Act.** Freeze the account, keep the evidence, and ask the hosting site to take the copy down. The terms of use say so up front.

## The most common problems on platforms like this

Ranked by how often they hit course platforms in Algeria and similar markets (Egypt, Morocco, India), where paid bac and university prep courses are widely resold on Telegram and Facebook.

| # | Problem | How it happens here today | Plan |
| --- | --- | --- | --- |
| 1 | **Account sharing and resale.** One account is bought and shared by a group, or access is resold | Every sign-in creates a new session or token, and none of them are counted or limited ([LoginFlow.php:102](../app/Services/Auth/LoginFlow.php#L102), [:108](../app/Services/Auth/LoginFlow.php#L108)). Ten people can use one account at once | S1 |
| 2 | **Video download** with a download manager (IDM), a browser extension or yt-dlp | The lesson API returns a signed link to the whole MP4 that works for **4 hours**, from any device ([LearningController.php:139](../app/Http/Controllers/Api/V1/LearningController.php#L139)), played by a plain `<video>` tag ([LessonPlayer.tsx:90](../resources/app/pages/learn/LessonPlayer.tsx#L90)). Copying that link into IDM downloads the file, and the link can be passed to anyone | S2 |
| 3 | **Screen recording** posted to Telegram or YouTube | Not preventable on a computer. Today a recording carries nothing that identifies the account | S2 (watermark), S5 |
| 4 | **Bulk copying of a course** with a script that walks through every lesson | Only the general limit applies: 240 requests a minute per account. A script can collect every video, PDF and file link of a course in under a minute. Nothing is logged per lesson or file | S3 |
| 5 | **PDFs and files passed around** | PDFs get a 60-minute raw link ([LearningController.php:140](../app/Http/Controllers/Api/V1/LearningController.php#L140)), resources a 10-minute one (line 184). The files are the teacher's originals, with no student mark | S3 |
| 6 | **Live class link forwarded** to people who haven't paid | Every student gets the same Zoom/Meet link ([LiveClassController.php:77](../app/Http/Controllers/Api/V1/LiveClassController.php#L77)). Once a student has it, it can be forwarded on WhatsApp | S4 |
| 7 | **Front-desk cash fraud.** Cash is taken but not recorded, or recorded and then "refunded" and kept | Payments can't be deleted and changes go to the activity log (good). The `payments.record` permission covers both recording **and refunding** ([PaymentsRelationManager.php:38](../app/Filament/Resources/Subscriptions/RelationManagers/PaymentsRelationManager.php#L38)), so the same cashier can do both. "Granted by the school" access (decision 22) needs no payment and no reason | S4 |
| 8 | **Fake receipts.** A student shows an edited receipt or screenshot | No receipt a student or parent can check | S4 |
| 9 | **Teachers taking students off the platform** for private lessons | Teacher rosters include every student's email ([GroupController.php:69](../app/Http/Controllers/Api/V1/Teacher/GroupController.php#L69)), and phone is loaded too | S4 |
| 10 | **Account takeover** with passwords leaked from other sites | Login limits exist (5/min per email+IP). Passwords need only 8 characters, with no check against leaked passwords ([PasswordValidationRules.php:17](../app/Actions/Fortify/PasswordValidationRules.php#L17)). No alert when a new device signs in | S1, S4 |
| 11 | **Fake accounts and bots** signing up to scrape previews or spam | Registration is open with email verification and no bot check | S4 |
| 12 | **Live class disruption** (strangers joining, screen-sharing abuse) | Depends on the Zoom/Meet meeting settings, which we create | S4 |

Already handled: admin two-factor (decision 53), upload type and size checks (49), rich-text cleaning (20), per-account API limits (38), sign-out everywhere after a password reset, and access checks on every lesson, file and class (tested).

## Work plan

Estimates are rough working days for one developer. Do them in order: S1 and the quick part of S2 address the owner's first two requirements within about a week.

### S1. One person signed in at a time (about 4 days)

Applies to **students** only (decision 59). Teachers, office staff and admins have no limit: they need a phone and a computer, and staff already use two-step sign-in.

1. **A sign-ins table** (`sign_ins`) for both website sessions and app tokens: id, user, kind (web/app), token id, device id, device name, platform, IP, browser, created, last seen, ended, why it ended. This takes over the current `devices` table. Website sessions live in Redis and can't be listed per user today, so this table is needed.
2. **A new sign-in ends the old one** (newest wins, as on Netflix and Spotify). Blocking the new sign-in instead would lock out a student whose phone was lost or stolen. Ending a sign-in revokes the token, or marks the web sign-in ended. A broadcast on the user's private channel then makes the old tab or app sign out at once, with the message "Your account was opened on another device".
3. **A check on every request** (middleware on `auth:sanctum` routes and on WebSocket channel authorisation). The request's sign-in must still be the user's current one. For speed, the current sign-in id is kept in Redis, so the check is one key read. When it fails, the API answers `401 signed_in_elsewhere` and the app shows the message above instead of "session expired".
4. **A limit on device changes.** Newest-wins alone still lets two people take turns. So: at most 2 new devices in 30 days (decision 59, kept as a setting). After that, signing in on another device asks the student to contact the office, which resets it from the back office. Devices are recognised by a random id the app stores (web: local storage; app: secure storage), sent as `X-Device-Id`. Signing in again on the same phone is not a new device. Many Egyptian and Indian course apps work this way.
5. **Alerts.** An email and an in-app notice for each sign-in from a new device, with "This wasn't me", which ends every sign-in and asks for a new password.
6. **Screens.** The app's Account page has "Where you're signed in". In the back office, the user page shows sign-ins and device changes, with "Sign out everywhere" and "Reset device limit".
7. **Tests.** A second sign-in ends the first (cookie and token), the old tab gets 401 and the broadcast, the device cap and its reset, teachers are not affected, and the 1,000-user load test still passes with the new check.

### S2. No video download (quick part ½ day, then 4–10 days depending on decision L)

**S2-A. Quick fixes now (½ day).** These stop only "right-click → Save" and old links being passed around. They are not real protection.
- Video link lifetime from 4 hours down to 10 minutes. The app asks for a fresh link when it expires (on a playback error, refresh and seek back to the same position).
- `controlsList="nodownload"`, `disablePictureInPicture`, no right-click menu on the player.
- The private bucket answers only the app's own origins, and `Cache-Control: private, no-store` is set on signed links.

**S2-B. Encrypted streaming (answers open decision F).** The video is cut into short encrypted pieces (HLS). The key or licence is given only to the current sign-in from S1, so a copied link plays nowhere else and download managers get unreadable pieces. Two ways to do it (decision L):

| | Option 1: video service with DRM (recommended) | Option 2: our own encrypted HLS |
| --- | --- | --- |
| What | Bunny Stream with MediaCage DRM, or VdoCipher. Widevine (Chrome, Android, Edge) and FairPlay (Safari, iPhone) | FFmpeg in a queue worker turns each upload into HLS with AES-128. Our API hands out the key |
| Stops download managers and yt-dlp | Yes | Only casual ones: someone with the student's cookie and yt-dlp can still get the video |
| Stops screen recording | Safari/iPhone and Android with full DRM show a black picture. Chrome on a computer does not | No |
| Moving watermark | Built into their player | Drawn by our player (an overlay that can be hidden with developer tools) |
| Server load | None: transcoding and delivery are theirs | Transcoding a 2 GB video takes many CPU minutes on our VPS. Delivery goes through our CDN |
| Cost | Bunny: basic DRM free, full DRM about $99/month plus licence fees. VdoCipher: yearly plans from about $149. Check current prices | Storage and CPU only |
| Work | About 4 days: upload to the service after our checks, signed play tokens, their player in the lesson page | About 10 days: transcoding jobs, key endpoint, signed CDN paths, hls.js player, quality levels |

Option 1 is recommended. It is the only one that stops download tools, it takes video load off the single VPS (decision I), and its quality levels help on slow mobile networks (the review's low-bandwidth item). Option 2 makes sense only if no foreign payment for a service is possible.

**In both options:**
- **A moving watermark** over the video with the student's name, last digits of the phone, and the date, at changing positions and faint enough not to block the lesson. This is what makes a screen recording traceable.
- **Play tokens tied to the sign-in.** A video token lasts a few minutes, is checked against S1's current sign-in, and is logged (S3).
- **Mobile apps later** ([MOBILE.md](MOBILE.md)): Android `FLAG_SECURE` blocks screenshots and recording. On iOS, the video is hidden while the screen is being captured. No offline downloads until in-app encrypted downloads with an expiry are designed.

### S3. Files and bulk copying (about 5 days)

1. **Access log** (`content_access`): user, sign-in, lesson or file, kind (lesson opened, video token, PDF view, download), IP, time. Kept 12 months, then deleted (privacy, law 18-07). With the watermark, this is the evidence when a leak appears.
2. **Limits per account**, as settings: for example 60 lessons opened per hour, 30 video tokens per hour, 20 file downloads per day. Beyond a limit the API answers 429 with a clear message and the event is recorded. Normal study never comes near these limits.
3. **Automatic flags** (a job every 10 minutes):
   - more video time opened in an hour than three times the hour;
   - downloads close to the daily limit several days running;
   - lessons opened from many different networks in one day;
   - repeated device-limit hits.
   
   A flag appears under "Needs attention" in the back office as "Accounts to check", with the access log. A setting can freeze access to content right away (the account still works for payments and messages) until staff review.
4. **Stamped PDFs.** Every PDF a student opens or downloads carries a footer on each page with their name, email or phone, the date and a reference number, plus the same in the file's metadata. It is made on first request per student and file by a queue job using `pdfcpu` (one small binary in the image), and cached. Office files (Word, PowerPoint) are converted to PDF on upload so they can be stamped too. The teacher can still mark a file "original" when a stamp makes no sense (a zip of exercises, for example).
5. **"View only" PDFs.** The teacher chooses per PDF: *Downloadable* (stamped) or *View only*. A view-only PDF opens in an in-app viewer (pdf.js) with no download button and the same stamp. This only slows copying down, but it stops most people.
6. **Shorter links.** PDF and file links last 2 minutes and are used straight away. They are not shown to the user.
7. **Tests.** Limits and 429 messages, flag rules on a scripted crawl, stamps present on every page, a view-only PDF has no direct link in the API, and a student without access still gets 403 for every lesson, file and video id (checks for reading other people's content).

### S4. Other gaps from the list (about 6 days, can be done piece by piece)

| Item | Work |
| --- | --- |
| Live class links (#6, #12) | **Zoom:** register each student who is allowed in (registrants API), so each one gets a personal join link that stops working if forwarded. Waiting room on, screen sharing by the host only, "join before host" off. **Meet:** set the meeting to restricted access, so people outside the invite list have to ask and the teacher sees who is asking. Attendance shows people who are not on the roster |
| Cash fraud (#7) | A separate `payments.refund` permission, for admins by default. A refund needs a reason. A daily cash report per staff member (cash recorded minus refunds) for the evening count. A reason is required for "granted by the school" access, and a monthly report lists them by staff member. A notice to the admin when a refund follows soon after a payment by the same person |
| Fake receipts (#8) | Numbered receipts with a QR code that opens a public check page ("Receipt 2026-00123, 6 500 DA, valid"), showing no personal data |
| Teachers and student contacts (#9) | Rosters and every teacher screen show the full name and avatar only; email and phone are removed from the teacher API (decision 60) |
| Account takeover (#10) | Refuse passwords known from public leaks (Laravel's `uncompromised()` rule sends only the first 5 characters of a hash; still open, decision N). New-device alerts come from S1. Students can still turn on two-factor |
| Bots and fake accounts (#11) | Cloudflare Turnstile on sign-up and forgotten password, checked on the server too (decision 61). Refuse throwaway email domains. The mobile apps need Turnstile's widget inside the web view, to be tested with Capacitor |
| Edge protection | Cloudflare in front of the main domain and `ws.` (decision 61). Needed with it: **real visitor IPs**: Caddy must trust Cloudflare's ranges and read `CF-Connecting-IP`, otherwise every visitor looks like a Cloudflare IP and the per-IP sign-in limit blocks everyone; the server's firewall accepts web traffic from Cloudflare only, so that header can't be faked. SSL mode Full (strict). Uploads keep going straight to S3, not through Cloudflare (its free plan refuses requests over 100 MB). WebSockets work through Cloudflare. Rate-limit and bot rules on `/api/v1/auth/*`. Check security headers (HSTS, a content security policy for `/app`, frame blocking) and that cookies are `Secure` in production |
| Security events | One back-office page listing sign-ins, sign-ins ended by a newer one, limit hits, flags, refunds and role changes, filterable by user |

### S5. When a leak appears (process, plus ½ day of work)

1. Find the watermark or PDF stamp in the leaked copy, and look up the reference number in the back office.
2. Freeze the account and export its access log and sign-ins as evidence.
3. Report the copy to the site hosting it through its copyright form (Telegram, YouTube and Facebook all have one).
4. Apply the terms of use. The [terms of use](../resources/views/public/legal/terms) need a clear clause: the account is personal, recording and sharing are forbidden, and breaking this closes the account without a refund. This is part of the lawyer review in decision G.

The work: a "Find by reference" search in the back office, and the evidence export.

## Things we will not do

- **Lock sessions to an IP address.** Algerian mobile networks change a phone's IP often and put many users behind one IP (decision 38). Students would be signed out all day.
- **Rely on blocking developer tools or right-click.** It is easy to get around and breaks accessibility. It stays a small extra in S2-A only.
- **Invasive device fingerprinting** (canvas, fonts and so on). It is unreliable across browser updates, and a privacy problem under law 18-07. A random device id the app stores is enough.
- **Promise that recording is impossible.** The terms and the team should say "protected and traceable", not "impossible to copy".

## Order and size

| Step | Days | Covers |
| --- | --- | --- |
| S1 one sign-in | 4 | Requirement 1, #1, part of #10 |
| S2-A quick video fixes | ½ | Part of requirement 2 |
| S3 files and bulk copying | 5 | Requirement 3, #4, #5 |
| S2-B encrypted streaming | 4 (option 1) / 10 (option 2) | Requirement 2, #2, #3 |
| S4 other gaps | 6 | #6–#12 |
| S5 leak process | ½ | #3, response |

About 20 days in total with option 1. S2-B can start as soon as decision L is made, in parallel with S3.
