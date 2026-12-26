import { test } from '@playwright/test';
import { ensureAdmin, login } from '../support/admin';
import { createAccount, createArea } from '../support/finance';
import {
  commitImport,
  discardImport,
  expectBookingsListed,
  expectPreviewCounts,
  exportFile,
  uploadExport,
} from '../support/import';

const AREA = 'Jugendgruppe';
const BANK = { name: 'Girokonto Jugend', area: AREA, openingBalance: '1.000,00', openingDate: '01.01.2026' };

// Two camt.052 files of one IBAN with three and two booked entries.
const CAMT_ZIP = exportFile('umsaetze-camt052.zip');
const CAMT_PARTIES = ['Erika Musterfrau', 'Muster Hosting GmbH', 'Ole Tidemann', 'Segelmacherei Nordwind'];

test('IMP_07', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);
  await createArea(page, AREA);
  await createAccount(page, BANK);

  await test.step('camt ZIP for a bank account', async () => {
    await uploadExport(page, BANK.name, CAMT_ZIP);
    await expectPreviewCounts(page, { new: 5, known: 0, unreadable: 0 });
    await commitImport(page, 5);
    await expectBookingsListed(page, CAMT_PARTIES);
  });

  await test.step('the same ZIP again is all known', async () => {
    await uploadExport(page, BANK.name, CAMT_ZIP);
    await expectPreviewCounts(page, { new: 0, known: 5, unreadable: 0 });
    await discardImport(page);
  });
});
