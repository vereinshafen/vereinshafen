import { expect, test, type Locator, type Page } from '@playwright/test';
import {
  CLUB_NAME,
  STEP_TIMEOUT,
  adminCredentials,
  ensureAdmin,
  expectLoginPage,
  expectSetupPage,
  logout,
  runSetup,
} from '../support/admin';

/** Inputs of the setup form named `field`, with or without the form name prefix. */
function setupField(page: Page, field: string): Locator {
  return page.locator(`input[name="${field}"], input[name$="[${field.replace('[', '][')}"]`);
}

// The tests share one fresh installation (PostgreSQL, empty volumes) and run in order.
test.describe.serial('installation', () => {
  test('OPS_01', async ({ page }) => {
    await expectSetupPage(page);
  });

  test('OPS_02', async ({ page }) => {
    await page.goto('/setup', { timeout: STEP_TIMEOUT });
    for (const field of ['club_name', 'email', 'password[first]', 'password[second]']) {
      await expect(setupField(page, field).first(), field).toBeVisible({ timeout: STEP_TIMEOUT });
    }
    await expect(setupField(page, 'username')).toHaveCount(0, { timeout: STEP_TIMEOUT });

    await runSetup(page);

    const response = await page.goto('/setup', { timeout: STEP_TIMEOUT });
    expect(response?.status()).toBe(404);
  });

  test('AUTH_01', async ({ page }) => {
    await ensureAdmin(page);

    const { email, password } = adminCredentials();
    expect(email).toContain('@');
    await page.goto('/login', { timeout: STEP_TIMEOUT });
    await page.locator('input[name="_username"]').fill(email, { timeout: STEP_TIMEOUT });
    await page.locator('input[name="_password"]').fill(password, { timeout: STEP_TIMEOUT });
    await page.locator('form button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
    await expect(page).toHaveURL(/\/$/, { timeout: STEP_TIMEOUT });
    await expect(page.getByText(CLUB_NAME).filter({ visible: true }).first()).toBeVisible({
      timeout: STEP_TIMEOUT,
    });

    await logout(page);

    await page.goto('/', { timeout: STEP_TIMEOUT });
    await expectLoginPage(page);
  });
});
