import { fileURLToPath } from 'node:url';
import { expect, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';

/** A synthetic export in e2e/fixtures/import/. */
export interface ExportFile {
  name: string;
  path: string;
}

/** The counts the preview of an import shows. */
export interface PreviewCounts {
  new: number;
  known: number;
  unreadable: number;
}

/** Returns a file of e2e/fixtures/import/. */
export function exportFile(name: string): ExportFile {
  return { name, path: fileURLToPath(new URL(`../fixtures/import/${name}`, import.meta.url)) };
}

/** Uploads an export for an account on the import form and expects to land on its preview. */
export async function uploadExport(page: Page, account: string, file: ExportFile): Promise<void> {
  await page.goto('/finance/import', { timeout: STEP_TIMEOUT });
  const form = page.locator('form').filter({ has: page.locator('input[type="file"]') });
  await form.locator('select[name="account"]').selectOption({ label: account }, { timeout: STEP_TIMEOUT });
  await form.locator('input[type="file"]').setInputFiles(file.path, { timeout: STEP_TIMEOUT });
  await form.locator('button[type="submit"]').click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/finance\/import\/[0-9a-f]{32}$/, { timeout: STEP_TIMEOUT });
  await expect(page.locator('#content')).toContainText(file.name, { timeout: STEP_TIMEOUT });
}

/** Expects the preview on the open page to show these counts (elements marked `data-import-count`). */
export async function expectPreviewCounts(page: Page, counts: PreviewCounts): Promise<void> {
  for (const [kind, count] of Object.entries(counts)) {
    await expect(page.locator(`[data-import-count="${kind}"]`)).toHaveText(String(count), {
      timeout: STEP_TIMEOUT,
    });
  }
}

/** Imports the previewed bookings and expects the bookings of the account with the number imported. */
export async function commitImport(page: Page, imported: number): Promise<void> {
  await page.getByRole('button', { name: 'Importieren', exact: true }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/finance\/bookings(\?.*)?$/, { timeout: STEP_TIMEOUT });
  await expect(page.locator('#content')).toContainText(`${imported} Buchungen importiert`, {
    timeout: STEP_TIMEOUT,
  });
}

/** Discards the previewed upload and expects the bookings. */
export async function discardImport(page: Page): Promise<void> {
  await page.getByRole('button', { name: 'Abbrechen', exact: true }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/finance\/bookings(\?.*)?$/, { timeout: STEP_TIMEOUT });
}

/** Expects these other parties in the list of bookings on the open page. */
export async function expectBookingsListed(page: Page, counterparties: string[]): Promise<void> {
  for (const counterparty of counterparties) {
    await expect(page.locator('#content')).toContainText(counterparty, { timeout: STEP_TIMEOUT });
  }
}
