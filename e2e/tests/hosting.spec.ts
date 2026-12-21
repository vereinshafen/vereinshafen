import { expect, test } from '@playwright/test';
import { CLUB_NAME, STEP_TIMEOUT, login, runSetup } from '../support/admin';
import {
  HOSTING_DATABASE,
  dashboardAssets,
  enterDatabaseAccess,
  ensureInstalled,
  expectInstallerPage,
  isJson,
  rawGet,
  waitForSchemaRun,
} from '../support/hosting';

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
});
