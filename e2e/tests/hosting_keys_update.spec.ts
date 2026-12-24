import { expect, test } from '@playwright/test';
import { CLUB_NAME, STEP_TIMEOUT, adminCredentials } from '../support/admin';
import { STEP_PROGRESS, loginOnUpdatePage, waitForUpdateRun } from '../support/hosting';
import { SecurityKey, USE_KEY, answerKeyStep, loginWithKey, savedAdminKey } from '../support/security_key';

/** Deadline of one look at the page inside a repeated check. */
const LOOK_TIMEOUT = 2_000;

// Playwright project hosting_keys_update. Runs on the installation the project hosting_keys has left, with the
// administrator's key, after e2e/run.sh has written an older version into its installed.json.
test('IAM_23', async ({ page }) => {
  const answer = await page.goto('/', { timeout: STEP_TIMEOUT });
  expect(answer?.status(), 'status of the notice').toBe(503);

  const key = await SecurityKey.attach(page, await savedAdminKey());

  // The page that answers the password (after any redirect) asks for the key and has not started the update.
  const afterPassword = page.waitForResponse(
    (response) =>
      response.request().resourceType() === 'document' && (response.status() < 300 || response.status() >= 400),
    { timeout: STEP_TIMEOUT },
  );
  await loginOnUpdatePage(page);
  const keyPage = await (await afterPassword).text();
  expect(keyPage, 'the update page asks for the key').toContain(USE_KEY);
  expect(keyPage, 'the update has not started before the key').not.toMatch(STEP_PROGRESS);

  await answerKeyStep(page, async () => {
    const text = await page.locator('body').innerText({ timeout: LOOK_TIMEOUT });
    return STEP_PROGRESS.test(text) || /\/login$/.test(new URL(page.url()).pathname);
  });
  const steps = await waitForUpdateRun(page);
  expect(steps, 'steps the update page showed').toBeGreaterThan(0);

  const { email, password } = adminCredentials();
  await loginWithKey(page, email, password);
  await expect(page.getByText(CLUB_NAME).filter({ visible: true }).first()).toBeVisible({ timeout: STEP_TIMEOUT });
  await key.detach();
});
