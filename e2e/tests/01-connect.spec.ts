import { expect, test } from '@playwright/test';
import { field, login, saveOf, settings } from './shop';

test('the shop connects its key, saving it before the sync can use it', async ({ page }) => {
  await login(page);
  await settings(page);
  await field(page, 'api_key').fill('test-key');
  await page.locator('#logillo-test').click();
  await expect(page.locator('#logillo-test-result')).toHaveText(
    'Connected to Example Shop OÜ in Europe (EU North). Press Save to connect the shop with it.',
  );
  await saveOf(page, 'api_key').click();
  await expect(page.getByText('Connected to Logillo as Example Shop OÜ.')).toBeVisible();
});
