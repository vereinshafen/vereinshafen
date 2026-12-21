import { defineConfig } from '@playwright/test';

// Not a test run: one spec that sets up an installation and takes the pictures for the READMEs
// (e2e/screenshots.sh). The deadlines are those of playwright.config.ts.
export default defineConfig({
  testDir: './screenshots',
  workers: 1,
  fullyParallel: false,
  retries: 0,
  timeout: 180_000,
  globalTimeout: 5 * 60_000,
  expect: { timeout: 15_000 },
  reporter: [['list']],
  outputDir: './screenshots-out/results',
  use: {
    baseURL: process.env.BASE_URL ?? 'http://localhost:8080',
    actionTimeout: 15_000,
    navigationTimeout: 15_000,
    locale: 'de-DE',
    colorScheme: 'light',
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 1,
  },
});
