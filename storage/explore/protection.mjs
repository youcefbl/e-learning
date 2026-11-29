#!/usr/bin/env node
/**
 * Security plan check: the lesson player (no download, watermark, own fullscreen) and the
 * student's stamped PDF. Run storage/explore/protection-setup.php first (changes demo data).
 *   node storage/explore/protection.mjs [lessonId]
 */
import { mkdirSync } from 'node:fs'
import { chromium } from '@playwright/test'

const BASE = 'http://localhost:8100'
const OUT = 'storage/explore/out/protection'
const LESSON = process.argv[2] ?? '1'
mkdirSync(OUT, { recursive: true })

const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' })
for (const [name, viewport] of [['desktop', { width: 1280, height: 860 }], ['phone', { width: 390, height: 844 }]]) {
  const ctx = await browser.newContext({ viewport, locale: 'ar' })
  const page = await ctx.newPage()
  const errors = []
  page.on('pageerror', (e) => errors.push(e.message))
  await page.goto(`${BASE}/app/login`)
  await page.fill('input[name=email]', 'student@demo.test')
  await page.fill('input[name=password]', 'password')
  await page.click('button[type=submit]')
  await page.waitForURL((u) => !u.pathname.endsWith('/login'))
  await page.goto(`${BASE}/app/lessons/${LESSON}`)
  const video = page.locator('video')
  await video.waitFor()
  await page.waitForTimeout(1500)
  const attrs = await video.evaluate((v) => ({ controlsList: v.getAttribute('controlslist'), pip: v.disablePictureInPicture, src: v.currentSrc.slice(0, 80), ready: v.readyState }))
  const mark = await page.locator('span[aria-hidden] bdi').first().textContent().catch(() => null)
  await page.screenshot({ path: `${OUT}/${name}-lesson.png` })
  let pdfUrl = null
  if (name === 'desktop') {
    const [tab] = await Promise.all([ctx.waitForEvent('page'), page.getByRole('button', { name: /فتح|Open|Ouvrir/ }).first().click()])
    await tab.waitForURL((u) => u.href.startsWith('http') && u.href !== 'about:blank', { timeout: 20000 }).catch(() => {})
    pdfUrl = tab.url().slice(0, 140)
  }
  console.log(JSON.stringify({ name, attrs, mark, pdfUrl, errors }))
  await ctx.close()
}
await browser.close()
