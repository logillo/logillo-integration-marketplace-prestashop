import { expect, test } from '@playwright/test';
import { admin, carrier, checkout, customer, login, placeOrder, script, sql } from './shop';

test('booking many orders at once says per order what happened, with the carrier\'s own reason', async ({ page, browser }) => {
  // Two courier orders, placed by a customer.
  for (let i = 0; i < 2; i++) {
    const shopper = await browser.newPage();
    await checkout(shopper);
    await customer(shopper);
    await carrier(shopper, 'Courier, economy').check({ force: true });
    await shopper.locator('button[name=confirmDeliveryOption]').click();
    await placeOrder(shopper);
    await shopper.close();
  }
  const ids = sql("SELECT id_order FROM ps_orders ORDER BY id_order DESC LIMIT 2").split('\n');
  const refs = Object.fromEntries(ids.map((id) => [id, sql(`SELECT reference FROM ps_orders WHERE id_order = ${id}`)]));
  await script({
    book: [{ status: 422, body: { error: { code: 'CARRIER_REJECTED', message: 'The carrier refused the booking.', requestId: 'req-e2e-1', details: [{ field: 'carrier', reason: 'Postcode 00000 is not served.' }] } } }],
  });

  await login(page);
  await admin(page, '/admin-dev/index.php?controller=AdminOrders');
  for (const id of ids) {
    // PrestaShop 8 draws its own box over a hidden checkbox, which gets the click.
    const box = page.locator(`input[name="order_orders_bulk[]"][value="${id}"]`);
    if (await box.isVisible()) {
      await box.check();
    } else {
      await box.dispatchEvent('click');
    }
    await expect(box).toBeChecked();
  }
  await page.getByRole('button', { name: 'Bulk actions' }).click();
  await page.getByRole('button', { name: 'Book with Logillo' }).click();

  const alerts = page.locator('.alert');
  await expect(alerts.filter({ hasText: 'Booked with Logillo:' })).toBeVisible();
  const refused = alerts.filter({ hasText: 'Not booked:' });
  await expect(refused).toHaveCount(1);
  await expect(refused).toContainText(
    'The carrier refused the booking. The carrier says: Postcode 00000 is not served. If this repeats, contact Logillo and quote: CARRIER_REJECTED, request req-e2e-1',
  );
  // The refused order is named by its reference.
  expect(Object.values(refs).some((ref) => ref !== '' && ref.length > 0)).toBe(true);
  await expect(refused).toContainText(new RegExp(Object.values(refs).join('|')));
  await expect(page.getByText('Read More')).toHaveCount(0);
});
