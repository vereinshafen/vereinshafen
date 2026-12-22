import { readFile } from 'node:fs/promises';
import { expect, type Locator, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';

/** Deadline of one attempt to change the split form; the sum follows 300 ms after the last key. */
const SPLIT_ATTEMPT_TIMEOUT = 4_000;

/** What a test enters for a new account; the area by its name. */
export interface NewAccount {
  name: string;
  area: string;
  openingBalance: string;
  openingDate: string;
  /** The kind of account, `bank` when left out. */
  kind?: 'bank' | 'paypal' | 'cash';
}

/** What a test enters for a new expense; the account by its name. */
export interface NewExpense {
  account: string;
  amount: string;
  bookedOn: string;
  counterparty: string;
  purpose: string;
}

/** A part of a booking; the area by its name, the amount as the page shows it without the currency. */
export interface Part {
  area: string;
  amount: string;
}

export interface ReceiptFile {
  name: string;
  content: Buffer;
}

/** Creates an area. */
export async function createArea(page: Page, name: string): Promise<void> {
  await page.goto('/system/areas/new', { timeout: STEP_TIMEOUT });
  await page.locator('[name="name"]').fill(name, { timeout: STEP_TIMEOUT });
  await save(page);
  await expect(page).toHaveURL(/\/system\/areas$/, { timeout: STEP_TIMEOUT });
}

/** Creates a bank account and expects it in the list of accounts. */
export async function createAccount(page: Page, account: NewAccount): Promise<void> {
  await page.goto('/finance/accounts/new', { timeout: STEP_TIMEOUT });
  await page.locator('[name="name"]').fill(account.name, { timeout: STEP_TIMEOUT });
  await page.locator('select[name="kind"]').selectOption(account.kind ?? 'bank', { timeout: STEP_TIMEOUT });
  await page.locator('select[name="area"]').selectOption({ label: account.area }, { timeout: STEP_TIMEOUT });
  await page.locator('[name="opening_balance"]').fill(account.openingBalance, { timeout: STEP_TIMEOUT });
  await page.locator('[name="opening_date"]').fill(account.openingDate, { timeout: STEP_TIMEOUT });
  // The calendar opens with the focus and would cover the button; leaving the field closes it.
  await page.locator('[name="opening_date"]').press('Tab', { timeout: STEP_TIMEOUT });
  await save(page);
  await expect(page).toHaveURL(/\/finance\/accounts$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByRole('row').filter({ hasText: account.name })).toContainText(account.area, {
    timeout: STEP_TIMEOUT,
  });
}

/** Enters an expense, which is what the form presets, and expects to land on the page of the booking. */
export async function enterExpense(page: Page, expense: NewExpense): Promise<void> {
  await page.goto('/finance/bookings/new', { timeout: STEP_TIMEOUT });
  await page.locator('select[name="account"]').selectOption({ label: expense.account }, { timeout: STEP_TIMEOUT });
  await page.locator('[name="amount"]').fill(expense.amount, { timeout: STEP_TIMEOUT });
  await page.locator('[name="booked_on"]').fill(expense.bookedOn, { timeout: STEP_TIMEOUT });
  await page.locator('[name="counterparty"]').fill(expense.counterparty, { timeout: STEP_TIMEOUT });
  await page.locator('[name="purpose"]').fill(expense.purpose, { timeout: STEP_TIMEOUT });
  await save(page);
  await expect(page).toHaveURL(/\/finance\/bookings\/\d+$/, { timeout: STEP_TIMEOUT });
  for (const text of [expense.counterparty, expense.purpose, `${expense.amount} €`]) {
    await expect(page.locator('#content')).toContainText(text, { timeout: STEP_TIMEOUT });
  }
}

/**
 * Splits the booking on the open page into two parts. The amount of the second part is not typed:
 * the form has to offer the rest.
 */
export async function splitInTwo(page: Page, first: Part, second: Part): Promise<void> {
  // An amount typed before the script of the form is ready has no effect, so it is typed again.
  await expect(async () => {
    await partField(page, 0, 'amount').fill(first.amount, { timeout: SPLIT_ATTEMPT_TIMEOUT });
    await expect(page.locator('#content')).toContainText(`Noch nicht verteilt: ${second.amount} €`, {
      timeout: SPLIT_ATTEMPT_TIMEOUT,
    });
  }).toPass({ timeout: STEP_TIMEOUT });

  await page.getByRole('button', { name: 'Teil hinzufügen', exact: true }).click({ timeout: STEP_TIMEOUT });
  await expect(partField(page, 1, 'amount')).toHaveValue(startingWith(second.amount), { timeout: STEP_TIMEOUT });
  await partField(page, 0, 'area').selectOption({ label: first.area }, { timeout: STEP_TIMEOUT });
  await partField(page, 1, 'area').selectOption({ label: second.area }, { timeout: STEP_TIMEOUT });
  await save(page);
  await expect(page.getByText('Die Aufteilung wurde gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });
}

/** Expects the booking on the open page to have exactly these parts. */
export async function expectParts(page: Page, parts: Part[]): Promise<void> {
  await expect(page.locator('[name^="booking[parts]"][name$="[amount]"]')).toHaveCount(parts.length, {
    timeout: STEP_TIMEOUT,
  });
  for (const [index, part] of parts.entries()) {
    await expect(partField(page, index, 'amount')).toHaveValue(startingWith(part.amount), { timeout: STEP_TIMEOUT });
    await expect(partField(page, index, 'area').locator('option:checked')).toHaveText(part.area, {
      timeout: STEP_TIMEOUT,
    });
  }
}

/** Gives the single part of the booking on the open page a category, chosen by its name. */
export async function chooseCategory(page: Page, category: string): Promise<void> {
  await page
    .locator('select[name="booking[parts][0][category]"]')
    .selectOption({ label: category }, { timeout: STEP_TIMEOUT });
  await save(page);
  await expect(page.getByText('Die Aufteilung wurde gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });
}

/** Attaches a PDF to the booking on the open page and expects it among the receipts. */
export async function attachReceipt(page: Page, file: ReceiptFile): Promise<void> {
  await page
    .locator('input[type="file"][name="file"]')
    .setInputFiles(
      { name: file.name, mimeType: 'application/pdf', buffer: file.content },
      { timeout: STEP_TIMEOUT },
    );
  await page.getByRole('button', { name: 'Anhängen', exact: true }).click({ timeout: STEP_TIMEOUT });
  await expect(receiptRow(page, file.name)).toHaveCount(1, { timeout: STEP_TIMEOUT });
}

/** Opens a receipt of the booking on the open page and returns the file the browser has downloaded. */
export async function downloadReceipt(page: Page, name: string): Promise<ReceiptFile> {
  const started = page.waitForEvent('download', { timeout: STEP_TIMEOUT });
  const [download] = await Promise.all([
    started,
    receiptRow(page, name).getByRole('link', { name: 'Öffnen', exact: true }).click({ timeout: STEP_TIMEOUT }),
  ]);

  // Waiting for the end of a download has no deadline of its own.
  let content = Buffer.alloc(0);
  await expect(async () => {
    content = await readFile(await download.path());
  }).toPass({ timeout: STEP_TIMEOUT });
  return { name: download.suggestedFilename(), content };
}

async function save(page: Page): Promise<void> {
  await page
    .locator('form:not([action$="/no-receipt"])')
    .getByRole('button', { name: 'Speichern', exact: true })
    .click({ timeout: STEP_TIMEOUT });
}

function partField(page: Page, index: number, field: 'area' | 'amount'): Locator {
  return page.locator(`[name="booking[parts][${index}][${field}]"]`);
}

function receiptRow(page: Page, name: string): Locator {
  return page.locator('[data-receipt]').filter({ hasText: name });
}

/** A field with an amount shows the currency behind it. */
function startingWith(amount: string): RegExp {
  return new RegExp(`^${amount.replaceAll('.', '\\.')}(?!\\d)`);
}
