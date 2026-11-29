// Smoke test: a teacher sends a message; a student's open chat shows it without reloading.
//   node scripts/smoke-realtime.mjs   (app on AUDIT_URL, default http://localhost:8100)
import { chromium } from '@playwright/test'

const BASE = process.env.AUDIT_URL || 'http://localhost:8100'
const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome' })

async function signedIn(email) {
  const ctx = await browser.newContext()
  const page = await ctx.newPage()
  await page.goto(`${BASE}/app/login`)
  await page.fill('input[name=email]', email)
  await page.fill('input[name=password]', 'password')
  await Promise.all([page.waitForURL(/\/app\/?$/), page.click('button[type=submit]')])
  return page
}

const student = await signedIn('student@demo.test')
const teacher = await signedIn('teacher@demo.test')
const id = await student.evaluate(async () => {
  const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '')
  const r = await fetch('/api/v1/conversations', { headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } })
  return (await r.json()).data.find((c) => c.type === 'group')?.id
})
await student.goto(`${BASE}/app/messages/${id}`)
await teacher.goto(`${BASE}/app/messages/${id}`)
await student.waitForSelector('textarea')
await teacher.waitForSelector('textarea')
await student.waitForTimeout(1500) // let the WebSocket subscribe

const text = `Test temps réel ${Date.now()}`
await teacher.fill('textarea', text)
await teacher.keyboard.press('Enter')

try {
  // The text shows in the thread and in the conversation list preview.
  await student.locator("main ol").getByText(text).waitFor({ timeout: 15000 })
  console.log('OK: message received in real time')
} catch {
  console.error('FAIL: message did not arrive in real time')
  process.exitCode = 1
}
await browser.close()
