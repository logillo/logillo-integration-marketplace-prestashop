import { expect, test } from '@playwright/test';
import { field, login, saveOf, settings } from './shop';

test('the collection address completes setup, and the sync adds the carriers switched off', async ({ page }) => {
  await login(page);
  await settings(page);
  await expect(page.getByText('Fill in: Contact person, Contact phone, Street, City, Postcode, Country')).toBeVisible();
  await field(page, 'pickup_contact_name').fill('Example Person');
  await field(page, 'pickup_phone').fill('+372 5555 5555');
  await field(page, 'pickup_street1').fill('Example street 1');
  await field(page, 'pickup_postcode').fill('10111');
  await field(page, 'pickup_city').fill('Tallinn');
  await field(page, 'pickup_country').selectOption('EE');
  // The price the sync gives a parcel terminal carrier it adds.
  await field(page, 'terminal_default_price').fill('2.99');
  await saveOf(page, 'pickup_city').click();
  await expect(page.getByText('Example street 1, 10111 Tallinn, EE')).toBeVisible();
  // The first sync runs by itself once setup is done, then the page reloads.
  // The three courier speeds and the network a service delivers to.
  await expect(page.getByText('4 added, none switched on yet: set their prices and switch them on in Shipping → Carriers.')).toBeVisible({ timeout: 60_000 });
});
