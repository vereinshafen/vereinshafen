import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, login } from '../support/admin';
import {
  TEST_MODULE,
  TEST_NOTE,
  expectNote,
  expectTestModuleStyle,
  openModuleSwitch,
  openTestModulePage,
} from '../support/modules';

// Runs after modules.spec.ts, once e2e/run.sh has replaced the container of the application by a fresh one
// of the same image. The copied folder lies in the data volume; nobody copies it or switches it on again.
test('MOD_10', async ({ page }) => {
  await login(page);

  const toggle = await openModuleSwitch(page, TEST_MODULE);
  await expect(toggle).toBeChecked({ timeout: STEP_TIMEOUT });

  await openTestModulePage(page);
  await expectNote(page, TEST_NOTE);
  await expectTestModuleStyle(page);
});
