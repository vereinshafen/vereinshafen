import { expect, test, type Page } from '@playwright/test';
import { CLUB_NAME, STEP_TIMEOUT, adminCredentials, ensureAdmin, login, logout } from '../support/admin';
import { SecurityKey, addKey, loginWithKey, removeKey, type KeyCredential } from '../support/security_key';

const FIRST_KEY = 'Schlüssel Bootshaus';
const SECOND_KEY = 'Schlüssel Steg';

/** Logs the administrator in with this key alone, attached for this login only; expects the dashboard. */
async function loginWithOnly(page: Page, credential: KeyCredential): Promise<void> {
  const { email, password } = adminCredentials();
  const key = await SecurityKey.attach(page, credential);
  await loginWithKey(page, email, password);
  await expect(page.getByText(CLUB_NAME).filter({ visible: true }).first()).toBeVisible({ timeout: STEP_TIMEOUT });
  await key.detach();
}

// Playwright project keys: a fresh installation reached over HTTPS (e2e/compose.https.yaml), Chromium with its own
// virtual authenticator (CDP), one authenticator per key.
test('IAM_22', async ({ page }) => {
  const { password } = adminCredentials();
  await ensureAdmin(page);
  await login(page);

  const first = await SecurityKey.attach(page);
  await addKey(page, password, FIRST_KEY);
  const firstCredential = await first.credential();
  await first.detach();

  const second = await SecurityKey.attach(page);
  await addKey(page, password, SECOND_KEY);
  const secondCredential = await second.credential();
  await second.detach();
  await expect(page.getByText(FIRST_KEY, { exact: true })).toBeVisible({ timeout: STEP_TIMEOUT });
  await logout(page);

  await loginWithOnly(page, firstCredential);
  await logout(page);
  await loginWithOnly(page, secondCredential);

  await removeKey(page, password, FIRST_KEY);
  await expect(page.getByText(SECOND_KEY, { exact: true })).toBeVisible({ timeout: STEP_TIMEOUT });
  await logout(page);
  await loginWithOnly(page, secondCredential);
});
