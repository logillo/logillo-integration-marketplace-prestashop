# logillo-integration-marketplace-prestashop

The PrestaShop module "Logillo Shipping for PrestaShop" (`logilloshipping/`,
module name `logilloshipping`), for PrestaShop 8.1 and newer, PHP 7.4 and
newer. A PrestaShop shop sells Logillo transport at its checkout — live
prices of the carriers on the shop's Logillo contract, and parcel terminals —
and books its orders with Logillo from the back office: the label, the
courier pickup, the tracking number and the status come onto the order.

The module calls the Logillo API with the shop company's integration key;
Logillo runs nothing for it. It follows the rules every marketplace plugin
follows, in `logillo-specs`: `specs/integrations/marketplace/plugins.adoc`.
What does not depend on PrestaShop — the API client, parcels, collection
dates, the quotes offered, terminal lists and checks, the sync's plan, update
files — is the shared library `logillo-library-php-marketplace`: the Composer
package `logillo/marketplace-core`, required in `logilloshipping/composer.json`
(`^0.1`) and pinned in `logilloshipping/composer.lock`. The zip carries it in
`logilloshipping/vendor/`, with Composer's autoloader, which also loads the
module's own `src/` (PrestaShop loads it before routing the module's
back-office controller).

To take a new library release: `cd logilloshipping && composer update
logillo/marketplace-core`, run the checks on both test shops, commit the lock
file, release the module. Dependabot (`.github/dependabot.yml`) opens a pull
request for it when the library is released.

## In PrestaShop

* **Carriers.** PrestaShop gives a carrier one price, so the module's
  carriers (`Carriers.php`, table `logillo_carrier`, keyed by the carrier's
  reference, which an edit keeps) are:
  * **the courier** — delivery to the address. With "One carrier per speed"
    (the default) three carriers, "Courier, economy", "Courier, standard" and
    "Courier, express", each at the cheapest quote of its speed; with "One
    carrier, the cheapest service" one carrier, "Courier". The price is
    Logillo's live price with the shop's markup (percent, fixed amount,
    rounded up to a step), or the carrier's own price in PrestaShop, booked
    at the cheapest service of its speed. A carrier with no quote for the
    address is hidden. PrestaShop's own free shipping (Shipping →
    Preferences, by order total or weight) wins over a live price.
  * **a parcel terminal carrier per network** — "<network> parcel terminal",
    at the carrier's own price in PrestaShop. It shows only where the
    network has a terminal in the customer's country that takes the parcels.
  The module prices in `getPackageShippingCost` (`Pricing.php`); the courier's
  quote is kept for the cart (`logillo_cart`). Under the chosen courier the
  checkout shows the service and when it arrives.
* **Sync networks** (`NetworkSync.php`, the library's `SyncPlan`). On the
  settings page: adds the courier carriers the offer needs and a carrier for
  each network the contract delivers to in a country the shop sells to (one
  contract check per country, a parcel of the shop's box to the network's
  first terminal, never from the price cache). Each is added switched off,
  for every customer group, in the zones of its countries, with one weight
  range priced at the default parcel terminal price. Carriers the shop has
  are never changed. The page drives it one check per request; it can run
  only once the setup's first two steps are done, runs by itself when they
  are (and when a key of another company is saved), and again when the
  shop's offer changes. A check Logillo refuses shows Logillo's reason.
  State: configuration `LOGILLO_NETWORK_SYNC`.
* **Terminals at checkout** (`Checkout.php`, `views/js/terminal-picker.js`,
  `controllers/front/ajax.php`). Under a chosen terminal carrier
  (`displayCarrierExtraContent`), one box to search and pick, grouped by
  city, the first 100 matches shown; plain script, so any theme's checkout
  takes it (checked in Hummingbird on 9.2 and Classic on 8.2). A pick is
  checked with Logillo at once; the delivery step (`actionValidateStepComplete`)
  goes on only with a terminal Logillo delivers to and a phone number on the
  delivery address. The terminal is kept on the order (`logillo_order`) and
  shown on the confirmation page, the customer's order page, and in the
  emails' carrier line (`sendMailAlterTemplateVars`).
* **Orders** (`Orders.php`, `OrderBox.php`). A Logillo box beside the order
  (`displayAdminOrderSide`): Book with Logillo, the label, the status, the
  tracking page. "Book with Logillo" is also a bulk action of the orders list
  (`actionOrderGridDefinitionModifier`, route `logilloshipping_bulk_book`,
  `src/Controller/BulkBookController.php`). Booking takes the checkout quote
  while it holds, else prices the order again; an order another carrier took
  is priced at booking and takes the cheapest service. Notes go to the
  order's private messages.
* **Tracking** (`Tracking.php`). Each open booking hourly, 50 at a time: from
  a back office page in the background (no cron needed), or from the cron
  address on the settings page (`ajax?action=cron&token=…`, the token from
  the shop's cookie key). The carrier's number goes into the order's own
  tracking number; the order moves to Shipped once the carrier has the
  parcel and to Delivered when delivered (both switchable); the shipped
  email's link is the carrier's tracking page.
* **Settings** (Modules → Logillo Shipping → Configure, `SettingsForm.php`,
  `Setup.php`, `SettingsCheck.php`), laid out as the shop sets up:
  * a **Setup** checklist on top: connected (company, region); collection
    address complete, or which fields are missing (each a link to its
    field); carriers added and how many are switched on, linking to
    Shipping → Carriers;
  * **Connection** (key, region, Test connection). The key is never shown
    again: a saved key stays until another is pasted. Until Logillo accepts
    a key, the page shows nothing else;
  * then **Collection** (country first, then the address; company, contact,
    phone, street, postcode, city and country required — the library's
    `SettingsRules::REQUIRED`; days to prepare, cut-off, courier pickup and
    its window), **Carriers** (default parcel terminal price, Sync networks:
    disabled until the address is complete), **Courier prices**, **Parcels**,
    **Orders and updates** (statuses, automatic updates, log, cron address).
  Saving checks every value (the library's `SettingsRules`, the postcode by
  PrestaShop's format for the country): one that fails is not saved, the
  page lists it and marks the field with why, and keeps what was typed. A
  changed key is checked with Logillo at once. Until connected with a
  complete address the module prices nothing at checkout and the order box
  says what is missing instead of offering to book. One JSON value in
  configuration `LOGILLO_SETTINGS`; blank address fields take the shop's own
  (Shop Parameters → Contact → Stores).
* **Back office actions** run under the hidden tab `AdminLogilloShipping`
  (`controllers/admin/AdminLogilloShippingController.php`).
* **Languages.** English, and Estonian in
  `logilloshipping/translations/et-EE/*.xlf` (domains
  `Modules.Logilloshipping.Admin` and `.Shop`), which PrestaShop loads when
  the shop's language is Estonian. Carrier names and delays are written in
  the shop's default language when the sync adds them.
* **Updates** (`Updater.php`). A back office page looks at the latest GitHub
  release's `update.json` daily; with "Install new versions automatically"
  on (the default) its zip is unpacked over the module, and the next back
  office page runs the `upgrade/upgrade-x.y.z.php` scripts newer than the
  version PrestaShop recorded, records the new version, registers the hooks
  and clears the caches. "Update now" does it at once. The module folder must
  be writable by the web server.
* **Uninstall** marks the carriers deleted (orders keep them) and drops the
  module's tables and settings.

## Onboard a shop

1. The shop's company has a Logillo account; its admin creates an
   integration with the role Logistician and an API key (My Company →
   Integrations in the portal).
2. Modules → Upload a module: `logilloshipping.zip` from the latest release.
3. Configure, following the checklist: paste the key and save; fill in the
   collection address and save. The sync then adds the carriers, switched
   off.
4. Shipping → Carriers: review the parcel terminal prices and tax, switch
   the carriers on.
5. Products need weights and sizes.

## Build

```sh
make deps   # composer install --no-dev into logilloshipping/vendor
make zip    # dist/logilloshipping-<version>.zip
```

The version is `$this->version` in `logilloshipping.php`; each version has a
`## x.y.z` section in `CHANGELOG.md`.

## Release

```sh
make release
```

Publishes GitHub release `v<version>` with `logilloshipping.zip` and
`update.json` (`dev/release.php`), which every shop's module reads. It
refuses when the version has no changelog entry, a text is untranslated
(`php dev/i18n.php`), the work is not committed and pushed, or the version
is released already. A release reaches every shop automatically: run it only
when the version is meant for them.

## Test

```sh
make test   # release facts; the shared core's tests are the library's
make lint
```

End to end in a real browser (Playwright, `e2e/`): a fresh PrestaShop with the module
installed from its zip, beside the library's stand-in API, driven as a
merchant and a customer would — connect, set up, sync, switch the carriers on, check out
with a parcel terminal picked by mouse, book, label, status, refusals and the
bulk action. Every push runs it on GitHub Actions (PrestaShop 9.2 and 8.2); a failed run
keeps the screenshots, video and trace as an artifact.

```sh
make e2e                     # a fresh shop each run (Docker, Node)
AGAIN=1 KEEP=1 e2e/run.sh    # while writing tests: from the last run's snapshot, shop left up
```

The stand-in answers what a test scripts (`POST /__script`, see the library's
`dev/mock-api.php`), so each refusal path is tested, not just bookings that
work.

Test shops, against the library's mock API (its `dev/mock-api.php`, from the
library's checkout next to this one, run inside
the shop container with `php -S 0.0.0.0:9099 /tmp/mock-api.php`; never book
on Logillo from a test):

* `../../presta-test` — PrestaShop 9.2 at http://localhost:8083, the module
  folder mounted from this repository;
* `../../presta-test-8` — PrestaShop 8.2 at http://localhost:8084, the module
  installed from its zip, for compatibility and update checks.

Their containers set `LOGILLO_SHIPPING_DEV` (lists the development region)
and `LOGILLO_SHIPPING_API_BASE`, `LOGILLO_SHIPPING_LISTS_BASE`,
`LOGILLO_SHIPPING_UPDATE_URL` (the mock). The mock's key is `test-key`.

## Translations

Every text goes through `trans()` (or `{l s=… d=…}` in templates) with a
`Modules.Logilloshipping.*` domain. After changing texts, add their Estonian
to the XLIFF files and run `php dev/i18n.php`, which lists anything missing
or no longer used. Words follow the portal's `et.json` and the WooCommerce
plugin's approved Estonian.
