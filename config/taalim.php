<?php

/*
| Taalim configuration. Values under "settings" are defaults that admins can
| change in Admin → Settings (stored in the settings table).
*/

return [

    'brand' => env('APP_NAME', 'Taalim'),

    // Back-office users (admin, office staff) must set up two-step verification before using
    // /admin. On by default in production; off locally so the demo accounts work as they are.
    'require_back_office_2fa' => (bool) env('REQUIRE_BACK_OFFICE_2FA', env('APP_ENV') === 'production'),

    // One sign-in at a time and the device limit for students (decision 59; the rules themselves
    // are in Admin → Settings → Security). On by default in production and in tests; off locally,
    // where the demo accounts, the Playwright journey and the UI audit sign in from many browsers.
    // Proxies whose X-Forwarded-For is believed (the visitor's real IP for rate limits and logs):
    // Cloudflare's ranges in production (DEPLOY.md), empty when nothing is in front of the server.
    // "*" trusts every address: only when the firewall lets nothing but the proxy reach the server.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

    'live' => [
        // Zoom: each student joins with their own registered link (security plan S4). Needs a
        // licensed Zoom host (as attendance reports do). Off: everyone gets the class's link.
        'zoom_personal_links' => (bool) env('ZOOM_PERSONAL_LINKS', true),
    ],

    // Content security policy for the student app: off | report (only logs, POST /csp-report) | enforce.
    'csp_mode' => env('CSP_MODE', env('APP_ENV') === 'production' ? 'report' : 'off'),

    'enforce_one_sign_in' => (bool) env('ENFORCE_ONE_SIGN_IN', env('APP_ENV') === 'production'),

    'locales' => [
        'ar' => ['name' => 'العربية', 'dir' => 'rtl'],
        'fr' => ['name' => 'Français', 'dir' => 'ltr'],
        'en' => ['name' => 'English', 'dir' => 'ltr'],
    ],

    'default_timezone' => env('APP_TIMEZONE', 'Africa/Algiers'),

    // Origins allowed to call the API with credentials: the web app, the Vite dev
    // server and the Capacitor web views (iOS: capacitor://localhost, Android: https://localhost).
    'app_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'APP_ORIGINS',
        'http://localhost:8100,http://localhost:5173,capacitor://localhost,https://localhost,http://localhost',
    ))))),

    // Mobile apps: minimum supported version (shown as "please update").
    'mobile' => [
        'min_version' => env('MOBILE_MIN_VERSION', '1.0.0'),
        'latest_version' => env('MOBILE_LATEST_VERSION', '1.0.0'),
    ],

    // What clients use to reach Reverb (public host/port, not the internal one).
    'realtime' => [
        'key' => env('REVERB_APP_KEY'),
        'host' => env('VITE_REVERB_HOST', 'localhost'),
        'port' => (int) env('VITE_REVERB_PORT', 443),
        'scheme' => env('VITE_REVERB_SCHEME', 'https'),
    ],

    'settings' => [
        'site.name' => env('APP_NAME', 'Taalim'),
        'site.tagline' => null,
        'site.support_email' => null,
        'site.support_phone' => null,
        'site.default_locale' => 'ar',
        'site.locales' => ['ar', 'fr', 'en'],
        'registration.open' => true,
        'subscriptions.reminder_days' => [7, 1],
        'subscriptions.payment_instructions' => null,
        'live.join_open_minutes_before' => 15,
        'live.reminder_minutes_before' => [1440, 60],
        // Security plan S1 (decision 59): students have one sign-in at a time, and at most this
        // many devices first used in 30 days (0 = no device limit). Teachers and staff are not limited.
        'security.one_sign_in' => true,
        'security.new_devices_per_30_days' => 2,
        // Security plan S3: different lessons / videos per hour and files (PDFs, downloads) per
        // day a student may open (0 = no limit); flag accounts used from this many networks in a
        // day; and whether a flag also pauses the account's access to content until reviewed.
        'security.lessons_per_hour' => 60,
        'security.videos_per_hour' => 30,
        'security.files_per_day' => 30,
        'security.flag_networks_per_day' => 10,
        'security.freeze_on_flag' => false,
    ],

    /*
    | Permission names. Roles get these defaults when seeded; afterwards admins
    | edit them in Admin → Roles. The admin role always has every permission.
    */
    'permissions' => [
        'users.manage',
        'roles.manage',
        'settings.manage',
        'audit.view',
        'courses.create',
        'courses.manage_all',
        'courses.review',
        'enrollments.manage',
        'groups.manage',
        'plans.manage',
        'payments.view',
        'payments.record',
        'payments.refund',
        'live.manage_accounts',
        'live.schedule',
        'support.reply',
        'reports.view',
        'security.review',
        'learn',
    ],

    'roles' => [
        'admin' => '*',
        // Office staff: support inbox, payments, enrollments.
        'staff' => ['support.reply', 'payments.view', 'payments.record', 'enrollments.manage', 'groups.manage', 'reports.view', 'security.review'],
        'teacher' => ['courses.create', 'live.schedule'],
        'student' => ['learn'],
    ],

    // Throwaway email services refused at sign-up and on email change (security plan S4).
    'disposable_email_domains' => [
        '10minutemail.com', '1secmail.com', 'dispostable.com', 'emailondeck.com', 'fakeinbox.com', 'getnada.com',
        'guerrillamail.com', 'guerrillamail.net', 'maildrop.cc', 'mailinator.com', 'mintemail.com', 'mohmal.com',
        'moakt.com', 'sharklasers.com', 'temp-mail.org', 'tempail.com', 'tempmail.com', 'tempmail.net',
        'tempr.email', 'throwawaymail.com', 'trashmail.com', 'yopmail.com', 'yopmail.fr', 'emailfake.com',
        'mail.tm', 'mailnesia.com', 'spamgourmet.com', 'burnermail.io', 'inboxkitten.com', 'tmail.ws',
    ],

    // Roles that may open the admin back office (Filament). Teachers and students use /app.
    'admin_panel_roles' => ['admin', 'staff'],
];
