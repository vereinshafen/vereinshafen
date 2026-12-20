import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin, login } from '../support/admin';
import {
  EXAMPLE_NOTE,
  addNote,
  exampleMenuEntry,
  expectExampleStyle,
  expectNote,
  openExamplePage,
  openModuleSwitch,
  switchOn,
} from '../support/modules';

// e2e/run.sh has copied the folder of the example module into the modules directory of the running container;
// nothing else has happened since, so opening the module page has to find it.
test('MOD_01', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);

  const toggle = await openModuleSwitch(page, 'example');
  await expect(toggle).not.toBeChecked({ timeout: STEP_TIMEOUT });
  await expect(exampleMenuEntry(page)).toHaveCount(0, { timeout: STEP_TIMEOUT });

  await switchOn(page, 'example', toggle);
  await openExamplePage(page);
  await expectExampleStyle(page);

  await addNote(page, EXAMPLE_NOTE);
  await expectNote(page, EXAMPLE_NOTE);
});
