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

const SENDER = { address: 'vorstand@example.org', name: 'Vorstand' };
const ROLE = 'Mitglied mit Anmeldung';
const MEMBER = { firstName: 'Wiebke', lastName: 'Achterdeck', email: 'wiebke.achterdeck@example.org' };
const PASSWORD = 'Kielwasser-am-Steg-42';

test('IAM_09', async ({ page, request }) => {
  // The invitation leaves with the next background run, which starts at the full minute.
  test.setTimeout(150_000);

  await ensureAdmin(page);
  await login(page);
  await saveMailSettings(page, SENDER);
  await expect(page.getByText('Die Mail-Einstellungen sind gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });

  await createLoginRole(page, ROLE);
  await switchMemberLoginOn(page);
  await createMember(page, MEMBER);
  await grantRole(page, ROLE);
  await sendInvitation(page);
  await logout(page);

  const path = await invitationPath(request, MEMBER.email);
  await setPasswordFromInvitation(page, path, PASSWORD);
  await loginAsMember(page, MEMBER.email, PASSWORD, MEMBER);
});
