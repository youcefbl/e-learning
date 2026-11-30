#!/usr/bin/env node
/** Security plan check: a "view only" lesson PDF in the in-app viewer. node storage/explore/pdf-viewer.mjs [lessonId] */
import { mkdirSync } from 'node:fs'
import { chromium } from '@playwright/test'

const OUT = 'storage/explore/out/protection'
mkdirSync(OUT, { recursive: true })
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' })
const page = await browser.newPage({ viewport: { width: 390, height: 844 }, locale: 'ar' })
const errors = []
page.on('pageerror', (e) => errors.push(e.message))
page.on('request', (r) => r.url().includes('standard_fonts') && errors.push('font: ' + r.url()))
page.on('response', (r) => r.url().includes('standard_fonts') && errors.push('status ' + r.status()))
page.on('console', (m) => errors.push(m.type() + ': ' + m.text().slice(0, 200)))
await page.goto('http://localhost:8100/app/login')
await page.fill('input[name=email]', 'student@demo.test')
await page.fill('input[name=password]', 'password')
await page.click('button[type=submit]')
await page.waitForURL((u) => !u.pathname.endsWith('/login'))
await page.goto(`http://localhost:8100/app/lessons/${process.argv[2] ?? '1'}`)
await page.getByRole('link', { name: /فتح|Open|Ouvrir/ }).first().click()
await page.waitForSelector('canvas', { timeout: 20000 }).catch(() => {})
await page.waitForTimeout(1000)
console.log(JSON.stringify({ url: page.url(), canvases: await page.locator('canvas').count(), errors }))
await page.screenshot({ path: `${OUT}/pdf-viewer.png` })
await browser.close()
