import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin, login, logout } from '../support/admin';
import {
  createLoginRole,
  grantRole,
  invitationPath,
  loginAsMember,
  sendInvitation,
  setPasswordFromInvitation,
  switchMemberLoginOn,
} from '../support/login';
import { saveMailSettings } from '../support/mail';
import { createMember } from '../support/members';
import { changeOwnStreet, expectChangeEntry, setStreet, switchSelfServiceOn } from '../support/self_service';

const SENDER = { address: 'vorstand@example.org', name: 'Vorstand' };
// Another name than the role of IAM_09, which may exist in the same installation.
const ROLE = 'Mitglied mit eigenen Daten';
const MEMBER = { firstName: 'Hauke', lastName: 'Steuerbord', email: 'hauke.steuerbord@example.org' };
const PASSWORD = 'Ankerkette-im-Hafen-17';

test('SELF_04', async ({ page, request }) => {
  // The invitation leaves with the next background run, which starts at the full minute.
  test.setTimeout(150_000);

  await ensureAdmin(page);
  await login(page);
  await saveMailSettings(page, SENDER);
  await expect(page.getByText('Die Mail-Einstellungen sind gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });

  await createLoginRole(page, ROLE);
  await switchMemberLoginOn(page);
  await switchSelfServiceOn(page);
  await createMember(page, MEMBER);
  await setStreet(page, 'Am Alten Hafen 7');
  const memberPage = page.url();
  await grantRole(page, ROLE);
  await sendInvitation(page);
  await logout(page);

  const path = await invitationPath(request, MEMBER.email);
  await setPasswordFromInvitation(page, path, PASSWORD);
  await loginAsMember(page, MEMBER.email, PASSWORD, MEMBER);
  await changeOwnStreet(page, 'Hafenweg 3');
  await logout(page);

  await login(page);
  await page.goto(memberPage, { timeout: STEP_TIMEOUT });
  await expectChangeEntry(page, MEMBER, 'Straße');
});
