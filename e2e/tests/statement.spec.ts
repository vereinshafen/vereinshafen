import { expect, test } from '@playwright/test';
import { ensureAdmin, login, STEP_TIMEOUT } from '../support/admin';
import {
  attachReceipt,
  chooseCategory,
  createAccount,
  createArea,
  downloadReceipt,
  enterExpense,
} from '../support/finance';

// An area of its own, so the bookings of the other specs stay out of the statement.
const AREA = 'Regattabüro';
const ACCOUNT = { name: 'Girokonto Regatta', area: AREA, openingBalance: '500,00', openingDate: '01.01.2026' };
const YEAR = '2026';
const CATEGORY = 'Werbung';
const EXPENSE = {
  account: ACCOUNT.name,
  amount: '119,00',
  bookedOn: '12.04.2026',
  counterparty: 'Flaggenwerk Lütt',
  purpose: 'Banner für die Herbstregatta',
};
const RECEIPT = {
  name: 'rechnung-flaggenwerk.pdf',
  content: Buffer.from(
    '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n',
  ),
};

test('EUR_07', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);

  await createArea(page, AREA);
  await createAccount(page, ACCOUNT);
  await enterExpense(page, EXPENSE);
  await chooseCategory(page, CATEGORY);
  await attachReceipt(page, RECEIPT);

  // The page offers every readable area; the statement is opened for this one area only.
  await page.goto('/finance/statement', { timeout: STEP_TIMEOUT });
  const areaId = await page
    .getByRole('checkbox', { name: AREA, exact: true })
    .getAttribute('value', { timeout: STEP_TIMEOUT });
  expect(areaId).toMatch(/^\d+$/);
  await page.goto(`/finance/statement?year=${YEAR}&areas[]=${areaId}`, { timeout: STEP_TIMEOUT });

  const categoryLine = page.getByRole('row').filter({ hasText: CATEGORY });
  const number = categoryLine.getByRole('link', { name: new RegExp(`${EXPENSE.amount}`) });
  await number.click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/finance\/statement\/bookings\?/, { timeout: STEP_TIMEOUT });

  const bookingRows = page.locator('#content tbody tr');
  await expect(bookingRows).toHaveCount(1, { timeout: STEP_TIMEOUT });
  await expect(bookingRows).toContainText(EXPENSE.counterparty, { timeout: STEP_TIMEOUT });
  await expect(bookingRows).toContainText(EXPENSE.amount, { timeout: STEP_TIMEOUT });

  await bookingRows.getByRole('link').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/finance\/bookings\/\d+$/, { timeout: STEP_TIMEOUT });
  await expect(page.locator('#content')).toContainText(EXPENSE.purpose, { timeout: STEP_TIMEOUT });

  const opened = await downloadReceipt(page, RECEIPT.name);
  expect(opened.name).toBe(RECEIPT.name);
  expect(opened.content.equals(RECEIPT.content)).toBe(true);
});
