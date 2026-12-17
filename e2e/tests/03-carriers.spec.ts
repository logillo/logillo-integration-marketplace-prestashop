import { expect, test } from '@playwright/test';
import { admin, login, sql } from './shop';

const ours = ['Courier, economy', 'Courier, standard', 'Courier, express', 'Example Lockers parcel terminal'];

test('the merchant switches the Logillo carriers on in Shipping → Carriers', async ({ page }) => {
  await login(page);
  await admin(page, '/admin-dev/index.php?controller=AdminCarriers');
  for (const name of ours) {
    // PrestaShop 9's grid has a switch; PrestaShop 8's list a status link.
    await page.locator('table tbody tr').filter({ hasText: name }).locator('.column-active .ps-togglable-row, a[href*="statuscarrier"]').click();
    await expect.poll(() => sql(`SELECT active FROM ps_carrier WHERE deleted = 0 AND name = '${name}'`)).toBe('1');
    await page.waitForLoadState('networkidle');
  }
  const active = sql("SELECT GROUP_CONCAT(name ORDER BY id_carrier SEPARATOR '|') FROM ps_carrier WHERE deleted = 0 AND active = 1 AND external_module_name = 'logilloshipping'");
  expect(active.split('|')).toEqual(ours);
});
