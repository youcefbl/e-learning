#!/usr/bin/env node
/**
 * Exploratory crawl: per role, open each SPA page, then click every non-destructive
 * button/link on it (reloading between clicks) and record JS errors, console errors,
 * HTTP >= 400 responses and screenshots.  Output: storage/explore/out/.
 *   node storage/explore/crawl.mjs [role]
 */
import { mkdirSync, writeFileSync } from 'node:fs'
import { chromium } from '@playwright/test'

const BASE = 'http://localhost:8100'
const OUT = 'storage/explore/out'
mkdirSync(OUT, { recursive: true })
const ONLY = process.argv[2]
const LOCALE = process.env.LOCALE || 'en'
const CLICK = process.env.CLICK !== '0'

const SKIP = /delete|remove|supprim|retir|حذف|إزالة|log ?out|sign ?out|déconnex|خروج|revoke|révoq|disable|désactiv|تعطيل|archive|cancel class|annuler le cours/i

const ROLES = {
  student: { email: 'student@demo.test', pages: ['/app', '/app/courses', '/app/catalog', '/app/subscription', '/app/live', '/app/live?scope=past', '/app/messages', '/app/notifications', '/app/account', '/app/account/security'] },
  teacher: { email: 'teacher@demo.test', pages: ['/app', '/app/courses', '/app/live', '/app/live/new', '/app/messages', '/app/notifications', '/app/account', '/app/account/security'] },
  staff: { email: 'staff@demo.test', pages: ['/app', '/app/messages', '/app/messages?tab=support', '/app/notifications', '/app/account'] },
  admin: { email: 'admin@demo.test', pages: ['/app', '/app/courses', '/app/messages'] },
  guest: { pages: ['/', '/courses', '/privacy', '/terms', '/app/login', '/app/register', '/app/forgot-password'] },
}

const report = []

async function signIn(page, email) {
  await page.goto(`${BASE}/app/login`)
  await page.locator('input[type=email]').fill(email)
  await page.locator('input[type=password]').fill('password')
  await page.locator('form button[type=submit]').click()
  await page.waitForURL(/\/app\/?$/, { timeout: 15000 })
}

function watch(page, sink) {
  page.on('pageerror', (e) => sink.push(`pageerror: ${e.message}`))
  page.on('console', (m) => { if (m.type() === 'error') sink.push(`console: ${m.text().slice(0, 300)}`) })
  page.on('response', async (r) => {
    const u = r.url()
    if (r.status() >= 400 && !u.includes('/app/nope')) {
      let body = ''
      try { body = (await r.text()).slice(0, 200) } catch {}
      sink.push(`http ${r.status()} ${r.request().method()} ${u.replace(BASE, '')} ${body}`)
    }
  })
  page.on('requestfailed', (r) => { if (!/ws:|reverb|8180/.test(r.url())) sink.push(`reqfailed ${r.url().replace(BASE, '')} ${r.failure()?.errorText}`) })
}

async function settle(page) {
  try { await page.waitForLoadState('networkidle', { timeout: 6000 }) } catch {}
  await page.waitForTimeout(300)
}

async function discoverDynamic(page, role) {
  // Add detail pages linked from the list pages.
  const extra = new Set()
  for (const list of ['/app/courses', '/app/catalog', '/app/live', '/app/messages']) {
    if (!ROLES[role].pages.includes(list)) continue
    await page.goto(BASE + list); await settle(page)
    const hrefs = await page.$$eval('a[href^="/app/"]', (as) => as.map((a) => a.getAttribute('href')))
    for (const h of hrefs) {
      if (/\/app\/(courses\/[^/?]+|lessons\/\d+|live\/\d+|messages\/\d+|teach\/\d+(\/lessons\/\d+)?|groups\/\d+)$/.test(h)) extra.add(h)
    }
  }
  // follow course pages -> lessons / teach pages
  for (const h of [...extra]) {
    if (!/courses\/|teach\/\d+$/.test(h)) continue
    await page.goto(BASE + h); await settle(page)
    const hrefs = await page.$$eval('a[href^="/app/"]', (as) => as.map((a) => a.getAttribute('href')))
    for (const x of hrefs) if (/\/app\/(lessons\/\d+|teach\/\d+\/lessons\/\d+|groups\/\d+)$/.test(x)) extra.add(x)
  }
  // keep the list short: at most 3 of each kind
  const byKind = {}
  return [...extra].filter((h) => { const k = h.replace(/\d+|[^/]+$/g, ''); byKind[k] = (byKind[k] || 0) + 1; return byKind[k] <= 3 })
}

async function crawlRole(browser, role) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: LOCALE })
  await ctx.addInitScript((l) => localStorage.setItem('taalim.locale', l), LOCALE)
  const page = await ctx.newPage()
  const sink = []
  watch(page, sink)
  const { email } = ROLES[role]
  if (email) await signIn(page, email)
  const pages = [...ROLES[role].pages]
  if (email) pages.push(...(await discoverDynamic(page, role)))
  sink.length = 0

  for (const path of pages) {
    const entry = { role, path, load: [], clicks: [] }
    sink.length = 0
    await page.goto(BASE + path); await settle(page)
    entry.load = [...sink]
    const slug = `${role}${path.replace(/[/?=&]+/g, '_')}`
    await page.screenshot({ path: `${OUT}/${slug}.png`, fullPage: true })
    entry.text = (await page.locator('main, body').first().innerText()).slice(0, 400).replace(/\s+/g, ' ')

    if (CLICK) {
      const targets = await page.$$eval('main button, main [role=tab], main a[href], header button, nav a[href]', (els) =>
        els.filter((e) => e.getBoundingClientRect().width > 0).map((e, i) => ({
          i, tag: e.tagName, text: (e.getAttribute('aria-label') || e.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 50), href: e.getAttribute('href'), disabled: e.disabled,
        })))
      const seen = new Set()
      for (const t of targets) {
        if (t.disabled || SKIP.test(t.text) || seen.has(t.text + t.href)) continue
        if (t.href && (/^https?:|^mailto|^tel/.test(t.href) || t.href === path)) continue
        seen.add(t.text + t.href)
        sink.length = 0
        await page.goto(BASE + path); await settle(page)
        const els = await page.$$('main button, main [role=tab], main a[href], header button, nav a[href]')
        const visibleEls = []
        for (const e of els) { const b = await e.boundingBox(); if (b && b.width > 0) visibleEls.push(e) }
        const el = visibleEls[t.i]
        if (!el) continue
        try {
          await el.click({ timeout: 3000 })
          await settle(page)
        } catch (e) {
          sink.push(`click failed: ${e.message.split('\n')[0]}`)
        }
        if (sink.length) entry.clicks.push({ target: `${t.tag} "${t.text}" ${t.href || ''}`, url: page.url().replace(BASE, ''), errors: [...sink] })
        await page.keyboard.press('Escape').catch(() => {})
      }
    }
    report.push(entry)
    const n = entry.load.length + entry.clicks.length
    console.log(`${n ? '✗' : '✓'} ${role} ${path}${n ? `  (${entry.load.length} load, ${entry.clicks.length} click issues)` : ''}`)
  }
  await ctx.close()
}

const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' })
for (const role of Object.keys(ROLES)) {
  if (ONLY && role !== ONLY) continue
  try { await crawlRole(browser, role) } catch (e) { console.log(`!! ${role}: ${e.message}`); report.push({ role, fatal: e.message }) }
}
await browser.close()
writeFileSync(`${OUT}/report-${ONLY || 'all'}.json`, JSON.stringify(report, null, 2))
const bad = report.filter((r) => r.fatal || r.load?.length || r.clicks?.length)
console.log(`\n${bad.length} pages with issues`)
for (const b of bad) {
  console.log(`\n## ${b.role} ${b.path || ''} ${b.fatal || ''}`)
  for (const l of b.load || []) console.log('  load: ' + l)
  for (const c of b.clicks || []) console.log(`  click ${c.target} -> ${c.url}\n     ${c.errors.join('\n     ')}`)
}
