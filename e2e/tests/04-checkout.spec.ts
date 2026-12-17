import { expect, test } from '@playwright/test';
import { carrier, checkout, customer, placeOrder } from './shop';

const delivery = (page) => page.locator('#checkout-delivery-step');
const option = (page, name: string) => delivery(page).locator('.delivery-option, .delivery-options__item, .js-delivery-option').filter({ hasText: name });

test('checkout offers the courier at live prices and the terminal at the shop\'s price', async ({ page }) => {
  await checkout(page);
  await customer(page);
  await expect(option(page, 'Courier, economy')).toContainText('€6.49');
  await expect(option(page, 'Courier, standard')).toContainText('€7.89');
  await expect(option(page, 'Courier, express')).toContainText('€18.90');
  await expect(option(page, 'Example Lockers parcel terminal')).toContainText('€2.99');
});

test('a terminal order asks for the phone under the picker, and the customer picks with the mouse', async ({ page }) => {
  await checkout(page);
  await customer(page, '');
  await carrier(page, 'Example Lockers parcel terminal').check({ force: true });

  const picker = page.getByRole('combobox', { name: 'Choose a parcel terminal' });
  await picker.click();
  await picker.fill('Tallinn');
  await page.getByRole('option', { name: /Harbour locker/ }).click();
  await expect(page.getByRole('listbox')).toBeHidden();

  // The address has no phone: the step asks for one right under the picker.
  await page.locator('button[name=confirmDeliveryOption]').click();
  await expect(page.getByText('Enter a phone number: the parcel terminal sends its code to it.').first()).toBeVisible();
  await page.locator('input[name^="logillo_phone"]:visible').fill('+372 5555 5556');
  await page.locator('button[name=confirmDeliveryOption]').click();
  await placeOrder(page);
});

test('a courier order books at the speed the customer chose', async ({ page }) => {
  await checkout(page);
  await customer(page);
  await carrier(page, 'Courier, standard').check({ force: true });
  await page.locator('button[name=confirmDeliveryOption]').click();
  await placeOrder(page);
});
