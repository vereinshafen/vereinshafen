import { defineConfig } from '@playwright/test';

const HTTPS = { baseURL: 'https://sicher.vereinshafen.test:8443', ignoreHTTPSErrors: true };

// The specs of one project share one installation, so they run one after the other.
// Every test takes about 5 s when the installation is up; the limit is well above that
// and every waiting step has its own, shorter deadline (see support/). MASS_05, IAM_09, SELF_04 and UI_02 wait for the
// background run of every full minute and set a limit of their own.
export default defineConfig({
  testDir: './tests',
  workers: 1,
  fullyParallel: false,
  retries: 0,
  timeout: 60_000,
  globalTimeout: 8 * 60_000,
  expect: { timeout: 15_000 },
  reporter: [['./reporter.ts'], ['list']],
  use: {
    baseURL: process.env.BASE_URL ?? 'http://localhost:8080',
    actionTimeout: 15_000,
    navigationTimeout: 15_000,
    locale: 'de-DE',
  },
  projects: [
    // Three projects with one name, so `--project=postgresql` runs all three, in this order: the files of one
    // project run in alphabetical order, and OPS_01 needs the installation before any other test sets it up.
    { name: 'postgresql', testMatch: 'installation.spec.ts' },
    { name: 'postgresql', testMatch: ['modules.spec.ts', 'mail.spec.ts', 'mass_mail.spec.ts', 'login.spec.ts', 'members.spec.ts', 'finance.spec.ts', 'import.spec.ts', 'statement.spec.ts', 'self_service.spec.ts', 'interface.spec.ts'] },
    // Last, so the pages it checks show what the specs before it have left behind.
    { name: 'postgresql', testMatch: 'phone.spec.ts' },
    // The same installation after e2e/run.sh has replaced the container of the application.
    { name: 'recreated', testMatch: 'recreated.spec.ts' },
    // A fresh installation into which the command has restored a backup of the project `postgresql`.
    { name: 'restored', testMatch: 'restored.spec.ts' },
    { name: 'mariadb', testMatch: 'mariadb.spec.ts' },
    // The release archive in the environment without a command line (compose.hosting.yaml).
    { name: 'hosting', testMatch: 'hosting.spec.ts' },
    // The same installation after e2e/run.sh has written an older version into its installed.json.
    { name: 'hosting_update', testMatch: 'hosting_update.spec.ts' },
    // HTTPS in front of the installation (e2e/compose.https.yaml): keys work only there. Chromium accepts the
    // throwaway certificate with ignoreHTTPSErrors.
    { name: 'keys', testMatch: 'keys.spec.ts', use: HTTPS },
    // The release archive installed through the HTTPS front (e2e/compose.https-hosting.yaml).
    { name: 'hosting_keys', testMatch: 'hosting_keys.spec.ts', use: HTTPS },
    // The same installation after e2e/run.sh has written an older version into its installed.json.
    { name: 'hosting_keys_update', testMatch: 'hosting_keys_update.spec.ts', use: HTTPS },
  ],
});
