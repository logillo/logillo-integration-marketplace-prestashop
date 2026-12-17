import { expect, test } from '@playwright/test';
import { field, login, settings } from './shop';

test('a key typed in but not saved holds Sync networks until it is saved', async ({ page }) => {
  await login(page);
  await settings(page);
  const sync = page.locator('#logillo-sync');
  await expect(sync).toBeEnabled();

  const key = field(page, 'api_key');
  await key.fill('another-key');
  await expect(sync).toBeDisabled();
  await expect(page.locator('#logillo-sync-unsaved')).toHaveText('Save the new key first: Sync networks uses the saved one.');

  // A key Logillo does not take is told as such.
  await page.locator('#logillo-test').click();
  await expect(page.locator('#logillo-test-result')).toHaveText("This key isn't accepted in Europe (EU North). Check the region and the key.");

  await key.fill('');
  await expect(sync).toBeEnabled();
  await expect(page.locator('#logillo-sync-unsaved')).toHaveText('');
});
