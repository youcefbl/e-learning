# Taalim design system

Clean and calm, with a modern touch. Content (lessons, classes, messages) is the focus; the interface stays quiet around it. Values live in `design/tokens.json` and `resources/app/styles/tokens.css`.

Patterns borrowed from well-known learning products, not their look:
- clear course pages with outcomes, syllabus and teacher (Coursera, edX);
- a lesson player with the curriculum beside it (Udemy);
- progress visible at a glance (Khan Academy);
- light encouragement when a lesson or course is finished (Duolingo), without streak pressure.

## Principles

1. **One action per screen is obvious.** One primary button per view; everything else is secondary or a link.
2. **Arabic first.** Layouts are built right-to-left and checked left-to-right. Only logical properties (`ms-*`, `me-*`, `ps-*`, `pe-*`, `start`, `end`). Direction-bearing icons (arrows, chevrons, "next") flip with `rtl:-scale-x-100`.
3. **Phones first.** Bottom navigation under 1024 px, side navigation above. 44 × 44 px minimum tap targets. Safe-area insets on top and bottom bars.
4. **Quiet surfaces.** Warm off-white background, white surfaces, one border colour, subtle shadows only on floating elements (menus, sheets, toasts). No cards inside cards.
5. **Honest states.** Every list and screen has loading (skeleton), empty (icon + one sentence + action) and error (message + retry) states.

## Typography

- **Family:** IBM Plex Sans Arabic for Arabic, IBM Plex Sans for Latin, self-hosted (`@fontsource`). One family, two scripts that match in weight and rhythm.
- **Scale (1.25):** 12 · 14 · 16 · 20 · 25 · 31 · 39 px. Body and form fields 16 px. Nothing under 12 px.
- **Weights:** 400 body, 500 labels and buttons, 600 headings, 700 numbers that matter (prices, progress).
- **Line height:** 1.6 body, 1.25 headings. Reading text is limited to 68 characters per line.
- Numbers, dates and times are formatted with `Intl` for the active locale. Arabic uses Western digits (0–9), as is usual in Algeria.

## Colour

| Token | Light | Use |
| --- | --- | --- |
| `primary` | `#0d6e6e` teal | Primary buttons, links, active navigation, progress |
| `highlight` | `#c2410c` burnt orange | The accent colour: live indicators, "new" badges. Sparingly. (In code `accent` is the neutral hover surface, as in shadcn/ui.) |
| `background` | `#fbfaf8` | Page |
| `surface` | `#ffffff` | Cards, sheets, inputs |
| `surface-muted` | `#f3f1ed` | Secondary buttons, hover rows, skeletons |
| `foreground` / `muted-foreground` | `#1c1f23` / `#5b6169` | Text (both pass AA on background and surface) |
| `success` / `warning` / `danger` | green / amber / red | Status only, always with an icon or text, never colour alone |

Each semantic colour has a `-soft` tint for badges and alerts, and `highlight` has a `highlight-foreground` for text on it. Dialog and sheet backdrops use `overlay`.

**Dark theme.** Every token has a dark value; `.dark` on `<html>` switches them. People choose Auto (follows the device, the default), Light or Dark: in the app under Account, on the sign-in screens from the header, on the public site in the footer, in the back office from the user menu. The choice is stored on the device under Filament's key `filament:theme:mode`, and an inline script in the page head (`resources/views/partials/theme.blade.php`, `resources/app/index.html`) applies it before the first paint. Components must only use tokens, never fixed colours (the 2FA QR code keeps a white background so phones can scan it). `AUDIT_THEME=dark npm run audit:ui` checks every screen in dark, including text contrast.

Not allowed: purple or cyan gradients, glow shadows, gradient text, pure black `#000` text.

## Spacing, radius, elevation

- **Spacing:** 4 px base: 4, 8, 12, 16, 20, 24, 32, 40, 48, 64. Page padding 16 px on phones, 24 px on tablets, 32 px on desktop. Content max width 72 rem.
- **Radius:** `sm` 8 px (inputs, buttons, badges), `lg` 14 px (cards, sheets, dialogs). `full` for avatars and pills.
- **Shadow:** `sm` for raised cards on hover, `md` for menus, sheets and toasts. Static cards use a border, not a shadow.

## Motion

120 ms for hover and press, 200 ms for sheets and dialogs, easing `cubic-bezier(0.2, 0, 0, 1)`. Everything is disabled under `prefers-reduced-motion: reduce`.

## Components and states

Every interactive component has: default, hover, focus-visible (2 px `focus` ring with 2 px offset), active, disabled (50 % opacity, no pointer), loading (spinner replaces the icon, label stays, button keeps its width), error.

| Component | Notes |
| --- | --- |
| **Button** | Variants: primary, secondary (surface-muted), outline, ghost, danger, link. Sizes: default 44 px, sm 36 px (desktop toolbars only), icon 44 × 44 px. |
| **Input / Select / Textarea** | 44 px high, 16 px text, label above, help text below, error text in `danger` with the field outlined. Never placeholder-only labels. |
| **Tabs** | Underline style, scrollable on phones, keyboard arrows. |
| **Badge** | Soft tint + text colour of the same family. Course level, status, "live". |
| **Progress** | Bar (lesson lists, course cards) and ring (dashboard). Always paired with a percentage or "3 of 12". |
| **Card** | Course card: cover 16:9, title (2 lines max), teacher, level badge, length, progress if enrolled. Class card: date and local time, countdown, provider icon, state badge, join button. Plan card: price, period, what's included, one button. |
| **List / Table** | Lists on phones; tables only on desktop, collapsing to stacked rows under 768 px. |
| **Dialog / Sheet** | Dialog for confirmations on desktop; bottom sheet on phones; side sheet for the curriculum in the player. Focus trapped, Esc closes. |
| **Toast** | Bottom (above the bottom bar on phones), 4 s, pauses on hover, one at a time. Errors stay until dismissed. |
| **Chat bubble** | Own messages on the end side in `primary-soft`; others on the start side in `surface`. Sending (clock), sent, failed (retry) states. |
| **Avatar** | Initials on a tinted background when there's no photo. |
| **Empty state** | Line icon, one sentence, one action. |
| **Skeleton** | `surface-muted` blocks with a gentle pulse (none under reduced motion). |

## Icons

Lucide, 20 px in buttons and lists, 24 px in navigation, 1.75 stroke. Arrows and chevrons flip in RTL.

## Layout

- **App shell:** top bar (title, notifications, avatar) + bottom navigation with 4–5 items on phones; side navigation from 1024 px.
- **Student navigation:** Home, Courses, Live, Messages, Account.
- **Teacher navigation:** Home, My courses, Classes, Messages, Account.
- Lesson player: content first; curriculum in a side panel on desktop and a sheet on phones; sticky "Next lesson" bar.

## Checks

`npm run audit:ui` renders the key screens at 360, 390, 412, 430, 768, 820, 1180 and 1440 px, in Arabic and French, for each role, and fails on overflow, small targets, tiny text, missing labels/alt and JS errors. `npx impeccable detect` runs on the same screens.
