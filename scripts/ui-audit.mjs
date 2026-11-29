#!/usr/bin/env node
/**
 * UI audit: renders the key screens with Playwright at phone, tablet and desktop sizes,
 * per role and in Arabic and French, then runs the Impeccable detector.
 *
 *   npm run audit:ui            (app running on AUDIT_URL, default http://localhost:8100)
 *
 * Fails (exit 1) on: horizontal overflow, tap targets < 44 px in the app and public
 * pages (< 24 px in the admin), text < 12 px, form text < 16 px, images without alt,
 * fields without labels, missing dir on RTL pages, JavaScript errors, missing
 * translation keys, HTTP errors, text contrast below WCAG AA, and non-advisory Impeccable findings.
 * Report and screenshots: storage/ui-audit/ (storage/ui-audit/dark/ with AUDIT_THEME=dark).
 *
 *   AUDIT_THEME=dark npm run audit:ui   (same pass in the dark theme)
 */
import { spawnSync } from 'node:child_process'
import { mkdirSync, writeFileSync } from 'node:fs'
import { chromium } from '@playwright/test'

const BASE = (process.env.AUDIT_URL || 'http://localhost:8100').replace(/\/$/, '')
const CHROME = process.env.CHROME_PATH || '/usr/bin/google-chrome'
const THEME = process.env.AUDIT_THEME === 'dark' ? 'dark' : 'light'
const OUT = THEME === 'dark' ? 'storage/ui-audit/dark' : 'storage/ui-audit'
const SCREENSHOTS = process.env.AUDIT_SCREENSHOTS !== '0'
const ONLY = process.env.AUDIT_ONLY // e.g. "student-ar"

const VIEWPORTS = [
  { name: 'phone-320', width: 320, height: 640, mobile: true },
  { name: 'phone-360', width: 360, height: 800, mobile: true },
  { name: 'phone-390', width: 390, height: 844, mobile: true },
  { name: 'phone-412', width: 412, height: 915, mobile: true },
  { name: 'phone-430', width: 430, height: 932, mobile: true },
  { name: 'tablet-768', width: 768, height: 1024, mobile: true },
  { name: 'tablet-820', width: 820, height: 1180, mobile: true },
  { name: 'tablet-1180', width: 1180, height: 820, mobile: true },
  { name: 'desktop-1440', width: 1440, height: 900, mobile: false },
]

/** Demo records to render (read from the dev database). */
function demo() {
  const run = spawnSync('docker', ['compose', '-f', 'docker-compose.dev.yml', 'exec', '-T', 'app', 'php', 'artisan', 'tinker', '--execute',
    `$c = App\\Models\\Course::published()->orderBy('id')->first(); $t = App\\Models\\Course::whereHas('owner', fn ($q) => $q->where('email', 'teacher@demo.test'))->orderBy('id')->first(); $t2 = App\\Models\\Course::whereHas('owner', fn ($q) => $q->where('email', 'teacher2@demo.test'))->orderBy('id')->first(); $l = $c ? App\\Models\\Lesson::where('course_id', $c->id)->orderBy('sort')->value('id') : null; $lc = App\\Models\\LiveClass::where('starts_at', '>', now())->orderBy('starts_at')->value('id'); $gc = App\\Models\\Conversation::where('type', 'group')->orderBy('id')->value('id'); $sc = App\\Models\\Conversation::where('type', 'support')->value('id'); $g = App\\Models\\ClassGroup::whereHas('teacher', fn ($q) => $q->where('email', 'teacher@demo.test'))->value('id'); echo json_encode(['slug' => $c?->slug, 'group' => $g, 'lesson' => $l, 'live' => $lc, 'chat' => $gc, 'support' => $sc, 'ar' => [$t?->id, $t?->lessons()->value('id')], 'fr' => [$t2?->id, $t2?->lessons()->value('id')]]);`], { encoding: 'utf8' })
  try {
    return JSON.parse((run.stdout || '').trim().split('\n').pop())
  } catch {
    return { slug: null, ar: [], fr: [] }
  }
}
const DEMO = demo()
const teacherPages = (k) => (DEMO[k]?.[0] ? [`/app/teach/${DEMO[k][0]}`, `/app/teach/${DEMO[k][0]}/lessons/${DEMO[k][1]}`] : [])

// :chat and :live are replaced by the signed-in user's own first conversation and class.
const APP_PAGES = ['/app', '/app/account', '/app/account/security', '/app/courses', '/app/live', '/app/live?scope=past', '/app/messages', '/app/notifications', '/app/messages/:chat', '/app/nope', '/app/live/:live']
const STUDENT_PAGES = [...APP_PAGES, '/app/catalog?level=beginner', '/app/subscription', ...(DEMO.slug ? [`/app/courses/${DEMO.slug}`] : []), ...(DEMO.lesson ? [`/app/lessons/${DEMO.lesson}`] : [])]
const GUEST_PAGES = ['/', '/courses', '/privacy', '/terms', '/courses/no-such-course', ...(DEMO.slug ? [`/courses/${DEMO.slug}`] : []), '/app/login', '/app/register', '/app/forgot-password', '/app/reset-password?token=x&email=a%40b.dz']
const ADMIN_PAGES = ['/admin', '/admin/users', '/admin/users/create', '/admin/roles', '/admin/settings', '/admin/activities', '/admin/courses', '/admin/class-groups', '/admin/subscriptions', '/admin/subscription-requests', '/admin/payments', '/admin/plans', '/admin/plans/create', '/admin/hosting-accounts', '/admin/hosting-accounts/create', '/admin/live-classes', '/admin/reports', ...(DEMO.ar?.[0] ? [`/admin/courses/${DEMO.ar[0]}/edit`] : [])]

/** Groups: who is signed in, which language, which pages, how strict on tap targets. */
const GROUPS = [
  { id: 'guest-ar', locale: 'ar', pages: GUEST_PAGES, strict: true },
  { id: 'guest-fr', locale: 'fr', pages: GUEST_PAGES, strict: true },
  { id: 'student-ar', email: 'student@demo.test', pages: STUDENT_PAGES, strict: true },
  { id: 'student-fr', email: 'etudiant@demo.test', pages: STUDENT_PAGES, strict: true },
  { id: 'teacher-ar', email: 'teacher@demo.test', pages: [...APP_PAGES, '/app/live/new', ...(DEMO.group ? [`/app/groups/${DEMO.group}`] : []), ...teacherPages('ar')], strict: true },
  { id: 'teacher-fr', email: 'teacher2@demo.test', pages: [...APP_PAGES, '/app/live/new', ...teacherPages('fr')], strict: true },
  { id: 'staff-ar', email: 'staff@demo.test', pages: ['/app', '/app/messages?tab=support', ...(DEMO.support ? [`/app/messages/${DEMO.support}`] : [])], strict: true },
  { id: 'admin', email: 'admin@demo.test', pages: ADMIN_PAGES, strict: false, admin: true },
].filter((g) => !ONLY || g.id === ONLY)

/** Runs inside the page. */
function inspect({ isPhone, strictTouch }) {
  const failures = []
  const warnings = []
  // The layout viewport: on a phone, innerWidth grows with content that is too wide, which
  // would hide the very overflow this check looks for.
  const vw = document.documentElement.clientWidth
  const describe = (el) => {
    const id = el.id ? `#${el.id}` : ''
    const cls = typeof el.className === 'string' && el.className.trim() ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : ''
    const text = (el.getAttribute('aria-label') || el.textContent || el.getAttribute('name') || '').trim().replace(/\s+/g, ' ').slice(0, 40)
    return `<${el.tagName.toLowerCase()}${id}${cls}>${text ? ` "${text}"` : ''}`
  }
  const visible = (el) => {
    const s = getComputedStyle(el)
    const r = el.getBoundingClientRect()
    return s.display !== 'none' && s.visibility !== 'hidden' && s.opacity !== '0' && r.width > 0 && r.height > 0
  }
  const srOnly = (el) => el.matches('.sr-only, .fi-sr-only') || getComputedStyle(el).clipPath === 'inset(50%)' || getComputedStyle(el).clip === 'rect(0px, 0px, 0px, 0px)'

  const scrollWidth = document.documentElement.scrollWidth
  if (scrollWidth > vw + 1) {
    const offenders = [...document.querySelectorAll('body *')]
      .filter((el) => {
        const r = el.getBoundingClientRect()
        return visible(el) && (r.right > vw + 1 || r.left < -1) && getComputedStyle(el).position !== 'fixed'
      })
      .slice(0, 5)
      .map(describe)
    failures.push(`Horizontal overflow: ${scrollWidth}px on a ${vw}px screen. Widest: ${offenders.join(', ')}`)
  }

  const interactive = [...document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, [role=button], [role=checkbox], summary')].filter(
    (el) => visible(el) && !srOnly(el) && !el.closest('[aria-hidden=true]') && el.getAttribute('tabindex') !== '-1',
  )
  for (const el of interactive) {
    const r = el.getBoundingClientRect()
    const inline = el.tagName === 'A' && getComputedStyle(el).display === 'inline' && el.parentElement && /P|LI|SPAN|SMALL/.test(el.parentElement.tagName)
    if (inline) continue
    // Checkboxes count with their label row (WCAG 2.5.8 spacing exception) when the row is >= 44px.
    // A checkbox with its <label> beside it: the whole row is the target.
    const isBox = el.matches('[role=checkbox], input[type=checkbox], input[type=radio]')
    const wrappingLabel = isBox && el.closest('label')
    const labelled = isBox && el.id && document.querySelector(`label[for="${el.id}"]`)
    // Stretched link (card pattern): its ::after covers the positioned card, which is the real target.
    const stretched = getComputedStyle(el, '::after').position === 'absolute' && el.offsetParent
    const box = wrappingLabel ? wrappingLabel.getBoundingClientRect() : labelled ? el.parentElement.getBoundingClientRect() : stretched ? el.offsetParent.getBoundingClientRect() : r
    const min = Math.min(box.width, box.height)
    if (min < 24) failures.push(`Tap target ${Math.round(r.width)}×${Math.round(r.height)}px < 24px: ${describe(el)}`)
    else if (min < 44 && strictTouch) failures.push(`Tap target ${Math.round(r.width)}×${Math.round(r.height)}px < 44px: ${describe(el)}`)
    else if (min < 44 && isPhone) warnings.push(`Tap target ${Math.round(r.width)}×${Math.round(r.height)}px < 44px preferred: ${describe(el)}`)
  }

  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
  const tiny = new Set()
  while (walker.nextNode()) {
    const node = walker.currentNode
    if (!node.textContent.trim() || !node.parentElement || !visible(node.parentElement) || srOnly(node.parentElement)) continue
    const size = parseFloat(getComputedStyle(node.parentElement).fontSize)
    if (size < 12) tiny.add(`${size}px: ${describe(node.parentElement)}`)
  }
  ;[...tiny].slice(0, 8).forEach((t) => failures.push(`Text smaller than 12px (${t})`))

  for (const el of document.querySelectorAll('input:not([type=hidden]):not([type=radio]):not([type=checkbox]), select, textarea')) {
    if (!visible(el)) continue
    if (isPhone && parseFloat(getComputedStyle(el).fontSize) < 16) (strictTouch ? failures : warnings).push(`Form text ${getComputedStyle(el).fontSize} < 16px: ${describe(el)}`)
    const labelled = el.labels?.length || el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.closest('label') || el.title
    if (!labelled) failures.push(`Field without label: ${describe(el)}`)
  }
  for (const img of document.querySelectorAll('img')) if (!img.hasAttribute('alt')) failures.push(`Image without alt: ${img.getAttribute('src')?.slice(-60)}`)

  // Text contrast (WCAG 1.4.3): 4.5:1, or 3:1 for large text. Colours are normalised through a
  // canvas so any CSS syntax (oklab, color-mix) works. Skips text over images and faded (disabled) parts.
  const ctx = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true })
  const rgba = (c) => {
    ctx.clearRect(0, 0, 1, 1)
    ctx.fillStyle = '#000'
    ctx.fillStyle = c
    ctx.fillRect(0, 0, 1, 1)
    const [r, g, b, a] = ctx.getImageData(0, 0, 1, 1).data
    return [r, g, b, a / 255]
  }
  const over = ([r, g, b, a], [R, G, B]) => [r * a + R * (1 - a), g * a + G * (1 - a), b * a + B * (1 - a), 1]
  const lum = (c) => {
    const [r, g, b] = c.slice(0, 3).map((v) => {
      v /= 255
      return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4
    })
    return 0.2126 * r + 0.7152 * g + 0.0722 * b
  }
  const backdrop = (el) => {
    const layers = []
    for (let e = el; e; e = e.parentElement) {
      const s = getComputedStyle(e)
      if (parseFloat(s.opacity) < 1) return null
      if (s.backgroundImage !== 'none' || /^(IMG|VIDEO|CANVAS|IFRAME)$/.test(e.tagName)) return null
      const c = rgba(s.backgroundColor)
      if (c[3] > 0) layers.push(c)
      if (c[3] >= 1) break
    }
    let bg = rgba(getComputedStyle(document.documentElement).colorScheme === 'dark' ? '#000' : '#fff')
    for (const l of layers.reverse()) bg = over(l, bg)
    return bg
  }
  const lowContrast = new Set()
  const tw = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
  while (tw.nextNode()) {
    const el = tw.currentNode.parentElement
    if (!tw.currentNode.textContent.trim() || !el || !visible(el) || srOnly(el) || el.closest('[aria-hidden=true], svg, [disabled], [aria-disabled=true]')) continue
    const s = getComputedStyle(el)
    const bg = backdrop(el)
    if (!bg) continue
    const fg = over(rgba(s.color), bg)
    const [a, b] = [lum(fg), lum(bg)].sort((x, y) => y - x)
    const ratio = (a + 0.05) / (b + 0.05)
    const size = parseFloat(s.fontSize)
    const large = size >= 24 || (size >= 18.66 && parseInt(s.fontWeight) >= 700)
    if (ratio < (large ? 3 : 4.5)) lowContrast.add(`${ratio.toFixed(2)}:1 (${s.color} on rgb(${bg.slice(0, 3).map(Math.round).join(' ')})): ${describe(el)}`)
  }
  ;[...lowContrast].slice(0, 8).forEach((c) => failures.push(`Low text contrast ${c}`))

  const lang = document.documentElement.lang
  if (/^ar/.test(lang) && document.documentElement.dir !== 'rtl') failures.push('Arabic page without dir="rtl"')
  if (!document.querySelector('h1')) warnings.push('No <h1> on the page')

  return { failures: [...new Set(failures)], warnings: [...new Set(warnings)] }
}

async function signIn(page, group) {
  if (group.admin) {
    await page.goto(`${BASE}/admin/login`, { waitUntil: 'networkidle' })
    await page.fill('input[type=email]', group.email)
    await page.fill('input[type=password]', 'password')
    await Promise.all([page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 30000 }), page.click('button[type=submit]')])
    return
  }
  await page.goto(`${BASE}/app/login`, { waitUntil: 'networkidle' })
  await page.fill('input[name=email]', group.email)
  await page.fill('input[name=password]', 'password')
  await Promise.all([page.waitForURL((u) => u.pathname === '/app' || u.pathname === '/app/', { timeout: 30000 }), page.click('button[type=submit]')])
}

const results = []
const browser = await chromium.launch({ executablePath: CHROME, headless: true })
mkdirSync(`${OUT}/screens`, { recursive: true })

async function auditGroup(group) {
 // Phones/tablets get a touch context (coarse pointer, mobile UA); desktop a mouse one.
 for (const touch of [true, false]) {
  const context = await browser.newContext({ locale: group.locale === 'fr' ? 'fr-FR' : 'ar-DZ', hasTouch: touch, isMobile: touch, colorScheme: THEME })
  await context.addInitScript((m) => localStorage.setItem('filament:theme:mode', m), THEME)
  if (group.locale) await context.addInitScript((l) => localStorage.setItem('taalim.locale', l), group.locale)
  const page = await context.newPage()
  const jsErrors = []
  page.on('pageerror', (e) => jsErrors.push(e.message))
  page.on('console', (m) => m.type() === 'error' && jsErrors.push(m.text()))
  page.setDefaultNavigationTimeout(60000)
  let pages = group.pages
  if (group.email) {
    await page.setViewportSize({ width: 1280, height: 800 })
    await signIn(page, group)
    if (!group.admin) {
      const ids = await page.evaluate(async () => {
        const h = { Accept: 'application/json' }
        const chats = await (await fetch('/api/v1/conversations', { headers: h })).json()
        const live = await (await fetch('/api/v1/live-classes', { headers: h })).json()
        return { chat: chats.data?.[0]?.id ?? null, live: live.data?.[0]?.id ?? null }
      })
      pages = pages
        .filter((p) => !(p.includes(':chat') && !ids.chat) && !(p.includes(':live') && !ids.live))
        .map((p) => p.replace(':chat', ids.chat).replace(':live', ids.live))
    }
  }

  for (const vp of VIEWPORTS.filter((v) => v.mobile === touch)) {
    await page.setViewportSize({ width: vp.width, height: vp.height })
    for (const path of pages) {
      jsErrors.length = 0
      let response = null
      try {
        response = await page.goto(BASE + path, { waitUntil: 'networkidle' })
        if (path.startsWith('/app')) await page.waitForSelector('main h1:visible, main h2:visible', { timeout: 15000 })
      } catch (e) {
        results.push({ group: group.id, path, viewport: vp.name, failures: [`Navigation failed: ${e.message.split('\n')[0]}`], warnings: [] })
        continue
      }
      await page.waitForTimeout(200)
      const found = await page.evaluate(inspect, { isPhone: vp.width < 768, strictTouch: group.strict && vp.mobile })
      if (response && response.status() >= 400 && path !== '/app/nope' && !path.includes('no-such')) found.failures.unshift(`HTTP ${response.status()}`)
      if (group.email && new URL(page.url()).pathname.endsWith('/login')) found.failures.unshift(`Redirected to sign-in instead of ${path}`)
      // The intentional not-found pages report their own 404 in the console.
      const expect404 = path.includes('no-such')
      jsErrors.filter((e) => !(expect404 && e.includes('status of 404'))).forEach((e) => found.failures.push(e.includes('[i18n] missing key') ? `Missing translation: ${e}` : `JavaScript error: ${e}`))
      results.push({ group: group.id, path, viewport: vp.name, ...found })
      if (SCREENSHOTS && ['phone-390', 'tablet-768', 'desktop-1440'].includes(vp.name)) {
        const slug = path.replace(/[^a-z0-9]+/gi, '_').replace(/^_|_$/g, '').slice(0, 50) || 'home'
        await page.screenshot({ path: `${OUT}/screens/${group.id}-${vp.name}-${slug}.png`, fullPage: true })
      }
    }
  }
  await context.close()
 }
}

// Groups run in parallel (each has its own browser contexts and sign-in).
const CONCURRENCY = Number(process.env.AUDIT_CONCURRENCY || 3)
const queue = [...GROUPS]
await Promise.all(Array.from({ length: CONCURRENCY }, async () => {
  while (queue.length) await auditGroup(queue.shift())
}))
await browser.close()

// Impeccable on the public pages and the signed-out app screens (it cannot sign in).
const impeccable = []
if (!ONLY && process.env.AUDIT_IMPECCABLE !== '0') {
  for (const viewport of ['390x844', '768x1024', '1440x900']) {
    const urls = GUEST_PAGES.map((p) => BASE + p)
    const run = spawnSync('npx', ['impeccable', 'detect', '--json', '--viewport', viewport, ...urls], {
      encoding: 'utf8',
      env: { ...process.env, PUPPETEER_EXECUTABLE_PATH: CHROME },
      maxBuffer: 50 * 1024 * 1024,
    })
    let findings = []
    try {
      findings = JSON.parse(run.stdout || '[]')
    } catch {
      findings = [{ error: (run.stderr || run.stdout || '').slice(0, 500) }]
    }
    impeccable.push({ viewport, exit: run.status, findings: Array.isArray(findings) ? findings : findings.findings ?? [findings] })
  }
}

const failing = results.filter((r) => r.failures.length)
const warningCount = results.reduce((n, r) => n + r.warnings.length, 0)
const impeccableFailures = impeccable.reduce((n, i) => n + i.findings.filter((f) => !f.advisory).length, 0)
const lines = [
  '# UI audit',
  '',
  `Run on ${new Date().toISOString()} against ${BASE}.`,
  '',
  `- Renders checked: ${results.length} (${GROUPS.length} groups × pages × ${VIEWPORTS.length} sizes: ${VIEWPORTS.map((v) => v.width).join(', ')})`,
  `- Failures: ${failing.reduce((n, r) => n + r.failures.length, 0)} on ${failing.length} renders` +
    ` (of which throttled or blocked navigations: ${failing.reduce((n, r) => n + r.failures.filter((f) => /HTTP 429|status of 429|Navigation failed/.test(f)).length, 0)})`,
  `- Warnings: ${warningCount}`,
  `- Impeccable findings (non-advisory): ${impeccableFailures}`,
  '',
  '## Failures',
  '',
  ...(failing.length ? failing.flatMap((r) => [`### ${r.group} ${r.path} @ ${r.viewport}`, ...r.failures.map((f) => `- ${f}`), '']) : ['None.', '']),
  '## Impeccable',
  '',
  ...impeccable.flatMap((i) => [
    `### ${i.viewport} (exit ${i.exit})`,
    ...(i.findings.length
      ? i.findings.map((f) => `- ${f.advisory ? '(advisory) ' : ''}[${f.antipattern || f.rule || f.id || 'finding'}] ${f.snippet || f.description || f.message || f.error || JSON.stringify(f).slice(0, 200)} ${f.file || f.url || ''}`)
      : ['- No findings.']),
    '',
  ]),
  '## Warnings (not blocking)',
  '',
  ...[...new Set(results.flatMap((r) => r.warnings.map((w) => `${r.group} ${r.viewport}: ${w}`)))].slice(0, 80).map((w) => `- ${w}`),
  '',
]
writeFileSync(`${OUT}/report.md`, lines.join('\n'))
writeFileSync(`${OUT}/results.json`, JSON.stringify({ results, impeccable }, null, 2))
console.log(lines.slice(0, 9).join('\n'))
console.log(`\nFull report: ${OUT}/report.md`)
process.exit(failing.length || impeccableFailures ? 1 : 0)
