import { expect, test, type APIRequestContext } from '@playwright/test';

// The test mail server "mailpit" of e2e/compose.yaml takes the mails; its API is read from here.
// scripts/e2e hands the mail variables of the test environment to the app, MAIL_SENDER=vorstand@example.org.
const mailpit = 'http://mailpit:8025/api/v1';

type MailpitSearch = { messages: { From: { Address: string }, Subject: string }[] };

async function mailsTo(request: APIRequestContext, address: string): Promise<{ from: string, subject: string }[]> {
    const response = await request.get(mailpit + '/search?query=' + encodeURIComponent('to:' + address), {
        timeout: 5_000,
    });
    expect(response.ok()).toBe(true);
    const search = await response.json() as MailpitSearch;

    return search.messages.map((message) => ({ from: message.From.Address, subject: message.Subject }));
}

test.describe(() => {
    // "Passwort vergessen" is asked for without a login.
    test.use({ storageState: { cookies: [], origins: [] } });

    test('MAIL_01 a mail of the application arrives', async ({ page, request }) => {
        const cleared = await request.delete(mailpit + '/messages', { timeout: 5_000 });
        expect(cleared.ok()).toBe(true);

        await page.goto('/login', { timeout: 15_000 });
        await page.getByRole('link', { name: 'Passwort vergessen?' }).click({ timeout: 5_000 });
        await page.locator('[name="forgotten_password[email]"]').fill('admin@example.org', { timeout: 5_000 });
        await page.getByRole('button', { name: 'Link senden' }).click({ timeout: 5_000 });

        await expect(page.getByText('Wenn die Adresse zu einem Konto gehört')).toBeVisible({ timeout: 15_000 });
        await expect.poll(() => mailsTo(request, 'admin@example.org'), { timeout: 10_000 })
            .toEqual([{ from: 'vorstand@example.org', subject: 'Neues Passwort für Vereinshafen' }]);
    });
});
