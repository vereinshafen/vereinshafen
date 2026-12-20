import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin, login } from '../support/admin';
import { receivedMail, saveMailSettings } from '../support/mail';
import { chooseStatus, expectMassMailMenuEntry, sendAndConfirm, waitUntilSent, writeMail } from '../support/mass_mail';
import { createMember, createStatus, expectMembersMenuEntry } from '../support/members';
import { ensureSwitchedOn } from '../support/modules';

const SENDER = { address: 'vorstand@example.org', name: 'Vorstand' };
const STATUS = 'Regattacrew';
const WITH_NICKNAME = {
  firstName: 'Charlotte',
  lastName: 'Kielholz',
  nickname: 'Lotti',
  email: 'charlotte.kielholz@example.org',
  status: STATUS,
};
// Is addressed by the first name instead.
const WITHOUT_NICKNAME = {
  firstName: 'Enno',
  lastName: 'Tidemann',
  email: 'enno.tidemann@example.org',
  status: STATUS,
};
// Does not have the status, so the selection has somebody to leave out.
const NOT_CHOSEN = { firstName: 'Gesa', lastName: 'Priel', email: 'gesa.priel@example.org' };
const CHOSEN = [WITH_NICKNAME, WITHOUT_NICKNAME];
const MAIL = { subject: 'Treffen vor der Regatta', text: 'Wir treffen uns um neun Uhr am Steg. Ahoi ' };

test('MASS_05', async ({ page, request }) => {
  // The mails leave with the next background run, which starts at the full minute.
  test.setTimeout(150_000);

  await ensureAdmin(page);
  await login(page);
  await saveMailSettings(page, SENDER);
  await expect(page.getByText('Die Mail-Einstellungen sind gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });

  await ensureSwitchedOn(page, 'members');
  await expectMembersMenuEntry(page);
  await ensureSwitchedOn(page, 'mass_mail');
  await expectMassMailMenuEntry(page);

  await createStatus(page, STATUS);
  for (const member of [...CHOSEN, NOT_CHOSEN]) {
    await createMember(page, member);
  }

  await chooseStatus(page, STATUS, CHOSEN);
  await writeMail(page, MAIL, { button: 'Spitzname', inserts: '{{nickname}}' });
  await sendAndConfirm(page);
  await waitUntilSent(page, CHOSEN);

  // Nothing is under way any more, so a second mail to the same member would be there by now.
  for (const [member, addressedAs] of [[WITH_NICKNAME, 'Lotti'], [WITHOUT_NICKNAME, 'Enno']] as const) {
    const mail = await receivedMail(request, member.email);
    expect(mail.To.map((to) => to.Address)).toEqual([member.email]);
    expect(mail.Subject).toBe(MAIL.subject);
    expect(mail.Text).toContain(`${MAIL.text}${addressedAs}`);
  }
});
