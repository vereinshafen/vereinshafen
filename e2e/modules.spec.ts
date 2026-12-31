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

    await page.goto('/modules', { timeout: 15_000 });
    await page.locator('input[type=file]')
        .setInputFiles({ name: 'fixture.zip', mimeType: 'application/zip', buffer }, { timeout: 5_000 });
    await page.getByRole('button', { name: 'Hochladen' }).click({ timeout: 5_000 });
}

function moduleRow(page: Page, id: string): Locator {
    return page.getByRole('row').filter({ has: page.getByRole('cell', { name: id, exact: true }) });
}

function collectBlockedScripts(page: Page): string[] {
    const blockedScripts: string[] = [];
    page.on('console', (message) => {
        if (message.type() === 'error' && /Content Security Policy/i.test(message.text())) {
            blockedScripts.push(message.text());
        }
    });

    return blockedScripts;
}

test('HOST_01 an upload installs a module and a second one replaces it', async ({ page }) => {
    await uploadModule(page, '/fixtures/fixture-v1');

    const row = moduleRow(page, 'fixture');
    await expect(row).toContainText('1.0.0', { timeout: 10_000 });
    await expect(row).toContainText('Ausgeschaltet', { timeout: 5_000 });

    await uploadModule(page, '/fixtures/fixture-v2');

    await expect(row).toContainText('2.0.0', { timeout: 10_000 });
    await expect(row).toHaveCount(1, { timeout: 5_000 });
});

test('MOD_14 an updated module is in use from the next request', async ({ page }) => {
    await uploadModule(page, '/fixtures/fixture-v1');
    const row = moduleRow(page, 'fixture');
    await expect(row).toContainText('1.0.0', { timeout: 10_000 });
    await row.getByRole('button', { name: 'Einschalten' }).click({ timeout: 5_000 });
    await expect(row).toContainText('Eingeschaltet', { timeout: 10_000 });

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
    const blockedScripts = collectBlockedScripts(page);

    await page.goto('/modules', { timeout: 15_000 });
    const row = moduleRow(page, 'copied');
    await expect(row).toContainText('Ausgeschaltet', { timeout: 5_000 });
    await row.getByRole('button', { name: 'Einschalten' }).click({ timeout: 5_000 });
    await expect(row).toContainText('Eingeschaltet', { timeout: 10_000 });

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

    expect(blockedScripts).toEqual([]);
});

test('MOD_03 a module is switched on', async ({ page }) => {
    await page.goto('/modules', { timeout: 15_000 });
    const row = moduleRow(page, 'copied');
    const switchOn = row.getByRole('button', { name: 'Einschalten' });
    await expect(row).toBeVisible({ timeout: 5_000 });
    if (await switchOn.count() > 0) {
        await switchOn.click({ timeout: 5_000 });
    }

    await expect(row).toContainText('Eingeschaltet', { timeout: 10_000 });
});

// scripts/e2e runs this after it has started a fresh container of the unchanged image.
test.describe('after the restart', { tag: '@after-restart' }, () => {
    test('MOD_03 a module is still switched on', async ({ page }) => {
        await page.goto('/modules', { timeout: 15_000 });
        await expect(moduleRow(page, 'copied')).toContainText('Eingeschaltet', { timeout: 5_000 });

        const response = await page.goto('/copied', { timeout: 15_000 });
        expect(response?.status()).toBe(200);
    });
});
