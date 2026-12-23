import { expect, type Locator, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';
import { insertPlaceholder, mailEditor } from './mail';
import type { MemberName } from './members';

/** Deadline for the delivery: the service `cron` runs at every full minute. */
const DELIVERY_TIMEOUT = 90_000;

/** Pause between two reloads of the page of a mailing. */
const RELOAD_INTERVAL = 2_000;

/** Deadline of one attempt to choose the recipients, and of one look at the reloaded page. */
const PREVIEW_ATTEMPT_TIMEOUT = 4_000;
const LOOK_TIMEOUT = 1_000;

/** Expects the menu entry of the mass mail module, which is there once the module is switched on. */
export async function expectMassMailMenuEntry(page: Page): Promise<void> {
  await expect(page.locator('#sidebar-menu').getByRole('link', { name: 'Serienmail', exact: true })).toBeVisible({
    timeout: STEP_TIMEOUT,
  });
}

/** Opens the compose page, ticks one status and expects the preview to show exactly these members. */
export async function chooseStatus(page: Page, status: string, members: MemberName[]): Promise<void> {
  // A choice made before the script of the page is ready has no effect, so each attempt starts afresh.
  await expect(async () => {
    await page.goto('/mass-mail/new', { timeout: STEP_TIMEOUT });
    // With the keyboard, because the design may lay the label over the input.
    await page.locator('[name="mailing[who]"][value="selection"]').press('Space', { timeout: PREVIEW_ATTEMPT_TIMEOUT });
    await page.getByRole('checkbox', { name: status }).press('Space', { timeout: PREVIEW_ATTEMPT_TIMEOUT });
    await expect(page.locator('[data-recipient-count]')).toHaveText(String(members.length), {
      timeout: PREVIEW_ATTEMPT_TIMEOUT,
    });
  }).toPass({ timeout: 2 * STEP_TIMEOUT });

  const shown = page.locator('[data-preview-recipient]');
  await expect(shown).toHaveCount(members.length, { timeout: STEP_TIMEOUT });
  for (const member of members) {
    await expect(ofMember(shown, member)).toHaveCount(1, { timeout: STEP_TIMEOUT });
  }
}

/** Writes subject and text in the editor; the text ends with the placeholder that the menu entry named by `button` inserts. */
export async function writeMail(
  page: Page,
  mail: { subject: string; text: string },
  placeholder: { button: string; inserts: string },
): Promise<void> {
  await page.locator('[name="mailing[subject]"]').fill(mail.subject, { timeout: STEP_TIMEOUT });
  const editor = await mailEditor(page, 'mailing[body]');
  await editor.area.click({ timeout: STEP_TIMEOUT });
  await page.keyboard.type(mail.text);
  await insertPlaceholder(page, editor, placeholder.button);
  await expect(editor.area).toHaveText(mail.text + placeholder.inserts, { timeout: STEP_TIMEOUT });
}

/** Chooses a file in the form and expects it among the attached ones. */
export async function attachFile(page: Page, file: { name: string; content: string }): Promise<void> {
  await page
    .locator('input[type="file"]')
    .setInputFiles(
      { name: file.name, mimeType: 'text/plain', buffer: Buffer.from(file.content) },
      { timeout: STEP_TIMEOUT },
    );
  await expect(page.locator('[data-attachment]').filter({ hasText: file.name })).toHaveCount(1, {
    timeout: STEP_TIMEOUT,
  });
}

/** Sends the written mail through the confirmation and expects to land on the page of the mailing. */
export async function sendAndConfirm(page: Page): Promise<void> {
  await page.getByRole('button', { name: 'Senden', exact: true }).click({ timeout: STEP_TIMEOUT });
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Jetzt senden', exact: true })
    .click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/mass-mail\/\d+$/, { timeout: STEP_TIMEOUT });
}

/** Reloads the open page of a mailing until it shows exactly these members, all with the state "gesendet". */
export async function waitUntilSent(page: Page, members: MemberName[]): Promise<void> {
  const recipients = page.locator('[data-recipient]');
  await expect(recipients).toHaveCount(members.length, { timeout: STEP_TIMEOUT });

  await expect(async () => {
    await page.reload({ timeout: STEP_TIMEOUT });
    await expect(page.locator('[data-recipient][data-state="sent"]')).toHaveCount(members.length, {
      timeout: LOOK_TIMEOUT,
    });
  }).toPass({ timeout: DELIVERY_TIMEOUT, intervals: [RELOAD_INTERVAL] });

  for (const member of members) {
    await expect(ofMember(recipients, member)).toContainText('gesendet', { timeout: STEP_TIMEOUT });
  }
}

/** The elements that name a member, whichever of the two names comes first. */
function ofMember(elements: Locator, name: MemberName): Locator {
  return elements.filter({ hasText: name.firstName }).filter({ hasText: name.lastName });
}
