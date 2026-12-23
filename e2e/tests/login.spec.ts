import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin, login, logout } from '../support/admin';
import {
  createLoginRole,
  grantRole,
  invitationPath,
  loginAsMember,
  sendInvitation,
  setPasswordFromInvitation,
} from '../support/login';
import { saveMailSettings } from '../support/mail';
import { createMember } from '../support/members';
import {
  currentStep,
  enterCode,
  enterRecoveryCode,
  expectRecoveryCodeRefused,
  passwordStep,
  setUpAuthenticatorApp,
  totpCode,
} from '../support/second_factor';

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
  await createMember(page, MEMBER);
  await grantRole(page, ROLE);
  await sendInvitation(page);
  await logout(page);

  const path = await invitationPath(request, MEMBER.email);
  await setPasswordFromInvitation(page, path, PASSWORD);
  await loginAsMember(page, MEMBER.email, PASSWORD, MEMBER);
});

const APP_ROLE = 'Mitglied mit Authenticator-App';
const APP_MEMBER = { firstName: 'Hauke', lastName: 'Ankerkette', email: 'hauke.ankerkette@example.org' };
const APP_PASSWORD = 'Ankerkette-im-Schlick-17';

test('IAM_21', async ({ page, request }) => {
  // The invitation leaves with the next background run, which starts at the full minute.
  test.setTimeout(150_000);

  await ensureAdmin(page);
  await login(page);
  await saveMailSettings(page, SENDER);
  await expect(page.getByText('Die Mail-Einstellungen sind gespeichert.')).toBeVisible({ timeout: STEP_TIMEOUT });

  await createLoginRole(page, APP_ROLE);
  await createMember(page, APP_MEMBER);
  await grantRole(page, APP_ROLE);
  await sendInvitation(page);
  await logout(page);

  const path = await invitationPath(request, APP_MEMBER.email);
  await setPasswordFromInvitation(page, path, APP_PASSWORD);
  await loginAsMember(page, APP_MEMBER.email, APP_PASSWORD, APP_MEMBER);

  const app = await setUpAuthenticatorApp(page, APP_PASSWORD);
  await logout(page);

  // A code works once, so the login takes the step after the one of the set-up; the server also accepts the next step.
  await passwordStep(page, APP_MEMBER.email, APP_PASSWORD);
  await enterCode(page, totpCode(app.secret, Math.max(currentStep(), app.usedStep + 1)), APP_MEMBER);
  await logout(page);

  const recoveryCode = app.recoveryCodes[0];
  await passwordStep(page, APP_MEMBER.email, APP_PASSWORD);
  await enterRecoveryCode(page, recoveryCode, APP_MEMBER);
  await logout(page);

  await passwordStep(page, APP_MEMBER.email, APP_PASSWORD);
  await expectRecoveryCodeRefused(page, recoveryCode, APP_MEMBER);
});
