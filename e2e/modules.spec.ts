import { expect, test, type Locator, type Page } from '@playwright/test';
import JSZip from 'jszip';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

// The tests share one installation (scripts/e2e) and change its modules: they run one after another.
// tests/Module/fixtures is mounted at /fixtures; scripts/e2e copies e2e/fixtures/copied into the modules volume.

function addFolder(zip: JSZip, root: string, dir: string, prefix: string): void {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) {
            addFolder(zip, root, path, prefix);
        } else {
            zip.file(prefix + relative(root, path), readFileSync(path));
        }
    }
}

async function uploadModule(page: Page, folder: string): Promise<void> {
    const zip = new JSZip();
    addFolder(zip, folder, folder, 'fixture/');
    const buffer = await zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' });

    await page.goto('/settings/modules', { timeout: 15_000 });
    await page.locator('input[type=file]')
        .setInputFiles({ name: 'fixture.zip', mimeType: 'application/zip', buffer }, { timeout: 5_000 });
    await page.getByRole('button', { name: 'Hochladen' }).click({ timeout: 5_000 });
}

function moduleRow(page: Page, id: string): Locator {
    return page.getByRole('row').filter({ has: moduleSwitch(page, id) });
}

function moduleSwitch(page: Page, id: string): Locator {
    return page.getByRole('switch', { name: 'Modul ' + id, exact: true });
}

function collectPolicyViolations(page: Page): string[] {
    const policyViolations: string[] = [];
    page.on('console', (message) => {
        if (message.type() === 'error' && /Content Security Policy/i.test(message.text())) {
            policyViolations.push(message.text());
        }
    });

    return policyViolations;
}

test('MOD_14 an updated module is in use from the next request', async ({ page }) => {
    await uploadModule(page, '/fixtures/fixture-v1');
    const row = moduleRow(page, 'fixture');
    await expect(row).toContainText('1.0.0', { timeout: 10_000 });
    await moduleSwitch(page, 'fixture').click({ timeout: 5_000 });
    await expect(page.getByText('Das Modul fixture ist eingeschaltet.')).toBeVisible({ timeout: 10_000 });

    await page.goto('/fixture', { timeout: 15_000 });
    await expect(page.getByText('Fassung 1')).toBeVisible({ timeout: 5_000 });

    await uploadModule(page, '/fixtures/fixture-v2');
    await expect(row).toContainText('2.0.0', { timeout: 10_000 });

    const response = await page.goto('/fixture', { timeout: 15_000 });
    expect(response?.status()).toBe(200);
    await expect(page.getByText('Fassung 2')).toBeVisible({ timeout: 5_000 });
    await expect(page.getByText('fixture_tag: 0')).toBeVisible({ timeout: 5_000 });
});

test('MOD_01 a copied module works with its page, script and style', async ({ page }) => {
    const policyViolations = collectPolicyViolations(page);

    await page.goto('/settings/modules', { timeout: 15_000 });
    await expect(moduleSwitch(page, 'copied')).not.toBeChecked({ timeout: 5_000 });
    await moduleSwitch(page, 'copied').click({ timeout: 5_000 });
    await expect(page.getByText('Das Modul copied ist eingeschaltet.')).toBeVisible({ timeout: 10_000 });

    const response = await page.goto('/copied', { timeout: 15_000 });
    expect(response?.status()).toBe(200);
    await expect(page.getByText('Kopiertes Modul')).toBeVisible({ timeout: 5_000 });

    const greeting = page.locator('[data-controller="copied--hello"]');
    await expect(greeting).toHaveText('Hallo vom Stimulus-Controller', { timeout: 5_000 });

    const green = await page.evaluate(() => {
        const probe = document.createElement('span');
        probe.style.color = 'var(--tblr-green)';
        document.body.append(probe);
        const color = getComputedStyle(probe).color;
        probe.remove();

        return color;
    });
    await expect(greeting).toHaveCSS('color', green, { timeout: 5_000 });

    expect(policyViolations).toEqual([]);
});

test('UI_21 module page on a phone without scrolling sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/settings/modules', { timeout: 15_000 });

    for (const id of ['copied', 'fixture']) {
        await expect(moduleSwitch(page, id)).toBeInViewport({ ratio: 1, timeout: 5_000 });
    }
    const widths = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
    expect(widths[0]).toBeLessThanOrEqual(widths[1]);

    await moduleSwitch(page, 'fixture').click({ timeout: 5_000 });
    await expect(page.getByText('Das Modul fixture ist ausgeschaltet.')).toBeVisible({ timeout: 10_000 });
    await expect(moduleSwitch(page, 'fixture')).not.toBeChecked({ timeout: 5_000 });
});

test('MOD_03 a module is enabled', async ({ page }) => {
    await page.goto('/settings/modules', { timeout: 15_000 });
    const copied = moduleSwitch(page, 'copied');
    await expect(copied).toBeVisible({ timeout: 5_000 });
    if (!await copied.isChecked()) {
        await copied.click({ timeout: 5_000 });
        await expect(page.getByText('Das Modul copied ist eingeschaltet.')).toBeVisible({ timeout: 10_000 });
    }

    await expect(copied).toBeChecked({ timeout: 10_000 });
});

// scripts/e2e runs this after it has started a fresh container of the unchanged image.
test.describe('after the restart', { tag: '@after-restart' }, () => {
    test('MOD_03 a module is still enabled', async ({ page }) => {
        await page.goto('/settings/modules', { timeout: 15_000 });
        await expect(moduleSwitch(page, 'copied')).toBeChecked({ timeout: 5_000 });

        const response = await page.goto('/copied', { timeout: 15_000 });
        expect(response?.status()).toBe(200);
    });
});

test('MOD_15 select arrows and ticks within the policy', async ({ page }) => {
    const policyViolations = collectPolicyViolations(page);

    await page.goto('/users', { timeout: 15_000 });
    await page.getByLabel('E-Mail-Adresse', { exact: true }).fill('richtlinie@example.org', { timeout: 5_000 });
    await page.getByRole('button', { name: 'Anlegen', exact: true }).click({ timeout: 5_000 });
    await expect(page.getByText('Der Benutzer richtlinie@example.org ist angelegt.')).toBeVisible({ timeout: 10_000 });
    await expect(page.locator('select').first()).toBeVisible({ timeout: 5_000 });

    await page.goto('/settings/roles', { timeout: 15_000 });
    await page.getByRole('link', { name: 'Vorstand', exact: true }).click({ timeout: 5_000 });
    await expect(page).toHaveURL(/\/settings\/roles\/\d+$/, { timeout: 10_000 });
    await expect(page.locator('input[type=checkbox]:checked').first()).toBeVisible({ timeout: 5_000 });
    await page.waitForLoadState('load', { timeout: 10_000 });

    expect(policyViolations).toEqual([]);
});

test('UI_22 entry of the open page highlighted in the menu', async ({ page }) => {
    await page.goto('/settings/roles', { timeout: 15_000 });
    await page.getByLabel('Name', { exact: true }).fill('Kassenprüfung', { timeout: 5_000 });
    await page.getByLabel('Benutzer und Rollen verwalten', { exact: true }).check({ timeout: 5_000 });
    await page.getByRole('button', { name: 'Anlegen', exact: true }).click({ timeout: 5_000 });
    await expect(page.getByText('Die Rolle Kassenprüfung ist angelegt.')).toBeVisible({ timeout: 10_000 });
    await page.goto('/settings/roles', { timeout: 15_000 });
    await page.getByRole('link', { name: 'Kassenprüfung', exact: true }).click({ timeout: 5_000 });
    await expect(page).toHaveURL(/\/settings\/roles\/\d+$/, { timeout: 10_000 });

    const menu = page.locator('aside');
    const settings = menu.getByRole('button', { name: 'Einstellungen', exact: true });
    const dashboard = menu.getByRole('link', { name: 'Dashboard', exact: true });
    const style = (locator: Locator, property: 'backgroundColor' | 'fontWeight') => locator
        .evaluate((element, name) => getComputedStyle(element)[name], property, { timeout: 5_000 });
    const untinted = await style(settings, 'backgroundColor');
    expect(await style(dashboard, 'backgroundColor')).toBe(untinted);
    expect(await style(menu.getByRole('link', { name: 'Rollen', exact: true }), 'backgroundColor')).not.toBe(untinted);

    await expect(settings).toHaveAttribute('aria-expanded', 'true', { timeout: 5_000 });
    await expect(menu.getByRole('link', { name: 'Allgemein', exact: true })).toBeVisible({ timeout: 5_000 });
    expect(Number(await style(settings, 'fontWeight'))).toBeGreaterThan(Number(await style(dashboard, 'fontWeight')));
});
