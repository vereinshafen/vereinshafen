import { expect, test } from '@playwright/test';
import { CLUB_NAME, STEP_TIMEOUT, login } from '../support/admin';
import { HOSTING_MEMBER, STEP_PROGRESS, loginOnUpdatePage, waitForUpdateRun } from '../support/hosting';
import { memberRow } from '../support/members';

// The update page answers every address alike, whatever the token, so a made-up one stands for the hoster's entry:
// the real token cannot be read while the update is pending.
const BACKGROUND_ADDRESS = `/cron/${'0'.repeat(64)}`;

// Playwright project hosting_update. Runs on the installation the project `hosting` has left (HOST_06 created the member), after e2e/run.sh has
// written an older version into its installed.json: the files on the web space are newer than the installed version.
test('HOST_04', async ({ page, request }) => {
  // A visitor: any page and the background work address give only the notice, and no step runs.
  // The dashboard: the login after the update leads back to the requested address, which login() expects to be `/`.
  const answer = await page.goto('/', { timeout: STEP_TIMEOUT });
  expect(answer?.status(), 'status of the notice').toBe(503);
  await expect(page).toHaveURL(/\/$/, { timeout: STEP_TIMEOUT });
  await expect(page.locator('body')).not.toContainText(STEP_PROGRESS, { timeout: STEP_TIMEOUT });

  const background = await request.get(BACKGROUND_ADDRESS, { timeout: STEP_TIMEOUT });
  expect(background.status(), `status of ${BACKGROUND_ADDRESS}`).toBe(503);
  const body = await background.text();
  expect(body.trim()).not.toBe('ok');
  expect(body).not.toMatch(STEP_PROGRESS);

  // The administrator logs in on the update page; the update runs to its end.
  await loginOnUpdatePage(page);
  const steps = await waitForUpdateRun(page);
  expect(steps, 'steps the update page showed').toBeGreaterThan(0);

  await login(page);
  await expect(page.getByText(CLUB_NAME).filter({ visible: true }).first()).toBeVisible({ timeout: STEP_TIMEOUT });
  await page.goto('/members', { timeout: STEP_TIMEOUT });
  await expect(memberRow(page, HOSTING_MEMBER)).toBeVisible({ timeout: STEP_TIMEOUT });
});
