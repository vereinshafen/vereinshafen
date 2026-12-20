import { expect, type Locator, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';

/** Deadline for switching a module: the server tries the start with the new set first. */
const SWITCH_TIMEOUT = 30_000;

/** The note MOD_01 adds and MOD_10 finds again in the fresh container. */
export const TEST_NOTE = 'Steg 3 im Frühjahr streichen';

/** The id of the module in e2e/fixtures/modules/, which e2e/run.sh copies into the installation. */
export const TEST_MODULE = 'testnotes';

/** The rule in the test module's own stylesheet (assets/styles.css); nothing else sets it. */
const TEST_MODULE_STYLE = { property: 'scroll-margin-top', value: '7px' };

/** Opens the module list and returns the switch of a module; fails if the module is not listed. */
export async function openModuleSwitch(page: Page, id: string): Promise<Locator> {
  await page.goto('/system/modules', { timeout: STEP_TIMEOUT });
  const toggle = page.locator(`[data-module="${id}"] input[type="checkbox"]`);
  await expect(toggle).toBeVisible({ timeout: STEP_TIMEOUT });
  return toggle;
}

/** Uses the switch on the open module list and waits for the server to switch the module on. */
export async function switchOn(page: Page, id: string, toggle: Locator): Promise<void> {
  const answer = page.waitForResponse(
    (response) =>
      response.request().method() === 'POST' &&
      new URL(response.url()).pathname === `/system/modules/${id}/enable`,
    { timeout: SWITCH_TIMEOUT },
  );
  await Promise.all([answer, toggle.click({ timeout: STEP_TIMEOUT })]);
}

/** The menu entry of the test module. */
export function testModuleMenuEntry(page: Page): Locator {
  return page.locator('#sidebar-menu').getByRole('link', { name: 'Testnotizen' });
}

/** Opens the page of the test module through its menu entry. */
export async function openTestModulePage(page: Page): Promise<void> {
  await testModuleMenuEntry(page).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/testnotes$/, { timeout: STEP_TIMEOUT });
}

/** Expects the stylesheet of the copied test module to be delivered and applied on the open page. */
export async function expectTestModuleStyle(page: Page): Promise<void> {
  await expect(page.locator('.testnotes-list')).toHaveCSS(TEST_MODULE_STYLE.property, TEST_MODULE_STYLE.value, {
    timeout: STEP_TIMEOUT,
  });
}

/** Adds a note with the form on the open page of the test module. */
export async function addNote(page: Page, text: string): Promise<void> {
  await page.locator('[name="text"], [name$="[text]"]').fill(text, { timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Speichern' }).click({ timeout: STEP_TIMEOUT });
}

/** Expects a note in the list on the open page of the test module. */
export async function expectNote(page: Page, text: string): Promise<void> {
  await expect(page.getByRole('row').filter({ hasText: text })).toBeVisible({ timeout: STEP_TIMEOUT });
}
