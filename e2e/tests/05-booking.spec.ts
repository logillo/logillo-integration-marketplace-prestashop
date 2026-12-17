import { expect, test } from '@playwright/test';
import { admin, login, newestOrder, note, orderPage, requests, script, sql } from './shop';

const box = (page) => page.locator('#logillo-order-box');

test('the merchant books a terminal order, downloads its label and reads its status', async ({ page }) => {
  const id = newestOrder('terminal');
  const reference = sql(`SELECT reference FROM ps_orders WHERE id_order = ${id}`);
  await login(page);
  await admin(page, orderPage(id));
  await box(page).getByRole('link', { name: 'Book with Logillo' }).click();
  await expect(box(page)).toContainText(`Order ${reference} booked with Logillo: BKG-TEST-0001.`);

  // The quote booked is the one priced to the terminal the customer picked,
  // and the booking carries the phone given under the picker.
  const sent = await requests();
  expect(sent.some((r) => r.uri.endsWith('/shipment-pricings') && r.body.deliveryPickupPointPlaceId === 'place-tln-1')).toBe(true);
  expect(sent.filter((r) => r.uri.endsWith('/shipment-bookings')).pop()!.body.deliveryContactPhone).toBe('+372 5555 5556');

  const label = page.context().waitForEvent('response', (r) => r.url().includes('action=label'));
  await box(page).getByRole('link', { name: 'Download label' }).click().catch(() => undefined);
  expect((await label).headers()['content-type']).toContain('application/pdf');

  await admin(page, orderPage(id));
  await box(page).getByRole('link', { name: 'Refresh status' }).click();
  await expect(box(page)).toContainText('Logillo status: In transit.');
});

test('a refused booking tells the merchant what to do, in full and in the order note', async ({ page }) => {
  const id = newestOrder('courier');
  await script({ book: [{ status: 422, body: { error: { code: 'PICKUP_POINT_CONTACT_PHONE_REQUIRED', message: 'A delivery to a pickup point needs the phone of the person who collects it (deliveryContactPhone).' } } }] });
  await login(page);
  await admin(page, orderPage(id));
  await box(page).getByRole('link', { name: 'Book with Logillo' }).click();
  const text = "The delivery address has no phone number, and the parcel terminal sends its pickup code to it. Add the customer's phone to the delivery address, then book again.";
  // Shown whole: the back office folds a long alert text behind "Read More".
  await expect(box(page).locator('.alert')).toHaveText(text);
  await expect(box(page).getByText('Read More')).toHaveCount(0);
  expect(note(id)).toContain(`Logillo booking failed: ${text}`);
});

test('a price Logillo no longer takes is priced again and booked', async ({ page }) => {
  const id = newestOrder('courier');
  await script({ book: [{ status: 409, body: { error: { code: 'SERVICE_NOT_ACTIVE', message: 'The carrier service is not active.' } } }] });
  await login(page);
  await admin(page, orderPage(id));
  await box(page).getByRole('link', { name: 'Book with Logillo' }).click();
  await expect(box(page)).toContainText('booked with Logillo: BKG-TEST-0001.');
  expect(note(id)).toContain('Logillo priced the order again');
});
