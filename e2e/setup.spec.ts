import { expect, test } from '@playwright/test';
import path from 'node:path';

// The projects "before" and "after" start logged in with the login stored here.
const administratorState = path.join(__dirname, '.auth', 'administrator.json');

test('OPS_01 fresh installation leads to the setup', async ({ page }) => {
    const policyViolations: string[] = [];
    page.on('console', (message) => {
        if (message.type() === 'error' && /Content Security Policy/i.test(message.text())) {
            policyViolations.push(message.text());
        }
    });

    await page.goto('/', { timeout: 15_000 });
    await expect(page).toHaveURL('/setup', { timeout: 15_000 });

    await page.locator('[name="setup[club_name]"]').fill('TSV Beispiel', { timeout: 5_000 });
    await page.locator('[name="setup[email]"]').fill('admin@example.org', { timeout: 5_000 });
    await page.locator('[name="setup[password][first]"]').fill('ein-langes-passwort', { timeout: 5_000 });
    await page.locator('[name="setup[password][second]"]').fill('ein-langes-passwort', { timeout: 5_000 });
    await page.getByRole('button', { name: 'Einrichten' }).click({ timeout: 5_000 });

    await expect(page).toHaveURL('/', { timeout: 15_000 });
    await expect(page.locator(':is(aside, nav) img[src*="logo"]').first()).toBeVisible({ timeout: 5_000 });
    expect(policyViolations).toEqual([]);

    await page.context().storageState({ path: administratorState });
});
