import { expect, test } from '@playwright/test';
import { STEP_TIMEOUT, ensureAdmin, login } from '../support/admin';
import { createMember, createTextField, expectMembersMenuEntry, memberRow, searchUntilGone } from '../support/members';
import { openModuleSwitch, switchOn } from '../support/modules';

const FIELD = 'Bootsname';
const VALUE = 'Seeschwalbe';
const MEMBER = { firstName: 'Svea', lastName: 'Ankerberg' };
// Has no value for the field, so the search has somebody to leave out.
const OTHER_MEMBER = { firstName: 'Hauke', lastName: 'Fockmast' };

test('MEM_08', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);

  await switchOn(page, 'members', await openModuleSwitch(page, 'members'));
  await expectMembersMenuEntry(page);

  await createTextField(page, FIELD);
  await createMember(page, MEMBER, { [FIELD]: VALUE });
  await createMember(page, OTHER_MEMBER);

  await page.goto('/members', { timeout: STEP_TIMEOUT });
  await expect(memberRow(page, MEMBER)).toBeVisible({ timeout: STEP_TIMEOUT });
  await expect(memberRow(page, OTHER_MEMBER)).toBeVisible({ timeout: STEP_TIMEOUT });

  await searchUntilGone(page, VALUE, OTHER_MEMBER);
  await expect(memberRow(page, MEMBER)).toContainText(VALUE, { timeout: STEP_TIMEOUT });
});
