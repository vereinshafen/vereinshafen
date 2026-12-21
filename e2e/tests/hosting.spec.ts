import { expect, test } from '@playwright/test';
import { CLUB_NAME, STEP_TIMEOUT, login, runSetup } from '../support/admin';
import { attachReceipt, createAccount, createArea, downloadReceipt, enterExpense } from '../support/finance';
import {
  HOSTING_DATABASE,
  HOSTING_MEMBER,
  HOSTING_STATUS,
  SECOND_HOSTING_DATABASE,
  SECOND_HOSTING_URL,
  backgroundAddress,
  callBackgroundUntil,
  createBackup,
  dashboardAssets,
  enterDatabaseAccess,
  ensureInstalled,
  expectInstallerPage,
  isJson,
  rawGet,
  restoreInSetup,
  waitForSchemaRun,
} from '../support/hosting';
import { receivedMail, saveMailSettings } from '../support/mail';
import { chooseStatus, sendAndConfirm, writeMail } from '../support/mass_mail';
import { createMember, createStatus, memberRow } from '../support/members';

/** A file outside `public/`, the address it is asked for by, and text only its content holds. */
interface Probe {
  name: string;
  path: string;
  content: string[];
  json?: boolean;
  /** Also accepted: Apache refuses an address that climbs above the web folder with 400. */
  alsoRefusedWith?: number;
}

const PROBES: Probe[] = [
  { name: '.env.local.php', path: '/.env.local.php', content: ['<?php', 'DATABASE_URL', 'APP_SECRET'] },
  { name: 'modules.json', path: '/var/data/modules.json', content: [], json: true },
  { name: 'installed.json', path: '/var/data/installed.json', content: ['"version"'], json: true },
  { name: 'vendor autoload', path: '/vendor/autoload.php', content: ['<?php', 'autoload_real'] },
  { name: 'composer.json', path: '/composer.json', content: ['"require"'], json: true },
  { name: 'doctrine.yaml', path: '/config/packages/doctrine.yaml', content: ['doctrine:', 'dbal:'] },
  { name: 'Kernel.php', path: '/src/Kernel.php', content: ['<?php', 'namespace Vereinshafen'] },
  { name: 'core module composer.json', path: '/core-modules/members/composer.json', content: ['"require"'], json: true },
  { name: 'bin/console', path: '/bin/console', content: ['#!/usr/bin/env php', '<?php'] },
  { name: 'public/.. composer.json', path: '/public/../composer.json', content: ['"require"'], json: true },
  { name: '%2e%2e composer.json', path: '/public/%2e%2e/composer.json', content: ['"require"'], json: true },
  { name: '%2E%2E composer.json', path: '/public/%2E%2E/composer.json', content: ['"require"'], json: true },
  { name: '.%2e composer.json', path: '/public/.%2e/composer.json', content: ['"require"'], json: true },
  { name: '%2e%2e from assets', path: '/assets/%2e%2e/%2e%2e/composer.json', content: ['"require"'], json: true, alsoRefusedWith: 400 },
  { name: '%2e%2e .env.local.php', path: '/public/%2e%2e/.env.local.php', content: ['<?php', 'DATABASE_URL', 'APP_SECRET'] },
];

const SENDER = { address: 'vorstand@example.org', name: 'Vorstand' };
const MAIL = { subject: 'Stegdienst am Samstag', text: 'Bitte denk an den Stegdienst, ' };

// What HOST_14 puts into the first installation and expects in the second after the restore.
const RESTORED_MEMBER = { firstName: 'Tjark', lastName: 'Lommatzsch' };
const ACCOUNT = { name: 'Kasse Sommerfest', area: 'Sommerfest', openingBalance: '300,00', openingDate: '01.01.2026' };
const EXPENSE = {
  account: ACCOUNT.name,
  amount: '42,50',
  bookedOn: '14.06.2026',
  counterparty: 'Getränke Hansen',
  purpose: 'Apfelschorle für das Sommerfest',
};
const RECEIPT = {
  name: 'beleg-getraenke-hansen.pdf',
  content: Buffer.from(
    '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n',
  ),
};

// Runs against the environment without a command line (compose.hosting.yaml): the unpacked release archive,
// the web directory on the application folder, MariaDB 11.8. The tests share that one installation.
test.describe.serial('hosting', () => {
  test('HOST_01', async ({ page }) => {
    await expectInstallerPage(page);
    await enterDatabaseAccess(page, HOSTING_DATABASE);
    await waitForSchemaRun(page);
    await runSetup(page);
    await login(page);
    await expect(page.getByText(CLUB_NAME).filter({ visible: true }).first()).toBeVisible({
      timeout: STEP_TIMEOUT,
    });
  });

  test('HOST_10', async ({ page, baseURL }) => {
    await ensureInstalled(page);
    await login(page);

    const assets = await dashboardAssets(page);
    expect(assets.size, 'the dashboard requests files under /assets/').toBeGreaterThan(0);
    for (const [url, status] of assets) {
      expect(status, url).toBe(200);
    }

    for (const probe of PROBES) {
      await test.step(probe.name, async () => {
        const answer = await rawGet(baseURL ?? '', probe.path);
        expect([403, 404, ...(probe.alsoRefusedWith ? [probe.alsoRefusedWith] : [])], `status of ${probe.path}`).toContain(answer.status);
        for (const text of probe.content) {
          expect(answer.body, `answer to ${probe.path}`).not.toContain(text);
        }
        if (probe.json) {
          expect(isJson(answer.body), `answer to ${probe.path} is the JSON file`).toBe(false);
        }
      });
    }
  });

  test('HOST_06', async ({ page, request }) => {
    await ensureInstalled(page);
    await login(page);
    await saveMailSettings(page, SENDER);
    await expect(page.getByText('Die Mail-Einstellungen sind gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });
    const address = await backgroundAddress(page);

    await createStatus(page, HOSTING_STATUS);
    await createMember(page, HOSTING_MEMBER);
    await chooseStatus(page, HOSTING_STATUS, [HOSTING_MEMBER]);
    await writeMail(page, MAIL, { button: 'Spitzname', inserts: '{{nickname}}' });
    await sendAndConfirm(page);

    // There is no cron service: only the calls of the address move the mail out.
    await callBackgroundUntil(request, address, async () => {
      await page.reload({ timeout: STEP_TIMEOUT });
      await expect(page.locator('[data-recipient][data-state="sent"]')).toHaveCount(1, { timeout: 1_000 });
    });

    const email = HOSTING_MEMBER.email ?? '';
    const mail = await receivedMail(request, email);
    expect(mail.To.map((to) => to.Address)).toEqual([email]);
    expect(mail.Subject).toBe(MAIL.subject);
  });

  test('HOST_14', async ({ page, browser }) => {
    // Two installations through the browser, a backup and a restore in steps.
    test.setTimeout(150_000);

    await ensureInstalled(page);
    await login(page);
    await createMember(page, RESTORED_MEMBER);
    await createArea(page, ACCOUNT.area);
    await createAccount(page, ACCOUNT);
    await enterExpense(page, EXPENSE);
    await attachReceipt(page, RECEIPT);
    const booking = new URL(page.url()).pathname;
    const archive = await createBackup(page);

    const second = await browser.newContext({ baseURL: SECOND_HOSTING_URL, locale: 'de-DE' });
    try {
      const fresh = await second.newPage();
      await expectInstallerPage(fresh);
      await enterDatabaseAccess(fresh, SECOND_HOSTING_DATABASE);
      await waitForSchemaRun(fresh);
      await restoreInSetup(fresh, archive);

      // Nobody was set up in the second installation: the administrator is the one of the archive.
      await login(fresh);
      await fresh.goto('/members', { timeout: STEP_TIMEOUT });
      await expect(memberRow(fresh, RESTORED_MEMBER)).toBeVisible({ timeout: STEP_TIMEOUT });

      // The restored rows keep their ids, so the booking has the address it had.
      await fresh.goto(booking, { timeout: STEP_TIMEOUT });
      await expect(fresh.locator('#content')).toContainText(EXPENSE.purpose, { timeout: STEP_TIMEOUT });
      const opened = await downloadReceipt(fresh, RECEIPT.name);
      expect(opened.name).toBe(RECEIPT.name);
      expect(opened.content.equals(RECEIPT.content)).toBe(true);
    } finally {
      await second.close();
    }
  });
});
