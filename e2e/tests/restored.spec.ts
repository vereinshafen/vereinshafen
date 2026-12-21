import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, login } from '../support/admin';
import { downloadReceipt } from '../support/finance';
import { memberRow } from '../support/members';
import {
  TEST_MODULE,
  TEST_NOTE,
  expectNote,
  expectTestModuleStyle,
  openModuleSwitch,
  openTestModulePage,
} from '../support/modules';

// What the specs of the project `postgresql` left behind (members.spec.ts, mass_mail.spec.ts, statement.spec.ts,
// modules.spec.ts). Playwright refuses to import one spec from another, so their values are repeated here.
const MEMBERS = [
  { firstName: 'Svea', lastName: 'Ankerberg' },
  { firstName: 'Hauke', lastName: 'Fockmast' },
  { firstName: 'Charlotte', lastName: 'Kielholz' },
  { firstName: 'Enno', lastName: 'Tidemann' },
  { firstName: 'Gesa', lastName: 'Priel' },
];
const AREA = 'Regattabüro';
const YEAR = '2026';
const CATEGORY = 'Werbung';
const EXPENSE = { amount: '119,00', purpose: 'Banner für die Herbstregatta' };
const RECEIPT = {
  name: 'rechnung-flaggenwerk.pdf',
  content: Buffer.from(
    '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n',
  ),
};

// Runs in a fresh installation into which e2e/run.sh has restored, with vereinshafen:backup:restore, the archive
// vereinshafen:backup:create wrote in the installation of the project `postgresql` after its specs.
test('OPS_06', async ({ page }) => {
  // The administrator is the one of the archive; nobody was set up in this installation.
  await login(page);

  await page.goto('/members', { timeout: STEP_TIMEOUT });
  for (const member of MEMBERS) {
    await expect(memberRow(page, member)).toBeVisible({ timeout: STEP_TIMEOUT });
  }

  // The booking of EUR_07, reached through the statement of its own area.
  await page.goto('/finance/statement', { timeout: STEP_TIMEOUT });
  const areaId = await page
    .getByRole('checkbox', { name: AREA, exact: true })
    .getAttribute('value', { timeout: STEP_TIMEOUT });
  expect(areaId).toMatch(/^\d+$/);
  await page.goto(`/finance/statement?year=${YEAR}&areas[]=${areaId}`, { timeout: STEP_TIMEOUT });
  await page
    .getByRole('row')
    .filter({ hasText: CATEGORY })
    .getByRole('link', { name: new RegExp(EXPENSE.amount) })
    .click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/finance\/statement\/bookings\?/, { timeout: STEP_TIMEOUT });
  const bookingRows = page.locator('#content tbody tr');
  await expect(bookingRows).toHaveCount(1, { timeout: STEP_TIMEOUT });
  await bookingRows.getByRole('link').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/finance\/bookings\/\d+$/, { timeout: STEP_TIMEOUT });
  await expect(page.locator('#content')).toContainText(EXPENSE.purpose, { timeout: STEP_TIMEOUT });
  const opened = await downloadReceipt(page, RECEIPT.name);
  expect(opened.name).toBe(RECEIPT.name);
  expect(opened.content.equals(RECEIPT.content)).toBe(true);

  // The copied test module came with the archive and is on.
  const toggle = await openModuleSwitch(page, TEST_MODULE);
  await expect(toggle).toBeChecked({ timeout: STEP_TIMEOUT });
  await openTestModulePage(page);
  await expectNote(page, TEST_NOTE);
  await expectTestModuleStyle(page);
});
