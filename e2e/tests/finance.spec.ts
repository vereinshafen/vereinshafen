import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin, login } from '../support/admin';
import {
  attachReceipt,
  createAccount,
  createArea,
  downloadReceipt,
  enterExpense,
  expectParts,
  splitInTwo,
} from '../support/finance';

const ACCOUNT = { name: 'Girokonto Hafenfest', area: 'Hafenfest', openingBalance: '1.250,00', openingDate: '01.01.2026' };
const OTHER_AREA = 'Bootshalle';
const EXPENSE = {
  account: ACCOUNT.name,
  amount: '238,00',
  bookedOn: '05.03.2026',
  counterparty: 'Druckerei Blattwerk',
  purpose: 'Plakate und Briefpapier',
};
const PARTS = [
  { area: OTHER_AREA, amount: '178,00' },
  { area: ACCOUNT.area, amount: '60,00' },
] as const;
const RECEIPT = {
  name: 'rechnung-blattwerk.pdf',
  content: Buffer.from(
    '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n',
  ),
};

test('FIN_15', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);

  await createArea(page, ACCOUNT.area);
  await createArea(page, OTHER_AREA);
  await createAccount(page, ACCOUNT);
  await enterExpense(page, EXPENSE);

  await splitInTwo(page, ...PARTS);
  await expectParts(page, [...PARTS]);

  await attachReceipt(page, RECEIPT);
  const downloaded = await downloadReceipt(page, RECEIPT.name);
  expect(downloaded.name).toBe(RECEIPT.name);
  expect(downloaded.content.equals(RECEIPT.content)).toBe(true);
});

const BULK_AREA = 'Stegfest';
const BULK_ACCOUNT = { name: 'Kasse Stegfest', area: BULK_AREA, openingBalance: '0,00', openingDate: '01.01.2026', kind: 'cash' } as const;
const BULK_MARK = 'Sammelaenderung';
const BULK_EXPENSES = ['Bojen', 'Leinen'].map((item, index) => ({
  account: BULK_ACCOUNT.name,
  amount: `${12 + index},00`,
  bookedOn: '10.03.2026',
  counterparty: 'Hafenbedarf Nord',
  purpose: `${BULK_MARK} ${item}`,
}));

test('FIN_23', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);

  await createArea(page, BULK_AREA);
  await createAccount(page, BULK_ACCOUNT);
  for (const expense of BULK_EXPENSES) {
    await enterExpense(page, expense);
  }

  // Searching for the purposes keeps bookings of other tests out of the list.
  await page.goto(`/finance?${new URLSearchParams({ q: BULK_MARK, 'filters[hint]': 'no_category' })}`, {
    timeout: STEP_TIMEOUT,
  });
  const rows = page.locator('[data-list-row]');
  await expect(rows).toHaveCount(BULK_EXPENSES.length, { timeout: STEP_TIMEOUT });
  const bar = page.locator('form[data-bulk-bar]');
  for (const [index, expense] of BULK_EXPENSES.entries()) {
    await rows.filter({ hasText: expense.purpose }).locator('input[name="ids[]"]').check({ timeout: STEP_TIMEOUT });
    await expect(bar).toContainText(`${index + 1} ausgewählt`, { timeout: STEP_TIMEOUT });
  }

  await bar.getByLabel('Kategorie').selectOption({ label: 'Werbung' }, { timeout: STEP_TIMEOUT });
  await bar.getByRole('button', { name: 'Übernehmen', exact: true }).click({ timeout: STEP_TIMEOUT });

  await expect(page.getByText(`${BULK_EXPENSES.length} Buchungen geändert.`)).toBeVisible({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/hint/, { timeout: STEP_TIMEOUT });
  await expect(rows).toHaveCount(0, { timeout: STEP_TIMEOUT });
});
