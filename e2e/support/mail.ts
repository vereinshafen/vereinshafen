import { expect, type APIRequestContext, type Locator, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';

/** The API of the test mail server, the service `mailpit` in e2e/compose.e2e.yaml. */
const MAILPIT_API = 'http://mailpit:8025/api/v1';

/** Deadline of one call of that API; a call that hangs must not use up the whole waiting step. */
const API_TIMEOUT = 5_000;

export interface Sender {
  address: string;
  name: string;
}

interface MailpitAddress {
  Name: string;
  Address: string;
}

interface MailpitAttachment {
  PartID: string;
  FileName: string;
}

/** The part of a message of the Mailpit API that the tests use. */
export interface ReceivedMail {
  ID: string;
  From: MailpitAddress;
  To: MailpitAddress[];
  Subject: string;
  /** The text/html part. */
  HTML: string;
  /** The text/plain part. */
  Text: string;
  Attachments: MailpitAttachment[];
}

/** The editor of formatted mail text that replaces the textarea with the given name. */
export interface MailEditor {
  /** The editor with its toolbar. */
  container: Locator;
  /** The hidden textarea the form sends; it holds the HTML. */
  field: Locator;
  /** The editing area. */
  area: Locator;
  /** The textarea of the HTML source view. */
  source: Locator;
  /** A button of the toolbar by its control name (`bold`, `source`, ...). */
  button(control: string): Locator;
}

/** Waits until the editor of the field is ready and returns its parts. */
export async function mailEditor(page: Page, name: string): Promise<MailEditor> {
  const field = page.locator(`textarea[name="${name}"]`);
  const container = page.locator(`:has(> textarea[name="${name}"]) .jodit-container`);
  const editor: MailEditor = {
    container,
    field,
    area: container.locator('.jodit-wysiwyg[contenteditable="true"]'),
    source: container.locator('.jodit-source textarea'),
    button: (control) => container.locator(`[data-ref="${control}"] button`).first(),
  };
  await expect(editor.area).toBeVisible({ timeout: STEP_TIMEOUT });
  return editor;
}

/** Puts a placeholder in at the cursor with the menu "Platzhalter" of the editor. */
export async function insertPlaceholder(page: Page, editor: MailEditor, placeholder: string): Promise<void> {
  await editor.container
    .getByRole('button', { name: /Platzhalter/ })
    .first()
    .click({ timeout: STEP_TIMEOUT });
  // The menu is opened outside the editor, at the end of the page.
  await page.locator('.jodit-popup').getByText(placeholder, { exact: true }).click({ timeout: STEP_TIMEOUT });
}

/** Enters the test mail server (no encryption, no login) on the settings page and saves. */
export async function saveMailSettings(page: Page, sender: Sender): Promise<void> {
  await page.goto('/system/mail/settings', { timeout: STEP_TIMEOUT });
  await page.locator('[name="host"]').fill('mailpit', { timeout: STEP_TIMEOUT });
  await page.locator('[name="port"]').fill('1025', { timeout: STEP_TIMEOUT });
  await page.locator('select[name="encryption"]').selectOption('none', { timeout: STEP_TIMEOUT });
  await page.locator('[name="from_address"]').fill(sender.address, { timeout: STEP_TIMEOUT });
  await page.locator('[name="from_name"]').fill(sender.name, { timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Speichern' }).click({ timeout: STEP_TIMEOUT });
}

/** Sends a test mail from the settings page; its form is there as soon as the settings are stored. */
export async function sendTestMail(page: Page, recipient: string): Promise<void> {
  await page.locator('[name="recipient"]').fill(recipient, { timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Testmail senden' }).click({ timeout: STEP_TIMEOUT });
}

/** Waits until the test mail server has a mail for the recipient and returns it. */
export async function receivedMail(request: APIRequestContext, recipient: string): Promise<ReceivedMail> {
  let id = '';
  await expect(async () => {
    const found = await request.get(`${MAILPIT_API}/search`, {
      params: { query: `to:"${recipient}"` },
      timeout: API_TIMEOUT,
    });
    expect(found.ok()).toBe(true);
    const { messages } = (await found.json()) as { messages: { ID: string }[] };
    expect(messages, `mails for ${recipient}`).toHaveLength(1);
    id = messages[0].ID;
  }).toPass({ timeout: STEP_TIMEOUT });

  const message = await request.get(`${MAILPIT_API}/message/${id}`, { timeout: API_TIMEOUT });
  expect(message.ok()).toBe(true);
  return (await message.json()) as ReceivedMail;
}

/** The files of a received mail with their content, in their order. */
export async function receivedFiles(
  request: APIRequestContext,
  mail: ReceivedMail,
): Promise<{ name: string; content: string }[]> {
  const files = [];
  for (const attachment of mail.Attachments) {
    const part = await request.get(`${MAILPIT_API}/message/${mail.ID}/part/${attachment.PartID}`, {
      timeout: API_TIMEOUT,
    });
    expect(part.ok()).toBe(true);
    files.push({ name: attachment.FileName, content: (await part.body()).toString('utf8') });
  }
  return files;
}
