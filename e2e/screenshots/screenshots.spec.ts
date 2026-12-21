import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, login, runSetup } from '../support/admin';
import { commitImport, exportFile, uploadExport } from '../support/import';
import { createAccount, createArea } from '../support/finance';
import { createMember, expectMembersMenuEntry } from '../support/members';
import { addNote, openModuleSwitch, switchOn } from '../support/modules';

const OUT = 'screenshots-out';
const EXAMPLE = 'example';
const AREA = 'Jugendgruppe';
const BANK = { name: 'Girokonto Jugend', area: AREA, openingBalance: '1.000,00', openingDate: '01.01.2026' };

// Fictitious members.
const MEMBERS = [
  { firstName: 'Svea', lastName: 'Ankerberg', nickname: 'Svea', email: 'svea@example.org' },
  { firstName: 'Hauke', lastName: 'Fockmast', email: 'hauke@example.org' },
  { firstName: 'Mara', lastName: 'Leinenfels', email: 'mara@example.org' },
  { firstName: 'Jörn', lastName: 'Wattenmeer', email: 'joern@example.org' },
  { firstName: 'Lina', lastName: 'Kielwasser', email: 'lina@example.org' },
];

test('screenshots', async ({ page }) => {
  await runSetup(page);
  await login(page);
  await expectMembersMenuEntry(page);

  for (const member of MEMBERS) {
    await createMember(page, member);
  }

  await createArea(page, AREA);
  await createAccount(page, BANK);
  await uploadExport(page, BANK.name, exportFile('umsaetze-camt052.zip'));
  await commitImport(page, 5);

  const toggle = await openModuleSwitch(page, EXAMPLE);
  await switchOn(page, EXAMPLE, toggle);
  await page.locator('#sidebar-menu').getByRole('link', { name: 'Beispielnotizen' }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/example$/, { timeout: STEP_TIMEOUT });
  await addNote(page, 'Steg 3 im Frühjahr streichen');
  await expect(page.getByRole('row').filter({ hasText: 'Steg 3' })).toBeVisible({ timeout: STEP_TIMEOUT });
  await page.screenshot({ path: `${OUT}/example.png` });

  await page.goto('/members', { timeout: STEP_TIMEOUT });
  await expect(page.getByRole('row').filter({ hasText: 'Ankerberg, Svea' })).toBeVisible({ timeout: STEP_TIMEOUT });
  await page.screenshot({ path: `${OUT}/members.png` });

  await page.goto('/finance', { timeout: STEP_TIMEOUT });
  await expect(page.locator('#content')).toContainText('Erika Musterfrau', { timeout: STEP_TIMEOUT });
  await page.screenshot({ path: `${OUT}/bookings.png` });

  await page.goto('/', { timeout: STEP_TIMEOUT });
  await expect(page.locator('#content')).toContainText('Notiz', { timeout: STEP_TIMEOUT });
  await page.screenshot({ path: `${OUT}/dashboard.png` });
});
