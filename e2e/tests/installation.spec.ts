import { expect, test } from '@playwright/test';
import {
  CLUB_NAME,
  STEP_TIMEOUT,
  ensureAdmin,
  expectLoginPage,
  expectSetupPage,
  login,
  logout,
  runSetup,
} from '../support/admin';

// The tests share one fresh installation (PostgreSQL, empty volumes) and run in order.
test.describe.serial('installation', () => {
  test('OPS_01', async ({ page }) => {
    await expectSetupPage(page);
  });

  test('OPS_02', async ({ page }) => {
    await runSetup(page);

    const response = await page.goto('/setup', { timeout: STEP_TIMEOUT });
    expect(response?.status()).toBe(404);
  });

  test('AUTH_01', async ({ page }) => {
    await ensureAdmin(page);

    await login(page);
    await expect(page.getByText(CLUB_NAME).filter({ visible: true }).first()).toBeVisible({
      timeout: STEP_TIMEOUT,
    });

    await logout(page);

    await page.goto('/', { timeout: STEP_TIMEOUT });
    await expectLoginPage(page);
  });
});
