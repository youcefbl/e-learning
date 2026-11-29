#!/usr/bin/env node
/**
 * Hands-on flows in English across roles. Each step logs errors and a screenshot.
 *   node storage/explore/flows.mjs [teacher|student|staff|guest]
 * Changes demo data: reseed afterwards (php artisan migrate:fresh --seed).
 * Needs ffmpeg on the host to make the test video (once, in storage/explore/fixtures).
 */
import { spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, writeFileSync } from 'node:fs'
import { chromium, expect } from '@playwright/test'

const BASE = 'http://localhost:8100'
const OUT = 'storage/explore/out/flows'
mkdirSync(OUT, { recursive: true })

// Upload fixtures: a 5-second MP4 and a one-page PDF.
const FIX = 'storage/explore/fixtures'
mkdirSync(FIX, { recursive: true })
if (!existsSync(`${FIX}/lesson.mp4`)) {
  spawnSync('ffmpeg', ['-loglevel', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc=duration=5:size=640x360:rate=25', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=5',
    '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest', `${FIX}/lesson.mp4`], { stdio: 'inherit' })
}
if (!existsSync(`${FIX}/exercices.pdf`)) {
  const stream = "BT /F1 24 Tf 72 760 Td (Fiche d'exercices) Tj ET"
  const objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
    `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>']
  let pdf = '%PDF-1.4\n'
  const offsets = objs.map((o, i) => { const at = pdf.length; pdf += `${i + 1} 0 obj\n${o}\nendobj\n`; return at })
  const xref = pdf.length
  pdf += `xref\n0 ${objs.length + 1}\n0000000000 65535 f \n${offsets.map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')}`
  pdf += `trailer\n<< /Size ${objs.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`
  writeFileSync(`${FIX}/exercices.pdf`, pdf)
}
const ONLY = process.argv[2]
const stamp = Date.now().toString().slice(-6)
const results = []

const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' })

async function session(email, { width = 1280, height = 900, locale = 'en' } = {}) {
  const ctx = await browser.newContext({ viewport: { width, height }, locale })
  await ctx.addInitScript((l) => localStorage.setItem('taalim.locale', l), locale)
  const page = await ctx.newPage()
  page.errors = []
  page.on('pageerror', (e) => page.errors.push(`pageerror: ${e.message}`))
  page.on('console', (m) => { if (m.type() === 'error' && !/status of 422/.test(m.text())) page.errors.push(`console: ${m.text().slice(0, 200)}`) })
  page.on('response', async (r) => {
    if (r.status() >= 400 && r.status() !== 422 && r.url().startsWith(BASE)) {
      let b = ''; try { b = (await r.text()).slice(0, 300) } catch {}
      page.errors.push(`http ${r.status()} ${r.request().method()} ${r.url().replace(BASE, '')} ${b}`)
    }
    if (r.status() >= 400 && !r.url().startsWith(BASE)) page.errors.push(`external ${r.status()} ${r.request().method()} ${r.url().slice(0, 120)}`)
  })
  page.on('requestfailed', (r) => { if (!/8180|woff2|badges/.test(r.url())) page.errors.push(`failed ${r.method()} ${r.url().slice(0, 140)} ${r.failure()?.errorText}`) })
  if (email) {
    await page.goto(`${BASE}/app/login`)
    await page.locator('input[type=email]').fill(email)
    await page.locator('input[type=password]').fill('password')
    await page.locator('form button[type=submit]').click()
    await page.waitForURL(/\/app\/?$/)
    // The account's saved language wins after sign-in; switch to English through the UI.
    await page.getByRole('button', { name: /Language|اللغة|Langue/ }).first().click()
    await page.getByRole('menuitemradio', { name: 'English' }).click()
    await expect(page.locator('html')).toHaveAttribute('lang', 'en')
  }
  return page
}

async function step(page, name, fn) {
  page.errors.length = 0
  let error = null
  try { await fn() } catch (e) { error = e.message.split('\n').slice(0, 3).join(' | ') }
  await page.waitForTimeout(400)
  const shot = `${OUT}/${name.replace(/[^a-z0-9]+/gi, '_')}.png`
  await page.screenshot({ path: shot, fullPage: true }).catch(() => {})
  const ok = !error && page.errors.length === 0
  results.push({ name, ok, error, errors: [...page.errors] })
  console.log(`${ok ? '✓' : '✗'} ${name}${error ? `\n    ERROR ${error}` : ''}${page.errors.map((e) => `\n    ${e}`).join('')}`)
}

// ---------------------------------------------------------------- teacher
if (!ONLY || ONLY === 'teacher') {
  const t = await session('teacher@demo.test')
  let courseUrl
  await step(t, 'teacher-create-course', async () => {
    await t.getByRole('link', { name: 'My courses' }).first().click()
    await t.getByRole('button', { name: 'New course' }).first().click()
    await t.getByLabel('Course language').selectOption('fr')
    await t.getByLabel('Course title').fill(`Cours test ${stamp}`)
    await t.getByRole('button', { name: 'Create' }).click()
    await t.waitForURL(/\/app\/teach\/\d+$/)
    courseUrl = t.url()
  })
  await step(t, 'teacher-add-module-lesson', async () => {
    await t.getByRole('button', { name: 'Add a module' }).click()
    await t.getByRole('textbox', { name: 'Add a module' }).fill('Chapitre 1')
    await t.getByRole('button', { name: 'Add', exact: true }).click()
    await expect(t.getByText('Chapitre 1')).toBeVisible()
    await t.getByRole('button', { name: 'Add a lesson' }).first().click()
    await t.getByRole('textbox', { name: 'Add a lesson' }).fill('Introduction')
    await t.getByRole('button', { name: 'Add', exact: true }).click()
    await expect(t.getByText('Introduction')).toBeVisible()
  })
  await step(t, 'teacher-edit-lesson', async () => {
    await t.getByRole('link', { name: 'Introduction' }).first().click()
    await t.waitForURL(/\/lessons\/\d+$/)
    const editor = t.locator('[contenteditable=true]').first()
    await editor.click()
    await t.keyboard.type('Bienvenue dans ce cours. Voici le plan.')
    await t.getByLabel('Length (minutes)').fill('12')
    await expect(t.getByText('All changes saved')).toBeVisible({ timeout: 15000 })
  })
  await step(t, 'teacher-upload-video', async () => {
    const input = t.locator('input[type=file][accept*="video"]')
    await input.setInputFiles('storage/explore/fixtures/lesson.mp4')
    await expect(t.getByText('lesson.mp4')).toBeVisible({ timeout: 30000 })
    await t.getByLabel('Transcript').fill('Bonjour à tous.')
    await expect(t.getByText('All changes saved')).toBeVisible({ timeout: 15000 })
  })
  await step(t, 'teacher-upload-pdf', async () => {
    await t.locator('input[type=file][accept="application/pdf"]').setInputFiles('storage/explore/fixtures/exercices.pdf')
    await expect(t.getByText('exercices.pdf').first()).toBeVisible({ timeout: 30000 })
    await t.waitForTimeout(2000)
  })
  await step(t, 'teacher-add-resource', async () => {
    const inputs = t.locator('input[type=file]')
    await inputs.last().setInputFiles('storage/explore/fixtures/exercices.pdf')
    await expect(t.getByText('No files yet.')).toBeHidden({ timeout: 30000 })
  })
  await step(t, 'teacher-reload-lesson-persists', async () => {
    await t.reload()
    await expect(t.getByText('Bienvenue dans ce cours')).toBeVisible()
    await expect(t.getByLabel('Transcript')).toHaveValue('Bonjour à tous.')
    await expect(t.getByText('lesson.mp4')).toBeVisible()
  })
  await step(t, 'teacher-course-details', async () => {
    await t.goto(courseUrl)
    await t.getByRole('tab', { name: 'Details' }).click()
    await t.locator('input[name="summary.fr"]').fill('Un cours pour tester.')
    await t.getByRole('button', { name: /^Save/ }).click()
    await expect(t.getByText(/saved/i).first()).toBeVisible()
  })
  await step(t, 'teacher-submit-review', async () => {
    await t.getByRole('button', { name: 'Send for review' }).click()
    await expect(t.getByText(/Sent for review|waiting for review/).first()).toBeVisible()
  })
  await step(t, 'teacher-schedule-live', async () => {
    await t.goto(`${BASE}/app/live/new`)
    await t.getByLabel('Title').fill(`Classe test ${stamp}`)
    await t.getByRole('button', { name: /Schedule/ }).last().click()
    await t.waitForURL(/\/app\/live\/\d+$/, { timeout: 15000 })
    await expect(t.getByRole('heading', { name: `Classe test ${stamp}` })).toBeVisible()
  })
  await step(t, 'teacher-live-start', async () => {
    await expect(t.getByText(/Opens in/)).toBeVisible({ timeout: 20000 })
  })
  await step(t, 'teacher-roster', async () => {
    await t.goto(`${BASE}/app`)
    await t.locator('a[href*="/app/groups/"]').first().click()
    await t.waitForURL(/groups\/\d+/)
    await expect(t.getByRole('heading', { level: 1 })).toBeVisible()
  })
  await step(t, 'teacher-chat-send', async () => {
    await t.goto(`${BASE}/app/messages`)
    await t.locator('a[href^="/app/messages/"]').first().click()
    await t.getByPlaceholder('Write a message…').fill(`Bonjour, message ${stamp} ?`)
    await t.getByRole('button', { name: 'Send' }).click()
    await expect(t.getByText(`Bonjour, message ${stamp} ?`)).toBeVisible()
    await t.waitForTimeout(1500)
  })
  await step(t, 'teacher-phone-home', async () => {
    await t.setViewportSize({ width: 360, height: 780 })
    await t.goto(`${BASE}/app`)
  })
}

// ---------------------------------------------------------------- student
if (!ONLY || ONLY === 'student') {
  const s = await session('student@demo.test')
  await step(s, 'student-catalog-search', async () => {
    await s.goto(`${BASE}/app/catalog`)
    const q = s.getByRole('searchbox').first()
    if (await q.count()) { await q.fill('fran'); await s.waitForTimeout(800) }
  })
  await step(s, 'student-join-course', async () => {
    await s.goto(`${BASE}/app/courses/francais-expression-ecrite`)
    const join = s.getByRole('button', { name: /Join this course|Start the course/ }).or(s.getByRole('link', { name: /^(Continue|Start the course)$/ })).first()
    await join.click()
    await s.waitForURL(/\/app\/lessons\/\d+/)
  })
  await step(s, 'student-complete-lesson', async () => {
    const first = s.url()
    await s.getByRole('button', { name: 'Complete and continue' }).first().click()
    await expect(s).not.toHaveURL(first)
    await s.goBack()
    await expect(s.getByText('Completed').first()).toBeVisible()
  })
  await step(s, 'student-video-lesson', async () => {
    await s.goto(`${BASE}/app/courses/english-for-everyday-conversation`)
    await s.getByRole('button', { name: /Join this course|Start the course/ }).or(s.getByRole('link', { name: /^(Continue|Start the course)$/ })).first().click()
    await s.waitForURL(/\/app\/lessons\/\d+/)
    const v = s.locator('video')
    if (await v.count()) {
      const ok = await v.first().evaluate((el) => new Promise((res) => { if (el.readyState >= 1) res(true); el.onloadedmetadata = () => res(true); el.onerror = () => res('error ' + el.error?.code); setTimeout(() => res('timeout'), 8000) }))
      if (ok !== true) throw new Error(`video did not load: ${ok}`)
    }
  })
  await step(s, 'student-live-join', async () => {
    await s.goto(`${BASE}/app/live`)
    await s.locator('a[href^="/app/live/"]').first().click()
    const popup = s.context().waitForEvent('page', { timeout: 5000 }).catch(() => null)
    const join = s.getByRole('button', { name: 'Join the class' })
    if (await join.count()) {
      await join.click()
      const p = await popup
      if (p) { await p.waitForLoadState(); console.log('    opened', p.url().slice(0, 100), '|', await p.title()); await p.screenshot({ path: `${OUT}/student-join-popup.png` }); await p.close() }
    }
  })
  await step(s, 'student-support-message', async () => {
    await s.goto(`${BASE}/app/messages`)
    await s.getByRole('button', { name: 'Contact the school' }).click().catch(async () => s.getByRole('link', { name: 'Contact the school' }).click())
    await s.getByPlaceholder('Write a message…').fill(`Question ${stamp}: comment payer ?`)
    await s.getByRole('button', { name: 'Send' }).click()
    await expect(s.getByText(`Question ${stamp}: comment payer ?`)).toBeVisible()
  })
  await step(s, 'student-notifications-readall', async () => {
    await s.goto(`${BASE}/app/notifications`)
    const b = s.getByRole('button', { name: 'Mark all as read' })
    if (await b.isEnabled().catch(() => false)) await b.click()
  })
  await step(s, 'student-account-update', async () => {
    await s.goto(`${BASE}/app/account`)
    await s.getByLabel('Phone (optional)').fill('0555 12 34 56')
    await s.getByRole('button', { name: /^Save/ }).first().click()
    await expect(s.getByText(/saved/i).first()).toBeVisible()
  })
  await step(s, 'student-security-2fa', async () => {
    await s.goto(`${BASE}/app/account/security`)
    await s.locator('section, div').filter({ hasText: 'Two-step verification' }).getByLabel('Current password').last().fill('password')
    await s.getByRole('button', { name: 'Turn on' }).click()
    await expect(s.getByText('Or type this key:')).toBeVisible()
  })
  await step(s, 'student-subscription', async () => {
    await s.goto(`${BASE}/app/subscription`)
  })
  await step(s, 'student-phone-lesson', async () => {
    await s.setViewportSize({ width: 360, height: 780 })
    await s.goto(`${BASE}/app/courses/francais-expression-ecrite`)
    await s.getByRole('link', { name: /^(Continue|Start the course)$/ }).first().click()
    await s.waitForURL(/\/app\/lessons\/\d+/)
  })
  await step(s, 'student-phone-messages', async () => {
    await s.goto(`${BASE}/app/messages`)
    await s.locator('a[href^="/app/messages/"]').first().click()
  })
}

// ---------------------------------------------------------------- staff
if (!ONLY || ONLY === 'staff') {
  const st = await session('staff@demo.test')
  await step(st, 'staff-support-inbox', async () => {
    await st.goto(`${BASE}/app/messages?tab=support`)
    await st.locator('a[href^="/app/messages/"]').first().click()
    await st.getByPlaceholder('Write a message…').fill('Vous pouvez payer au bureau.')
    await st.getByRole('button', { name: 'Send' }).click()
    await expect(st.getByText('Vous pouvez payer au bureau.')).toBeVisible()
  })
  await step(st, 'staff-resolve', async () => {
    await st.getByRole('button', { name: 'Mark resolved' }).click()
    await expect(st.getByRole('button', { name: 'Reopen' })).toBeVisible()
  })
}

// ---------------------------------------------------------------- guest
if (!ONLY || ONLY === 'guest') {
  const g = await session(null)
  await step(g, 'guest-forgot-password', async () => {
    await g.goto(`${BASE}/app/forgot-password`)
    await g.getByLabel('Email').fill('student@demo.test')
    await g.getByRole('button', { name: 'Send the link' }).click()
    await expect(g.getByText(/reset link is on its way/)).toBeVisible()
  })
  await step(g, 'guest-login-wrong-password', async () => {
    await g.goto(`${BASE}/app/login`)
    await g.getByLabel('Email').fill('student@demo.test')
    await g.getByLabel('Password').fill('wrong-password')
    await g.getByRole('button', { name: 'Sign in' }).click()
    await expect(g.getByRole('alert').first()).toBeVisible()
  })
  await step(g, 'guest-deep-link-redirect', async () => {
    await g.goto(`${BASE}/app/messages`)
    await g.waitForURL(/\/app\/login/)
    await g.getByLabel('Email').fill('etudiant@demo.test')
    await g.getByLabel('Password').fill('password')
    await g.getByRole('button', { name: 'Sign in' }).click()
    await g.waitForURL(/\/app\/messages/)
  })
  await step(g, 'guest-public-course', async () => {
    const ctx = await browser.newContext()
    const p = await ctx.newPage()
    await p.goto(`${BASE}/courses/francais-expression-ecrite`)
    await p.screenshot({ path: `${OUT}/guest-public-course-page.png`, fullPage: true })
    await ctx.close()
  })
}

await browser.close()
const bad = results.filter((r) => !r.ok)
console.log(`\n${results.length - bad.length}/${results.length} steps clean`)
