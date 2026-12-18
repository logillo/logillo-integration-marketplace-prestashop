# Changelog

## 0.2.6

- A customer who types their phone under the parcel terminal picker and clicks Continue goes on to payment. Sometimes they were sent back to the first checkout step instead.

## 0.2.5

- On PrestaShop 8, "Book with Logillo" on the orders selected in the orders list books those orders. It used to book order #1 instead, whichever orders were selected.

## 0.2.4

- A refused booking says what to do in plain words — add the customer's phone to the delivery address, choose another terminal, contact Logillo — and gives the carrier's own reason; any other refusal ends with the code and request id to quote to Logillo. The same words show for a label, a status and the API key on the settings page.
- A booking error is shown in full on the order page, no longer folded behind "Read More"; booking many orders at once shows one line per order.
- The module's notes — a refused booking, a new price, the booking, each status — go into the order's own note, which the order page shows.
- An order whose price Logillo no longer takes (the service switched off, the offer replaced or run out) is priced again and booked at once, instead of failing until the price ran out.
- A booking that got no answer in time says it may have been made: booking again gives the order that booking, never a second one.
- After changing region, the shop reads only the new region's parcel terminals and prices.
- The settings page says to save a new key after testing it, and Sync networks waits for the save; it also says the courier is priced live and parcel terminals at your own price.

## 0.2.3

- The phone field under the parcel terminal picker shows its error in red in the classic theme too.

## 0.2.2

- A parcel terminal needs the customer's phone: when the delivery address has none, a required phone field shows right under the terminal picker, so the customer no longer goes back to the address step. The phone is saved onto the delivery address; an address an earlier order used stays as it was for that order.

## 0.2.1

- Picking a parcel terminal with the mouse works: the click used to close the list and keep the old pick.
- A search for a town lists that town's terminals first, before terminals on a street named after it elsewhere.
- An update clears the theme's combined scripts, so the checkout runs the updated script at once.

## 0.2.0

- The settings page follows the setup: a checklist on top shows what is done and what is left, and each step opens after the one before — the connection, then the collection address, then the carriers.
- The collection address must be complete (company, contact person, phone, street, postcode, city, country); the country is chosen from a list. Logillo is offered at checkout and orders book only once it is.
- Sync networks runs by itself once the key and the collection address are both in, and can run only then. A check Logillo refuses shows Logillo's reason instead of "did not answer".
- Saving checks every value: one that is not valid — a phone, an email, a time, a number, a postcode — is not saved, and the field says why.
- The saved API key is never shown again.

## 0.1.1

- Under the hood: the shared Logillo plugin library now comes in as a Composer package, the same as in the WooCommerce plugin. Nothing changes in how the module works.

## 0.1.0

- Logillo's courier at checkout at its live price with your markup (one carrier per speed, or the cheapest), or at the carrier's own price.
- Parcel terminals: one carrier per network, at your price; the customer searches and picks the terminal in one box, and checkout checks that Logillo delivers there.
- Sync networks adds the courier and the parcel terminal networks your Logillo contract delivers to, switched off.
- Book with Logillo from the order or for many orders in the orders list; the carrier's label; statuses followed hourly, with the order marked shipped and delivered.
- English and Estonian. Updates install themselves from GitHub releases.
