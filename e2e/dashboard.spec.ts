import { expect, test } from '@playwright/test';

test('UI_19 bar at the top and menu on a phone', async ({ page }) => {
    const menu = page.locator('aside').first();
    const menuLink = menu.getByRole('link', { name: 'Dashboard', exact: true });
    const bar = page.locator('header').first();
    const content = page.getByRole('heading', { name: 'Hallo, Administrator' });

    await test.step('wide screen: bar with the club name to the right of the visible menu', async () => {
        await page.setViewportSize({ width: 1280, height: 720 });
        await page.goto('/', { timeout: 15_000 });

        const name = bar.getByText('TSV Beispiel', { exact: true });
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

        const button = bar.getByRole('button', { name: 'Menü ein- oder ausblenden' });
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
        await menu.getByRole('button', { name: 'Einstellungen', exact: true }).click({ timeout: 5_000 });
        await expect(modules).toBeVisible({ timeout: 5_000 });
        const settingsBox = await settings.boundingBox();
        const modulesBox = await modules.boundingBox();
        expect(modulesBox!.x).toBeGreaterThan(settingsBox!.x);
        expect(modulesBox!.y).toBeGreaterThan(settingsBox!.y);

        await menu.getByRole('button', { name: 'Menü schließen' }).click({ timeout: 5_000 });
        await expect(menuLink).toBeHidden({ timeout: 5_000 });
    });
});

test('UI_22 entry with a submenu folds out and in, also with the keyboard', async ({ page }) => {
    await page.goto('/', { timeout: 15_000 });
    const menu = page.locator('aside').first();
    const settings = menu.getByRole('button', { name: 'Einstellungen', exact: true });
    const general = menu.getByRole('link', { name: 'Allgemein', exact: true });
    const modules = menu.getByRole('link', { name: 'Module', exact: true });
    await expect(general).toBeHidden({ timeout: 5_000 });
    await expect(modules).toBeHidden({ timeout: 5_000 });

    // A click on the end of the row, where the arrow stands, opens no page.
    const box = await settings.boundingBox();
    expect(box).not.toBeNull();
    await settings.click({ position: { x: box!.width - 5, y: box!.height / 2 }, timeout: 5_000 });
    await expect(general).toBeVisible({ timeout: 5_000 });
    await expect(modules).toBeVisible({ timeout: 5_000 });
    await expect(settings).toHaveAttribute('aria-expanded', 'true', { timeout: 5_000 });
    await expect(page).toHaveURL('/');
    // Bootstrap ignores the button while the submenu still moves.
    await expect(menu.locator('.collapsing')).toHaveCount(0, { timeout: 5_000 });

    await settings.press('Enter', { timeout: 5_000 });
    await expect(general).toBeHidden({ timeout: 5_000 });
    await expect(modules).toBeHidden({ timeout: 5_000 });
    await expect(settings).toHaveAttribute('aria-expanded', 'false', { timeout: 5_000 });
    await expect(page).toHaveURL('/');
});
