import { readFile } from 'node:fs/promises';
import { request as httpRequest } from 'node:http';
import { expect, type APIRequestContext, type Page } from '@playwright/test';
import { STEP_TIMEOUT, adminCredentials, ensureAdmin } from './admin';
import type { NewMember } from './members';

/** Deadline of one look at the page inside a repeated check. */
const LOOK_TIMEOUT = 2_000;

/** Most requests a run in steps (schema run, update) may take before it has to reach its end. */
const MAX_RUN_REQUESTS = 40;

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

/**
 * The second, fresh installation of the hosting environment that HOST_14 restores into: its own application
 * service, reached under another name with a dot (see e2e/compose.e2e.yaml on HSTS), and its own database.
 */
export const SECOND_HOSTING_URL = process.env.SECOND_BASE_URL ?? 'http://zweite.vereinshafen.test:8080';

export const SECOND_HOSTING_DATABASE: DatabaseAccess = { ...HOSTING_DATABASE, host: 'db2' };

/** The status and the member HOST_06 creates on the hosting installation, which HOST_04 finds after the update. */
export const HOSTING_STATUS = 'Stegdienst';
export const HOSTING_MEMBER: NewMember = {
  firstName: 'Jorinde',
  lastName: 'Pollerbeck',
  email: 'jorinde.pollerbeck@example.org',
  status: HOSTING_STATUS,
};

/** Deadline for the calls of the background address until a queued mail has left. */
const BACKGROUND_TIMEOUT = 30_000;

/** Pause between two calls of the background address. */
const BACKGROUND_INTERVAL = 1_000;

/** Deadline of a backup or a restore in the browser, each a run in steps the page advances by itself. */
const BACKUP_TIMEOUT = 30_000;
const RESTORE_TIMEOUT = 45_000;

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

function onPath(page: Page, path: RegExp): boolean {
  return path.test(new URL(page.url()).pathname);
}

/**
 * Follows a run in steps whose page reloads itself ("Schritt n von m") until the page is at an address matching
 * `end`. Every step of the run has to show up within one waiting step; a failed step ends the wait with its
 * message. Returns how many steps the page showed.
 */
async function followStepRun(page: Page, what: string, end: RegExp): Promise<number> {
  let progress = '';
  let shown = 0;
  for (let request = 0; request < MAX_RUN_REQUESTS && !onPath(page, end); request++) {
    let text = '';
    await expect(async () => {
      if (onPath(page, end)) {
        return;
      }
      text = await page.locator('body').innerText({ timeout: LOOK_TIMEOUT });
      expect(text, `a step of the ${what} failed`).not.toContain('Erneut versuchen');
      const now = STEP_PROGRESS.exec(text)?.[0] ?? '';
      expect(now, `progress of the ${what} in: ${text}`).not.toBe('');
      expect(now, `the ${what} moves on`).not.toBe(progress);
      progress = now;
      shown++;
    }).toPass({ timeout: STEP_TIMEOUT });
  }
  await expect(page).toHaveURL(end, { timeout: STEP_TIMEOUT });
  return shown;
}

/** Follows the schema run, which reloads itself, until it hands over to the administrator form on `/setup`. */
export async function waitForSchemaRun(page: Page): Promise<void> {
  await followStepRun(page, 'schema run', /\/setup$/);
}

/**
 * Follows the update page, which reloads itself once the administrator has logged in on it, until the update has
 * ended and the requested address, which needs a login to the application, sent the browser to the login page. Returns how many steps the page showed.
 */
export async function waitForUpdateRun(page: Page): Promise<number> {
  return followStepRun(page, 'update', /\/login$/);
}

/** The progress of a run in steps as its card shows it. */
export const STEP_PROGRESS = /Schritt\s+\d+\s+von\s+\d+/;

/** Logs in as the administrator with the form on the open update page; the update then runs. */
export async function loginOnUpdatePage(page: Page): Promise<void> {
  const { username, password } = adminCredentials();
  const form = page.locator('form').filter({ has: page.locator('input[type="password"]') });
  await form
    .locator('input:not([type="password"]):not([type="hidden"]):not([type="submit"])')
    .first()
    .fill(username, { timeout: STEP_TIMEOUT });
  await form.locator('input[type="password"]').fill(password, { timeout: STEP_TIMEOUT });
  await form.locator('button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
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

/** Opens "System > Hintergrundarbeit" and returns the path of the address shown there, `/cron/<token>`. */
export async function backgroundAddress(page: Page): Promise<string> {
  await page.goto('/system/background', { timeout: STEP_TIMEOUT });
  const content = page.locator('#content');
  await expect(content).toContainText('Hintergrundarbeit', { timeout: STEP_TIMEOUT });
  // The address may stand in a read-only field next to the copy button, so the markup is searched, not the text.
  const path = /\/cron\/[0-9a-f]{64}/.exec(await content.innerHTML({ timeout: STEP_TIMEOUT }))?.[0] ?? '';
  expect(path, 'the background address on the page').not.toBe('');
  return path;
}

/**
 * Calls the background address, as the hoster's cron would, until `done` passes after a call;
 * `done` takes a short look and fails while the work is not done yet.
 */
export async function callBackgroundUntil(
  request: APIRequestContext,
  path: string,
  done: () => Promise<void>,
): Promise<void> {
  await expect(async () => {
    const answer = await request.get(path, { timeout: STEP_TIMEOUT });
    expect(answer.status(), `answer of ${path}`).toBe(200);
    expect(['ok', 'busy'], `answer of ${path}`).toContain((await answer.text()).trim());
    await done();
  }).toPass({ timeout: BACKGROUND_TIMEOUT, intervals: [BACKGROUND_INTERVAL] });
}

/** A backup archive as the browser downloaded it. */
export interface Archive {
  name: string;
  content: Buffer;
}

/** Creates a backup on "System > Sicherung", waits until it is listed, and downloads it. */
export async function createBackup(page: Page): Promise<Archive> {
  await page.goto('/system/backup', { timeout: STEP_TIMEOUT });
  const download = page
    .getByRole('link', { name: /herunterladen|vereinshafen-backup-/i })
    .or(page.locator('a[href*="vereinshafen-backup-"]'))
    .first();
  await expect(download, 'a fresh installation has no backup yet').toHaveCount(0, { timeout: STEP_TIMEOUT });

  await page.getByRole('button', { name: 'Sicherung erstellen' }).click({ timeout: STEP_TIMEOUT });
  await expect(download).toBeVisible({ timeout: BACKUP_TIMEOUT });

  const [file] = await Promise.all([
    page.waitForEvent('download', { timeout: STEP_TIMEOUT }),
    download.click({ timeout: STEP_TIMEOUT }),
  ]);
  // Waiting for the end of a download has no deadline of its own.
  let content = Buffer.alloc(0);
  await expect(async () => {
    content = await readFile(await file.path());
  }).toPass({ timeout: STEP_TIMEOUT });
  const name = file.suggestedFilename();
  expect(name).toMatch(/^vereinshafen-backup-\d{8}-\d{6}\.tar\.gz$/);
  return { name, content };
}

/** Uploads an archive in "Sicherung wiederherstellen" on `/setup` and waits for the restore to end on the login page. */
export async function restoreInSetup(page: Page, archive: Archive): Promise<void> {
  await page.goto('/setup', { timeout: STEP_TIMEOUT });
  await expect(page.getByText('Sicherung wiederherstellen').first()).toBeVisible({ timeout: STEP_TIMEOUT });
  const upload = page.locator('form').filter({ has: page.locator('input[type="file"]') });
  await upload
    .locator('input[type="file"]')
    .setInputFiles({ name: archive.name, mimeType: 'application/gzip', buffer: archive.content }, { timeout: STEP_TIMEOUT });
  await upload.locator('button[type="submit"]').first().click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/login$/, { timeout: RESTORE_TIMEOUT });
}
