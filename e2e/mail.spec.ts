import { expect, test, type APIRequestContext, type Page } from '@playwright/test';

// The test mail server "mailpit" of e2e/compose.yaml takes the mails; its API is read from here.
const mailpit = 'http://mailpit:8025/api/v1';

type MailpitSearch = { messages: { To: { Address: string }[], Subject: string }[] };

async function subjectsTo(request: APIRequestContext, address: string): Promise<string[]> {
    const response = await request.get(mailpit + '/search?query=' + encodeURIComponent('to:' + address), {
        timeout: 5_000,
    });
    expect(response.ok()).toBe(true);
    const search = await response.json() as MailpitSearch;

    return search.messages.map((message) => message.Subject);
}

async function saveSettings(page: Page, host: string): Promise<void> {
    await page.goto('/mail', { timeout: 15_000 });
    await page.locator('[name="mail_settings[host]"]').fill(host, { timeout: 5_000 });
    await page.locator('[name="mail_settings[port]"]').fill('1025', { timeout: 5_000 });
    await page.locator('[name="mail_settings[sender]"]').fill('vorstand@example.org', { timeout: 5_000 });
    await page.locator('[name="mail_settings[username]"]').fill('vorstand-login', { timeout: 5_000 });
    await page.locator('[name="mail_settings[password]"]').fill('vorstand-passwort', { timeout: 5_000 });
    await page.locator('[name="mail_settings[verifyCertificate]"]').uncheck({ timeout: 5_000 });
    await page.getByRole('button', { name: 'Speichern' }).click({ timeout: 5_000 });
    await expect(page.getByText('Die Mail-Einstellungen sind gespeichert.')).toBeVisible({ timeout: 10_000 });
}

async function sendTestMail(page: Page): Promise<void> {
    await page.locator('[name="test_mail[recipient]"]').fill('test@example.org', { timeout: 5_000 });
    await page.getByRole('button', { name: 'Testmail senden' }).click({ timeout: 5_000 });
}

test('MAIL_01 test mail arrives, and a wrong server is named in one sentence', async ({ page, request }) => {
    const cleared = await request.delete(mailpit + '/messages', { timeout: 5_000 });
    expect(cleared.ok()).toBe(true);

    await saveSettings(page, 'mailpit');
    await sendTestMail(page);
    await expect(page.getByText('Die Mail an test@example.org ist verschickt.')).toBeVisible({ timeout: 15_000 });
    await expect.poll(() => subjectsTo(request, 'test@example.org'), { timeout: 10_000 })
        .toEqual(['Testmail von Vereinshafen']);

    await saveSettings(page, 'mail.example.invalid');
    await sendTestMail(page);
    const failed = 'Die Mail an test@example.org wurde nicht verschickt; der Grund steht im Protokoll des Servers.';
    await expect(page.getByText(failed)).toBeVisible({ timeout: 15_000 });
});
