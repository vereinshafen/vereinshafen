import { expect, test } from '@playwright/test';
import { ensureAdmin, login } from '../support/admin';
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
