import { expect, type Locator, type Page } from '@playwright/test';

/** Deadline of one waiting step (navigation, element, response). */
export const STEP_TIMEOUT = 15_000;

/** Club name the tests enter on the setup page. */
export const CLUB_NAME = 'Segelclub Testhafen';

/** E-mail address of the administrator the tests create. */
export const ADMIN_EMAIL = 'e2e-admin@example.org';

export interface AdminCredentials {
  username: string;
  password: string;
}

/** The administrator account from E2E_ADMIN_USER / E2E_ADMIN_PASSWORD. */
export function adminCredentials(): AdminCredentials {
  const username = process.env.E2E_ADMIN_USER ?? '';
  const password = process.env.E2E_ADMIN_PASSWORD ?? '';
  if (username === '' || password === '') {
    throw new Error('E2E_ADMIN_USER and E2E_ADMIN_PASSWORD must be set (see e2e/run.sh)');
  }
  return { username, password };
}

/** A field of a Symfony form, with or without the form name prefix. */
function formField(page: Page, path: string): Locator {
  return page.locator(`input[name="${path}"], input[name$="[${path.replace('[', '][')}"]`).first();
}

/** Opens `/` and expects the redirect to the setup page with its form. */
export async function expectSetupPage(page: Page): Promise<void> {
  await page.goto('/', { timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/setup$/, { timeout: STEP_TIMEOUT });
  await expect(formField(page, 'club_name')).toBeVisible({ timeout: STEP_TIMEOUT });
}

/** Fills and sends the setup form; expects to land on the login page. */
export async function runSetup(page: Page): Promise<void> {
  const { username, password } = adminCredentials();
  await page.goto('/setup', { timeout: STEP_TIMEOUT });
  await formField(page, 'club_name').fill(CLUB_NAME, { timeout: STEP_TIMEOUT });
  await formField(page, 'username').fill(username, { timeout: STEP_TIMEOUT });
  await formField(page, 'email').fill(ADMIN_EMAIL, { timeout: STEP_TIMEOUT });
  await formField(page, 'password[first]').fill(password, { timeout: STEP_TIMEOUT });
  await formField(page, 'password[second]').fill(password, { timeout: STEP_TIMEOUT });
  await page.locator('form button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/login$/, { timeout: STEP_TIMEOUT });
}

/** Creates the administrator through the setup page unless it already exists. */
export async function ensureAdmin(page: Page): Promise<void> {
  const response = await page.goto('/setup', { timeout: STEP_TIMEOUT });
  if (response?.status() === 404) {
    return;
  }
  await runSetup(page);
}

/** Expects the login form on the current page. */
export async function expectLoginPage(page: Page): Promise<void> {
  await expect(page).toHaveURL(/\/login(\?.*)?$/, { timeout: STEP_TIMEOUT });
  await expect(page.locator('input[name="_username"]')).toBeVisible({ timeout: STEP_TIMEOUT });
}

/** Logs in through the login form and expects the dashboard at `/`. */
export async function login(page: Page): Promise<void> {
  const { username, password } = adminCredentials();
  await page.goto('/login', { timeout: STEP_TIMEOUT });
  await page.locator('input[name="_username"]').fill(username, { timeout: STEP_TIMEOUT });
  await page.locator('input[name="_password"]').fill(password, { timeout: STEP_TIMEOUT });
  await page.locator('form button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/$/, { timeout: STEP_TIMEOUT });
}

/** Logs out through the account menu and expects the login page. */
export async function logout(page: Page): Promise<void> {
  await page.getByLabel('Kontomenü öffnen').filter({ visible: true }).first().click({ timeout: STEP_TIMEOUT });
  await page
    .getByRole('button', { name: 'Abmelden' })
    .filter({ visible: true })
    .first()
    .click({ timeout: STEP_TIMEOUT });
  await expectLoginPage(page);
}
