import { expect, test } from '@playwright/test';
import { CLUB_NAME, STEP_TIMEOUT, ensureAdmin, login } from '../support/admin';
import { insertPlaceholder, mailEditor, receivedMail, saveMailSettings, sendTestMail } from '../support/mail';

// Neither is what the pages preset (the address of the administrator, the name of the club),
// so the mail shows that the entered values are used.
const RECIPIENT = 'testmail@example.org';
const SENDER = { address: 'vorstand@example.org', name: 'Vorstand' };

test('MAIL_01', async ({ page, request }) => {
  await ensureAdmin(page);
  await login(page);

  await saveMailSettings(page, SENDER);
  await sendTestMail(page, RECIPIENT);

  const mail = await receivedMail(request, RECIPIENT);
  expect(mail.To.map((to) => to.Address)).toEqual([RECIPIENT]);
  expect(mail.From).toEqual({ Name: SENDER.name, Address: SENDER.address });
  expect(`${mail.Subject}\n${mail.Text}`).toContain(CLUB_NAME);
});

test('MAIL_17', async ({ page, request }) => {
  // A recipient of its own, so the mail of MAIL_01 is never taken for this one.
  const recipient = 'vorlage@example.org';
  await ensureAdmin(page);
  await login(page);
  await saveMailSettings(page, SENDER);

  // The test mail template of the core; its placeholder is {{club_name}}.
  await page.goto('/system/mail/templates/core.test', { timeout: STEP_TIMEOUT });
  const editor = await mailEditor(page, 'body');

  // Formatted with the buttons: "fett" selected and made bold.
  await editor.area.click({ timeout: STEP_TIMEOUT });
  await page.keyboard.press('ControlOrMeta+A');
  await page.keyboard.type('Moin fett von ');
  for (let i = 0; i < ' von '.length; i++) {
    await page.keyboard.press('ArrowLeft');
  }
  for (let i = 0; i < 'fett'.length; i++) {
    await page.keyboard.press('Shift+ArrowLeft');
  }
  await editor.button('bold').click({ timeout: STEP_TIMEOUT });
  await expect(editor.area.locator('strong')).toHaveText('fett', { timeout: STEP_TIMEOUT });
  await editor.area.click({ timeout: STEP_TIMEOUT });
  await page.keyboard.press('ControlOrMeta+End');

  // A placeholder put in with its menu.
  await insertPlaceholder(page, editor, '{{club_name}}');
  await expect(editor.area).toContainText('{{club_name}}', { timeout: STEP_TIMEOUT });

  // To the HTML source, edited there, and back.
  await editor.button('source').click({ timeout: STEP_TIMEOUT });
  await expect(editor.source).toBeVisible({ timeout: STEP_TIMEOUT });
  const source = await editor.source.inputValue({ timeout: STEP_TIMEOUT });
  expect(source).toContain('<strong>fett</strong>');
  expect(source).toContain('{{club_name}}');
  await editor.source.fill(`${source}<p><em>Quelle</em></p>`, { timeout: STEP_TIMEOUT });
  await editor.button('source').click({ timeout: STEP_TIMEOUT });
  await expect(editor.area.locator('em')).toHaveText('Quelle', { timeout: STEP_TIMEOUT });
  await expect
    .poll(() => editor.field.inputValue(), { timeout: STEP_TIMEOUT })
    .toContain('<em>Quelle</em>');

  // The test mail of what stands in the form, not saved.
  await page.getByLabel('Empfänger').fill(recipient, { timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Testmail senden' }).click({ timeout: STEP_TIMEOUT });

  const mail = await receivedMail(request, recipient);
  expect(mail.HTML).toContain('<strong>fett</strong>');
  expect(mail.HTML).toContain('<em>Quelle</em>');
  expect(mail.HTML).toContain('club_name');
  // The frame: the skeleton of the core and, with no logo and no texts, the club name above the content.
  expect(mail.HTML).toMatch(/<html[\s>]/i);
  const club = mail.HTML.indexOf(CLUB_NAME);
  expect(club, 'the club name of the frame').toBeGreaterThanOrEqual(0);
  expect(club).toBeLessThan(mail.HTML.indexOf('<strong>fett</strong>'));
  // The text part.
  expect(mail.Text).toContain('fett');
  expect(mail.Text).toContain('Quelle');
  expect(mail.Text).not.toContain('<strong>');
});
