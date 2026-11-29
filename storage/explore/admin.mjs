#!/usr/bin/env node
/**
 * Back-office crawl: each resource's list, create page (submitted empty: expect validation,
 * not a crash), first record's view/edit page saved unchanged, plus each row/header action
 * modal opened and closed. Records HTTP >= 500 and JS errors.
 *   node storage/explore/admin.mjs [email]
 */
import { mkdirSync } from 'node:fs'
import { chromium } from '@playwright/test'

const BASE = 'http://localhost:8100'
const OUT = 'storage/explore/out/admin'
mkdirSync(OUT, { recursive: true })
const EMAIL = process.argv[2] || 'admin@demo.test'
const RESOURCES = ['users', 'roles', 'courses', 'class-groups', 'plans', 'subscriptions', 'subscription-requests', 'payments', 'hosting-accounts', 'live-classes', 'activities']
const PAGES = ['/admin', '/admin/settings', '/admin/reports']

const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
const page = await ctx.newPage()
const errors = []
page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`))
page.on('console', (m) => { if (m.type() === 'error' && !/422/.test(m.text())) errors.push(`console: ${m.text().slice(0, 200)}`) })
page.on('response', async (r) => {
  if (r.status() >= 500 || (r.status() >= 400 && r.status() !== 422 && r.url().includes('/admin'))) {
    let b = ''; try { b = (await r.text()).replace(/\s+/g, ' ').match(/"message":"[^"]{0,300}|<title>[^<]{0,200}|Exception[^<]{0,300}/)?.[0] ?? '' } catch {}
    errors.push(`http ${r.status()} ${r.request().method()} ${r.url().replace(BASE, '')} ${b}`)
  }
})

const issues = []
async function check(label, fn) {
  errors.length = 0
  let err = null
  try { await fn() } catch (e) { err = e.message.split('\n')[0] }
  await page.waitForTimeout(300)
  // Filament shows server errors in a modal / danger notification
  const danger = await page.locator('.fi-no-notification.fi-color-danger, .fi-no-notification-danger').allInnerTexts().catch(() => [])
  const bad = [...errors, ...(err ? [`ERROR ${err}`] : []), ...danger.map((d) => `danger notification: ${d.replace(/\s+/g, ' ')}`)]
  if (bad.length) {
    issues.push({ label, bad })
    await page.screenshot({ path: `${OUT}/${label.replace(/[^a-z0-9]+/gi, '_')}.png`, fullPage: true }).catch(() => {})
  }
  console.log(`${bad.length ? '✗' : '✓'} ${label}${bad.map((b) => `\n    ${b}`).join('')}`)
}

await page.goto(`${BASE}/admin/login`)
await page.locator('input[type=email]').fill(EMAIL)
await page.locator('input[type=password]').fill('password')
await page.locator('form button[type=submit]').click()
await page.waitForURL(/\/admin\/?$/)

const settle = async () => { try { await page.waitForLoadState('networkidle', { timeout: 8000 }) } catch {} }

for (const p of PAGES) await check(`page ${p}`, async () => { await page.goto(BASE + p); await settle() })

for (const r of RESOURCES) {
  const list = `${BASE}/admin/${r}`
  await check(`${r} list`, async () => { await page.goto(list); await settle() })
  const rowLinks = await page.$$eval('.fi-ta-record a[href*="/admin/"], .fi-ta-row a[href*="/admin/"]', (as) => [...new Set(as.map((a) => a.getAttribute('href')))])
  const firstRecord = rowLinks.find((h) => /\/admin\/[^/]+\/\d+(\/edit)?$/.test(new URL(h, 'http://x').pathname))

  // Row and header actions that open modals: open, screenshot, close.
  const actionNames = process.env.ACTIONS === '0' ? [] : await page.$$eval('.fi-ta-header-ctn button, .fi-ta-actions button, .fi-ta-record .fi-ac button', (bs) => bs.filter((b) => b.offsetParent) && [...new Set(bs.map((b) => (b.innerText || b.getAttribute('aria-label') || '').trim()).filter(Boolean))].slice(0, 8))
  for (const a of actionNames) {
    if (/delete|حذف|supprim/i.test(a)) continue
    await check(`${r} action "${a}"`, async () => {
      await page.goto(list); await settle()
      await page.locator('.fi-ta-header-ctn button, .fi-ta-actions button, .fi-ta-record .fi-ac button').filter({ hasText: a }).first().click({ timeout: 4000 })
      await settle()
      const modal = page.locator('.fi-modal-window:visible')
      if (await modal.count()) {
        await page.screenshot({ path: `${OUT}/${r}_${a.replace(/[^a-z0-9]+/gi, '_')}_modal.png` })
        await page.keyboard.press('Escape')
      }
    })
  }

  const createRes = await page.request.get(`${list}/create`)
  if (createRes.status() === 200) {
    await check(`${r} create (empty submit)`, async () => {
      await page.goto(`${list}/create`); await settle()
      await page.locator('button[type=submit]:visible, button[form]:visible').first().click()
      await settle()
    })
  }
  if (firstRecord) {
    const url = new URL(firstRecord, BASE).href
    await check(`${r} record ${new URL(url).pathname}`, async () => { await page.goto(url); await settle() })
    const editUrl = url.endsWith('/edit') ? url : `${url}/edit`
    const er = await page.request.get(editUrl)
    if (er.status() === 200) {
      await check(`${r} edit save unchanged`, async () => {
        await page.goto(editUrl); await settle()
        await page.locator('button[type=submit]:visible, button[form]:visible').first().click()
        await settle()
        if (await page.locator('.fi-fo-field-wrp-error-message, [data-validation-error]').count()) throw new Error('validation errors on unchanged save: ' + (await page.locator('.fi-fo-field-wrp-error-message, [data-validation-error]').allInnerTexts()).join(' / '))
      })
    }
    // relation manager tabs on the record page
    await page.goto(url); await settle()
    const tabs = await page.$$eval('.fi-tabs-item, [role=tab]', (ts) => ts.map((t) => t.innerText.trim()).filter(Boolean))
    for (const tab of tabs) await check(`${r} tab "${tab}"`, async () => { await page.goto(url); await settle(); await page.locator('.fi-tabs-item, [role=tab]').filter({ hasText: tab }).first().click(); await settle() })
  } else {
    console.log(`  (no record link found for ${r})`)
  }
}

await browser.close()
console.log(`\n${issues.length} issues`)
