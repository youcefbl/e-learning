import { defineConfig } from '@playwright/test'

/** End-to-end tests against the running dev stack (docker compose + npm run build). */
export default defineConfig({
  testDir: 'tests/e2e',
  timeout: 120_000,
  fullyParallel: false,
  retries: 0,
  reporter: [['list'], ['html', { outputFolder: 'storage/e2e-report', open: 'never' }]],
  use: {
    baseURL: process.env.E2E_URL || 'http://localhost:8100',
    launchOptions: { executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome' },
    locale: 'fr-FR',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
})
