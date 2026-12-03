# logillo-integration-marketplace-prestashop

The PrestaShop module "Logillo Shipping for PrestaShop" (`logilloshipping/`,
module name `logilloshipping`): Logillo prices at a PrestaShop checkout,
parcel terminals, booking from the order, labels and tracking. It follows the
platform-neutral rules for marketplace plugins in `logillo-specs`,
`specs/integrations/marketplace/plugins.adoc`; PrestaShop's own behaviour is
in `README.md`.

## External references

- **PrestaShop** — carrier modules (`CarrierModule`,
  `getPackageShippingCost`), hooks, the module translation system (XLIFF in
  `translations/<locale>/`), module upgrades: https://devdocs.prestashop-project.org/9/
- **logillo-library-php-marketplace** — the shared core (API client,
  parcels, schedule, rate book, terminal lists and checks, sync plan, update
  files, mock API): the Composer package `logillo/marketplace-core`.
- **logillo-service-api** — the public API the module calls; specs in
  `logillo-specs` (`specs/domains/shipments/api/`).

## Notes

- PrestaShop 8.1+ and 9.x only, PHP 7.4 syntax. Composer
  (`logilloshipping/composer.json`, lock committed, `vendor/` built by `make
  deps` and shipped in the zip) loads `Logillo\PrestaShop\` from `src/` and the
  shared library `logillo/marketplace-core`.
- A rule that does not depend on PrestaShop belongs in the library, once, for
  both plugins: change and release it there, then `composer update
  logillo/marketplace-core` here.
- Every PHP file of the module's own starts with the `_PS_VERSION_` guard.
- One price per carrier: the courier is one carrier per speed or one at the
  cheapest; a carrier is known by its reference (`id_reference`), which a
  back office edit keeps while the id changes.
- Never book on Logillo's API from a test: a booking is a real transport
  order. Test shops `presta-test` (9.2, :8083) and `presta-test-8` (8.2,
  :8084) use the mock API.
- Every text a person sees has an Estonian translation; `php dev/i18n.php`
  lists what is missing.
- `make release` publishes to every shop and installs itself there — only on
  the user's word.
