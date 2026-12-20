import { expect, test } from '@playwright/test';
import { CLUB_NAME, ensureAdmin, login } from '../support/admin';
import { receivedMail, saveMailSettings, sendTestMail } from '../support/mail';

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
