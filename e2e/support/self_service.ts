import { expect, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';
import type { MemberName } from './members';

/** The label of the switch in its card of the system settings. */
const SWITCH = 'Eigene Daten bearbeiten';

/** Switches "Eigene Daten bearbeiten" on in its card of the system settings and expects it stored. */
export async function switchSelfServiceOn(page: Page): Promise<void> {
  await page.goto('/system/settings', { timeout: STEP_TIMEOUT });
  const toggle = page.getByRole('checkbox', { name: SWITCH });
  await toggle.check({ timeout: STEP_TIMEOUT });
  await page
    .locator('form')
    .filter({ has: toggle })
    .getByRole('button', { name: 'Speichern' })
    .click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/system\/settings$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByRole('checkbox', { name: SWITCH })).toBeChecked({ timeout: STEP_TIMEOUT });
}

/** On the open page of a member: enters the street in the member form, saves and expects to be back on that page. */
export async function setStreet(page: Page, street: string): Promise<void> {
  const memberPage = page.url();
  await page.goto(`${memberPage}/edit`, { timeout: STEP_TIMEOUT });
  await page.locator('[name="street"]').fill(street, { timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Speichern' }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(memberPage, { timeout: STEP_TIMEOUT });
}

/** As the logged-in member: opens "Meine Daten" from the side menu, changes the street, saves and expects it stored. */
export async function changeOwnStreet(page: Page, street: string): Promise<void> {
  await page.locator('#sidebar-menu').getByRole('link', { name: 'Meine Daten' }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/members\/me$/, { timeout: STEP_TIMEOUT });
  await page.locator('[name="street"]').fill(street, { timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Speichern' }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/members\/me$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByText('Deine Angaben wurden gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });
  await expect(page.locator('[name="street"]')).toHaveValue(street, { timeout: STEP_TIMEOUT });
}

/** On the open page of a member: expects one row in the card "Änderungen" that names the author and the field. */
export async function expectChangeEntry(page: Page, author: MemberName, field: string): Promise<void> {
  const card = page.locator('.card').filter({ has: page.getByText('Änderungen', { exact: true }) });
  const rows = card
    .getByRole('row')
    .filter({ hasText: field })
    .filter({ hasText: author.firstName })
    .filter({ hasText: author.lastName });
  await expect(rows).toHaveCount(1, { timeout: STEP_TIMEOUT });
}
