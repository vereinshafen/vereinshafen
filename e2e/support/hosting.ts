import { request as httpRequest } from 'node:http';
import { expect, type Page } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin } from './admin';

/** Deadline of one look at the page inside a repeated check. */
const LOOK_TIMEOUT = 2_000;

/** Most requests the schema run may take before it has to reach the administrator form. */
const MAX_SCHEMA_REQUESTS = 40;

/** What the installer form asks for. */
export interface DatabaseAccess {
  driver: 'mariadb' | 'postgresql';
  host: string;
  port: string;
  name: string;
  user: string;
  password: string;
}

/** The database of compose.hosting.yaml (MariaDB 11.8, service `db`), as the hoster would name it. */
export const HOSTING_DATABASE: DatabaseAccess = {
  driver: 'mariadb',
  host: 'db',
  port: '',
  name: 'vereinshafen',
  user: 'vereinshafen',
  password: 'vereinshafen',
};

/** The fields of the installer form, by their names. */
function installerField(page: Page, name: keyof DatabaseAccess) {
  return page.locator(`form [name="${name}"]`).first();
}

/** Opens `/` and expects the installer form, not the setup page. */
export async function expectInstallerPage(page: Page): Promise<void> {
  await page.goto('/', { timeout: STEP_TIMEOUT });
  await expect(page).not.toHaveURL(/\/setup$/, { timeout: STEP_TIMEOUT });
  await expect(installerField(page, 'host')).toBeVisible({ timeout: STEP_TIMEOUT });
  await expect(installerField(page, 'password')).toBeVisible({ timeout: STEP_TIMEOUT });
}

/** Enters the database access on the open installer form and sends it. */
export async function enterDatabaseAccess(page: Page, access: DatabaseAccess): Promise<void> {
  await installerField(page, 'driver').selectOption(access.driver, { timeout: STEP_TIMEOUT });
  await installerField(page, 'host').fill(access.host, { timeout: STEP_TIMEOUT });
  await installerField(page, 'port').fill(access.port, { timeout: STEP_TIMEOUT });
  await installerField(page, 'name').fill(access.name, { timeout: STEP_TIMEOUT });
  await installerField(page, 'user').fill(access.user, { timeout: STEP_TIMEOUT });
  await installerField(page, 'password').fill(access.password, { timeout: STEP_TIMEOUT });
  await page.locator('form button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
}

function onSetupPage(page: Page): boolean {
  return /\/setup$/.test(new URL(page.url()).pathname);
}

/**
 * Follows the schema run, which reloads itself, until it hands over to the administrator form on `/setup`.
 * Every step of the run has to show up within one waiting step; a failed step ends the wait with its message.
 */
export async function waitForSchemaRun(page: Page): Promise<void> {
  let progress = '';
  for (let request = 0; request < MAX_SCHEMA_REQUESTS && !onSetupPage(page); request++) {
    let text = '';
    await expect(async () => {
      if (onSetupPage(page)) {
        return;
      }
      text = await page.locator('body').innerText({ timeout: LOOK_TIMEOUT });
      expect(text, 'a step of the schema run failed').not.toContain('Erneut versuchen');
      const now = /Schritt\s+\d+\s+von\s+\d+/.exec(text)?.[0] ?? '';
      expect(now, `progress of the schema run in: ${text}`).not.toBe('');
      expect(now, 'the schema run moves on').not.toBe(progress);
      progress = now;
    }).toPass({ timeout: STEP_TIMEOUT });
  }
  await expect(page).toHaveURL(/\/setup$/, { timeout: STEP_TIMEOUT });
}

/** Installs through the browser where the installer still answers; then makes sure the administrator exists. */
export async function ensureInstalled(page: Page): Promise<void> {
  await page.goto('/', { timeout: STEP_TIMEOUT });
  if ((await page.locator('form [name="host"]').count()) > 0) {
    await enterDatabaseAccess(page, HOSTING_DATABASE);
  }
  if (!/\/(login|setup)$/.test(new URL(page.url()).pathname)) {
    await waitForSchemaRun(page);
  }
  await ensureAdmin(page);
}

/** One answer to a request sent with its path exactly as given, without the URL normalising `..` or `%2e`. */
export interface RawAnswer {
  status: number;
  body: string;
}

export function rawGet(baseURL: string, path: string): Promise<RawAnswer> {
  const base = new URL(baseURL);
  return new Promise((resolve, reject) => {
    const req = httpRequest(
      { hostname: base.hostname, port: base.port || 80, path, method: 'GET', timeout: STEP_TIMEOUT },
      (res) => {
        const chunks: Buffer[] = [];
        res.on('data', (chunk: Buffer) => chunks.push(chunk));
        res.on('end', () => resolve({ status: res.statusCode ?? 0, body: Buffer.concat(chunks).toString('utf8') }));
        res.on('error', reject);
      },
    );
    req.on('timeout', () => req.destroy(new Error(`no answer for ${path} within ${STEP_TIMEOUT} ms`)));
    req.on('error', reject);
    req.end();
  });
}

/** Whether a text is a JSON document, as a fetched JSON file would be. */
export function isJson(text: string): boolean {
  try {
    JSON.parse(text);
    return text.trim() !== '';
  } catch {
    return false;
  }
}

/** Loads the dashboard and returns the status of every `/assets/` file it requested; failed requests count as 0. */
export async function dashboardAssets(page: Page): Promise<Map<string, number>> {
  const assets = new Map<string, number>();
  const isAsset = (url: string) => new URL(url).pathname.startsWith('/assets/');
  page.on('response', (response) => {
    if (isAsset(response.url())) {
      assets.set(response.url(), response.status());
    }
  });
  page.on('requestfailed', (request) => {
    if (isAsset(request.url())) {
      assets.set(request.url(), 0);
    }
  });
  await page.goto('/', { timeout: STEP_TIMEOUT, waitUntil: 'networkidle' });
  await expect(page).toHaveURL(/\/$/, { timeout: STEP_TIMEOUT });
  return assets;
}
