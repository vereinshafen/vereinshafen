import { expect, test } from '@playwright/test';

test('OPS_01 dashboard with logo and no blocked script', async ({ page }) => {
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

test('UI_19 bar at the top and menu on a phone', async ({ page }) => {
    const menu = page.locator('aside').first();
    const menuLink = menu.getByRole('link', { name: 'Dashboard', exact: true });
    const bar = page.locator('header').first();
    const content = page.getByRole('heading', { name: 'Willkommen im Vereinshafen' });

    await test.step('wide screen: bar with the name to the right of the visible menu', async () => {
        await page.setViewportSize({ width: 1280, height: 720 });
        await page.goto('/', { timeout: 15_000 });

        const name = bar.getByText('Vereinshafen', { exact: true });
        await expect(name).toBeVisible({ timeout: 5_000 });
        await expect(menuLink).toBeVisible({ timeout: 5_000 });

        const menuBox = await menu.boundingBox();
        const nameBox = await name.boundingBox();
        expect(menuBox).not.toBeNull();
        expect(nameBox).not.toBeNull();
        expect(nameBox!.x).toBeGreaterThanOrEqual(menuBox!.x + menuBox!.width);
    });

    await test.step('phone: only the bar, its button opens the menu over the page', async () => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/', { timeout: 15_000 });

        const button = bar.getByRole('button');
        await expect(button).toBeVisible({ timeout: 5_000 });
        await expect(menuLink).toBeHidden({ timeout: 5_000 });
        await expect(menu.locator('img').first()).toBeHidden({ timeout: 5_000 });

        const barBox = await bar.boundingBox();
        expect(barBox).not.toBeNull();
        expect(barBox!.y).toBe(0);
        const menuBox = await menu.boundingBox();
        expect(menuBox === null || menuBox.height === 0).toBe(true);

        await expect(content).toBeVisible({ timeout: 5_000 });
        const contentBefore = await content.boundingBox();

        await button.click({ timeout: 5_000 });

        await expect(menuLink).toBeVisible({ timeout: 5_000 });
        expect(await content.boundingBox()).toEqual(contentBefore);

        // The entry under "Einstellungen" stands indented in the unfolded submenu.
        const settings = menu.getByText('Einstellungen', { exact: true });
        const modules = menu.getByText('Module', { exact: true });
        await expect(modules).toBeHidden({ timeout: 5_000 });
        await menu.getByRole('button', { name: 'Untermenü von Einstellungen' }).click({ timeout: 5_000 });
        await expect(modules).toBeVisible({ timeout: 5_000 });
        const settingsBox = await settings.boundingBox();
        const modulesBox = await modules.boundingBox();
        expect(modulesBox!.x).toBeGreaterThan(settingsBox!.x);
        expect(modulesBox!.y).toBeGreaterThan(settingsBox!.y);

        await menu.getByRole('button', { name: 'Menü schließen' }).click({ timeout: 5_000 });
        await expect(menuLink).toBeHidden({ timeout: 5_000 });
    });
});

test('UI_22 arrow folds the submenu out and in, also with the keyboard', async ({ page }) => {
    await page.goto('/', { timeout: 15_000 });
    const menu = page.locator('aside').first();
    const arrow = menu.getByRole('button', { name: 'Untermenü von Einstellungen' });
    const modules = menu.getByRole('link', { name: 'Module', exact: true });
    await expect(modules).toBeHidden({ timeout: 5_000 });

    await arrow.click({ timeout: 5_000 });
    await expect(modules).toBeVisible({ timeout: 5_000 });
    await expect(arrow).toHaveAttribute('aria-expanded', 'true', { timeout: 5_000 });
    // Bootstrap ignores the button while the submenu still moves.
    await expect(menu.locator('.collapsing')).toHaveCount(0, { timeout: 5_000 });

    await arrow.press('Enter', { timeout: 5_000 });
    await expect(modules).toBeHidden({ timeout: 5_000 });
    await expect(arrow).toHaveAttribute('aria-expanded', 'false', { timeout: 5_000 });
    await expect(page).toHaveURL('/');

    await menu.getByRole('link', { name: 'Einstellungen', exact: true }).click({ timeout: 5_000 });
    await expect(page).toHaveURL('/settings', { timeout: 15_000 });
    await expect(modules).toBeVisible({ timeout: 5_000 });
});
