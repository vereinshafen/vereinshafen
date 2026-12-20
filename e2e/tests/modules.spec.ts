import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin, login } from '../support/admin';
import {
  TEST_MODULE,
  TEST_NOTE,
  addNote,
  expectNote,
  expectTestModuleStyle,
  openModuleSwitch,
  openTestModulePage,
  switchOn,
  testModuleMenuEntry,
} from '../support/modules';

// e2e/run.sh has copied the folder of the test module into the modules directory of the running container;
// nothing else has happened since, so opening the module page has to find it.
test('MOD_01', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);

  const toggle = await openModuleSwitch(page, TEST_MODULE);
  await expect(toggle).not.toBeChecked({ timeout: STEP_TIMEOUT });
  await expect(testModuleMenuEntry(page)).toHaveCount(0, { timeout: STEP_TIMEOUT });

  await switchOn(page, TEST_MODULE, toggle);
  await openTestModulePage(page);
  await expectTestModuleStyle(page);

  await addNote(page, TEST_NOTE);
  await expectNote(page, TEST_NOTE);
});
