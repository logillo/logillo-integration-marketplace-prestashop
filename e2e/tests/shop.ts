import { execFileSync } from 'node:child_process';
import { expect, Page } from '@playwright/test';
import path from 'node:path';

/** The stand-in API, as the tests reach it. */
export const mock = `http://localhost:${process.env.E2E_MOCK_PORT || 9199}`;

/** Makes the stand-in answer the next calls of a kind as given, once each. */
export async function script(answers: Record<string, { status: number; body?: unknown }[]>) {
  const response = await fetch(`${mock}/__script`, { method: 'POST', body: JSON.stringify(answers) });
  expect(response.status).toBe(204);
}

/** The requests the module sent to the stand-in, oldest first. */
export async function requests(): Promise<{ method: string; uri: string; body: any }[]> {
  const text = await (await fetch(`${mock}/__requests`)).text();
  return text.split('\n').filter(Boolean).map((line) => JSON.parse(line));
}

/** A query on the shop's database, for what the merchant sees elsewhere. */
export function sql(query: string): string {
  return execFileSync(
    'docker',
    ['compose', '-f', path.join(__dirname, '..', 'docker-compose.yml'), 'exec', '-T', 'db', 'mariadb', '-uroot', '-pe2e-root-password', '-N', 'prestashop', '-e', query],
    { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] },
  ).trim();
}

/** Logs in to the back office. */
export async function login(page: Page) {
  // PrestaShop 8's login form submits through its own script: wait for it.
  await page.goto('/admin-dev/index.php', { waitUntil: 'networkidle' });
  await page.getByLabel('Email address').first().fill('admin@example.com'); // the second is the forgotten-password form's
  await page.getByLabel('Password').fill('e2e-admin-password');
  await page.getByRole('button', { name: /log in/i }).click();
  await expect(page).not.toHaveURL(/login/i); // 9 says /login, 8 says AdminLogin
}

/**
 * Opens a back-office page by its address. PrestaShop 8 asks to confirm an
 * address typed without its security token, as a merchant's own links carry.
 */
export async function admin(page: Page, address: string) {
  await page.goto(address);
  const risk = page.getByText('I understand the risks and I really want to display this page');
  if (await risk.isVisible()) {
    await risk.click();
  }
}

/** The module's settings page. */
export async function settings(page: Page) {
  await admin(page, '/admin-dev/index.php?controller=AdminModules&configure=logilloshipping');
  await expect(field(page, 'api_key')).toBeVisible();
}

/** A settings field by its name: PrestaShop's form labels are not tied to their inputs. */
export function field(page: Page, name: string) {
  return page.locator(`[name="${name}"]`);
}

/** The Save button of the settings panel that holds the field. */
export function saveOf(page: Page, name: string) {
  return page.locator('.panel').filter({ has: field(page, name) }).getByRole('button', { name: 'Save' });
}

/** A guest's cart with the first demo product, at the checkout's first step. */
export async function checkout(page: Page) {
  await page.goto('/index.php?id_product=1&controller=product');
  await page.getByRole('button', { name: /add to cart/i }).first().click();
  await expect(page.getByText(/added to your (shopping )?cart/i).first()).toBeVisible();
  await page.goto('/index.php?controller=order');
}

/** The personal information and address steps of a customer in Tallinn. */
export async function customer(page: Page, phone = '+372 5555 5556') {
  await page.locator('[name=firstname]').first().fill('Example');
  await page.locator('[name=lastname]').first().fill('Customer');
  await page.locator('#checkout-personal-information-step [name=email]:visible').fill(`customer${Date.now()}@example.com`);
  for (const box of ['psgdpr', 'customer_privacy']) {
    const check = page.locator(`#checkout-personal-information-step [name=${box}]`);
    if (await check.count()) await check.check();
  }
  await page.locator('#checkout-personal-information-step button[name=continue]:visible').click();

  // The shop's default country may be another: the customer picks Estonia,
  // and the form redraws itself for it.
  const country = page.locator('[name=id_country]');
  if ((await country.count()) && (await country.inputValue()) !== (await country.locator('option', { hasText: 'Estonia' }).getAttribute('value'))) {
    await country.selectOption({ label: 'Estonia' });
    await page.waitForLoadState('networkidle');
  }
  await page.locator('[name=address1]').fill('Example street 5');
  await page.locator('[name=postcode]').fill('10111');
  await page.locator('[name=city]').fill('Tallinn');
  if (phone) await page.locator('[name=phone]').fill(phone);
  await page.locator('button[name=confirm-addresses]').click();
}

/** The delivery option of a carrier, by its name. */
export function carrier(page: Page, name: string) {
  return page.locator('.delivery-option, .delivery-options__item, .js-delivery-option').filter({ hasText: name }).locator('input[type=radio]');
}

/** Chooses a carrier and waits for PrestaShop to save the choice, as a
 * customer would before clicking Continue: Continue during that save can lose
 * the step. */
export async function choose(page: Page, name: string) {
  const radio = carrier(page, name);
  if (await radio.isChecked()) {
    return;
  }
  const saved = page.waitForResponse((r) => r.url().includes('action=selectDeliveryOption'));
  await radio.check({ force: true });
  await saved;
}

/** Pays by bank wire, accepts the terms and places the order. */
export async function placeOrder(page: Page) {
  await page.getByLabel(/pay by bank wire/i).check();
  await page.locator('[name="conditions_to_approve[terms-and-conditions]"]').check();
  await page.locator('#payment-confirmation button[type=submit], .js-payment-confirmation button[type=submit]').first().click();
  await expect(page.getByText(/your order is confirmed/i).first()).toBeVisible({ timeout: 30_000 });
}

/** The newest order of a kind (courier, terminal), as the module keeps it. */
export function newestOrder(kind: string): string {
  return sql(`SELECT id_order FROM ps_logillo_order WHERE kind = '${kind}' ORDER BY id_order DESC LIMIT 1`);
}

/** The order's page in the back office. */
export function orderPage(id: string): string {
  return `/admin-dev/index.php?controller=AdminOrders&id_order=${id}&vieworder=1`;
}

/** The order's own note, where the module writes. */
export function note(id: string): string {
  return sql(`SELECT note FROM ps_orders WHERE id_order = ${id}`).replace(/\\n/g, '\n');
}
