import { expect, type APIRequestContext, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';
import { receivedMail } from './mail';
import type { MemberName } from './members';

/** Deadline for the delivery of a mail: it leaves with the run of the service `cron` at every full minute. */
const DELIVERY_TIMEOUT = 90_000;

/** Creates a role that holds only the right "Darf sich anmelden"; expects to land on the role list. */
export async function createLoginRole(page: Page, name: string): Promise<void> {
  await page.goto('/system/roles/new', { timeout: STEP_TIMEOUT });
  await page.locator('[name="name"]').fill(name, { timeout: STEP_TIMEOUT });
  await page.getByRole('checkbox', { name: 'Darf sich anmelden' }).check({ timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Speichern' }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/system\/roles$/, { timeout: STEP_TIMEOUT });
}

/** Switches "Mitglieder-Anmeldung" on in its card of the system settings and expects it stored. */
export async function switchMemberLoginOn(page: Page): Promise<void> {
  await page.goto('/system/settings', { timeout: STEP_TIMEOUT });
  const toggle = page.getByRole('checkbox', { name: 'Mitglieder-Anmeldung' });
  await toggle.check({ timeout: STEP_TIMEOUT });
  await page
    .locator('form')
    .filter({ has: toggle })
    .getByRole('button', { name: 'Speichern' })
    .click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/system\/settings$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByRole('checkbox', { name: 'Mitglieder-Anmeldung' })).toBeChecked({ timeout: STEP_TIMEOUT });
}

/** On the open page of a member: grants the role everywhere in the card "Rollen" and expects the grant listed. */
export async function grantRole(page: Page, role: string): Promise<void> {
  const memberPage = page.url();
  const grantForm = page.locator('form').filter({ has: page.locator('select option', { hasText: role }) });
  await grantForm.locator('select').first().selectOption({ label: role }, { timeout: STEP_TIMEOUT });
  await grantForm.locator('button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(memberPage, { timeout: STEP_TIMEOUT });
  // A member without grants has no button to revoke one.
  await expect(page.getByRole('button', { name: 'Entziehen' })).toHaveCount(1, { timeout: STEP_TIMEOUT });
}

/** On the open page of a member: sends the invitation and expects to stay on that page with its confirmation. */
export async function sendInvitation(page: Page): Promise<void> {
  const memberPage = page.url();
  await page.getByRole('button', { name: 'Einladung senden' }).click({ timeout: STEP_TIMEOUT });
  // The redirect leads back to the same address, so only the message shows that the new page has arrived.
  await expect(page.getByText('Die Einladung ist unterwegs.')).toBeVisible({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(memberPage, { timeout: STEP_TIMEOUT });
}

/** Waits until the invitation reaches the member in the test mail server; returns the path of its link. */
export async function invitationPath(request: APIRequestContext, email: string): Promise<string> {
  let text = '';
  // Every attempt waits for one step only; the attempts together wait for the next background run.
  await expect(async () => {
    text = (await receivedMail(request, email)).Text;
  }).toPass({ timeout: DELIVERY_TIMEOUT });
  // The link is built from APP_URL, which need not be the address the tests reach the installation by.
  const link = /https?:\/\/[^\s/]+(\/login\/invitation\/[A-Za-z0-9_-]+)/.exec(text);
  expect(link, `invitation link in: ${text}`).not.toBeNull();
  return (link as RegExpExecArray)[1];
}

/** Opens the link of the invitation, enters the new password twice and expects the login page. */
export async function setPasswordFromInvitation(page: Page, path: string, password: string): Promise<void> {
  await page.goto(path, { timeout: STEP_TIMEOUT });
  const fields = page.locator('input[type="password"]');
  await expect(fields).toHaveCount(2, { timeout: STEP_TIMEOUT });
  await fields.nth(0).fill(password, { timeout: STEP_TIMEOUT });
  await fields.nth(1).fill(password, { timeout: STEP_TIMEOUT });
  await page.locator('form button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/login(\?.*)?$/, { timeout: STEP_TIMEOUT });
}

/** Logs a member in with e-mail address and password and expects the dashboard greeting by name. */
export async function loginAsMember(page: Page, email: string, password: string, name: MemberName): Promise<void> {
  await page.goto('/login', { timeout: STEP_TIMEOUT });
  await page.locator('input[name="_username"]').fill(email, { timeout: STEP_TIMEOUT });
  await page.locator('input[name="_password"]').fill(password, { timeout: STEP_TIMEOUT });
  await page.locator('form button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByText(`Moin ${name.firstName} ${name.lastName}`)).toBeVisible({ timeout: STEP_TIMEOUT });
}
