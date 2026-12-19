import { test } from '@playwright/test';
import { expectSetupPage, login, logout, runSetup } from '../support/admin';

// Runs against a fresh installation started with compose.mariadb.yaml.
test.describe('mariadb', () => {
  test('OPS_08', async ({ page }) => {
    await expectSetupPage(page);
    await runSetup(page);
    await login(page);
    await logout(page);
  });
});
