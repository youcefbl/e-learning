# Mobile apps (Android and iOS) with Capacitor

The student and teacher app (`resources/app`) is built so Capacitor can package it without changes. This page lists what is ready and the steps left for when the apps are made.

## Ready in the code

| Need | How |
| --- | --- |
| Self-contained app | React SPA, talks only to `/api/v1`. Separate bundle: `VITE_API_URL=https://<server> npm run build:mobile` → `dist-mobile/` (Capacitor `webDir`). |
| Sign-in without cookies | In the app bundle (and in Capacitor) the client uses `POST /api/v1/auth/token` and a bearer token (`resources/app/lib/api.ts`). One device row per token; users see and revoke devices in Account → Security. |
| CORS | `APP_ORIGINS` allows `capacitor://localhost` (iOS) and `https://localhost` (Android). |
| Native features behind adapters | `resources/app/native/`: `secure-storage.ts`, `external.ts` (open links, downloads), `push.ts`, `lifecycle.ts`, `platform.ts`. Each has a browser default and a setter for the native version. |
| Deep links | Stable routes: `/app/courses/{slug}`, `/app/lessons/{id}`, `/app/live/{id}`, `/app/messages/{id}`. Emails and notifications use them. |
| Push | Notifications with a `toPush()` method go through the `push` channel to every device with a push token (`PUT /api/v1/auth/devices/current`). v1 logs them (`LogPushSender`). |
| App version gate | `GET /api/v1/app-config` → `mobile.min_version` / `latest_version` (`MOBILE_MIN_VERSION`, `MOBILE_LATEST_VERSION` in `.env`). |
| Real-time | Reverb over WebSockets; channel auth works with the bearer token. |
| API reference | `docs/openapi.json` (tested to match the code), browsable at `/docs/api`. |

## Steps when building the apps

1. Install Capacitor and the platforms:
   ```bash
   npm i @capacitor/core @capacitor/app @capacitor/browser @capacitor/push-notifications @capacitor/preferences
   npm i -D @capacitor/cli
   npx cap add android && npx cap add ios
   ```
   Use a secure storage plugin for the token (for example `capacitor-secure-storage-plugin`, Keychain/Keystore), not Preferences.
2. Add `resources/app/native/capacitor.ts`, imported first in `main.tsx` when `isNative()`:
   ```ts
   import { App } from '@capacitor/app'
   import { Browser } from '@capacitor/browser'
   import { PushNotifications } from '@capacitor/push-notifications'
   import { SecureStoragePlugin } from 'capacitor-secure-storage-plugin'
   import { setExternalOpener, setDownloader } from '@/native/external'
   import { setSecureStorage } from '@/native/secure-storage'
   import { setPushAdapter } from '@/native/push'
   import { emitResume } from '@/native/lifecycle'

   setSecureStorage({
     get: (key) => SecureStoragePlugin.get({ key }).then((r) => r.value).catch(() => null),
     set: (key, value) => SecureStoragePlugin.set({ key, value }).then(() => undefined),
     remove: (key) => SecureStoragePlugin.remove({ key }).then(() => undefined).catch(() => undefined),
   })
   // Zoom/Meet links: system browser, which hands over to the Zoom/Meet app.
   setExternalOpener((url) => Browser.open({ url }))
   setDownloader((url) => Browser.open({ url }))
   App.addListener('resume', emitResume)
   App.addListener('appUrlOpen', ({ url }) => {
     const path = new URL(url).pathname.replace(/^\/app/, '') || '/'
     window.history.pushState({}, '', path)
     window.dispatchEvent(new PopStateEvent('popstate'))
   })
   setPushAdapter({
     register: async () => {
       if ((await PushNotifications.requestPermissions()).receive !== 'granted') return null
       await PushNotifications.register()
       return new Promise((resolve) => PushNotifications.addListener('registration', (t) => resolve(t.value)))
     },
   })
   ```
   After sign-in, call `registerPush()` and send the token with `PUT /api/v1/auth/devices/current`.
3. Server side: add an FCM `PushSender` (Firebase service account) and bind it instead of `LogPushSender` in `AppServiceProvider`.
4. Deep links: publish `/.well-known/assetlinks.json` (Android) and `/.well-known/apple-app-site-association` (iOS) for `/app/*`.
5. Store review: plain website wrappers get rejected. The app already has native value through push reminders for live classes, deep links and downloads; offline lesson files are the next candidate.
6. Bump `MOBILE_MIN_VERSION` when an API change needs a new app version; the app shows "please update" below it (to add in the native bootstrap).

## Content protection in the apps (security plan S2, S3)

The web app already sends a random device id (`X-Device-Id`, kept with `secureStorage`), shows the moving watermark over videos and opens each student's stamped PDF. The apps add what only a native shell can do:

- **Android:** set `FLAG_SECURE` on the activity (a small plugin or `getWindow().setFlags(WindowManager.LayoutParams.FLAG_SECURE, …)` in `MainActivity`). Screenshots, screen recording and the recent-apps preview then show a black screen.
- **iOS:** screen recording can't be blocked, but it can be noticed: watch `UIScreen.capturedDidChangeNotification` (`UIScreen.main.isCaptured`) and tell the web view, which hides the video while recording. Use `UIApplication.userDidTakeScreenshotNotification` to log screenshots if wanted.
- **Secure storage:** register a Keychain/Keystore implementation with `setSecureStorage()` before the first request, so the token and the device id survive app updates (a lost device id counts as a new device for the limit).
- **Turnstile:** add `localhost` to the Turnstile widget's hostnames (Capacitor web view origin), or the sign-up form can't pass the bot check.
- **No offline downloads** until encrypted in-app downloads with an expiry are designed (DRM decision L).
