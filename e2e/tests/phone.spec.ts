import { expect, test, type Page } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin, login, logout } from '../support/admin';
import {
  createLoginRole,
  grantRole,
  invitationPath,
  loginAsMember,
  sendInvitation,
  setPasswordFromInvitation,
  switchMemberLoginOn,
} from '../support/login';
import { saveMailSettings } from '../support/mail';
import { createMember } from '../support/members';
import { switchSelfServiceOn } from '../support/self_service';

const SENDER = { address: 'vorstand@example.org', name: 'Vorstand' };
// Other names than the roles of IAM_09 and SELF_04, which may exist in the same installation.
const ROLE = 'Mitglied am Telefon';
const MEMBER = { firstName: 'Tjark', lastName: 'Backbord', email: 'tjark.backbord@example.org' };
const PASSWORD = 'Festmacher-an-Bord-23';

/** The crawl through the pages of the administrator stops here. */
const MAX_PAGES = 120;

/** Paths the crawl never opens: they end the session or start a background run. */
const SKIPPED_PATH = /\/logout(\/|$)|\/cron\//;

test.use({ viewport: { width: 360, height: 740 } });

/** The address with every numeric path segment counted as one, without query and fragment. */
function pattern(address: string): string {
  return new URL(address).pathname.replace(/\/\d+(?=\/|$)/g, '/{n}');
}

/** Whether the open page can be scrolled sideways. */
async function scrollsSideways(page: Page): Promise<boolean> {
  return page.evaluate(
    () => document.documentElement.scrollWidth > document.documentElement.clientWidth,
  );
}

/** The addresses of the same origin the open page links to, downloads left out. */
async function linksOf(page: Page, origin: string): Promise<string[]> {
  const hrefs = await page
    .locator('a[href]:not([download])')
    .evaluateAll((links) => links.map((link) => (link as HTMLAnchorElement).href));
  return hrefs.filter((href) => href.startsWith(`${origin}/`) && !SKIPPED_PATH.test(new URL(href).pathname));
}

/**
 * Opens the address and checks its width. Returns false when it is no page (a download);
 * a page that scrolls sideways is added to the failures.
 */
async function check(page: Page, address: string, failures: string[]): Promise<boolean> {
  return test.step(address, async () => {
    try {
      await page.goto(address, { timeout: STEP_TIMEOUT });
    } catch (error) {
      if (String(error).includes('Download is starting')) {
        return false;
      }
      throw error;
    }
    if (await scrollsSideways(page)) {
      failures.push(page.url());
    }
    return true;
  });
}

/** The address of the first link with this name on the open page, hidden menus included. */
async function linkTo(page: Page, name: string | RegExp): Promise<string> {
  const link = page.getByRole('link', { name, includeHidden: true }).first();
  const href = await link.getAttribute('href', { timeout: STEP_TIMEOUT });
  expect(href, `link "${String(name)}"`).not.toBeNull();
  return new URL(href as string, page.url()).href;
}

test('UI_02', async ({ page, request, baseURL }) => {
  // The invitation of the member leaves with the next background run, which starts at the full minute.
  test.setTimeout(150_000);
  const origin = new URL(baseURL ?? page.url()).origin;
  const failures: string[] = [];

  await ensureAdmin(page);
  await login(page);
  await saveMailSettings(page, SENDER);
  await expect(page.getByText('Die Mail-Einstellungen sind gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });
  await createLoginRole(page, ROLE);
  await switchMemberLoginOn(page);
  await switchSelfServiceOn(page);
  await createMember(page, MEMBER);
  await grantRole(page, ROLE);
  // Sent first, so the background run delivers it while the administrator's pages are checked.
  await sendInvitation(page);

  // The administrator: every page reached by links from the dashboard, one per path pattern.
  const seen = new Set<string>();
  const queue = [`${origin}/`];
  let opened = 0;
  while (queue.length > 0 && opened < MAX_PAGES) {
    const address = queue.shift() as string;
    if (seen.has(pattern(address))) {
      continue;
    }
    seen.add(pattern(address));
    opened++;
    if (!(await check(page, address, failures))) {
      continue;
    }
    seen.add(pattern(page.url()));
    for (const link of await linksOf(page, origin)) {
      if (!seen.has(pattern(link))) {
        queue.push(link);
      }
    }
  }

  // Without login: the login page and "Passwort vergessen".
  await page.goto('/', { timeout: STEP_TIMEOUT });
  await logout(page);
  await check(page, `${origin}/login`, failures);
  await check(page, await linkTo(page, /Passwort vergessen/), failures);

  // A logged-in member without further rights.
  const path = await invitationPath(request, MEMBER.email);
  await setPasswordFromInvitation(page, path, PASSWORD);
  await loginAsMember(page, MEMBER.email, PASSWORD, MEMBER);
  const overview = await linkTo(page, 'Übersicht');
  const ownData = await linkTo(page, 'Meine Daten');
  const password = await linkTo(page, 'Passwort ändern');
  for (const address of [overview, ownData, password]) {
    await check(page, address, failures);
  }

  expect(failures, 'pages that scroll sideways at 360 px').toEqual([]);
});
