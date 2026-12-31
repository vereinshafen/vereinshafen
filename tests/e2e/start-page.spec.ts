import { expect, test } from '@playwright/test';

test('OPS_01', async ({ page }) => {
    const blockedScripts: string[] = [];
    page.on('console', (message) => {
        if (message.type() === 'error' && /Content Security Policy/i.test(message.text())) {
            blockedScripts.push(message.text());
        }
    });

    const response = await page.goto('/', { timeout: 15_000 });

    expect(response?.status()).toBe(200);
    await expect(page.locator(':is(aside, nav) img[src*="logo"]').first()).toBeVisible({ timeout: 5_000 });
    expect(blockedScripts).toEqual([]);
});
