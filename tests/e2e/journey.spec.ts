import { expect, test, type Page } from '@playwright/test'

/**
 * The main path through the product, in French:
 * register → confirm email → request a plan → office records the payment →
 * join a course → complete a lesson → write to the school → office answers.
 */
const MAILPIT = process.env.MAILPIT_URL || 'http://localhost:8026'
const stamp = Date.now()
const student = { name: `Élève E2E ${stamp}`, email: `e2e.${stamp}@example.test`, password: 'motdepasse123' }

async function signIn(page: Page, email: string, password = 'password') {
  await page.goto('/app/login')
  await page.getByLabel('E-mail').fill(email)
  await page.getByLabel('Mot de passe').fill(password)
  await page.getByRole('button', { name: 'Se connecter' }).click()
  await expect(page).toHaveURL(/\/app\/?$/)
}

async function verificationLink(email: string): Promise<string> {
  for (let i = 0; i < 30; i++) {
    const list = await (await fetch(`${MAILPIT}/api/v1/search?query=${encodeURIComponent(`to:"${email}"`)}`)).json()
    const id = list.messages?.[0]?.ID
    if (id) {
      const msg = await (await fetch(`${MAILPIT}/api/v1/message/${id}`)).json()
      const match = String(msg.HTML || msg.Text).match(/https?:\/\/[^"'\s]+\/app\/verify-email\?url=[^"'\s<]+/)
      if (match) return match[0].replace(/&amp;/g, '&')
    }
    await new Promise((r) => setTimeout(r, 1000))
  }
  throw new Error('Verification email not found in Mailpit (is the queue worker running?)')
}

test('student journey with the school office', async ({ browser }) => {
  const studentCtx = await browser.newContext({ locale: 'fr-FR' })
  await studentCtx.addInitScript(() => localStorage.setItem('taalim.locale', 'fr'))
  const s = await studentCtx.newPage()

  // 1. Register.
  await s.goto('/app/register')
  await s.getByLabel('Nom complet').fill(student.name)
  await s.getByLabel('E-mail').fill(student.email)
  await s.getByLabel('Mot de passe', { exact: true }).fill(student.password)
  await s.getByLabel('Confirmer le mot de passe').fill(student.password)
  await s.getByRole('button', { name: 'Créer le compte' }).click()
  await expect(s.getByRole('heading', { name: /Bonjour/ })).toBeVisible()
  await expect(s.getByText(/Confirmez votre adresse e-mail/)).toBeVisible()

  // 2. Confirm the email from Mailpit.
  await s.goto(await verificationLink(student.email))
  await expect(s.getByText('Votre e-mail est confirmé.')).toBeVisible()

  // 3. Request the monthly plan.
  await s.goto('/app/subscription')
  await s.getByRole('listitem').filter({ hasText: 'Mensuel' }).getByRole('button', { name: 'Choisir cette formule' }).click()
  await expect(s.getByText(/Demande envoyée/)).toBeVisible()

  // 4. The office records the payment in the back office.
  const office = await (await browser.newContext({ locale: 'fr-FR' })).newPage()
  await office.goto('/admin/login')
  // The office account works in Arabic, so the back office is targeted by attributes, not labels.
  await office.locator('input[type=email]').fill('staff@demo.test')
  await office.locator('input[type=password]').fill('password')
  await office.locator('form button[type=submit]').click()
  await expect(office).toHaveURL(/\/admin\/?$/)
  await office.goto('/admin/subscription-requests')
  const row = office.getByRole('row').filter({ hasText: student.name })
  await row.locator('[wire\\:click*="recordPayment"]').click()
  await office.locator('.fi-modal-window button[type=submit]').click()
  await expect(office.locator('.fi-no-notification').first()).toBeVisible()

  // 5. The student joins a course and completes the first lesson.
  await s.goto('/app/courses')
  await s.getByRole('link', { name: 'Français : expression écrite' }).click()
  await s.getByRole('button', { name: 'Rejoindre ce cours' }).click()
  await expect(s).toHaveURL(/\/app\/lessons\/\d+/)
  await s.setViewportSize({ width: 1280, height: 900 })
  await s.getByRole('button', { name: 'Terminer et continuer' }).first().click()
  await expect(s).toHaveURL(/\/app\/lessons\/\d+/)
  await s.goto('/app')
  await expect(s.getByRole('progressbar').first()).toHaveAttribute('aria-valuenow', /^[1-9]/)

  // 6. Support: the student writes, the office sees it in the inbox.
  await s.goto('/app/messages')
  await s.getByRole('button', { name: "Contacter l'école" }).click()
  await s.getByLabel('Écrire un message…').fill('Bonjour, merci pour le paiement !')
  await s.getByRole('button', { name: 'Envoyer' }).click()
  await expect(s.getByText('Bonjour, merci pour le paiement !')).toBeVisible()

  await office.goto('/app/login')
  await office.goto('/app/messages?tab=support')
  await signInIfNeeded(office)
  await office.goto('/app/messages?tab=support')
  await expect(office.getByRole('link', { name: new RegExp(student.name) })).toBeVisible()
})

async function signInIfNeeded(page: Page) {
  if (page.url().includes('/login')) await signIn(page, 'staff@demo.test')
}
