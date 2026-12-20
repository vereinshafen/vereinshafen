import { expect, type Locator, type Page } from '@playwright/test';
import { STEP_TIMEOUT } from './admin';

/** Deadline of one attempt to search; the list reacts 300 ms after the last key. */
const SEARCH_ATTEMPT_TIMEOUT = 4_000;

export interface MemberName {
  firstName: string;
  lastName: string;
}

/** What a test enters for a new member; the status by its name. */
export interface NewMember extends MemberName {
  nickname?: string;
  email?: string;
  status?: string;
}

/** Expects the menu entry of the member module, which is there once the module is switched on. */
export async function expectMembersMenuEntry(page: Page): Promise<void> {
  await expect(page.locator('#sidebar-menu').getByRole('link', { name: 'Mitglieder', exact: true })).toBeVisible({
    timeout: STEP_TIMEOUT,
  });
}

/** Creates a custom text field; a new field is shown in the member list unless that is switched off. */
export async function createTextField(page: Page, label: string): Promise<void> {
  await page.goto('/members/fields/new', { timeout: STEP_TIMEOUT });
  await page.locator('[name="label"]').fill(label, { timeout: STEP_TIMEOUT });
  await page.locator('select[name="type"]').selectOption('text', { timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Speichern' }).click({ timeout: STEP_TIMEOUT });
  // A refused form stays at its address.
  await expect(page).not.toHaveURL(/\/new$/, { timeout: STEP_TIMEOUT });
}

/** Creates a status that members can have. */
export async function createStatus(page: Page, name: string): Promise<void> {
  await page.goto('/members/statuses/new', { timeout: STEP_TIMEOUT });
  await page.locator('[name="name"]').fill(name, { timeout: STEP_TIMEOUT });
  await page.getByRole('button', { name: 'Speichern' }).click({ timeout: STEP_TIMEOUT });
  // A refused form stays at its address.
  await expect(page).not.toHaveURL(/\/new$/, { timeout: STEP_TIMEOUT });
}

/** Creates a member, with values for custom text fields by their label; expects to land on its page. */
export async function createMember(page: Page, member: NewMember, custom: Record<string, string> = {}): Promise<void> {
  await page.goto('/members/new', { timeout: STEP_TIMEOUT });
  await page.locator('[name="first_name"]').fill(member.firstName, { timeout: STEP_TIMEOUT });
  await page.locator('[name="last_name"]').fill(member.lastName, { timeout: STEP_TIMEOUT });
  if (member.nickname !== undefined) {
    await page.locator('[name="nickname"]').fill(member.nickname, { timeout: STEP_TIMEOUT });
  }
  if (member.email !== undefined) {
    await page.locator('[name="email"]').fill(member.email, { timeout: STEP_TIMEOUT });
  }
  if (member.status !== undefined) {
    await page.locator('select[name="status"]').selectOption({ label: member.status }, { timeout: STEP_TIMEOUT });
  }
  for (const [label, value] of Object.entries(custom)) {
    await page.getByLabel(label, { exact: true }).fill(value, { timeout: STEP_TIMEOUT });
  }
  await page.getByRole('button', { name: 'Speichern' }).click({ timeout: STEP_TIMEOUT });
  await expect(page).toHaveURL(/\/members\/\d+$/, { timeout: STEP_TIMEOUT });
}

/** The row of a member in the open member list. */
export function memberRow(page: Page, name: MemberName): Locator {
  return page.getByRole('row').filter({ hasText: `${name.lastName}, ${name.firstName}` });
}

/** Types into the search of the open member list until the list no longer shows the given member. */
export async function searchUntilGone(page: Page, text: string, gone: MemberName): Promise<void> {
  // Text typed before the script of the list is ready has no effect, so it is typed again.
  await expect(async () => {
    await page.getByRole('searchbox').fill(text, { timeout: SEARCH_ATTEMPT_TIMEOUT });
    await expect(memberRow(page, gone)).toHaveCount(0, { timeout: SEARCH_ATTEMPT_TIMEOUT });
  }).toPass({ timeout: STEP_TIMEOUT });
}
