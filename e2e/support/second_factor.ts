import { createHmac } from 'node:crypto';
import { expect, type Locator, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';
import type { MemberName } from './members';

/** Length of a time step of the authenticator app in seconds. */
const PERIOD = 30;

/** Number of recovery codes in one set. */
export const RECOVERY_CODE_COUNT = 10;

/** The time step of the authenticator app at this moment. */
export function currentStep(): number {
  return Math.floor(Date.now() / 1000 / PERIOD);
}

/** Decodes a Base32 secret (RFC 4648, spaces and padding ignored). */
function base32Decode(secret: string): Buffer {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  const clean = secret.replace(/[\s=]/g, '').toUpperCase();
  const bytes: number[] = [];
  let bits = 0;
  let value = 0;
  for (const char of clean) {
    const index = alphabet.indexOf(char);
    if (index < 0) {
      throw new Error(`not a Base32 character: ${char}`);
    }
    value = (value << 5) | index;
    bits += 5;
    if (bits >= 8) {
      bytes.push((value >>> (bits - 8)) & 0xff);
      bits -= 8;
    }
  }
  return Buffer.from(bytes);
}

/** The six-digit code of the authenticator app (TOTP, SHA1) for a Base32 secret and a time step. */
export function totpCode(secret: string, step: number): string {
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(step));
  const hash = createHmac('sha1', base32Decode(secret)).update(counter).digest();
  const offset = hash[hash.length - 1] & 0x0f;
  const number = (hash.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;
  return number.toString().padStart(6, '0');
}

/** The visible text input of the form on the centred card or the page (code, recovery code). */
function codeField(page: Page): Locator {
  return page
    .locator('form input:not([type="hidden"]):not([type="checkbox"]):not([type="password"])')
    .filter({ visible: true })
    .first();
}

/** Clicks the submit button of the form that holds the locator. */
async function submitFormOf(page: Page, inside: Locator): Promise<void> {
  await page
    .locator('form')
    .filter({ has: inside })
    .locator('button[type="submit"]')
    .first()
    .click({ timeout: STEP_TIMEOUT });
}

/** Reads the recovery codes shown once: four groups of four characters each. */
async function readRecoveryCodes(page: Page): Promise<string[]> {
  let codes: string[] = [];
  await expect(async () => {
    const text = await page.locator('body').innerText({ timeout: STEP_TIMEOUT });
    codes = [...text.matchAll(/(?<![a-z0-9])[a-z2-9]{4}(?:[- ][a-z2-9]{4}){3}(?![a-z0-9])/g)].map((m) => m[0]);
    expect(codes, `recovery codes in: ${text}`).toHaveLength(RECOVERY_CODE_COUNT);
  }).toPass({ timeout: STEP_TIMEOUT });
  return codes;
}

/** Reads the secret shown as text beside the QR code: Base32 in groups of four. */
async function readSecret(page: Page): Promise<string> {
  let secret = '';
  await expect(async () => {
    const text = await page.locator('body').innerText({ timeout: STEP_TIMEOUT });
    const found = /(?<![A-Z2-7])[A-Z2-7]{4}(?: [A-Z2-7]{4}){7,}(?![A-Z2-7])/.exec(text);
    expect(found, `secret in: ${text}`).not.toBeNull();
    secret = (found as RegExpExecArray)[0].replace(/ /g, '');
  }).toPass({ timeout: STEP_TIMEOUT });
  return secret;
}

export interface AppSetUp {
  secret: string;
  /** The time step of the code that finished the set-up; it does not work a second time. */
  usedStep: number;
  recoveryCodes: string[];
}

/**
 * On the page "Zweiter Faktor" of a logged-in account without a factor: sets up the authenticator app
 * with the password, keeps the recovery codes shown first and finishes with the code of the current step.
 */
export async function setUpAuthenticatorApp(page: Page, password: string): Promise<AppSetUp> {
  await page.goto('/system/second-factor', { timeout: STEP_TIMEOUT });
  await expect(page.getByText('Authenticator-App').first()).toBeVisible({ timeout: STEP_TIMEOUT });
  await page
    .getByRole('link', { name: 'Einrichten' })
    .or(page.getByRole('button', { name: 'Einrichten' }))
    .first()
    .click({ timeout: STEP_TIMEOUT });

  const passwordField = page.locator('input[type="password"]').filter({ visible: true }).first();
  await passwordField.fill(password, { timeout: STEP_TIMEOUT });
  await submitFormOf(page, passwordField);

  const saved = page.getByRole('checkbox', { name: 'Ich habe die Codes gesichert' });
  await expect(saved).toBeVisible({ timeout: STEP_TIMEOUT });
  const recoveryCodes = await readRecoveryCodes(page);
  await saved.check({ timeout: STEP_TIMEOUT });
  await submitFormOf(page, saved);

  const secret = await readSecret(page);
  const usedStep = currentStep();
  const field = page.getByLabel('Code', { exact: true });
  await field.fill(totpCode(secret, usedStep), { timeout: STEP_TIMEOUT });
  await submitFormOf(page, field);
  // The set-up ends on the page "Zweiter Faktor", which now offers to remove the app.
  await expect(page).toHaveURL(/\/system\/second-factor$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByRole('button', { name: 'Entfernen' }).first()).toBeVisible({ timeout: STEP_TIMEOUT });
  return { secret, usedStep, recoveryCodes };
}

/** Sends e-mail address and password on the login page and expects the second step asking for the code. */
export async function passwordStep(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/login', { timeout: STEP_TIMEOUT });
  await page.locator('input[name="_username"]').fill(email, { timeout: STEP_TIMEOUT });
  await page.locator('input[name="_password"]').fill(password, { timeout: STEP_TIMEOUT });
  await page.locator('form button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/login\/code$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByLabel('Code', { exact: true })).toBeVisible({ timeout: STEP_TIMEOUT });
}

/** Expects the dashboard greeting the member by name. */
async function expectDashboard(page: Page, name: MemberName): Promise<void> {
  await expect(page).toHaveURL(/\/$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByText(`Moin ${name.firstName} ${name.lastName}`)).toBeVisible({ timeout: STEP_TIMEOUT });
}

/** In the second step: enters a code of the authenticator app and expects the dashboard. */
export async function enterCode(page: Page, code: string, name: MemberName): Promise<void> {
  const field = page.getByLabel('Code', { exact: true });
  await field.fill(code, { timeout: STEP_TIMEOUT });
  await submitFormOf(page, field);
  await expectDashboard(page, name);
}

/** In the second step: follows the link to the recovery code and sends the code. */
async function sendRecoveryCode(page: Page, code: string): Promise<void> {
  await page.getByRole('link', { name: 'Wiederherstellungscode verwenden' }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/login\/recovery$/, { timeout: STEP_TIMEOUT });
  const field = codeField(page);
  await field.fill(code, { timeout: STEP_TIMEOUT });
  // The address stays the same when the code is refused, so only the answer shows that the check is done.
  const answer = page.waitForResponse(
    (response) => response.request().method() === 'POST' && /\/login\/recovery$/.test(response.url()),
    { timeout: STEP_TIMEOUT },
  );
  await submitFormOf(page, field);
  await answer;
}

/** In the second step: logs in with a recovery code and expects the dashboard. */
export async function enterRecoveryCode(page: Page, code: string, name: MemberName): Promise<void> {
  await sendRecoveryCode(page, code);
  await expectDashboard(page, name);
}

/** In the second step: sends a recovery code and expects it refused, the step still asking for a code. */
export async function expectRecoveryCodeRefused(page: Page, code: string, name: MemberName): Promise<void> {
  await sendRecoveryCode(page, code);
  await expect(page).toHaveURL(/\/login\/(recovery|code)$/, { timeout: STEP_TIMEOUT });
  await expect(codeField(page)).toBeVisible({ timeout: STEP_TIMEOUT });
  await expect(page.getByText(`Moin ${name.firstName} ${name.lastName}`)).toHaveCount(0, { timeout: STEP_TIMEOUT });
  // The full session has not started: the dashboard still leads back to the step.
  await page.goto('/', { timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/login\/(code|recovery)$/, { timeout: STEP_TIMEOUT });
}
