import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { expect, type CDPSession, type Locator, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';

/** Deadline of one look at the page inside a repeated check. */
const LOOK_TIMEOUT = 2_000;

/** A key as Chromium's virtual authenticator holds it, private key included, so it can be attached again later. */
export interface KeyCredential {
  credentialId: string;
  isResidentCredential: boolean;
  rpId?: string;
  privateKey: string;
  userHandle?: string;
  signCount: number;
  backupEligibility?: boolean;
  backupState?: boolean;
  userName?: string;
  userDisplayName?: string;
}

/**
 * The file in which the project `hosting_keys` leaves the administrator's key for the project `hosting_keys_update`
 * (e2e/.state/ is ignored by git and removed by e2e/run.sh).
 */
const ADMIN_KEY_FILE = fileURLToPath(new URL('../.state/admin-key.json', import.meta.url));

/** The label of the button that opens the browser's key dialog at the login step and on the update page. */
export const USE_KEY = 'Sicherheitsschlüssel verwenden';

/**
 * One virtual authenticator of Chromium (CDP), attached to the page: it stands for one security key. Only the one the
 * step needs is attached at a time, because with several attached any of them may answer (E157). Its signature
 * counter is never asserted: Chromium counts it on its own.
 */
export class SecurityKey {
  private constructor(
    private readonly session: CDPSession,
    private readonly authenticatorId: string,
  ) {}

  /** Attaches a new authenticator to the page; with a credential it holds that key, else it is empty. */
  static async attach(page: Page, credential?: KeyCredential): Promise<SecurityKey> {
    const session = await page.context().newCDPSession(page);
    await session.send('WebAuthn.enable', { enableUI: false });
    const { authenticatorId } = await session.send('WebAuthn.addVirtualAuthenticator', {
      options: {
        protocol: 'ctap2',
        transport: 'usb',
        hasResidentKey: false,
        hasUserVerification: true,
        isUserVerified: true,
        automaticPresenceSimulation: true,
      },
    });
    const key = new SecurityKey(session, authenticatorId);
    if (credential !== undefined) {
      await session.send('WebAuthn.addCredential', { authenticatorId, credential });
    }
    return key;
  }

  /** The one key this authenticator holds (after a registration through the page). */
  async credential(): Promise<KeyCredential> {
    const { credentials } = await this.session.send('WebAuthn.getCredentials', {
      authenticatorId: this.authenticatorId,
    });
    expect(credentials, 'keys in the virtual authenticator').toHaveLength(1);
    return credentials[0];
  }

  /** Removes the authenticator from the page. */
  async detach(): Promise<void> {
    await this.session.send('WebAuthn.removeVirtualAuthenticator', { authenticatorId: this.authenticatorId });
    await this.session.detach();
  }
}

/** Keeps the administrator's key for the next Playwright project. */
export async function saveAdminKey(credential: KeyCredential): Promise<void> {
  await mkdir(fileURLToPath(new URL('../.state/', import.meta.url)), { recursive: true });
  await writeFile(ADMIN_KEY_FILE, JSON.stringify(credential), { mode: 0o600 });
}

/** The administrator's key the project `hosting_keys` has left. */
export async function savedAdminKey(): Promise<KeyCredential> {
  return JSON.parse(await readFile(ADMIN_KEY_FILE, 'utf8')) as KeyCredential;
}

/** The submit button of the form that holds the locator. */
async function submitFormOf(page: Page, inside: Locator): Promise<void> {
  await page
    .locator('form')
    .filter({ has: inside })
    .locator('button[type="submit"]')
    .first()
    .click({ timeout: STEP_TIMEOUT });
}

/**
 * On the page "Zweiter Faktor" of a logged-in account: adds a key under `name` with the authenticator attached to the
 * page. Asks the password first; for the first factor confirms the recovery codes shown before the key step.
 */
export async function addKey(page: Page, password: string, name: string): Promise<void> {
  await page.goto('/system/second-factor', { timeout: STEP_TIMEOUT });
  await expect(page.getByText('Sicherheitsschlüssel und Passkeys').first()).toBeVisible({ timeout: STEP_TIMEOUT });
  await page
    .getByRole('link', { name: 'Hinzufügen' })
    .or(page.getByRole('button', { name: 'Hinzufügen' }))
    .first()
    .click({ timeout: STEP_TIMEOUT });

  const passwordField = page.locator('input[type="password"]').filter({ visible: true }).first();
  await passwordField.fill(password, { timeout: STEP_TIMEOUT });
  await submitFormOf(page, passwordField);

  const saved = page.getByRole('checkbox', { name: 'Ich habe die Codes gesichert' });
  const nameField = page.getByLabel('Name', { exact: true });
  await expect(saved.or(nameField)).toBeVisible({ timeout: STEP_TIMEOUT });
  if (await saved.isVisible()) {
    await saved.check({ timeout: STEP_TIMEOUT });
    await submitFormOf(page, saved);
  }

  await nameField.fill(name, { timeout: STEP_TIMEOUT });
  // The button runs the browser's dialog, which the virtual authenticator answers, and then sends the form.
  await page
    .locator('form')
    .filter({ has: nameField })
    .getByRole('button')
    .first()
    .click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/system\/second-factor$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByText(name, { exact: true })).toBeVisible({ timeout: STEP_TIMEOUT });
}

/** On the page "Zweiter Faktor": removes the key with this name, the password asked in the confirmation dialog. */
export async function removeKey(page: Page, password: string, name: string): Promise<void> {
  await page.goto('/system/second-factor', { timeout: STEP_TIMEOUT });
  const remove = page.getByRole('button', { name: 'Entfernen', exact: true });
  // The innermost element that holds both the name and a button "Entfernen": the entry of that key.
  const entry = page.locator('*').filter({ hasText: name }).filter({ has: remove }).last();
  await entry.getByRole('button', { name: 'Entfernen', exact: true }).click({ timeout: STEP_TIMEOUT });
  const dialog = page.getByRole('dialog').filter({ visible: true });
  await dialog.locator('input[type="password"]').fill(password, { timeout: STEP_TIMEOUT });
  await dialog.getByRole('button', { name: 'Entfernen', exact: true }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/system\/second-factor$/, { timeout: STEP_TIMEOUT });
  await expect(page.getByText(name, { exact: true })).toHaveCount(0, { timeout: STEP_TIMEOUT });
}

/**
 * Answers the key step with the attached authenticator until `passed` is true. Where the page opens the dialog by
 * itself the step passes without a click; otherwise the button is clicked once it shows.
 */
export async function answerKeyStep(page: Page, passed: () => Promise<boolean>): Promise<void> {
  const button = page.getByRole('button', { name: USE_KEY });
  let clicked = false;
  await expect(async () => {
    if (await passed()) {
      return;
    }
    if (!clicked && (await button.isVisible())) {
      clicked = true;
      await button.click({ timeout: LOOK_TIMEOUT });
    }
    expect(await passed(), 'the key step is passed').toBe(true);
  }).toPass({ timeout: STEP_TIMEOUT });
}

/** Logs in with e-mail address, password and the attached key and expects the dashboard at `/`. */
export async function loginWithKey(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/login', { timeout: STEP_TIMEOUT });
  await page.locator('input[name="_username"]').fill(email, { timeout: STEP_TIMEOUT });
  await page.locator('input[name="_password"]').fill(password, { timeout: STEP_TIMEOUT });
  await page.locator('form button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).not.toHaveURL(/\/login$/, { timeout: STEP_TIMEOUT });
  await answerKeyStep(page, async () => new URL(page.url()).pathname === '/');
  await expect(page).toHaveURL(/\/$/, { timeout: STEP_TIMEOUT });
}
