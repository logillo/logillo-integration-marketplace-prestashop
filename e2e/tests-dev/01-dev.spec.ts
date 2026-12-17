import { expect, test } from '@playwright/test';
import { admin, carrier, checkout, customer, field, login, newestOrder, orderPage, placeOrder, saveOf, settings, sql } from '../tests/shop';

// Against Logillo's development API, as the test company "Plugin E2E OÜ (dev
// test)", whose contract has only the demo carrier. Prices and terminals are
// dev's own, so the tests check that they come, not what they are. Only the
// parcel terminal order is booked: a demo network's terminal is always the
// demo carrier, while a courier speed takes the cheapest carrier there is.
const key = process.env.LOGILLO_DEV_API_KEY || '';
const company = 'Plugin E2E OÜ (dev test)';
const region = 'Development (Logillo testing)';

test.beforeAll(() => {
  expect(key, 'LOGILLO_DEV_API_KEY: the test company\'s dev key').not.toBe('');
});

test('the shop connects to dev as the test company and syncs its networks', async ({ page }) => {
  await login(page);
  await settings(page);
  await field(page, 'api_key').fill(key);
  await field(page, 'region').selectOption({ label: region });
  await page.locator('#logillo-test').click();
  await expect(page.locator('#logillo-test-result')).toHaveText(`Connected to ${company} in ${region}. Press Save to connect the shop with it.`);
  await saveOf(page, 'api_key').click();
  await expect(page.getByText(`Connected to Logillo as ${company}.`)).toBeVisible();

  await field(page, 'pickup_contact_name').fill('Example Person');
  await field(page, 'pickup_phone').fill('+372 5555 5555');
  await field(page, 'pickup_street1').fill('Example street 1');
  await field(page, 'pickup_postcode').fill('10111');
  await field(page, 'pickup_city').fill('Tallinn');
  await field(page, 'pickup_country').selectOption('EE');
  await field(page, 'terminal_default_price').fill('2.99');
  await saveOf(page, 'pickup_city').click();
  await expect(page.getByText(/added, none switched on yet/)).toBeVisible({ timeout: 120_000 });
});

test('the merchant switches on the Logillo carriers', async ({ page }) => {
  const ours = sql("SELECT GROUP_CONCAT(name SEPARATOR '|') FROM ps_carrier WHERE deleted = 0 AND external_module_name = 'logilloshipping'").split('|');
  expect(ours.some((name) => /^Demo .* parcel terminal$/.test(name)), ours.join(', ')).toBe(true);
  await login(page);
  await admin(page, '/admin-dev/index.php?controller=AdminCarriers');
  for (const name of ours) {
    await page.locator('table tbody tr').filter({ hasText: name }).locator('.column-active .ps-togglable-row, a[href*="statuscarrier"]').click();
    await expect.poll(() => sql(`SELECT active FROM ps_carrier WHERE deleted = 0 AND name = '${name}'`)).toBe('1');
    await page.waitForLoadState('networkidle');
  }
});

test('checkout shows dev\'s live courier prices, and a terminal order is placed', async ({ page }) => {
  await checkout(page);
  await customer(page, '');
  const delivery = page.locator('#checkout-delivery-step');
  await expect(delivery.locator('.delivery-option, .delivery-options__item, .js-delivery-option').filter({ hasText: /Courier, / }).first()).toContainText(/€\s?\d/);

  const terminal = (await delivery.locator('.delivery-option, .delivery-options__item, .js-delivery-option').filter({ hasText: /Demo .* parcel terminal/ }).first().innerText()).match(/Demo .* parcel terminal/)![0];
  await carrier(page, terminal).check({ force: true });
  // Each terminal carrier has its own picker: the chosen carrier's.
  const id = sql(`SELECT id_carrier FROM ps_carrier WHERE deleted = 0 AND name = '${terminal}'`);
  const picker = page.locator(`#logillo-terminal-${id}-input`);
  await picker.click();
  await page.locator(`#logillo-terminal-${id}-list [role=option]`).first().click();
  await page.locator('input[name^="logillo_phone"]:visible').fill('+372 5555 5556');
  await page.locator('button[name=confirmDeliveryOption]').click();
  await placeOrder(page);
});

test('the terminal order books on dev\'s demo carrier, with a label and a status', async ({ page }) => {
  const id = newestOrder('terminal');
  expect(id, 'the terminal order').not.toBe('');
  await login(page);
  await admin(page, orderPage(id));
  const box = page.locator('#logillo-order-box');
  await box.getByRole('link', { name: 'Book with Logillo' }).click();
  await expect(box).toContainText(/booked with Logillo: BKG-/, { timeout: 60_000 });

  const label = page.context().waitForEvent('response', (r) => r.url().includes('action=label'), { timeout: 60_000 });
  await box.getByRole('link', { name: 'Download label' }).click().catch(() => undefined);
  expect((await label).headers()['content-type']).toMatch(/application\/pdf|image\/|zpl/);

  await admin(page, orderPage(id));
  await page.locator('#logillo-order-box').getByRole('link', { name: 'Refresh status' }).click();
  await expect(page.locator('#logillo-order-box')).toContainText(/Logillo status: /, { timeout: 60_000 });
});
