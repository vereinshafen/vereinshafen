import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, login } from '../support/admin';
import { EXAMPLE_NOTE, expectNote, openExamplePage, openModuleSwitch } from '../support/modules';

// Runs after modules.spec.ts, once e2e/run.sh has replaced the container of the application by a fresh one.
test('MOD_10', async ({ page }) => {
  await login(page);

  const toggle = await openModuleSwitch(page, 'example');
  await expect(toggle).toBeChecked({ timeout: STEP_TIMEOUT });

  await openExamplePage(page);
  await expectNote(page, EXAMPLE_NOTE);
});
