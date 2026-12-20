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
const PAYPAL = { name: 'PayPal Jugend', area: AREA, openingBalance: '0,00', openingDate: '01.01.2026' };

// Two camt.052 files of one IBAN with three and two booked entries.
const CAMT_ZIP = exportFile('umsaetze-camt052.zip');
const CAMT_PARTIES = ['Erika Musterfrau', 'Muster Hosting GmbH', 'Ole Tidemann', 'Segelmacherei Nordwind'];

// A German activity download: three readable rows and one Memo row.
const PAYPAL_CSV = exportFile('paypal-aktivitaet.csv');
const PAYPAL_PARTIES = ['Erika Beispiel', 'Max Muster'];

test('IMP_07', async ({ page }) => {
  await ensureAdmin(page);
  await login(page);
  await createArea(page, AREA);
  await createAccount(page, BANK);
  await createAccount(page, { ...PAYPAL, kind: 'paypal' });

  await test.step('camt ZIP for a bank account', async () => {
    await uploadExport(page, BANK.name, CAMT_ZIP);
    await expectPreviewCounts(page, { new: 5, known: 0, unreadable: 0 });
    await commitImport(page, 5);
    await expectBookingsListed(page, CAMT_PARTIES);
  });

  await test.step('PayPal CSV for a PayPal account', async () => {
    await uploadExport(page, PAYPAL.name, PAYPAL_CSV);
    await expectPreviewCounts(page, { new: 3, known: 0, unreadable: 1 });
    await commitImport(page, 3);
    await expectBookingsListed(page, PAYPAL_PARTIES);
  });

  await test.step('the same ZIP again is all known', async () => {
    await uploadExport(page, BANK.name, CAMT_ZIP);
    await expectPreviewCounts(page, { new: 0, known: 5, unreadable: 0 });
    await discardImport(page);
  });
});
