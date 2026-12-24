import { test } from '@playwright/test';
import { adminCredentials, login } from '../support/admin';
import { ensureInstalled } from '../support/hosting';
import { SecurityKey, addKey, saveAdminKey } from '../support/security_key';

const ADMIN_KEY = 'Schlüssel Vorstand';

// Playwright project hosting_keys: the environment without a command line, installed through the browser over HTTPS
// (e2e/compose.https.yaml and e2e/compose.https-hosting.yaml), so the installer writes the https address. The key
// registered here reaches the project hosting_keys_update through e2e/.state/.
test('IAM_23', async ({ page }) => {
  await ensureInstalled(page);
  await login(page);

  const key = await SecurityKey.attach(page);
  await addKey(page, adminCredentials().password, ADMIN_KEY);
  await saveAdminKey(await key.credential());
  await key.detach();
});
