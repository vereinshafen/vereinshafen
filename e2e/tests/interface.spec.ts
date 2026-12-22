import { expect, test } from '@playwright/test';
import { ensureAdmin, login, STEP_TIMEOUT } from '../support/admin';
import { createAccount, createArea, enterExpense } from '../support/finance';

// An area and an account of their own, so the bookings of the other specs are not touched.
const AREA = 'Jugendkutter';
const ACCOUNT = { name: 'Kasse Jugendkutter', area: AREA, openingBalance: '80,00', openingDate: '01.01.2026' };
const EXPENSE = {
  account: ACCOUNT.name,
  amount: '42,50',
  bookedOn: '28.02.2026',
  counterparty: 'Segelmacherei Nordwind',
  purpose: 'Reparatur Großsegel',
};

/** Deadline of one attempt to open the calendar; a click before the controller has connected opens nothing. */
const OPEN_ATTEMPT_TIMEOUT = 1_000;

test('UI_08', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);
  await createArea(page, AREA);
  await createAccount(page, ACCOUNT);

  await page.goto('/finance/bookings/new', { timeout: STEP_TIMEOUT });
  const field = page.locator('[name="booked_on"]');
  const calendar = page.locator('.air-datepicker.-active-');

  // A typed day sets the month the calendar opens on, so the day picked below is known.
  await field.fill('03.03.2026', { timeout: STEP_TIMEOUT });
  await field.press('Tab', { timeout: STEP_TIMEOUT });
  await expect(calendar).toBeHidden({ timeout: STEP_TIMEOUT });
  await expect(async () => {
    await field.click({ timeout: OPEN_ATTEMPT_TIMEOUT });
    await expect(calendar).toBeVisible({ timeout: OPEN_ATTEMPT_TIMEOUT });
  }).toPass({ timeout: STEP_TIMEOUT });

  await expect(calendar.locator('.air-datepicker-nav--title')).toContainText('März', { timeout: STEP_TIMEOUT });
  await expect(calendar.locator('.air-datepicker-nav--title')).toContainText('2026', { timeout: STEP_TIMEOUT });
  await expect(calendar.locator('.air-datepicker-body--day-name').first()).toHaveText('Mo', { timeout: STEP_TIMEOUT });

  await calendar
    .locator('.air-datepicker-cell.-day-:not(.-other-month-)', { hasText: /^15$/ })
    .click({ timeout: STEP_TIMEOUT });
  await expect(field).toHaveValue('15.03.2026', { timeout: STEP_TIMEOUT });

  // A booking with a date typed as TT.MM.JJJJ is saved with that day.
  await enterExpense(page, EXPENSE);
  await expect(page.locator('#content time[datetime="2026-02-28"]').first()).toHaveText('28.02.2026', {
    timeout: STEP_TIMEOUT,
  });
});
